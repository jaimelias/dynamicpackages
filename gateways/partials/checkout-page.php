<?php
    if ( !defined( 'WPINC' ) ) exit;
    $add_to_calendar   = apply_filters('dy_add_to_calendar', null);
    $pricing           = Dynamicpackages_Pricing::current();
    $pax_regular       = $pricing->regular['quantity'];
    $pax_discount      = $pricing->discount['quantity'];
    $pax_free          = $pricing->free_quantity;
    $discount          = (int) package_field('package_discount');
    $free              = (int) package_field('package_free');
    $start_discount    = $free > 0 ? (get_has('pax_free') ? $free : 0) + 1 : 0;

    if ($pricing->deposit_percent > 0) {
        $outstanding_label = sprintf(
            '%s %s<span class="dy_calc dy_calc_outstanding">%s</span> %s',
            esc_html__('Outstanding Balance', 'dynamicpackages'),
            currency_symbol(),
            money($pricing->outstanding_cents / 100),
            $pricing->currency
        );

        $deposit_label = sprintf(
            '%s $<span class="dy_calc dy_calc_total">%s</span> %s (%s%%)',
            esc_html__('Deposit', 'dynamicpackages'),
            money($pricing->due_now_cents / 100),
            $pricing->currency,
            esc_html($pricing->deposit_percent)
        );
    }

?>
<hr/>
<div class="clearfix relative small text-right">
    <a class="pure-button rounded pure-button-bordered bottom-20" href="<?php the_permalink(); ?>">
        <span class="dashicons dashicons-arrow-left"></span>
        <?php echo esc_html__('Go back', 'dynamicpackages'); ?>
    </a>
    <?php do_action('dy_authorized_link_controls'); ?>
</div>
<hr/>
<?php do_action('dy_coupon_confirmation'); ?>
<?php do_action('dy_invalid_min_duration'); ?>

<div class="pure-g gutters">
    <div class="pure-u-1 pure-u-md-1-3">
        <div class="bottom-20">
            <?php echo apply_filters('dy_details', false); ?>
            <?php if (isset($add_to_calendar)) : ?>
                <div class="text-center bottom-10"><?php echo $add_to_calendar; ?></div>
            <?php endif; ?>
            <div class="text-center"><?php do_action('dy_whatsapp_button'); ?></div>
        </div>
    </div>

    <div class="pure-u-1 pure-u-md-2-3">
        <?php if ($pricing->booking_total_cents > 0) : ?>
            <?php
                // Determine whether to show the "Prices Per Person" column
                $show_price_col = ! wp_is_mobile();
                // Total columns including subtotal and description (2) plus optional price column
                $colspan        = $show_price_col ? 3 : 2;
                // colspan for the Add-ons header: spans description + (price col if shown)
                $addon_colspan  = $show_price_col ? 2 : 1;
            ?>
            <table id="dynamic_table" class="text-center pure-table pure-table-bordered width-100">
                <thead>
                    <tr>
                        <th><?php echo esc_html__('Description', 'dynamicpackages'); ?></th>
                        <?php if ($show_price_col) : ?>
                            <th><?php echo esc_html__('Prices Per Person', 'dynamicpackages'); ?></th>
                        <?php endif; ?>
                        <th><?php echo esc_html__('Subtotal', 'dynamicpackages'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>
                            <?php echo $pax_discount ? esc_html__('Adults', 'dynamicpackages') : esc_html__('Participants', 'dynamicpackages'); ?>:
                            <strong><?php echo esc_html($pax_regular); ?></strong>
                        </td>
                        <?php if ($show_price_col) : ?>
                            <td>$<?php echo money($pricing->regular['unit_cents'] / 100); ?></td>
                        <?php endif; ?>
                        <td>$<?php echo money($pricing->regular['subtotal_cents'] / 100); ?></td>
                    </tr>

                    <?php if ($free > 0 && $pax_free > 0) : ?>
                        <tr>
                            <td>
                                <?php
                                    echo esc_html__('Children', 'dynamicpackages')
                                        . ' ' . esc_html('0 - ' . $free)
                                        . ' ' . esc_html__('years old', 'dynamicpackages');
                                ?>:
                                <strong><?php echo esc_html($pax_free); ?></strong>
                            </td>
                            <?php if ($show_price_col) : ?>
                                <td>0.00</td>
                            <?php endif; ?>
                            <td>0.00</td>
                        </tr>
                    <?php endif; ?>

                    <?php if ($discount > 0 && $pax_discount > 0) : ?>
                        <tr>
                            <td>
                                <?php
                                    echo esc_html__('Children', 'dynamicpackages')
                                        . ' ' . esc_html($start_discount . ' - ' . $discount)
                                        . ' ' . esc_html__('years old', 'dynamicpackages');
                                ?>:
                                <strong><?php echo esc_html($pax_discount); ?></strong>
                            </td>
                            <?php if ($show_price_col) : ?>
                                <td>$<?php echo money($pricing->discount['unit_cents'] / 100); ?></td>
                            <?php endif; ?>
                            <td>$<?php echo money($pricing->discount['subtotal_cents'] / 100); ?></td>
                        </tr>
                    <?php endif; ?>

                    <tr>
                        <td colspan="<?php echo $colspan; ?>">
                            <p class="small text-left">
                                <strong><?php echo esc_html__('Included', 'dynamicpackages'); ?>:</strong>
                                <?php echo esc_html(dy_implode_taxo_names('package_included', __('and', 'dynamicpackages'), '✅')); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="<?php echo $colspan; ?>">
                            <p class="small text-left">
                                <strong><?php echo esc_html__('Not Included', 'dynamicpackages'); ?>:</strong>
                                <?php echo esc_html(dy_implode_taxo_names('package_not_included', __('or', 'dynamicpackages'), '❌')); ?>
                            </p>
                        </td>
                    </tr>
                </tbody>

                <?php if (apply_filters('dy_has_add_ons', null)) : ?>
                    <thead>
                        <tr>
                            <th colspan="<?php echo $addon_colspan; ?>"><?php echo esc_html__('Add-ons', 'dynamicpackages'); ?></th>
                            <th><?php echo esc_html__('Include?', 'dynamicpackages'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php do_action('dy_checkout_items'); ?>
                    </tbody>
                <?php endif; ?>

                <tfoot class="text-center strong">
                    <tr>
                        <td colspan="<?php echo $colspan; ?>">
                            <?php if ($pricing->coupon_percent > 0) : ?>
                                <s class="small light text-muted">
                                    <?php
                                        echo sprintf(
                                            esc_html(__('Regular Price %s', 'dynamicpackages')),
                                            esc_html(currency_symbol())
                                        );
                                    ?>
                                    <span class="dy_calc dy_calc_regular">
                                        <?php echo esc_html(money($pricing->list_total_cents / 100)); ?>
                                    </span> <?php echo esc_html($pricing->currency); ?>
                                </s><br/>
                            <?php endif; ?>

                            <?php echo esc_html__('Total', 'dynamicpackages'); ?>
                            <?php echo esc_html(currency_symbol()); ?><span class="dy_calc dy_calc_amount"><?php echo money($pricing->booking_total_cents / 100); ?></span> <?php echo esc_html($pricing->currency); ?>
                        </td>
                    </tr>
                    <?php if ($pricing->deposit_percent > 0) : ?>
                        <tr>
                            <td colspan="<?php echo $colspan; ?>"><?php echo $deposit_label; ?></td>
                        </tr>
                    <?php endif; ?>
                </tfoot>
            </table>

            <?php if ($pricing->deposit_percent > 0) : ?>
                <div class="text-muted large strong text-center bottom-20">
                    <?php echo $outstanding_label; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <hr/>

        <?php do_action('dy_checkout_area'); ?>
    </div>
</div>
