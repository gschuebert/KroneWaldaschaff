<?php

namespace WP_Rplg_Google_Reviews\Includes\Admin;

use WP_Rplg_Google_Reviews\Includes\Core\Google_Dao;

class Admin_Update {

    const DAYS = 7;

    private $dao;

    public function __construct(Google_Dao $dao) {
        $this->dao = $dao;
    }

    public function register() {
        add_action('admin_notices', array($this, 'notice'));
        add_action('wp_ajax_grw_update_notice', array($this, 'close'));
        // An update counts as done whatever it answers: one served from the connect service's cache, or a failed one, moves no place's date.
        add_action('grw_connect_google', array($this, 'updated'));
    }

    public function updated() {
        if (get_option('grw_update_notice_hide') !== 'never') {
            update_option('grw_update_notice_hide', time());
        }
    }

    public function close() {
        if (!current_user_can('manage_options')) {
            die('The account you\'re logged in to doesn\'t have permission to access this page.');
        }
        check_admin_referer('grw_wpnonce', 'grw_nonce');
        update_option('grw_update_notice_hide', empty($_POST['never']) ? time() : 'never');
        wp_send_json(array('status' => 'success'));
    }

    // Without an API key nothing refreshes the reviews but the Places page, so the site owner is told when it is time.
    public function notice() {
        if (!current_user_can('manage_options') || get_option('grw_google_api_key')) {
            return;
        }

        $screen = get_current_screen();
        if (!$screen || ($screen->id !== 'dashboard' && !Admin_Menu::is_plugin_screen($screen->id)) || strpos($screen->id, 'grw-places') !== false) {
            return;
        }

        $due = time() - 86400 * self::DAYS;
        $hide = get_option('grw_update_notice_hide');
        if ($hide === 'never' || (int) $hide > $due) {
            return;
        }

        $oldest = $this->dao->oldest_update();
        if ($oldest === null || $oldest > $due) {
            return;
        }

        ?>
        <div id="grw-update-notice" class="notice notice-info is-dismissible">
            <p style="font-size:14px;">
                <b>Rich Showcase for Google Reviews:</b> your reviews have not been updated for more than <?php echo self::DAYS; ?> days.
                <a href="<?php echo esc_url(admin_url('admin.php?page=grw-places')); ?>">Update reviews</a>
                <button type="button" class="button-link" data-never style="margin-left:12px;color:#787c82;">Do not remind me again</button>
            </p>
            <p style="font-size:13px;color:#787c82;">
                Enjoying the plugin? Rate it <a href="<?php echo esc_url(Admin_Rev::REVIEWS . '?rate=5#new-post'); ?>" target="_blank" rel="noopener" style="color:#ffb900;font-size:1.3em;letter-spacing:0.03em;text-decoration:none;">★★★★★</a>
            </p>
        </div>
        <script>
        document.addEventListener('click', function(e) {
            var never = e.target.closest('#grw-update-notice [data-never]');
            if (!never && !e.target.closest('#grw-update-notice .notice-dismiss')) return;
            fetch(ajaxurl, {method: 'POST', credentials: 'same-origin', body: new URLSearchParams({action: 'grw_update_notice', grw_nonce: <?php echo wp_json_encode(wp_create_nonce('grw_wpnonce')); ?>, never: never ? '1' : ''})});
            if (never) document.getElementById('grw-update-notice').remove();
        });
        </script>
        <?php
    }
}
