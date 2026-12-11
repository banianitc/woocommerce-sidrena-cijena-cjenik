<?php
/** Exercise product form saves and deferred publication without a browser. */
require __DIR__ . '/publication.php';

use SidrenaCijenaCjenik\Config;

function current_user_can(...$args) { return $GLOBALS['test_can_edit'] ?? true; }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function wp_unslash($value) { return stripslashes($value); }
function update_post_meta($id, $key, $value) { $GLOBALS['products'][$id]->meta[$key] = $value; }
function delete_post_meta($id, $key) { unset($GLOBALS['products'][$id]->meta[$key]); }
function get_post_meta($id, $key, $single = true) { return $GLOBALS['products'][$id]->get_meta($key, $single); }
function wp_next_scheduled($hook) { return $GLOBALS['test_scheduled'][$hook] ?? false; }
function wp_schedule_single_event($time, $hook) { $GLOBALS['test_scheduled'][$hook] = $time; return true; }
function wp_schedule_event($time, $recurrence, $hook) { $GLOBALS['test_scheduled'][$hook] = $time; $GLOBALS['test_recurrence'][$hook] = $recurrence; return true; }
// A refresh is queued when its single WP-Cron event is scheduled; reading it resets the signal.
function test_refresh_queued() { $queued = !empty($GLOBALS['test_scheduled'][CJENIK_REFRESH_HOOK]); unset($GLOBALS['test_scheduled'][CJENIK_REFRESH_HOOK]); return $queued; }
function woocommerce_wp_text_input($field) { $GLOBALS['test_rendered_fields'][$field['id']] = $field; }
function woocommerce_wp_checkbox($field) { $GLOBALS['test_rendered_fields'][$field['id']] = $field; }
function woocommerce_wp_select($field) { $GLOBALS['test_rendered_fields'][$field['id']] = $field; }
function admin_url($path = '') { return 'https://example.test/wp-admin/' . $path; }
function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_url($value) { return $value; }
function esc_html__($value, $domain) { return esc_html($value); }
function esc_attr__($value, $domain) { return esc_attr($value); }
function wp_kses($value, $allowed) { return $value; }
function wp_nonce_field(...$args) {}
function submit_button(...$args) {}
function checked($value, $expected = true, $echo = true) { $result = $value == $expected ? 'checked' : ''; if ($echo) { echo $result; } return $result; }
function selected($value, $expected = true, $echo = true) { $result = $value == $expected ? 'selected' : ''; if ($echo) { echo $result; } return $result; }
function home_url($path = '') { return 'https://example.test' . $path; }
function add_query_arg($name, $value, $url) { return $url . '?' . urlencode($name) . '=' . urlencode($value); }
if (!function_exists('sanitize_key')) { function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($value)); } }

$products = array(401 => new CatalogTestProduct(401, 'simple', '8.00'), 402 => new CatalogTestProduct(402, 'variation', '8.00'));
$products[401]->meta['_anchor_price'] = '10.00';
$_POST = array('_anchor_price' => '');
sidrena_cijena_quick_edit_save($products[401]);
check($products[401]->get_meta('_anchor_price') === '', 'Quick Edit must clear the historical value instead of copying the current price.');
$_POST = array('_anchor_price' => '0');
sidrena_cijena_quick_edit_save($products[401]);
check($products[401]->get_meta('_anchor_price') !== '' && (float) $products[401]->get_meta('_anchor_price') === 0.0, 'Quick Edit must preserve an explicit zero.');
$test_can_edit = false;
$_POST = array('_anchor_price' => '99');
sidrena_cijena_quick_edit_save($products[401]);
check((float) $products[401]->get_meta('_anchor_price') === 0.0, 'Unauthorized saves must not modify historical values.');
$test_can_edit = true;

// Bulk Edit sets price-list visibility and the exemption for many products; empty means no change.
$products[403] = new CatalogTestProduct(403, 'variable', '');
$products[401]->meta[CJENIK_VISIBILITY_META_KEY] = 'include';
test_refresh_queued();
$_REQUEST = array('cjenik_bulk_visibility' => '', 'sidrena_cijena_bulk_exempt' => '');
cjenik_bulk_edit_save($products[401]);
check($products[401]->get_meta(CJENIK_VISIBILITY_META_KEY) === 'include' && $products[401]->get_meta('_base_price_exempt') === '' && !test_refresh_queued(), 'Bulk Edit with no change must leave the settings and the price list alone.');
$_REQUEST = array('cjenik_bulk_visibility' => 'exclude', 'sidrena_cijena_bulk_exempt' => 'yes');
cjenik_bulk_edit_save($products[401]);
cjenik_bulk_edit_save($products[403]);
check($products[401]->get_meta(CJENIK_VISIBILITY_META_KEY) === 'exclude' && $products[403]->get_meta(CJENIK_VISIBILITY_META_KEY) === 'exclude', 'Bulk Edit must set price-list visibility on every selected product.');
check($products[401]->get_meta('_base_price_exempt') === 'yes' && $products[403]->get_meta('_base_price_exempt') === 'yes', 'Bulk Edit must set the exemption on every selected product, variable parents included.');
check(!cjenik_product_included($products[401]) && test_refresh_queued(), 'A bulk change must take products out of the price list and queue a refresh.');
$_REQUEST = array('cjenik_bulk_visibility' => 'hidden', 'sidrena_cijena_bulk_exempt' => 'maybe');
cjenik_bulk_edit_save($products[401]);
check($products[401]->get_meta(CJENIK_VISIBILITY_META_KEY) === 'exclude' && $products[401]->get_meta('_base_price_exempt') === 'yes', 'Unknown bulk values must not change the settings.');
$test_can_edit = false;
$_REQUEST = array('sidrena_cijena_bulk_exempt' => 'no');
cjenik_bulk_edit_save($products[401]);
check($products[401]->get_meta('_base_price_exempt') === 'yes', 'Bulk Edit must not change products the user cannot edit.');
$test_can_edit = true;
ob_start();
cjenik_bulk_edit_fields();
$bulkFields = ob_get_clean();
check(substr_count($bulkFields, '<option value="">') === 2 && strpos($bulkFields, 'name="cjenik_bulk_visibility"') !== false && strpos($bulkFields, 'name="sidrena_cijena_bulk_exempt"') !== false, 'Bulk Edit must offer both settings, each starting at no change.');
unset($products[401]->meta[CJENIK_VISIBILITY_META_KEY], $products[401]->meta['_base_price_exempt'], $products[403]);
$_REQUEST = array();

$products[402]->meta['_anchor_price'] = '12.00';
$products[401]->meta['_base_price_date'] = '2025-05-02';
$variationData = sidrena_cijena_variation_price_html(array('price_html' => ''), $products[401], $products[402]);
check(strpos($variationData['price_html'], '12.00 EUR') !== false && strpos($variationData['price_html'], '02.05.2025.') !== false, 'An equal-price variation with empty WooCommerce price HTML must still show its own base and inherited reference date.');
check(substr_count($variationData['price_html'], 'class="sidrena-cijena"') === 1, 'Variation HTML must contain one base-price label.');
$variationData = sidrena_cijena_variation_price_html($variationData, $products[401], $products[402]);
check(substr_count($variationData['price_html'], 'class="sidrena-cijena"') === 1, 'Filtering variation HTML again must not duplicate the base price.');

$previousProducts = $products;
$products = array(
    500 => new CatalogTestProduct(500, 'variable', '', array(501, 502, 503, 504, 505)),
    501 => new CatalogTestProduct(501, 'variation', '8.00'),
    502 => new CatalogTestProduct(502, 'variation', '9.00'),
    503 => new CatalogTestProduct(503, 'variation', '7.00'),
    504 => new CatalogTestProduct(504, 'variation', '6.00'),
    505 => new CatalogTestProduct(505, 'variation', '5.00', array(), '', 'visible', 'draft'),
);
$products[500]->meta['_anchor_price'] = '999.00'; // Never substitute a parent's value.
$products[500]->meta['_base_price_date'] = '2025-05-02';
$products[501]->meta['_anchor_price'] = '11.00';
$products[502]->meta['_anchor_price'] = '12.00';
$products[502]->meta['_base_price_date'] = '2026-11-15';
$products[504]->meta['_anchor_price'] = '15.00';
$products[504]->meta['_base_price_exempt'] = 'yes';
$products[505]->meta['_anchor_price'] = '16.00';
$parentHtml = sidrena_cijena_append_to_price_html('8.00 - 9.00 EUR', $products[500]);
check(strpos($parentHtml, 'Product 501 — Bazna cijena na dan 02.05.2025.: 11.00 EUR') !== false, 'Before selection, each differing variation must identify its own inherited date and base price.');
check(strpos($parentHtml, 'Product 502 — Bazna cijena na dan 15.11.2026.: 12.00 EUR') !== false, 'Before selection, a variation-specific date must not be replaced by the parent date.');
check(substr_count($parentHtml, 'class="sidrena-cijena"') === 2, 'Missing, exempt and unpublished children must not create parent base-price lines.');
check(strpos($parentHtml, '999.00') === false && strpos($parentHtml, 'Product 503') === false && strpos($parentHtml, 'Product 504') === false && strpos($parentHtml, 'Product 505') === false, 'Unknown prices must not be invented and exempt/unpublished children must be skipped.');
$products[500] = new CatalogTestProduct(500, 'variable', '', array(501, 502));
$products[501]->meta['_base_price_date'] = $products[502]->meta['_base_price_date'] = '2026-09-10';
$products[501]->meta['_anchor_price'] = $products[502]->meta['_anchor_price'] = '12.00';
$parentHtml = sidrena_cijena_append_to_price_html('8.00 - 9.00 EUR', $products[500]);
check(substr_count($parentHtml, 'class="sidrena-cijena"') === 1 && strpos($parentHtml, '12.00 EUR') !== false, 'Complete identical variation bases and dates may collapse to one clear line.');
unset($products[501]->meta['_anchor_price'], $products[502]->meta['_anchor_price']);
check(sidrena_cijena_append_to_price_html('8.00 - 9.00 EUR', $products[500]) === '8.00 - 9.00 EUR', 'A variable product with no known child bases must not manufacture a base from current prices.');
$products = $previousProducts;

$test_rendered_fields = array();
$test_options['sidrena_cijena_base_date'] = '2025-05-02';
sidrena_cijena_add_field();
check(strpos($test_rendered_fields['_anchor_price']['label'], '02.05.2025.') !== false, 'The product price-field caption must reflect the selected reference date.');
sidrena_cijena_compliance_fields();
foreach (array('_base_price_date', '_base_price_exempt', '_cjenik_net_quantity', '_cjenik_ean', '_cjenik_general_barcode', '_cjenik_unit_required') as $field) {
    check(isset($test_rendered_fields[$field]), 'Product inventory must expose the compliance field: ' . $field);
}
check($test_rendered_fields['_base_price_date']['type'] === 'date', 'The reference date must have a date input.');
$test_rendered_fields = array();
sidrena_cijena_variation_compliance_fields(0, array(), (object) array('ID' => 402));
check($test_rendered_fields['_base_price_date_0']['value'] === '', 'A blank variation date must remain blank for inheritance.');
check(isset($test_rendered_fields['_base_price_exempt_0']['options']['no']), 'Variations must expose an explicit override for inherited legal exemption.');

$_POST = array('_base_price_date' => '2026-02-30', '_cjenik_ean' => '0012345678901', '_cjenik_net_quantity' => '500', '_cjenik_unit_required' => 'yes');
sidrena_cijena_save_compliance_fields(401);
check($products[401]->get_meta('_base_price_date') === '2025-05-02', 'An invalid submitted date must not overwrite the saved date.');
check($products[401]->get_meta('_cjenik_ean') === '0012345678901', 'Form saving must preserve EAN leading zeroes.');
check($products[401]->get_meta('_cjenik_unit_required') === 'yes', 'The required-unit-price selection must save.');
$_POST = array('_base_price_date' => array(0 => ''), '_cjenik_net_quantity' => array(0 => ''), '_cjenik_ean' => array(0 => '0099999999999'));
sidrena_cijena_save_variation_compliance(402, 0);
check($products[402]->get_meta('_base_price_date') === '', 'Clearing a variation date must restore parent inheritance.');
check($products[402]->get_meta('_cjenik_ean') === '0099999999999', 'A variation EAN must save independently.');
$_POST = array('_base_price_exempt' => array(0 => 'yes'));
sidrena_cijena_save_variation_compliance(402, 0);
check($products[402]->get_meta('_base_price_exempt') === 'yes', 'A variation-specific exemption must save.');
$_POST = array('_base_price_exempt' => array(0 => 'invalid'));
sidrena_cijena_save_variation_compliance(402, 0);
check($products[402]->get_meta('_base_price_exempt') === 'yes', 'Invalid variation exemption values must not overwrite the saved selection.');
$products[402]->meta['_base_price_exempt'] = 'no';
$products[401]->meta['_cjenik_unit'] = 'g';
check((float) cjenik_build_row($products[402], $products[401])['neto_kolicina'] === 500.0, 'A cleared variation quantity must inherit its parent quantity rather than becoming zero.');

$test_upload_dir = sys_get_temp_dir() . '/sidrena-admin-' . uniqid();
mkdir($test_upload_dir);
$directory = cjenik_get_dir()['path'];
$products = array(401 => new CatalogTestProduct(401, 'simple', '8.00'));
$products[401]->meta['_anchor_price'] = '10.00';
$test_options = array('sidrena_cijena_cjenik_trader_id' => '12345678901', 'woocommerce_store_address' => 'Testna 1', 'woocommerce_store_city' => 'Zagreb');
test_refresh_queued();
try {
    cjenik_run_sweep();
    check(get_option('sidrena_cijena_cjenik_sequence', 0) === 0, 'A sweep with nothing to publish must not generate.');
    cjenik_queue_refresh();
    cjenik_queue_refresh();
    check(test_refresh_queued(), 'Product updates must schedule a deferred refresh.');
    $products[401]->meta['_anchor_price'] = '13.00'; // Last form save in this request.
    check(get_option('sidrena_cijena_cjenik_sequence', 0) === 0, 'A product update must not publish inside its own request.');
    $GLOBALS['test_options'][CJENIK_GENERATION_LOCK] = array('token' => 'other-run', 'expires_at' => time() + 600);
    cjenik_run_sweep();
    check(get_option('sidrena_cijena_cjenik_sequence', 0) === 0, 'The sweep must leave a live generation run alone.');
    unset($GLOBALS['test_options'][CJENIK_GENERATION_LOCK]);
    cjenik_run_sweep();
    $sequence = get_option('sidrena_cijena_cjenik_sequence');
    $lastFiles = get_option(CJENIK_LAST_FILES_OPTION);
    check($sequence === 1 && is_array($lastFiles) && strpos(file_get_contents($directory . '/' . $lastFiles['csv_file']), '13.00') !== false, 'The sweep must publish a dirty list with the last metadata save.');
    cjenik_run_sweep();
    check(get_option('sidrena_cijena_cjenik_sequence') === $sequence, 'A second sweep must not publish twice.');
    cjenik_schedule_sweep();
    check(($GLOBALS['test_recurrence'][CJENIK_SWEEP_HOOK] ?? '') === CJENIK_SWEEP_SCHEDULE && cjenik_cron_schedules(array())[CJENIK_SWEEP_SCHEDULE]['interval'] === 300, 'The sweeper must be scheduled every 5 minutes.');

    // A save that changes only stock (a sale, a stock push from accounting) must leave the list alone.
    $savedProduct = new class {
        public $changes = array();
        public function get_id() { return 401; }
        public function get_changes() { return $this->changes; }
    };
    $saveWith = function (array $changes, $notice = true) use ($savedProduct) {
        test_refresh_queued();
        $savedProduct->changes = $changes;
        if ($notice) { cjenik_note_stock_only_save($savedProduct); }
        cjenik_queue_refresh_for_save(401);
        return test_refresh_queued();
    };
    check(!$saveWith(array('stock_quantity' => 3, 'stock_status' => 'instock')), 'A stock-only save must not queue a price-list refresh.');
    check(!$saveWith(array()), 'A save that changes nothing must not queue a price-list refresh.');
    check($saveWith(array('stock_quantity' => 3, 'regular_price' => '9.00')), 'A price change saved together with stock must queue a refresh.');
    check($saveWith(array('stock_quantity' => 3, 'meta_data' => array())), 'A metadata change saved together with stock must queue a refresh.');
    check($saveWith(array('name' => 'Novi naziv')), 'A name change must queue a refresh.');
    check($saveWith(array('stock_quantity' => 3), false), 'A save with no stock-only notice must queue a refresh, as before.');
    $saveWith(array('stock_quantity' => 3));
    check($saveWith(array('regular_price' => '9.00')), 'A stock-only notice must not leak into the next save of the same product.');
    test_refresh_queued();
    $_POST = array();
    set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
    try {
        foreach (array('roba', 'usluge') as $kind) {
            $test_options['sidrena_cijena_cjenik_kind'] = $kind;
            ob_start();
            try { cjenik_render_tab_content(); } finally { $settingsHtml = ob_get_clean(); }
            check(strpos($settingsHtml, '<th>Bazna cijena</th>') !== false, 'The admin preview must render the current base-price schema.');
            check(strpos($settingsHtml, '<th>naziv_posebnog_oblika_prodaje</th>') === false, 'The admin preview must not reference removed legacy schema columns.');
        }
    } finally {
        restore_error_handler();
    }
} finally {
    $_POST = array();
    foreach (glob($directory . '/*') as $file) { unlink($file); }
    rmdir($directory);
    rmdir($test_upload_dir);
}

echo "OK: product forms, variation display, permissions and deferred publication checks passed.\n";
