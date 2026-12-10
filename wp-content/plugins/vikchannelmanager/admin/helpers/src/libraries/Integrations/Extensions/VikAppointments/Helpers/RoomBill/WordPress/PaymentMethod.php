<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikAppointments\Helpers\RoomBill\WordPress;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\Extensions\VikAppointments\Helpers\RoomBill\PaymentTrait as RoomBillPaymentTrait;

\JLoader::import('adapter.payment.payment');

/**
 * WordPress payment method adapter for Room Bill.
 * 
 * @since 1.9.27
 */
class PaymentMethod extends \JPayment
{
    use RoomBillPaymentTrait;

    /**
     * Automatically prepares itself as a new payment method for VikAppointments.
     * 
     * @return  void
     */
    public static function setup()
    {
        /**
         * Registers itself within the list of supported payments.
         *
         * @param  array  $drivers  The current list of supported drivers.
         */
        add_filter('get_supported_payments_vikappointments', function(array $drivers) {
            return array_merge($drivers, ['room_bill']);
        });

        /**
         * Instantiates itself as payment method.
         *
         * @param  array   &$drivers  A list of payment classnames.
         * @param  string  $payment   The name of the invoked payment.
         */
        add_action('load_payment_gateway_vikappointments', function(&$drivers, $payment) {
            if ($payment === 'room_bill') {
                $drivers[] = __CLASS__;
            }
        }, 10, 2);
    }

    /**
     * @inheritDoc
     */
    protected function buildAdminParameters()
    {
        return $this->getForm();
    }
    
    /**
     * @inheritDoc
     */
    protected function beginTransaction()
    {
        return $this->show($this->order, $this->params);
    }
    
    /**
     * @inheritDoc 
     */
    protected function validateTransaction(\JPaymentStatus &$status)
    {
        try {
            // validate payment
            $totPaid = $this->validate($this->order, $this->params);

            // validation successfull
            $status->verified(true);
        } catch (\Exception $error) {
            // an error has occurred, flag payment as failed
            $status->setLog($error->getMessage())->verified(false);
        }
    }

    /**
     * @inheritDoc 
     */
    protected function complete($result = 0)
    {
        $this->postflight((bool) $result, $this->order, $this->params);
    }
}
