<?php
namespace Krone\Finance;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

defined( 'ABSPATH' ) || exit;

final class DocumentMail {
	public const LABELS = array(
		'pair' => 'Stornorechnung und Ersatzrechnung',
		'refund' => 'Erstattung bestätigt · Gast',
		'success' => 'Erstattung erfolgreich · Verwaltung',
		'unknown' => 'Erstattungsstatus ungeklärt · Verwaltung',
		'failed' => 'Erstattung fehlgeschlagen · Verwaltung',
		'issue' => 'Belegerstellung oder Archivierung prüfen · Verwaltung',
		'delivery' => 'E-Mail-Versand prüfen · Verwaltung',
	);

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
		foreach ( array( 'correction' => 'Invoice correction', 'replacement' => 'Replacement invoice', 'cancellation' => 'Cancellation invoice', 'pair' => 'Cancellation and replacement invoices' ) as $type => $english ) {
			$title = self::LABELS[ $type ] ?? Documents::TYPES[ $type ];
			$templates[ $type . '_de' ] = array(
				'subject' => $title . ' {invoice_number} · {hotel_name}',
				'body'    => "Guten Tag,\n\nanbei erhalten Sie die " . $title . " zu Ihrer Buchung {booking_id} als PDF.\n\nFreundliche Grüße\n{hotel_name}",
			);
			$templates[ $type . '_en' ] = array(
				'subject' => $english . ' {invoice_number} · {hotel_name}',
				'body'    => "Hello,\n\nPlease find the " . strtolower( $english ) . " for booking {booking_id} attached as a PDF.\n\nKind regards,\n{hotel_name}",
			);
		}
		$templates['refund_de'] = array( 'subject' => 'Erstattung zur Buchung {booking_id}', 'body' => "Guten Tag,\n\nIhre Erstattung über {amount} wurde vom Zahlungsanbieter bestätigt. Die Gutschrift kann später sichtbar sein.\n\n{hotel_name}" );
		$templates['refund_en'] = array( 'subject' => 'Refund for booking {booking_id}', 'body' => "Hello,\n\nYour payment provider has confirmed a refund of {amount}. It may take time to appear on your statement.\n\n{hotel_name}" );
		foreach ( array(
			'success' => 'Die Erstattung über {amount} wurde bestätigt und verbucht.',
			'failed' => 'Stripe meldet die Erstattung über {amount} als fehlgeschlagen. Vorgang prüfen.',
			'unknown' => 'Status der Erstattung {amount} ungeklärt. Vor weiteren Schritten mit Stripe abgleichen.',
			'issue' => 'Belegerstellung oder Archivierung zu {invoice_number} prüfen.',
			'delivery' => 'Versand von {invoice_number} prüfen. Vor erneutem Versand Mailpit kontrollieren.',
		) as $type => $body ) {
			$templates[ $type . '_de' ] = array( 'subject' => self::LABELS[ $type ] . ' · #{booking_id}', 'body' => "Buchung #{booking_id}\n" . $body );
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

	public static function bundle( array $doc ): array {
		$type = $doc['document_type'];
		if ( ! in_array( $type, array( 'replacement', 'cancellation' ), true ) ) {
			return array( $doc );
		}
		$operation = (int) ( json_decode( $doc['details'] ?? '', true )['operation'] ?? 0 );
		if ( ! $operation ) {
			throw new \RuntimeException();
		}
		$pair = array();
		foreach ( Documents::chain( $doc ) as $row ) {
			if ( $operation === (int) ( json_decode( $row['details'] ?? '', true )['operation'] ?? 0 ) ) {
				$pair[] = $row;
			}
		}
		if ( ! in_array( (int) $doc['id'], array_map( 'intval', array_column( $pair, 'id' ) ), true ) ) {
			throw new \RuntimeException();
		}
		if ( array( 'cancellation', 'replacement' ) === array_column( $pair, 'document_type' ) ) {
			return $pair;
		}
		if ( 1 !== count( $pair ) ) {
			throw new \RuntimeException();
		}
		if ( 'cancellation' === $type && $operation === (int) ( DocumentIssue::pending( (int) $doc['original_document_id'] )['id'] ?? 0 ) ) {
			throw new \RuntimeException();
		}
		return array( $doc );
	}

	public static function message( array $doc, string $lang, array $bundle = array() ): array {
		if ( empty( $doc['original_document_id'] ) || empty( $doc['booking_id'] ) ||
			! in_array( $doc['document_type'], array( 'replacement', 'correction', 'cancellation' ), true ) ) {
			throw new \RuntimeException();
		}
		$pair = 2 === count( $bundle );
		return self::render( $pair ? 'pair' : $doc['document_type'], $lang, (int) $doc['booking_id'],
			$pair ? implode( ' / ', array_column( $bundle, 'invoice_number' ) ) : $doc['invoice_number'] );
	}

	private static function render( string $type, string $lang, int $booking, string $number, string $amount = '' ): array {
		$template = self::templates()[ $type . '_' . $lang ] ?? null;
		if ( ! $template ) {
			throw new \RuntimeException();
		}
		$values = array(
			'{invoice_number}' => $number,
			'{booking_id}'     => (string) $booking,
			'{amount}'         => $amount,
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
		$ids = array( $id );
		try {
			$doc = Documents::find( array( 'id' => $id ) )[0] ?? null;
			if ( ! $doc ) {
				return 'document';
			}
			$bundle = self::bundle( $doc );
			if ( 2 === count( $bundle ) ) {
				$ids = array_map( 'intval', array_column( $bundle, 'id' ) );
				if ( $automatic && ( $id !== $ids[1] || self::history( $ids[0] ) ) ) {
					return 'check';
				}
			}
			$files = array();
			foreach ( $bundle as $part ) {
				$files[ $part['invoice_number'] ] = Archive::verified( $part );
			}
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
				$message = self::message( $doc, $lang, $bundle );
				$result = 'mail';
				self::deliver( $address, $message, $files );
				$result = 'ok';
			}
		} catch ( \Throwable $error ) {
			// Keep the failed step only. SMTP errors can contain customer data.
		}
		$saved = true;
		foreach ( $ids as $member ) {
			$history = self::history( $member );
			$history[] = array( 'time' => time(), 'user' => get_current_user_id(), 'lang' => $lang, 'result' => $result, 'automatic' => $automatic, 'documents' => $ids );
			$saved = update_option( 'kf_mail_history_' . $member, $history, false ) && $saved;
		}
		if ( ( 'ok' !== $result || ! $saved ) && ! empty( $doc['booking_id'] ) ) {
			self::notify( (int) $doc['booking_id'], 'delivery', 'doc-' . $id . '-' . count( $history ), $doc['invoice_number'] );
		}
		return $saved ? $result : 'log';
	}

	public static function issue_error( int $id ): void {
		try {
			$doc = Documents::find( array( 'id' => $id ) )[0] ?? null;
			if ( $doc ) {
				self::notify( (int) $doc['booking_id'], 'issue', 'issue-' . $id . '-' . ( $_POST['kf_issue_nonce'] ?? '' ), $doc['invoice_number'] );
			}
		} catch ( \Throwable $error ) {
			// Preserve the original issuance error.
		}
	}

	public static function refund_notice( int $booking, string $key, string $type ): void {
		if ( 'local' !== wp_get_environment_type() ) {
			return;
		}
		try {
			$row = RefundOperations::notification_data( $booking, $key );
			if ( ! $row || ( ! empty( $row['completed_at'] ) && 'success' !== $type ) ) {
				return;
			}
			$amount = number_format( (int) $row['amount_minor'] / 100, 2, '.', '' ) . ' ' . $row['currency'];
			if ( 'success' === $type && ! empty( $row['completed_at'] ) ) {
				self::notify( $booking, 'refund', $key, '', $amount );
			} elseif ( 'failed' !== $type ) {
				$type = 'unknown';
			}
			self::notify( $booking, $type, $key, '', $amount );
		} catch ( \Throwable $error ) {
			self::notify( $booking, 'unknown', $key );
		}
	}

	private static function notify( int $booking, string $type, string $key, string $number = '', string $amount = '' ): void {
		try {
			if ( 'local' !== wp_get_environment_type() || ! add_option( 'kf_notice_' . hash( 'sha256', $booking . ':' . $type . ':' . $key ), '1', '', false ) ) {
				return;
			}
			$lang = 'de';
			$result = 'address';
			try {
				if ( 'refund' === $type ) {
					$order = \VikBooking::getBookingInfoFromID( $booking );
					$lang = strtolower( preg_split( '/[-_]/', (string) ( $order['lang'] ?? '' ) )[0] );
					$address = $order['custmail'] ?? '';
				} else {
					$address = \VikBooking::getAdminMail();
				}
				if ( ! in_array( $lang, array( 'de', 'en' ), true ) ) {
					$result = 'language';
				} elseif ( is_email( $address ) ) {
					$result = 'mail';
					self::deliver( $address, self::render( $type, $lang, $booking, $number, $amount ) );
					$result = 'ok';
				}
			} catch ( \Throwable $error ) {
				// Do not log addresses or provider responses.
			}
			$option = 'kf_notice_history_' . $booking;
			$history = get_option( $option, array() );
			$history[] = array( 'time' => time(), 'type' => $type, 'result' => $result );
			update_option( $option, $history, false );
			if ( 'refund' === $type && 'ok' !== $result ) {
				self::notify( $booking, 'delivery', $key, 'Erstattungsbestätigung' );
			}
		} catch ( \Throwable $error ) {
			// A notification failure must not change a payment or document result.
		}
	}

	private static function deliver( string $address, array $message, array $files = array() ): void {
		if ( 'local' !== wp_get_environment_type() ) {
			throw new \RuntimeException();
		}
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
		foreach ( $files as $number => $pdf ) {
			$mail->addStringAttachment( $pdf, sanitize_file_name( $number . '.pdf' ), 'base64', 'application/pdf' );
		}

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
