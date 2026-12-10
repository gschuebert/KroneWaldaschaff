<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  activation
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Activation\Steps;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

use E4JConnect\Trial\Activation\ProcessStepAware;

/**
 * Just a placeholder to inform the user that the activation process has been completed successfully.
 * 
 * @since 1.0
 */
class EndingStep extends ProcessStepAware
{
    /**
     * @inheritDoc
     */
    public function getIcon()
    {
        return '<i class="' . htmlspecialchars(\VikBookingIcons::i('flag-checkered')) . '"></i>';
    }

    /**
     * @inheritDoc
     */
    public function getName()
    {
        return __('Ready to go', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getDescription()
    {
        return __('The Trial activation is complete. Enjoy your website, the Booking Engine and Channel Manager!', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getHelp()
    {
        return __('<p>Your website is ready and the contents downloaded from your channel account have been successfully installed on our plugins VikBooking and VikChannelManager.</p><p>You\'re ready to start enjoying your Trial period.</p>', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function isCompleted()
    {
        // check whether the TRIAL period has been completed
        return \VBOFactory::getConfig()->getBool('e4jconnect_trial_activation_done', false);
    }

    /**
     * @inheritDoc
     */
    public function process(array $args = [])
    {
        // complete the trial period
        \VBOFactory::getConfig()->set('e4jconnect_trial_activation_done', true);

        return true;
    }

    /**
     * @inheritDoc
     */
    public function undo()
    {
        // uncomplete the trial period
        \VBOFactory::getConfig()->set('e4jconnect_trial_activation_done', false);
    }
}
