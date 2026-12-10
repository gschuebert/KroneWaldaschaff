<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Integration add-on interface.
 * 
 * @since 1.9.27
 */
interface IntegrationAddon
{
    /**
     * Returns the integration identifier.
     * 
     * @return  string
     */
    public function getId();

    /**
     * Checks whether this addon is enabled or not.
     * 
     * @return  bool
     */
    public function isEnabled();

    /**
     * An addon can be used to implement extra functionalities under
     * a specific component integration environment.
     * 
     * @return  void
     */
    public function implement();
}