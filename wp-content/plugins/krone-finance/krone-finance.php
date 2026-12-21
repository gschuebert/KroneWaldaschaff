<?php
/**
 * Plugin Name: Krone Finance
 * Version: 0.5.5
 * Description: Finanzabgleich, Finanzjournal und Dokumentenarchiv für VikBooking.
 * Requires PHP: 8.1
 */

namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/Finance.php';
require_once __DIR__ . '/includes/VikBooking.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/RefundOperations.php';
require_once __DIR__ . '/includes/DocumentNumbers.php';
require_once __DIR__ . '/includes/DocumentPdf.php';
require_once __DIR__ . '/includes/Journal.php';
require_once __DIR__ . '/includes/Events.php';
require_once __DIR__ . '/includes/Archive.php';
require_once __DIR__ . '/includes/Documents.php';
require_once __DIR__ . '/includes/DocumentLines.php';
require_once __DIR__ . '/includes/PdfVerification.php';

add_action( 'vikbooking_before_generate_invoice', array( Events::class, 'before_invoice' ), 10, 2 );
add_action( 'vikbooking_after_save_booking_history', array( Events::class, 'capture' ), 10, 2 );

if ( is_admin() ) {
	require_once __DIR__ . '/includes/Refunds.php';
	require_once __DIR__ . '/includes/StripeReadOnly.php';
	require_once __DIR__ . '/includes/StripeRefund.php';
	require_once __DIR__ . '/includes/Corrections.php';
	require_once __DIR__ . '/includes/FinancialStatus.php';
	require_once __DIR__ . '/includes/InvoiceSelection.php';
	require_once __DIR__ . '/includes/DocumentIssue.php';
	require_once __DIR__ . '/includes/DocumentMail.php';
	require_once __DIR__ . '/admin/Admin.php';
	Admin::register();
}
