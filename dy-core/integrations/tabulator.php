<?php

if (!defined('WPINC')) exit;

if (!function_exists('dy_table')) {
    function dy_table_field(string $name, string $value): string {
        return sprintf(
            '<textarea hidden id="%1$s" name="%1$s">%2$s</textarea>',
            esc_attr($name),
            esc_textarea($value)
        );
    }

    function dy_table(array $args): string {
        $name = $args['textarea'];
        $value = (string) ($args['value'] ?? '');
        unset($args['value'], $args['min']);

        return sprintf(
            '<div class="dy-table" id="%1$s" data-dy-table="%2$s"></div>%3$s',
            esc_attr($args['container']),
            esc_attr(wp_json_encode($args, JSON_HEX_AMP)),
            dy_table_field($name, $value)
        );
    }

    function dy_enqueue_table_assets(): void {
        if (wp_script_is('dy-table-adapter', 'enqueued')) return;

        $dir = dirname(__DIR__);
        $url = plugin_dir_url($dir . '/loader.php');
        if (str_starts_with($dir, get_stylesheet_directory() . '/')) {
            $url = trailingslashit(get_stylesheet_directory_uri() . substr($dir, strlen(get_stylesheet_directory())));
        }

        load_picker_scripts($url, $dir);
        load_picker_styles($url);

        $tabulator = 'https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/';
        $formula = 'https://cdn.jsdelivr.net/npm/hyperformula@2.6.0/dist/hyperformula.full.min.js';
        wp_enqueue_style('dy-tabulator', $tabulator . 'css/tabulator.min.css', [], '6.3.1');
        wp_enqueue_style('dy-table-adapter', $url . 'css/dy-table.css', ['dy-tabulator'], (string) filemtime($dir . '/css/dy-table.css'));
        wp_register_script('dy-tabulator', $tabulator . 'js/tabulator.min.js', [], '6.3.1', true);
        wp_register_script('dy-table-formulas', $formula, [], '2.6.0', true);
        // Isolate the pinned formula engine from the one used by legacy grids.
        wp_add_inline_script('dy-table-formulas', 'window.dyTablePreviousFormula = window.HyperFormula; window.HyperFormula = undefined;', 'before');
        wp_add_inline_script('dy-table-formulas', 'window.dyTableFormulaEngine = window.HyperFormula?.HyperFormula ?? window.HyperFormula; window.HyperFormula = window.dyTablePreviousFormula; delete window.dyTablePreviousFormula;', 'after');
        wp_enqueue_script('dy-table-adapter', $url . 'js/dy-table.js', ['dy-tabulator', 'dy-table-formulas', 'picker-date-js'], (string) filemtime($dir . '/js/dy-table.js'), true);
        wp_localize_script('dy-table-adapter', 'dyTableMessages', [
            'unavailable' => __('The table editor could not load. Reload this page before editing table data.', 'dycore'),
            'invalidData' => __('The saved table data could not be read.', 'dycore'),
            'invalidCell' => __('Enter a valid value before saving this table.', 'dycore'),
            'invalidDateRange' => __('To must be on or after From. No cells were changed.', 'dycore'),
            'invalidPaste' => __('Some pasted cells do not match their column types.', 'dycore'),
            'invalidFormula' => __('Correct the formula errors before saving this table.', 'dycore'),
            'row' => __('Row', 'dycore'),
            'edit' => __('Edit cell', 'dycore'),
            'undo' => __('Undo', 'dycore'),
            'redo' => __('Redo', 'dycore'),
        ]);
    }
}
