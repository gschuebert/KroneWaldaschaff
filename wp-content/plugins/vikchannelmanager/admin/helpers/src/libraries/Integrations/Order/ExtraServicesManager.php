<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Order;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Extra services manager interface.
 * 
 * @since 1.9.27
 */
interface ExtraServicesManager
{
    /**
     * Adds a new extra service to the order.
     * 
     * @param   string  $name     The service name.
     * @param   object  $totals   An object containing the gross and the net properties.
     * @param   float   $taxRate  The tax rate amount.
     * @param   string  $fk       The foreign key of the extra service.
     * @param   array   $data     An array of extra data.
     * 
     * @return  self
     */
    public function addService(string $name, object $totals, float $taxRate, string $fk = '', array $data = []);

    /**
     * Removes an existing extra service from the order.
     * 
     * @param   string  $fk  The foreign key of the extra service.
     * 
     * @return  self
     */
    public function removeService(string $fk);

    /**
     * Saves the specified extra services.
     * 
     * @param   int   $index  The index of the room to update.
     * 
     * @return  void 
     */
    public function commit(int $index = 0);
}
