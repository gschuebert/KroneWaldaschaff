<?php
namespace Krone\Finance;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

defined( 'ABSPATH' ) || exit;

final class DocumentMail {
	public const RESULTS = array(
		'language' => 'Buchungssprache fehlt oder wird nicht unterstützt. Bitte Versand manuell auswählen.',
		'check'    => 'Automatischen Versand bitte in der Versandhistorie und in Mailpit prüfen.',
		'ok'       => 'Mailpit hat die Testmail angenommen.',
		'document' => 'Beleg fehlt oder Archivprüfung fehlgeschlagen.',
		'address'  => 'Keine gültige Buchungsadresse vorhanden.',
		'mail'     => 'Versand fehlgeschlagen. Mailpit und Absender prüfen.',
		'log'      => 'Versandhistorie konnte nicht gespeichert werden. Vor erneutem Versand Mailpit prüfen.',
	);

	private static function defaults(): array {
		$templates = array();
		foreach ( array( 'correction' => 'Invoice correction', 'replacement' => 'Replacement invoice' ) as $type => $english ) {
			$templates[ $type . '_de' ] = array(
				'subject' => Documents::TYPES[ $type ] . ' {invoice_number} · {hotel_name}',
				'body'    => "Guten Tag,\n\nanbei erhalten Sie die " . Documents::TYPES[ $type ] . " zu Ihrer Buchung {booking_id} als PDF.\n\nFreundliche Grüße\n{hotel_name}",
			);
			$templates[ $type . '_en' ] = array(
				'subject' => $english . ' {invoice_number} · {hotel_name}',
				'body'    => "Hello,\n\nPlease find the " . strtolower( $english ) . " for booking {booking_id} attached as a PDF.\n\nKind regards,\n{hotel_name}",
			);
		}
		return $templates;
	}

	public static function templates(): array {
		return array_replace( self::defaults(), get_option( 'krone_finance_mail', array() ) );
	}

	public static function sanitize( $input ): array {
		$out = self::templates();
		foreach ( $out as $key => $template ) {
			$subject = sanitize_text_field( $input[ $key ]['subject'] ?? '' );
			$body = sanitize_textarea_field( $input[ $key ]['body'] ?? '' );
			if ( '' === $subject || '' === $body ) {
				add_settings_error( 'general', $key, 'Leere Vorlage wurde nicht übernommen: ' . $key );
				continue;
			}
			$out[ $key ] = compact( 'subject', 'body' );
		}
		return $out;
	}

	public static function message( array $doc, string $lang ): array {
		$template = self::templates()[ $doc['document_type'] . '_' . $lang ] ?? null;
		if ( ! $template || empty( $doc['original_document_id'] ) || empty( $doc['booking_id'] ) ) {
			throw new \RuntimeException();
		}
		$values = array(
			'{invoice_number}' => $doc['invoice_number'],
			'{booking_id}'     => (string) $doc['booking_id'],
			'{hotel_name}'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
		return array_map( static fn( $text ) => strtr( $text, $values ), $template );
	}

	public static function history( int $id ): array {
		return get_option( 'kf_mail_history_' . $id, array() );
	}

	public static function send( int $id, string $lang ): string {
		if ( 'local' !== wp_get_environment_type() || $id < 1 ) {
			return 'document';
		}
		$automatic = 'auto' === $lang;
		// Reserve before SMTP. An interrupted attempt must never trigger a blind retry.
		if ( $automatic && ( self::history( $id ) || ! add_option( 'kf_mail_auto_' . $id, '1', '', false ) ) ) {
			return 'check';
		}
		$result = 'document';
		try {
			$doc = Documents::find( array( 'id' => $id ) )[0] ?? null;
			if ( ! $doc ) {
				return 'document';
			}
			$pdf = Archive::verified( $doc );
			$result = 'address';
			$order = \VikBooking::getBookingInfoFromID( (int) $doc['booking_id'] );
			$address = is_email( $order['custmail'] ?? '' );
			if ( $automatic ) {
				$lang = strtolower( preg_split( '/[-_]/', (string) ( $order['lang'] ?? '' ) )[0] );
			}
			if ( ! in_array( $lang, array( 'de', 'en' ), true ) ) {
				$lang = '—';
				$result = 'language';
			} elseif ( $address ) {
				$result = 'document';
				$message = self::message( $doc, $lang );
				$result = 'mail';
				self::deliver( $address, $message, $pdf, $doc['invoice_number'] );
				$result = 'ok';
			}
		} catch ( \Throwable $error ) {
			// Keep the failed step only. SMTP errors can contain customer data.
		}
		$history = self::history( $id );
		$history[] = array( 'time' => time(), 'user' => get_current_user_id(), 'lang' => $lang, 'result' => $result, 'automatic' => $automatic );
		return update_option( 'kf_mail_history_' . $id, $history, false ) ? $result : 'log';
	}

	private static function deliver( string $address, array $message, string $pdf, string $number ): void {
		$port = (int) ini_get( 'smtp_port' );
		if ( ! in_array( ini_get( 'SMTP' ), array( 'localhost', '127.0.0.1' ), true ) || $port < 1 ) {
			throw new \RuntimeException();
		}
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
		$mail = new PHPMailer( true );
		$mail->isSMTP();
		$mail->Host = '127.0.0.1';
		$mail->Port = $port;
		$mail->Timeout = 5;
		$mail->CharSet = 'UTF-8';
		$mail->setFrom( get_option( 'admin_email' ), get_bloginfo( 'name' ) );
		$mail->addAddress( $address );
		$mail->Subject = $message['subject'];
		$resources = VikBooking::pdf_resources();
		$footer = trim( $resources['company'] . "\n" . $resources['issuer'] );
		$logo = '';
		if ( $resources['logo'] ) {
			$mail->addEmbeddedImage( $resources['logo'], 'kf-logo' );
			$logo = '<img src="cid:kf-logo" width="160" alt="">';
		}
		$mail->isHTML();
		$mail->AltBody = $message['body'] . "\n\n" . $footer;
		$mail->Body = '<div style="max-width:600px;font:16px/1.5 Arial,sans-serif">' . $logo . '<p>' .
			nl2br( esc_html( $message['body'] ) ) . '</p><hr><small>' . nl2br( esc_html( $footer ) ) . '</small></div>';
		$mail->addStringAttachment( $pdf, sanitize_file_name( $number . '.pdf' ), 'base64', 'application/pdf' );

		// Check the greeting on the actual connection before sending any recipient data.
		$smtp = new SMTP();
		$mail->setSMTPInstance( $smtp );
		try {
			if ( ! $smtp->connect( $mail->Host, $port, 5 ) || ! str_contains( $smtp->getLastReply(), 'Mailpit' ) ||
				! $smtp->hello( 'localhost' ) || ! $mail->send() ) {
				throw new \RuntimeException();
			}
		} finally {
			$smtp->close();
		}
	}
}
