<?php
/**
 * @package     VikStripe
 * @subpackage  vikrentitems
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2020 VikWP All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE
 * @link        https://vikwp.com
 */

defined('ABSPATH') or die('No script kiddies please!');

JLoader::import('stripe', VIKSTRIPE_DIR);

// Prepend the deposit message before the payment form (only if specified).
add_action('payment_after_begin_transaction_vikrentitems', function(&$payment, &$html)
{
	// make sure the driver is Stripe
	if (!$payment->isDriver('stripe'))
	{
		return;
	}

	if ($payment->get('leave_deposit'))
	{
		$html = '<p class="vbo-leave-deposit">
			<span>' . JText::_('VRLEAVEDEPOSIT') . '</span>' . 
			$payment->get('currency_symb') . ' ' . number_format($payment->get('total_to_pay'), 2) . 
		'</p><br/>' . $html;
	}

}, 10, 2);

/**
 * This class is used to collect payments in VikRentitems plugin
 * by using the Stripe gateway.
 *
 * @since 1.0
 */
class VikRentItemsStripePayment extends AbstractStripePayment
{
	/**
	 * @override
	 * Class constructor.
	 *
	 * @param 	string 	$alias 	 The name of the plugin that requested the payment.
	 * @param 	mixed 	$order 	 The order details to start the transaction.
	 * @param 	mixed 	$params  The configuration of the payment.
	 */
	public function __construct($alias, $order, $params = array())
	{
		parent::__construct($alias, $order, $params);

		$details = $this->get('order', array());

		$this->set('oid', $this->get('id', null));
		
		if (!$this->get('oid'))
		{
			$this->set('oid', isset($details['id']) ? $details['id'] : 0);
		}

		if (!$this->get('sid'))
		{
			$this->set('sid', isset($details['sid']) ? $details['sid'] : 0);
		}

		if (!$this->get('ts'))
		{
			$this->set('ts', isset($details['ts']) ? $details['ts'] : 0);
		}

		if (!$this->get('custmail'))
		{
			$this->set('custmail', isset($details['custmail']) ? $details['custmail'] : '');
		}

		$customer = VikRentItems::getCPinIstance()->getCustomerFromBooking($this->get('oid'));

		if ($customer)
		{
			$this->set('customer', [
				'first_name'  => $customer['first_name'],
				'last_name'   => $customer['last_name'],
				'country'     => $customer['country_2_code'],
				'state'       => '',
				'city'        => $customer['city'],
				'zip'         => $customer['zip'],
				'address'     => $customer['address'],
				'email'       => $this->get('custmail'),
				'phone'       => $customer['phone'],
			]);
		}
	}
	

}
