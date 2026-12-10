<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// No direct access to this file
defined('ABSPATH') or die('No script kiddies please!');

// import Joomla view library
jimport('joomla.application.component.view');

/**
 * Messaging accounts view.
 * 
 * @since 1.9.19
 */
class VikChannelManagerViewMessagingaccounts extends JViewUI
{
    public function display($tpl = null)
    {
        $app = JFactory::getApplication();
        VikBooking::getVboApplication()->loadCoreJS();

        // load active module (channel)
        $this->module = VikChannelManager::getActiveModule(true);

        // assert channel capabilities
        if ($this->module['uniquekey'] != VikChannelManagerConfig::WHATSAPP) {
            $app->enqueueMessage('Unsupported channel.', 'warning');
            $app->redirect('index.php?option=com_vikchannelmanager');
            $app->close();
        }

        // load messaging accounts
        $this->messagingAccounts = $this->getMessagingAccounts();

        // load known languages
        $this->knownLanguages = VikBooking::getVboApplication()->getKnownLanguages();

        $this->tagsMockup = [];

        // create a mockup for templates live preview
        foreach (VCMMessagingAccountsModel::getInstance()->getTemplateVariables() as $k => $v) {
            $k = preg_replace("/{{|}}/", '', $k);
            $this->tagsMockup[$k] = $v;
        }

        // builds the editor buttons to inject the supported tags
        $this->tagButtons = $this->buildTagButtons();

        // check AI capabilities
        $this->aiSupported = (bool) VikChannelManager::getChannel(VikChannelManagerConfig::AI);

        // for debug purposes
        if ($app->input->getBool('e4j_debug', false)) {
            echo '<pre>' . print_r($this->messagingAccounts, true) . '</pre>';
        }

        // switch layout in case of no configured accounts
        if (!$this->messagingAccounts) {
            $this->setLayout('error');
        }

        // set the toolbar
        $this->addToolBar();

        // Display the template
        parent::display($tpl);
    }

    /**
     * Setting the toolbar.
     * 
     * @return  void
     */
    protected function addToolBar()
    {
        $prefix = '';
        
        if ($this->module['uniquekey'] == VikChannelManagerConfig::WHATSAPP) {
            $prefix = 'WhatsApp Business - ';
        }

        JToolBarHelper::title($prefix . JText::_('VCM_MESSAGING_ACCOUNTS'), 'vikchannelmanager');
    }

    /**
     * Loads the configured messaging accounts and related templates.
     * Templates with the same name are grouped together to identify 
     * translations in a better way.
     * 
     * @return  array
     */
    protected function getMessagingAccounts()
    {
        // load messaging accounts
        $messagingAccounts = VCMMessagingAccountsModel::getInstance()->getItems([
            'idchannel' => $this->module['uniquekey'] ?? 0,
        ]);

        // rearrange templates by name
        foreach ($messagingAccounts as $messagingAccount) {
            if (!empty($messagingAccount->settings['configurations'])) {
                uasort($messagingAccount->settings['configurations'], fn($a, $b) => strcasecmp($a['name'], $b['name']));
            }
        }

        $groups = [];

        // iterate accounts
        foreach ($messagingAccounts as $messagingAccount) {
            // reset settings
            $account = clone $messagingAccount;
            $account->templatesCount = 0;
            $account->settings = [];

            // iterate account configurations templates
            foreach ((array) ($messagingAccount->settings['configurations'] ?? []) as $configId => $config) {
                $tmplName = $config['name'];

                // register template record if it doesn't exist yet
                if (!isset($account->settings[$tmplName])) {
                    $account->settings[$tmplName] = [
                        'name' => $tmplName,
                        'listings' => $config['listings'],
                        'configurations' => [],
                    ];
                }

                // register template under the translations section
                $account->settings[$tmplName]['configurations'][$configId] = $config;

                // increase templates count
                $account->templatesCount++;
            }

            $account->settings = array_values($account->settings);

            $groups[] = $account;
        }

        return $groups;
    }

    /**
     * Categorizes the tag buttons under the same group.
     * 
     * @return  array
     */
    protected function buildTagButtons()
    {
        $tags = [];

        foreach ($this->tagsMockup as $key => $value) {
            $ns = explode("_", $key)[0];

            if (!isset($tags[$ns])) {
                $tags[$ns] = [];
            }

            $tags[$ns][$key] = $value;
        }

        return $tags;
    }

    /**
     * Returns a list of supported template models.
     * 
     * @return  array
     */
    protected function getTemplateModels()
    {
        $companyName = VikBooking::getFrontTitle();

        return [

            /**
             * Booking Confirmation.
             */
            [
                'style' => 'blue',
                'name' => 'Booking Confirmation',
                'icon' => VikBookingIcons::i('clipboard-check'),
                'tmpl' => [
                    'name' => 'booking_confirmation_tmpl',
                    'components' => [
                        'body' => [
                            'content' => "Hello {{guest_first_name}},\n\nThank you for your reservation! We're pleased to confirm your stay with us for {{tot_nights}} nights, from *{{checkin_date}}* to *{{checkout_date}}*.\n\nIf you need any assistance at any time regarding your stay, feel free to reply to this message. We will be happy to help."
                        ],
                        'footer' => [
                            'content' => $companyName,
                        ],
                        'buttons' => [
                            'url' => [
                                'enabled' => true,
                                'content' => 'Booking Details',
                                'value'   => '{{booking}}',
                            ],
                        ],
                    ],
                ],
            ],

            /**
             * Pre-Checkin Reminder.
             */
            [
                'style' => 'green',
                'name' => 'Pre Check-in Reminder',
                'icon' => VikBookingIcons::i('id-card'),
                'tmpl' => [
                    'name' => 'precheckin_reminder_tmpl',
                    'components' => [
                        'body' => [
                            'content' => "Hello {{guest_first_name}},\n\nWe're looking forward to welcoming you for your stay from *{{checkin_date}}* to *{{checkout_date}}* (total {{tot_nights}} nights).\n\nBefore your arrival, we kindly ask you to complete the online check-in form, as required by local regulations.\n\nPlease complete the form using the button below.\n\nIt only takes a couple of minutes and will help us make your arrival smooth and quick.\n\nIf you have any questions, feel free to message us anytime.\n\nThank you and see you soon!"
                        ],
                        'footer' => [
                            'content' => $companyName,
                        ],
                        'buttons' => [
                            'url' => [
                                'enabled' => true,
                                'content' => 'Complete Check-in',
                                'value'   => '{{precheckin}}',
                            ],
                        ],
                    ],
                ],
            ],

            /**
             * Payment Reminder.
             */
            [
                'style' => 'red',
                'name' => 'Payment Reminder',
                'icon' => VikBookingIcons::i('credit-card'),
                'tmpl' => [
                    'name' => 'payment_reminder_tmpl',
                    'components' => [
                        'body' => [
                            'content' => "Hello {{guest_first_name}},\n\nWe hope you're doing well!\n\nThis is a kind reminder that a payment for your upcoming stay from *{{checkin_date}}* to *{{checkout_date}}* is still pending.\n\nTo confirm your reservation, please complete the payment using the button below.\n\nIf you have already made the payment, please disregard this message.\n\nIf you need any assistance, feel free to contact us anytime.\n\nThank you!"
                        ],
                        'footer' => [
                            'content' => $companyName,
                        ],
                        'buttons' => [
                            'url' => [
                                'enabled' => true,
                                'content' => 'Complete Payment',
                                'value'   => '{{booking}}',
                            ],
                            'phone' => [
                                'enabled' => true,
                                'content' => 'Get in touch',
                            ],
                        ],
                    ],
                ],
            ],

            /**
             * Check-in Reminder.
             */
            [
                'style' => 'green',
                'name' => 'Check-in Reminder',
                'icon' => VikBookingIcons::i('calendar-day'),
                'tmpl' => [
                    'name' => 'checkin_reminder_tmpl',
                    'components' => [
                        'body' => [
                            'content' => "Hello {{guest_first_name}},\n\nYour stay at our property is coming up soon! We're excited to welcome you from *{{checkin_date}}* to *{{checkout_date}}* ({{tot_nights}} nights).\n\nHere are a few things to prepare for your arrival:\n\n- Check-in time: *{{checkin_time}}*\n- Address: *{{listing_address}}*\n\nIf you have any questions or need assistance, feel free to message us anytime.\n\nSee you soon!"
                        ],
                        'footer' => [
                            'content' => $companyName,
                        ],
                    ],
                ],
            ],

            /**
             * Door Access.
             */
            [
                'style' => 'yellow',
                'name' => 'Door Access',
                'icon' => VikBookingIcons::i('key'),
                'tmpl' => [
                    'name' => 'door_access_tmpl',
                    'components' => [
                        'body' => [
                            'content' => "Hello {{guest_first_name}},\n\nYour stay at our property can begin!\n\nHere are the codes to access your accommodation:\n\n*{{door_access}}*\n\nIf you encounter any issues with the lock or need assistance, don't hesitate to contact us immediately.\n\nEnjoy your stay!"
                        ],
                        'footer' => [
                            'content' => $companyName,
                        ],
                    ],
                ],
            ],

            /**
             * Welcome Message.
             */
            [
                'style' => 'blue',
                'name' => 'Welcome Message',
                'icon' => VikBookingIcons::i('hand-paper', '', 'far'),
                'tmpl' => [
                    'name' => 'welcome_message_tmpl',
                    'components' => [
                        'body' => [
                            'content' => "Hello {{guest_first_name}},\n\nWelcome to our property! We hope you've arrived safely and are settling in comfortably.\n\nIf you need anything during your stay, feel free to message us anytime. We're here to help.\n\nHere are a few useful details:\n\n- Wi-Fi: [insert Wi-Fi name & password]\n- House rules: [insert link or short note]\n\nWe wish you a wonderful stay and hope you enjoy your time!"
                        ],
                        'footer' => [
                            'content' => $companyName,
                        ],
                    ],
                ],
            ],

            /**
             * Mid-Stay Follow up.
             */
            [
                'style' => 'red',
                'name' => 'Mid-Stay Follow up',
                'icon' => VikBookingIcons::i('life-ring'),
                'tmpl' => [
                    'name' => 'midstay_followup_tmpl',
                    'components' => [
                        'body' => [
                            'content' => "Hello {{guest_first_name}},\n\nWe hope you're enjoying your stay at our property so far.\n\nJust checking in to make sure everything is going well. If there's anything you need or anything we can improve, please let us know. We'll be happy to help.\n\nEnjoy the rest of your stay!"
                        ],
                        'footer' => [
                            'content' => $companyName,
                        ],
                        'buttons' => [
                            'phone' => [
                                'enabled' => true,
                                'content' => 'Call us',
                            ],
                        ],
                    ],
                ],
            ],

            /**
             * Check-out Reminder.
             */
            [
                'style' => 'orange',
                'name' => 'Check-out Reminder',
                'icon' => VikBookingIcons::i('door-closed'),
                'tmpl' => [
                    'name' => 'checkout_reminder_tmpl',
                    'components' => [
                        'body' => [
                            'content' => "Hello {{guest_first_name}},\n\nWe hope you've enjoyed your stay at our property.\n\nThis is a quick reminder that check-out is scheduled for tomorrow.\n\nCheck-out time: *{{checkout_time}}*\n\nBefore leaving, please make sure to:\n\n- Leave the keys as instructed\n- Close all windows and turn off lights\n\nIf you need any assistance or would like to request a late check-out, feel free to message us.\n\nThank you and have a safe journey!"
                        ],
                        'footer' => [
                            'content' => $companyName,
                        ],
                    ],
                ],
            ],

            /**
             * Feedback Reminder.
             */
            [
                'style' => 'yellow',
                'name' => 'Feedback Reminder',
                'icon' => VikBookingIcons::i('star'),
                'tmpl' => [
                    'name' => 'feedback_reminder_tmpl',
                    'components' => [
                        'body' => [
                            'content' => "Hello {{guest_first_name}},\n\nThank you for staying at our property! We hope you had a great experience.\n\nIf you enjoyed your stay, we would really appreciate it if you could take a moment to leave us a review.\n\nYour feedback means a lot to us and helps us improve our service.\n\nThank you again, and we hope to welcome you back in the future!"
                        ],
                        'footer' => [
                            'content' => $companyName,
                        ],
                    ],
                ],
            ],

            /**
             * Blank.
             */
            [
                'style' => 'purple',
                'name' => 'Blank',
                'icon' => VikBookingIcons::i('pencil-alt'),
                'tmpl' => [],
            ],

        ];
    }
}
