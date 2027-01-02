<?php

if ( ! defined( 'WPINC' ) ) {
	exit;
}

#[AllowDynamicProperties]
class dy_tx
{

	static array $cache = [];

	private const TRANSIENT_PREFIX = 'tx_id_';

	/**
	 * Create the initial transaction record.
	 */
	public static function create(string $tx_id, array $arr): bool
	{
		$tx_id = trim($tx_id);

		if ($tx_id === '') {
			return false;
		}

		$identity = self::identity_values($tx_id, $arr);

		if (
			$identity['email'] === ''
			|| ! is_email($identity['email'])
			|| $identity['dy_request'] === ''
			|| $identity['dy_id'] <= 0
		) {
			return false;
		}

		$tx = (object) [
			'tx_id'    => $tx_id,
			'secret_tx_id'    => self::sign_secret($identity),
			'dy_request'      => $identity['dy_request'],
			'email'           => $identity['email'],
			'dy_id'           => $identity['dy_id'],
			'status'          => 'started',
			'booking_details' => (object) [],
			'contact_details' => (object) [],
		];

		return (bool) set_transient(
			self::transient_key($tx_id),
			$tx,
			HOUR_IN_SECONDS
		);
	}

	/** Identity values have a fixed order regardless of the submitted key order. */
	private static function sign_secret(array $identity): string
	{
		return hash_hmac('sha256', implode('', $identity), wp_salt('auth'));
	}

	public static function validate(string $tx_id, array $expected): bool
	{
		$tx = self::get_stored_tx($tx_id);
		return $tx !== null && self::matches_identity($tx, $expected);
	}

	private static function matches_identity(object $tx, array $expected): bool
	{
		if (($expected['tx_id'] ?? null) !== $tx->tx_id || empty($tx->secret_tx_id)) return false;
		$identity = self::identity_values($tx->tx_id, $expected);
		return $identity['email'] === ($tx->email ?? null)
			&& $identity['dy_request'] === ($tx->dy_request ?? null)
			&& $identity['dy_id'] === (int) ($tx->dy_id ?? 0)
			&& hash_equals((string) $tx->secret_tx_id, self::sign_secret($identity));
	}

	/**
	 * Retrieve a transaction record from its transient.
	 */
	public static function get_stored_tx(string $tx_id): ?object
	{
		$tx_id = trim($tx_id);

		if ($tx_id === '') {
			return null;
		}

		$stored = get_transient(self::transient_key($tx_id));

		return is_object($stored) && ($stored->tx_id ?? null) === $tx_id ? $stored : null;
	}

	/** Only a result with the original signed identity can update a transaction. */
	public static function update(object $submitted): bool
	{
		$tx_id = (string) ($submitted->tx_id ?? '');
		$payload = get_object_vars($submitted);
		$tx = self::get_stored_tx($tx_id);
		if (!$tx || !self::matches_identity($tx, $payload)) return false;

		$new_status = (string) ($submitted->status ?? '');
		$current_status = (string) ($tx->status ?? '');
		$new_status = $new_status !== '' ? sanitize_key($new_status) : $current_status;
		$request_type = (string) ($tx->dy_request ?? '');
		$allowed_statuses = in_array($request_type, ['paguelo_facil_on', 'yappy_v2'], true)
			? ['started', 'processing', 'success', 'declined', 'error']
			: ['started', 'processing', 'success'];

		if (! in_array($new_status, $allowed_statuses, true)) {
			return false;
		}

		$tx->status = $new_status;

		foreach (Dy_Transaction_Params::sanitize_storage($payload) as $category => $values) {
			$tx->{$category} = (object) array_merge((array) ($tx->{$category} ?? []), $values);
		}

		if (isset($submitted->confirmation)) {
			$result = (array) $submitted->confirmation;
			$tx->confirmation = [
				'title' => sanitize_text_field((string) ($result['title'] ?? '')),
				'content' => wp_kses_post((string) ($result['content'] ?? '')),
				'excerpt' => sanitize_text_field((string) ($result['excerpt'] ?? '')),
				'events' => self::sanitize_conversion_events($result['events'] ?? [], $tx_id),
			];
		}

		$expiration = $new_status === 'success' ? DAY_IN_SECONDS : HOUR_IN_SECONDS;

		return (bool) set_transient(
			self::transient_key($tx_id),
			$tx,
			$expiration
		);
	}

	/** Keep only the conversion fields produced by dy_gtag_queue_server_event(). */
	private static function sanitize_conversion_events(mixed $events, string $tx_id): array
	{
		$output = [];
		foreach (is_array($events) ? $events : [] as $event) {
			$name = $event['name'] ?? '';
			$params = $event['params'] ?? [];
			if (!in_array($name, ['purchase', 'generate_lead'], true)
				|| !is_array($params) || ($params['transaction_id'] ?? '') !== $tx_id) {
				continue;
			}
			$clean = [
				'transaction_id' => $tx_id,
				'value' => max(0, (float) ($params['value'] ?? 0)),
				'currency' => sanitize_text_field((string) ($params['currency'] ?? '')),
			];
			if ($name === 'purchase') {
				$clean['items'] = [];
				foreach ((array) ($params['items'] ?? []) as $item) {
					if (!is_array($item)) continue;
					$clean['items'][] = [
						'item_id' => sanitize_text_field((string) ($item['item_id'] ?? '')),
						'item_name' => sanitize_text_field((string) ($item['item_name'] ?? '')),
						'price' => max(0, (float) ($item['price'] ?? 0)),
						'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
					];
				}
			}
			$output[] = ['name' => $name, 'params' => $clean];
		}
		return $output;
	}

	private static function transient_key(string $tx_id): string
	{
		return self::TRANSIENT_PREFIX . $tx_id;
	}

	private static function identity_values(string $tx_id, array $fields): array
	{
		return [
			'tx_id' => $tx_id,
			'email' => is_scalar($fields['email'] ?? null) ? dy_sanitize_email((string) $fields['email']) : '',
			'dy_request' => is_scalar($fields['dy_request'] ?? null) ? sanitize_key((string) $fields['dy_request']) : '',
			'dy_id' => is_scalar($fields['dy_id'] ?? null) ? absint($fields['dy_id']) : 0,
		];
	}

	public static function get_sanitized_request_payload(): array
	{
		$method = secure_server('REQUEST_METHOD');
		if (!in_array($method, ['GET', 'POST'], true)) return [];
		Dy_Transaction_Params::register();
		$revision = [$method, Dy_WAF::revision(Dy_Transaction_Params::scope('booking_details')),
			Dy_WAF::revision(Dy_Transaction_Params::scope('contact_details'))];
		if ((self::$cache['revision'] ?? null) !== $revision) {
			unset(self::$cache[__FUNCTION__], self::$cache['sanitized_request_payload_flat']);
			self::$cache['revision'] = $revision;
		}
		return self::$cache[__FUNCTION__] ??= Dy_Transaction_Params::payload();
	}

	public static function flat_sanitized_request_payload(): array
	{
		$payload = self::get_sanitized_request_payload();
		if (!$payload) return [];
		return self::$cache['sanitized_request_payload_flat'] ??= array_merge(...array_values($payload));
	}

	/**
	 * Return a sanitized POST|GET payload value by its field name.
	 */
	public static function request_value(string $key): string|int|bool|null
	{

		if(!in_array(secure_server('REQUEST_METHOD'), ['POST', 'GET'])) {
			return null;
		}

		$flat_payload = self::flat_sanitized_request_payload();

		if(!array_key_exists($key, $flat_payload)) {

			$message = sprintf(
				'dy_tx::request_value(): unknown sanitized payload key "%s".',
				$key
			);

			write_log($message, true, false, 'payload_contract_error');

			return null;
		}

		return $flat_payload[$key] ?? null;
	}

}
