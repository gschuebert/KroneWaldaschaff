<?php
/**
 * Plugin Name: VikBooking Invoice Salutation
 * Description: Replaces {anrede} in VikBooking invoice emails with booking custom field 15.
 * Version: 1.0.1
 * Requires PHP: 7.4
 * Author: Gasthaus Zur Krone
 */

defined('ABSPATH') || exit;

add_action('vikbooking_before_send_mail', 'krone_vbo_replace_invoice_salutation', 10, 1);

/**
 * Replace the salutation token only in VikBooking emails with an invoice PDF attached.
 *
 * @param mixed $mail The VikBooking mail wrapper.
 *
 * @return void
 */
function krone_vbo_replace_invoice_salutation($mail)
{
	if (
		!is_object($mail)
		|| !method_exists($mail, 'getContent')
		|| !method_exists($mail, 'getAttachments')
		|| !method_exists($mail, 'setContent')
	) {
		return;
	}

	$content = (string) $mail->getContent();
	if (strpos($content, '{anrede}') === false) {
		return;
	}

	$invoice_data = krone_vbo_get_invoice_salutation_data($mail->getAttachments());
	if (!$invoice_data) {
		return;
	}

	$salutation = krone_vbo_get_invoice_salutation($invoice_data['custdata'], $invoice_data['field_name']);

	if($salutation == 'Herr'){
		 $salutation =  'geehrter '.$salutation;
	}else{
		$salutation =  'geehrte '.$salutation;
	}

	$replacement = method_exists($mail, 'isHtml') && $mail->isHtml()
		? esc_html($salutation)
		: sanitize_text_field($salutation);

	$mail->setContent(str_replace('{anrede}', $replacement, $content));
}

/**
 * Find the VikBooking booking data belonging to an attached generated invoice.
 *
 * @param array $attachments Mail attachment paths.
 *
 * @return array|null
 */
function krone_vbo_get_invoice_salutation_data($attachments)
{
	global $wpdb;

	if (!isset($wpdb) || !is_object($wpdb) || empty($wpdb->prefix)) {
		return null;
	}

	foreach ((array) $attachments as $attachment) {
		if (!is_string($attachment) || strtolower(pathinfo($attachment, PATHINFO_EXTENSION)) !== 'pdf') {
			continue;
		}

		$file_name = basename($attachment);
		if ($file_name === '') {
			continue;
		}

		$invoice_table = $wpdb->prefix . 'vikbooking_invoices';
		$orders_table = $wpdb->prefix . 'vikbooking_orders';
		$fields_table = $wpdb->prefix . 'vikbooking_custfields';
		$query = $wpdb->prepare(
			"SELECT orders.custdata, fields.name AS field_name
			FROM {$invoice_table} AS invoices
			INNER JOIN {$orders_table} AS orders ON orders.id = invoices.idorder
			LEFT JOIN {$fields_table} AS fields ON fields.id = %d
			WHERE invoices.file_name = %s
			LIMIT 1",
			15,
			$file_name
		);
		$data = $wpdb->get_row($query, ARRAY_A);

		if (is_array($data)) {
			return $data;
		}
	}

	return null;
}

/**
 * Read custom field 15 from VikBooking's stored booking customer data.
 *
 * @param string|null $customer_data Stored booking customer data.
 * @param string|null $field_name     The configured label of custom field 15.
 *
 * @return string
 */
function krone_vbo_get_invoice_salutation($customer_data, $field_name)
{
	$labels = array('Anrede');
	if (is_string($field_name) && trim($field_name) !== '') {
		$labels[] = trim(wp_strip_all_tags($field_name));

		if (class_exists('JText')) {
			$labels[] = trim(wp_strip_all_tags(JText::_($field_name)));
		}
	}

	foreach (preg_split('/\r\n|\r|\n/', (string) $customer_data) as $line) {
		$separator = strpos($line, ':');
		if ($separator === false) {
			continue;
		}

		$label = trim(substr($line, 0, $separator));
		foreach ($labels as $candidate) {
			if ($candidate !== '' && strcasecmp($label, $candidate) === 0) {
				return trim(substr($line, $separator + 1));
			}
		}
	}

	return '';
}
