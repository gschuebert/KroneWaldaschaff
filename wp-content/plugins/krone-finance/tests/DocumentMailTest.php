<?php
namespace Krone\Finance;

if ( PHP_SAPI !== 'cli' || defined( 'ABSPATH' ) ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../includes/DocumentMail.php';

function get_option( $key, $default ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload ) { $GLOBALS['options'][ $key ] = $value; return true; }
function get_bloginfo( $key ) { return 'Testhotel'; }
function wp_specialchars_decode( $text, $flags ) { return $text; }
function wp_get_environment_type() { return $GLOBALS['environment']; }
function get_current_user_id() { return 1; }
function add_option( $key, $value, $unused, $autoload ) {
	if ( isset( $GLOBALS['options'][ $key ] ) ) {
		return false;
	}
	return update_option( $key, $value, $autoload );
}
function is_email( $address ) { return $address; }
function ini_get( $key ) { return ''; } // No SMTP connection in unit tests.
final class MailBooking {
	public static function getBookingInfoFromID( $id ) { return $GLOBALS['order']; }
}
class_alias( MailBooking::class, 'VikBooking' );

final class Documents {
	public const TYPES = array( 'correction' => 'Rechnungskorrektur', 'replacement' => 'Ersatzrechnung' );
	public static function find( $args ) { return array( $GLOBALS['doc'] ); }
}
final class Archive {
	public static function verified( $doc ) {
		if ( empty( $GLOBALS['valid'] ) ) {
			throw new \RuntimeException();
		}
		return 'test';
	}
}
function mail_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

$doc = array( 'booking_id' => 1, 'original_document_id' => 2, 'invoice_number' => 'TEST' );
foreach ( array( 'correction', 'replacement' ) as $type ) {
	$doc['document_type'] = $type;
	foreach ( array( 'de', 'en' ) as $lang ) {
		$message = DocumentMail::message( $doc, $lang );
		mail_check( str_contains( $message['subject'], 'TEST' ) && str_contains( $message['body'], 'Testhotel' ) &&
			! str_contains( implode( '', $message ), '{' ), $type . ' ' . $lang );
	}
}
$environment = 'production';
mail_check( 'document' === DocumentMail::send( 3, 'de' ) && ! DocumentMail::history( 3 ), 'Nur lokal' );
$environment = 'local';
mail_check( 'document' === DocumentMail::send( 3, 'de' ), 'Defektes Archiv' );
$doc['document_type'] = 'invoice';
mail_check( 'document' === DocumentMail::send( 3, 'en' ), 'Original ausgeschlossen' );
mail_check( 2 === count( DocumentMail::history( 3 ) ) && ! DocumentMail::history( 4 ), 'Historie pro Beleg' );
$valid = true;
$doc['document_type'] = 'correction';
$order = array( 'lang' => 'en-GB', 'custmail' => 'test@example.invalid' );
mail_check( 'mail' === DocumentMail::send( 4, 'auto' ), 'SMTP-Fehler' );
$entry = DocumentMail::history( 4 )[0];
mail_check( $entry['automatic'] && 'en' === $entry['lang'], 'Englische Buchung' );
mail_check( 'check' === DocumentMail::send( 4, 'auto' ) && 1 === count( DocumentMail::history( 4 ) ), 'Keine automatische Wiederholung' );
mail_check( 'mail' === DocumentMail::send( 4, 'de' ) && ! DocumentMail::history( 4 )[1]['automatic'], 'Manueller Neuversand möglich' );
add_option( 'kf_mail_auto_5', '1', '', false );
mail_check( 'check' === DocumentMail::send( 5, 'auto' ) && ! DocumentMail::history( 5 ), 'Laufender Versand gesperrt' );
$order['lang'] = 'de_DE';
mail_check( 'mail' === DocumentMail::send( 6, 'auto' ) && 'de' === DocumentMail::history( 6 )[0]['lang'], 'Deutsche Buchung' );
$order['lang'] = 'fr';
mail_check( 'language' === DocumentMail::send( 7, 'auto' ), 'Unbekannte Sprache' );
unset( $order['lang'] );
mail_check( 'language' === DocumentMail::send( 8, 'auto' ), 'Fehlende Sprache' );
