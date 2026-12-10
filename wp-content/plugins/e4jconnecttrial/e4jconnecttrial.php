<?php
/*
Plugin Name:  E4jConnect Trial
Plugin URI:   https://vikwp.com
Description:  Activate the E4jConnect Channel Manager Trial period.
Version:      1.2.7
Author:       E4J s.r.l.
Author URI:   https://vikwp.com
License:      GPL2
License URI:  https://www.gnu.org/licenses/gpl-2.0.html
Text Domain:  e4jconnecttrial
Domain Path:  /languages
*/

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

// autoload dependencies
try
{
    require_once dirname(__FILE__) . DIRECTORY_SEPARATOR . 'autoload.php';
}
catch (RuntimeException $error)
{
    // VikBooking is not installed or is not active!
    add_action('admin_notices', function() use ($error)
    {
        ?>
        <div class="notice is-dismissible notice-warning">
            <p><?php echo $error->getMessage(); ?></p>
        </div>
        <?php
    });

    // return to avoid breaking the website
    return;
}

/**
 * Loads the plugin textdomain to support the i18n.
 */
add_action('init', function()
{
    load_plugin_textdomain('e4jconnecttrial', false, dirname(plugin_basename(__FILE__)) . '/languages');
});

// handle install/uninstall
register_activation_hook(__FILE__, ['E4JConnect\\Trial\\WordPress\\System\\Installer', 'activate']);
register_deactivation_hook(__FILE__, ['E4JConnect\\Trial\\WordPress\\System\\Installer', 'deactivate']);
register_uninstall_hook(__FILE__, ['E4JConnect\\Trial\\WordPress\\System\\Installer', 'uninstall']);

// init Installer
add_action('init', ['E4JConnect\\Trial\\WordPress\\System\\Installer', 'onInit']);
add_action('plugins_loaded', ['E4JConnect\\Trial\\WordPress\\System\\Installer', 'update']);

// init Session
add_action('init', ['JSessionHandler', 'start'], 1);
add_action('wp_logout', ['JSessionHandler', 'destroy']);

// add support for Help tabs
add_action('current_screen', ['E4JConnect\\Trial\\WordPress\\System\\Screen', 'help']);

/**
 * Hook used to display the notices (messages) to the administrators.
 * In case the process stops before executing this action (e.g. because of a redirect),
 * any pending messages are temporarily saved and displayed at the next page loading.
 * 
 * @see E4JConnect\Trial\System\MessagesQueue
 */
add_action('admin_notices', function()
{
    E4JConnect\Trial\WordPress\System\MessagesQueue::getInstance()->display();

    /**
     * Calculates the number of remaning days until the end of the TRIAL expiration.
     * Enqueue a message accordingly to inform the administrator.
     * 
     * Ignore for 6 hours in case the user dismissed the notice.
     */
    if (JFactory::getApplication()->input->cookie->getBool('e4jconnect_trial_exp_notice', false) === false)
    {
        $config = VBOFactory::getConfig();

        if ($config->getBool('e4jconnect_trial_renewed', false))
        {
            // purchase made, do not go ahead
            return;
        }

        // get TRIAL expiration date
        $expDate = $config->get('e4jconnect_trial_expdate');

        if (!$expDate)
        {
            // expiration date missing
            return;
        }

        $expDate = JFactory::getDate($expDate);
        $now     = JFactory::getDate();

        if ($expDate < $now)
        {
            // trial ended, do not display messages anymore
            return;
        }

        $diff = $expDate->diff($now);

        try
        {
            // obtain the API Key specified by the user, if any
            $apiKey = E4JConnect\Trial\Activation\ProcessFactory::getChain()->getStep('apikey')->getData()->apikey ?? null;
        }
        catch (Exception $error)
        {
            // API Key step missing?
            $apiKey = null;
        }

        // set up the layout file used to generate the notice message
        echo JLayoutHelper::render(
            'plugin.trial.notice',
            [
                'diff'   => $diff,
                'apikey' => $apiKey,
            ],
            null, [
                'component' => 'com_e4jconnecttrial',
                'client'    => 'administrator',
            ]
        );
    }
});

/**
 * Filters the action links displayed for each plugin in the Plugins list table.
 * Hook used to filter the "deactivation" link and insert a confirmation dialog in between.
 * This because the deactivation of the plugin could compromise the default behavior of VikBooking
 * and the user should be warned about the action it is taking.
 *
 * @param   array   $actions      An array of plugin action links. By default this can include 'activate',
 *                                'deactivate', and 'delete'. With Multisite active this can also include
 *                                'network_active' and 'network_only' items.
 * @param   string  $plugin_file  Path to the plugin file relative to the plugins directory.
 * @param   array   $plugin_data  An array of plugin data. See `get_plugin_data()`.
 * @param   string  $context      The plugin context. By default this can include 'all', 'active', 'inactive',
 *                                'recently_activated', 'upgrade', 'mustuse', 'dropins', and 'search'.
 */
add_filter('plugin_action_links', ['E4JConnect\\Trial\\WordPress\\System\\PluginLinks', 'deactivate'], 10, 4);

// filter page link to rewrite URI
add_action('plugins_loaded', function()
{
    global $pagenow;

    $app = JFactory::getApplication();

    /**
     * Always initialize the chain as the steps might register important tasks.
     * 
     * @var E4JConnect\Trial\Activation\ProcessChain
     */
    $chain = E4JConnect\Trial\Activation\ProcessFactory::getChain();

    // check if the URI contains option=com_e4jconnecttrial
    if ($app->input->get('option') == 'com_e4jconnecttrial')
    {
        // make sure we are not contacting the AJAX and POST end-points
        if (!wp_doing_ajax() && $pagenow != 'admin-post.php')
        {
            /**
             * Include page in query string only if we are in the back-end,
             * because WordPress 5.5 seems to break the page loading in case
             * that argument has been included in query string.
             *
             * It is not needed to include this argument in the front-end
             * as the page should lean on the reached shortcode only.
             */
            if ($app->isAdmin())
            {
                // in case the last step has been completed, highlight VikBooking
                // as active plugin because this one is no more available
                if (E4JConnect\Trial\Activation\ProcessHelper::isDone($chain))
                {
                    // inject page=e4jconnecttrial in GET superglobal
                    $app->input->get->set('page', 'vikbooking');
                }
                else
                {
                    // inject page=e4jconnecttrial in GET superglobal
                    $app->input->get->set('page', 'e4jconnecttrial');
                }
            }
        }
        else
        {
            // inject action=e4jconnecttrial in GET superglobal for AJAX and POST requests
            $_GET['action'] = 'e4jconnecttrial';
        }
    }
    elseif ($app->input->get('page') == 'e4jconnecttrial' || $app->input->get('action') == 'e4jconnecttrial')
    {
        // inject option=com_e4jconnecttrial in GET superglobal
        $_GET['option'] = 'com_e4jconnecttrial';
    }
});

// process the request and obtain the response
add_action('init', function()
{
    $app = JFactory::getApplication();

    // process E4jConnectTrial only if it has been requested via GET or POST
    if ($app->input->get('option') == 'com_e4jconnecttrial' || $app->input->get('page') == 'e4jconnecttrial')
    {
        E4JConnect\Trial\WordPress\System\Controller::process();
    }
});

// handle AJAX requests
add_action('wp_ajax_e4jconnecttrial', 'handle_e4jconnecttrial_ajax');
add_action('wp_ajax_nopriv_e4jconnecttrial', 'handle_e4jconnecttrial_ajax');

function handle_e4jconnecttrial_ajax()
{
    E4JConnect\Trial\WordPress\System\Controller::getHtml();

    // die to get a valid response
    wp_die();
}

// setup admin menu
add_action('admin_menu', ['E4JConnect\\Trial\\WordPress\\System\\Builder', 'setupAdminMenu']);

// the callback is fired before the controller is dispatched
add_action('e4jconnecttrial_before_dispatch', function()
{
    $app  = JFactory::getApplication();
    $user = JFactory::getUser();

    // initialize timezone handler
    JDate::getDefaultTimezone();
    date_default_timezone_set($app->get('offset', 'UTC'));

    // check if the user is authorised to access the back-end (only if the client is 'admin')
    if ($app->isAdmin() && !$user->authorise('core.manage', 'com_e4jconnecttrial'))
    {
        if ($user->guest)
        {
            // if the user is not logged, redirect to login page
            $app->redirect('index.php');
            exit;
        }
        else
        {
            // otherwise raise an exception
            wp_die(
                '<h1>' . __('Error', 'e4jconnecttrial') . '</h1>' .
                '<p>' . __('You are not authorised to access this resource!', 'e4jconnecttrial') . '</p>',
                403
            );
        }
    }

    // main library
    require_once VBO_SITE_PATH . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'lib.vikbooking.php';

    if ($app->isAdmin())
    {
        require_once E4JCT_ADMIN_PATH . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'helper.php';
    }
});

// the callback is fired once the controller has been dispatched
add_action('e4jconnecttrial_after_dispatch', function()
{
    // load assets after dispatching the controller to avoid
    // including JS and CSS when an AJAX function exits or dies
    E4JConnect\Trial\WordPress\System\Assets::load();

    /**
     * Load javascript core.
     */
    JHtml::_('behavior.core');

    // restore standard timezone
    date_default_timezone_set(JDate::getDefaultTimezone());

    /**
     * NOTE: when the headers have been sent or when the request is AJAX,
     * the assets (CSS and JS) are appended to the document after the 
     * response dispatched by the controller.
     */
});

// End-point for front-end post actions.
// The end-point URL must be built as .../wp-admin/admin-post.php
// and requires $_POST['action'] == 'e4jconnecttrial' to be submitted through a form or GET.
add_action('admin_post_e4jconnecttrial', 'handle_e4jconnecttrial_endpoint');            // if the user is logged in
add_action('admin_post_nopriv_e4jconnecttrial', 'handle_e4jconnecttrial_endpoint');     // if the user in not logged in

// handle POST end-point
function handle_e4jconnecttrial_endpoint()
{
    // get PLAIN response
    echo E4JConnect\Trial\WordPress\System\Controller::getResponse();
}

/**
 * This hook triggers after processing the import of an existing backup.
 * Scan for mediafile import rules to support both large and thumbnail
 * versions of the images in case of specific backup types.
 * 
 * NOTE: This hook should run before the one used by VikBooking, or media
 * would be backed up erroneously due to missing "big_/thumb_" files.
 * 
 * @param  object  $manifest  The backup manifest.
 * @param  string  $path      The path of the backup archive (uncompressed).
 */
add_action('vikbooking_after_import_backup', function($manifest, $path)
{
    /**
     * Since this process requires the installers of the manifest and does not seem explicitly linked to Airbnb
     * it might not be a good idea to move the code below within the provider interface.
     * As long as the manifest includes some media files, we should be able to move them accordingly without
     * taking case of the referrer.
     * 
     * Of course, we should go ahead only in case the backup was generated by e4jConnect.
     */

    if (!in_array($manifest->referrer ?? '', ['airbnb', 'bookingcom']))
    {
        // nothing to do
        return;
    }

    $base_target = VBO_SITE_PATH . '/resources/uploads/';

    foreach ($manifest->installers as $installer)
    {
        if ($installer->role != 'folder' || $installer->data->relativePath != 'media')
        {
            continue;
        }

        foreach ($installer->data->files as $media_file)
        {
            $media_file = basename($media_file);

            JFile::copy($base_target . $media_file, $base_target . 'big_' . $media_file);
            JFile::copy($base_target . $media_file, $base_target . 'thumb_' . $media_file);
        }
    }
}, 5, 2);

/**
 * This hook triggers after processing the import of an existing backup.
 * Depending on the type of the imported backup, listing mapping details
 * may require to be submitted to the E4jConnect central servers.
 * 
 * @param  object  $manifest  The backup manifest.
 * @param  string  $path      The path of the backup archive (uncompressed).
 */
add_action('vikbooking_after_import_backup', function($manifest, $path)
{
    // proceed only in case the backup was generated by e4jConnect
    if (!in_array($manifest->referrer ?? '', ['airbnb', 'bookingcom']))
    {
        // nothing to do
        return;
    }

    // let the specific provider to deal with the process completion
    E4JConnect\Trial\Activation\ProcessFactory::getChain()->getStep('providerconnection')->getProvider()->onComplete();
}, 10, 2);

/**
 * This hook triggers after processing the import of an existing backup.
 * We automatically populate the content of the sticky notes admin-widget
 * to welcome the property manager on the new platform.
 * 
 * @param  object  $manifest  The backup manifest.
 * @param  string  $path      The path of the backup archive (uncompressed).
 */
add_action('vikbooking_after_import_backup', function($manifest, $path)
{
    // We should enter here only in case the referrer of the manifest is "airbnb" or "bookingcom".
    // otherwise the sticky notes would be created every time a backup is restored.
    if (!in_array($manifest->referrer ?? '', ['airbnb', 'bookingcom']))
    {
        // nothing to do
        return;
    }

    // beautify the backup referrer
    $import_referrer = $manifest->referrer === 'bookingcom' ? 'Booking.com' : ucfirst($manifest->referrer);

    // creation timestamp
    $ts = time();

    // get the existing sticky notes, built as instances [ notes [ object ] ]
    $sticky_notes = VBOFactory::getConfig()->getArray('admin_widget_sticky_notes');

    if (!$sticky_notes)
    {
        // create first level (instance)
        $sticky_notes[] = [];
    }

    // welcome sticky note
    $sticky_note = [
        'html' => sprintf(__('<h2>Welcome to VikBooking!</h2><p>Rooms, Rates, Reservations, Customers and any other contents on this software were imported from your <strong>%s</strong> account through <strong>E4jConnect</strong>.</p><p><br></p><p>Feel free to play around to see all the <u>functions available</u> in your Booking Engine, PMS and Channel Manager!<br></p>', 'e4jconnecttrial'), $import_referrer),
        'ts'   => $ts,
        'user' => 'E4jConnect',
    ];

    // prepend note within the list of notes under the first available instance (dashboard)
    array_unshift($sticky_notes[0], $sticky_note);

    // get shortcode admin model
    $model = JModel::getInstance('vikbooking', 'shortcodes', 'admin');

    // check if there are some shortcodes to link
    $shortcodes = $model->all(['type', 'name', 'post_id']);

    // shortcodes full back-end link
    $shortcodes_link = admin_url('admin.php?page=vikbooking&view=shortcodes');

    if ($shortcodes)
    {
        // useful links sticky note
        $sticky_note['html'] = __('<h2>Useful Links</h2><p>These pages were built <u>automatically</u> for the <strong>public section</strong> of your website.</p>', 'e4jconnecttrial');

        // highlight shortcodes
        $highlight = [];

        $totalShortcodes = 0;
        $maxShortcodes = 3;
        foreach ($shortcodes as $shortcode)
        {
            if (!strcasecmp($shortcode->type, 'booking') || !$shortcode->post_id)
            {
                // this is a dynamic URL or an unlinked page
                continue;
            }

            // push shortcode HTML link to highlight
            $highlight[] = '- <a href="' . get_permalink($shortcode->post_id) . '" target="_blank">' . $shortcode->name . ' <i class="' . VikBookingIcons::i('external-link-square') . '"></i></a>';

            if (++$totalShortcodes >= $maxShortcodes)
            {
                // limit reached
                break;
            }
        }

        // paragraph with highlighted shortcodes linked to pages
        $sticky_note['html'] .= '<p>' . implode('<br/>', $highlight) . '</p>';

        // final paragraph
        $sticky_note['html'] .= sprintf(__('<p>You can add new ones through the <a href="%s" target="_blank">Shortcodes</a> page in VikBooking.</p>', 'e4jconnecttrial'), $shortcodes_link);

        // push note within the list of notes under the first available instance (dashboard)
        $sticky_notes[0][] = $sticky_note;
    }

    // save sticky notes
    VBOFactory::getConfig()->set('admin_widget_sticky_notes', $sticky_notes);
}, 15, 2);

/**
 * Hook used to watch the Backup Status Checker step completion
 * on pages outside of this plugin in order to dispatch a notification.
 * 
 * @param  array  $return  An array containing the include paths of the widgets.
 */
add_filter('vikbooking_load_admin_widgets', function($return)
{
    if (!$return)
    {
        $return = [];
    }

    // ignore notifications if we are under e4jconnecttrial
    if (JFactory::getApplication()->input->get('option') === 'com_e4jconnecttrial')
    {
        return $return;
    }

    // do not show the widget anymore once the backup generation has been completed
    if (E4JConnect\Trial\Activation\ProcessFactory::getChain()->getStep('backupstatuschecker')->isCompleted())
    {
        return $return;
    }

    // declare the admin-widget class at runtime
    class VikBookingAdminWidgetE4jconnectTrial extends VikBookingAdminWidget
    {
        /**
         * Class constructor will define the widget name and identifier.
         */
        public function __construct()
        {
            // call parent constructor
            parent::__construct();

            $this->widgetName  = __('E4jConnect Trial - Steps', 'e4jconnecttrial');
            $this->widgetDescr = __('E4jConnect Trial activation plugin.', 'e4jconnecttrial');
            $this->widgetId    = 'e4jconnect_trial';

            // define widget and icon and style name
            $this->widgetIcon = '<i class="' . VikBookingIcons::i('share-alt') . '"></i>';
            $this->widgetStyleName = 'regular';
        }

        /**
         * @inheritDoc
         */
        public function preload()
        {
            $watchData = new stdClass;
            $watchData->step_backup_status_checker = 0;

            // immediately (after 3 seconds from the page loading) schedule a notification check
            JFactory::getDocument()->addScriptDeclaration(
<<<JS
(function($) {
    'use strict';

    $(function() {
        setTimeout(() => {
            VBOCore.watchWidgetsData();
        }, 3000);
    });
})(jQuery);
JS
            );

            return $watchData;
        }

        /**
         * Looks for the "backup status checker" step completion.
         * 
         * @inheritDoc
         */
        public function getNotifications(?VBONotificationWatchdata $watchData = null)
        {
            // default empty values
            $notifications = null;

            /** @var E4JConnect\Trial\Activation\ProcessChain */
            $chain = E4JConnect\Trial\Activation\ProcessFactory::getChain();

            /** @var E4JConnect\Trial\Activation\ProcessChain|null */
            $current = $chain->getCurrent();

            // check whether the current step is the one used to check the status of the backup packaging
            if ($current === null || $current->getID() !== 'backupstatuschecker')
            {
                // step not yet reached or already passed
                return [null, $notifications];
            }

            // make sure the step hasn't been completed yet
            if ($current->isCompleted())
            {
                // step already completed, we don't need to send any notification
                return [null, $notifications];
            }

            try
            {
                // try to process the step right now
                $current->process();
            }
            catch (Exception $e)
            {
                // do nothing in case of error
                return [null, $notifications];
            }

            // check again whether the step is now complete
            if (!$current->isCompleted())
            {
                // not yet complete
                return [null, $notifications];
            }

            // step complete, schedule notification
            $notifications = [
                [
                    'id'      => rand(),
                    'type'    => 'history',
                    'dtime'   => 'now',
                    'title'   => __('Data Collection', 'e4jconnecttrial'),
                    'message' => __('Package created successfully.', 'e4jconnecttrial'),
                    'icon'    => plugin_dir_url(__FILE__) . 'admin/assets/images/logo-e4jconnect-vikbooking.jpg',
                    'onclick' => 'VBOCore.handleGoto',
                    'gotourl' => 'admin.php?page=e4jconnecttrial',
                ],
            ];

            return [null, $notifications];
        }

        /**
         * @inheritDoc
         */
        public function render(?VBOMultitaskData $data = null)
        {
            echo '<div class="notice notice-info inline">';
            echo '<p>' . __('This widget checks in background the status of the package generation.', 'e4jconnecttrial') . '</p>';
            echo '</div>';
        }
    }

    // install the admin-widget
    return array_merge(
        $return,
        [
            'e4jconnect_trial',
        ]
    );
});

/**
 * Fires before the controller of VikBooking is executed.
 * Make sure this hook fires after the one declared by VikBooking.
 */
add_action('vikbooking_before_dispatch', function()
{
    $app = JFactory::getApplication();

    // get current view
    $view = $app->input->get('view', $app->input->get('task', 'dashboard'));

    // check whether we are in the dashboard
    if ($view !== 'dashboard')
    {
        return;
    }

    try
    {
        // check whether the wizard is complete or not
        $wizard = VikBookingHelper::getFirstSetupMetrics();

        if ($wizard['completed'])
        {
            // wizard complete, do nothing
            return;
        }
    }
    catch (Throwable $t)
    {
        // we are dealing with a version that does not support the wizard metrics yet
        return;
    }

    // wizard not yet complete, display the trial activation steps instead of
    // the default VikBooking wizard

    $app->input->set('option', 'com_e4jconnecttrial');
    $app->input->set('view', 'welcome');
    $app->input->set('pip', 'vikbooking');

    // process the view in the meantime
    E4JConnect\Trial\WordPress\System\Controller::process();

    JToolBarHelper::title(JText::_('VBMAINDASHBOARDTITLE'), 'vikbooking');

    /**
     * Replicate the shortcodes button of VikBooking, as in case the shortcodes saving
     * process fails, the administrator wouldn't be able to get rid of the wizard.
     * 
     * @since 1.2.1
     */
    JToolBarHelper::shortcodes('com_vikbooking');
}, 11);

/**
 * When the first setup of VikBooking is not complete, here we
 * display the TRIAL activation process provided by this plugin.
 */
add_action('vikbooking_after_dispatch', function()
{
    if (JFactory::getApplication()->input->get('option') !== 'com_e4jconnecttrial')
    {
        // do not execute plugin
        return;
    }

    // use `getResponse` to avoid display a duplicate toolbar, as the content
    // will be rendered directly within the body of VikBooking
    echo E4JConnect\Trial\WordPress\System\Controller::getResponse();
}, 11);

/**
 * Filter used to obtain a list of plugins that wishes to use
 * the features provided by VikUpdater.
 * 
 * Subscribes the plugin to the update channel provided by VikUpdater 2.0.
 * 
 * @param  array  $plugins  A list of subscribers.
 */
add_filter('vikupdater_subscribe_plugins', function($subscribers)
{
    $subscribers[] = [
        // this is the VirtueMart SKU
        'sku' => 'e4jct',
        // this is the plugin name (supports i18n)
        'name' => __('E4jConnect Trial', 'e4jconnecttrial'),
        // this is the base name of the plugin main file (without ".php")
        'slug' => 'e4jconnecttrial',
        // this is usually built as "[FOLDER_NAME]/[MAIN_FILE_NAME].php"
        'plugin' => 'e4jconnecttrial/e4jconnecttrial.php',
        // the currently installed version of the plugin (possibly defined by a constant)
        'version' => E4JCONNECTTRIAL_SOFTWARE_VERSION,
        // the minimum required version of WordPress (optional)
        'requires' => '4.0',
        // the minimum required version of PHP (optional)
        'requires_php' => '7.0',
        // the short description of the plugin (supports i18n)
        'description' => __('Activate the E4jConnect Channel Manager Trial period.', 'e4jconnecttrial'),
        // developed by e4jconnect.com
        'author_profile' => __('https://e4jconnect.com', 'e4jconnecttrial'),
        // specify the URL where the latest version of the plugin should be downloaded
        'download' => 'https://vikwp.com/api/?task=products.freedownload&sku=e4jct',
    ];

    return $subscribers;
});

/**
 * Filter used to set up the update data that will be used by WordPress.
 * 
 * Registers the program icons that will be used by WordPress when a new version is detected.
 * 
 * @param  object  $update    The WordPress update details.
 * @param  object  $manifest  The plugin manifest.
 * @param  array   $options   A configuration array.
 */
add_filter('vikupdater_prepare_update_plugin_data', function($update, $manifest, $options)
{
    // make sure we are observing our plugin (same as the "slug" previously registered)
    if ($update->slug === 'e4jconnecttrial')
    {
        // register the plugin icons
        $update->icons = [
            '2x' => E4JCT_ADMIN_URI . 'assets/images/logo-256x256.jpg',
            '1x' => E4JCT_ADMIN_URI . 'assets/images/logo-128x128.jpg',
        ];
    }

    return $update;
}, 10, 3);
