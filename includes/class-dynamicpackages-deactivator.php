<?php

if ( !defined( 'WPINC' ) ) exit;

/**
 * Fired during plugin deactivation
 *
 * @link       http://jaimelias.com
 * @since      1.0.0
 *
 * @package    dynamicpackages
 * @subpackage dynamicpackages/includes
 */

/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 *
 * @since      1.0.0
 * @package    dynamicpackages
 * @subpackage dynamicpackages/includes
 * @author     Jaimelías <jaimelias@about.me>
 */

 #[AllowDynamicProperties]
class dynamicpackages_Deactivator {

	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    1.0.0
	 */
	public static function deactivate() {
		Dynamicpackages_Package_Dates::unschedule();

		if (class_exists('Dy_Yappy_V2_Store')) {
			Dy_Yappy_V2_Store::unschedule_cleanup();
		}
	}

}
