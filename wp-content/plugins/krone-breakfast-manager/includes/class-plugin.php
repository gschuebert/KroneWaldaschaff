<?php

defined('ABSPATH') || exit;

final class Krone_Breakfast_Plugin
{
    private static $instance;
    private $adapter;
    private $sync;

    public static function instance()
    {
        return self::$instance ?: (self::$instance = new self());
    }

    public function boot()
    {
        require_once KRONE_BREAKFAST_PATH . 'includes/class-adapter.php';
        require_once KRONE_BREAKFAST_PATH . 'includes/class-sync.php';
        require_once KRONE_BREAKFAST_PATH . 'includes/class-admin.php';

        $this->adapter = new Krone_Breakfast_Adapter();
        $this->sync = new Krone_Breakfast_Sync($this->adapter);

        register_activation_hook(KRONE_BREAKFAST_FILE, [$this, 'activate']);
        register_deactivation_hook(KRONE_BREAKFAST_FILE, [$this, 'deactivate']);
        add_action('init', [$this, 'loadTextdomain']);
        add_action('init', [$this, 'migrateSettings']);
        add_action('admin_init', function () {
            if (current_user_can('activate_plugins') && get_option('krone_breakfast_schema')!==KRONE_BREAKFAST_VERSION) {
                $this->activate();
            }
        });

        if (is_admin()) {
            (new Krone_Breakfast_Admin($this->sync, $this->adapter))->register();
        }

        $this->sync->register();

    }

    public function loadTextdomain()
    {
        load_plugin_textdomain('krone-breakfast', false, dirname(plugin_basename(KRONE_BREAKFAST_FILE)) . '/languages');
    }

    public function activate()
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . 'krone_breakfast_tasks';

        dbDelta("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            breakfast_date date NOT NULL,
            project_id bigint(20) unsigned NOT NULL,
            task_id bigint(20) unsigned DEFAULT NULL,
            state_hash varchar(64) NOT NULL DEFAULT '',
            last_synced datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY date_project (breakfast_date, project_id),
            KEY task_id (task_id)
        ) {$charset_collate};");

        if (!$wpdb->last_error) update_option('krone_breakfast_schema',KRONE_BREAKFAST_VERSION,false);
        $defaults = [
            'project_id' => 2,
            'task_time' => '07:00',
            'interval' => 'hourly',
            'horizon' => 14,
            'auto_sync' => 0,
            'auto_assignment' => 0,
            'notify_sms' => 0,
            'operator_ids' => [],
        ];
        $options = get_option('krone_breakfast_settings', []);
        update_option('krone_breakfast_settings', (array) $options + $defaults, false);
        $this->migrateSettings();

        if (!empty($options['auto_sync']) && !wp_next_scheduled('krone_breakfast_sync')) {
            $this->sync->reschedule();
        }
    }

    public function migrateSettings()
    {
        $settings = (array) get_option('krone_breakfast_settings', []);
        if (!array_key_exists('breakfast_included', $settings) && !array_key_exists('extra_id', $settings)) {
            return;
        }
        if (!array_key_exists('extra_ids', $settings) && !empty($settings['extra_id'])) {
            $settings['extra_ids'] = [(int) $settings['extra_id']];
        }
        unset($settings['breakfast_included'], $settings['extra_id']);
        update_option('krone_breakfast_settings', $settings, false);
    }

    public function deactivate()
    {
        wp_clear_scheduled_hook('krone_breakfast_sync');
    }
}
