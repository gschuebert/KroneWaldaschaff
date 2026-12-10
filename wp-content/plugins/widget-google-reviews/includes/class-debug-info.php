<?php

namespace WP_Rplg_Google_Reviews\Includes;

use WP_Rplg_Google_Reviews\Includes\Core\Database;

class Debug_Info {

    // Public half of CHECKCONN_KEY in app.richplugins.com .env, which /sadmin/checkconn/decrypt uses.
    const PUBLIC_KEY = 'MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEA6Lmr8VZdU/4BOIrI5wc4orzB14G2WjyzlM4JeS/5IyKMe5u8bFAz5yi7pod6VqDDJRwW69E1cj3VQXe6Z3gcTzxttM9dOLdSStFV7erzUA6nFHkikwkdnepmTFpdTzoFBHGHghHTzdjR7Mn5HcPMzaJxfBDA4eiHT+64c+igJjWyR67ctUYYPy0JCYiFk7p+qEpbteEJNxC4etGDN/nG6rDiQSE0Hh0q+zfJnwWt6Z974Lbj1+jSIdy3FVhPKOlY9d8A7LNzHgqGX9AsRknlKpg0KsiRAR3U6rry3xHtU2CygHU/yksNv/K059h4Urao7j2wmIHOBgWamhqmtWJ44QIDAQAB';

    private $activator;
    private $feed_deserializer;

    public function __construct(Activator $activator, Feed_Deserializer $feed_deserializer) {
        $this->activator = $activator;
        $this->feed_deserializer = $feed_deserializer;
    }

    public function render() {
        global $wpdb;
        global $wp_version;

        ?>

URL: <?php echo esc_url(get_option('siteurl')); ?>

PHP Version: <?php echo esc_html(phpversion()); ?>

WP Version: <?php echo esc_html($wp_version); ?>

WP Language: <?php echo get_locale(); ?>

Active Theme:
<?php
if (!function_exists('wp_get_theme')) {
    $theme = get_theme(get_current_theme());
    echo esc_html($theme['Name'] . ' ' . $theme['Version']);
} else {
    $theme = wp_get_theme();
    echo esc_html($theme->Name . ' ' . $theme->Version);
}
?>

Outgoing HTTPS requests: <?php
$res = wp_remote_get('https://app.richplugins.com/checkconn');
if (strpos(wp_remote_retrieve_body($res), 'success:') !== false) {
    echo 'Outgoing HTTPS requests are open';
} else {
    echo 'Outgoing HTTPS requests are closed';
}
?>

Plugin Version: <?php echo esc_html(GRW_VERSION); ?>

Settings:
<?php foreach ($this->activator->options() as $opt) {
    $val = get_option($opt);
    if (($opt == 'grw_google_api_key' || $opt == 'grw_auth_code') && $val) {
        echo esc_html($opt . ': ' . $this->encrypt($val) . "\n");
    } else {
        echo esc_html($opt . ': ' . $val . "\n");
    }
}
?>

Widgets: <?php $widget = get_option('widget_grw_widget'); echo ($widget ? print_r($widget) : '')."\n"; ?>

Plugins:
<?php
foreach (get_plugins() as $key => $plugin) {
    $isactive = "";
    if (is_plugin_active($key)) {
        $isactive = "(active)";
    }
    echo esc_html($plugin['Name'].' '.$plugin['Version'].' '.$isactive."\n");
}
?>

------------ Feeds ------------

<?php
$feeds = $this->feed_deserializer->get_all_feeds();
if (is_array($feeds) || is_object($feeds)) {
    foreach ($feeds as $feed) {
        echo $feed->ID . " " . $feed->post_title . ": " . $feed->post_content . "\r\n\r\n";
    }
}
?>

<?php
$places        = $wpdb->get_results("SELECT * FROM " . $wpdb->prefix . Database::BUSINESS_TABLE);
$places_error  = $wpdb->last_error;
$reviews       = $wpdb->get_results("SELECT * FROM " . $wpdb->prefix . Database::REVIEW_TABLE);
$reviews_error = $wpdb->last_error;
$r_text        = $wpdb->get_results("SELECT * FROM " . $wpdb->prefix . Database::TEXT_TABLE);
$r_text_error  = $wpdb->last_error;
$stats         = $wpdb->get_results("SELECT * FROM " . $wpdb->prefix . Database::STATS_TABLE);
$stats_error   = $wpdb->last_error; ?>

------------ Tables ------------

<?php foreach ((new Database())->collations() as $name => $c) {
    $cols = array();
    foreach ($c["columns"] as $field => $collation) if (Database::mb3($collation) !== Database::mb3($c["default"])) $cols[] = $field . ": " . $collation;
    echo $wpdb->prefix . $name . ": " . $c["default"] . ($cols ? " (" . implode(", ", $cols) . ")" : "") . "\n";
} ?>

------------ Places ------------

<?php if (!empty($places_error)) { echo 'DB Places error: ' . $places_error; } ?>

<?php echo print_r($places); ?>


------------ Reviews ------------

<?php if (!empty($reviews_error)) { echo 'DB Reviews error: ' . $reviews_error; } ?>

<?php echo print_r($reviews); ?>

------------ Reviews Text ------------

<?php if (!empty($r_text_error)) { echo 'DB Reviews Text error: ' . $r_text_error; } ?>

<?php echo print_r($r_text); ?>

------------ Stats ------------

<?php if (!empty($stats_error)) { echo 'DB Stats error: ' . $stats_error; } ?>

<?php echo print_r($stats);

    }

    private function encrypt($text) {
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(self::PUBLIC_KEY, 64, "\n") . "-----END PUBLIC KEY-----\n";
        if (function_exists('openssl_public_encrypt') && openssl_public_encrypt($text, $encrypted, $pem, OPENSSL_PKCS1_OAEP_PADDING)) {
            return 'encrypted(' . rtrim(strtr(base64_encode($encrypted), '+/', '-_'), '=') . ')';
        }
        return 'saved';
    }

}
