<?php
declare(strict_types=1);
defined('ABSPATH') || exit;
final class Krone_Mailpit_Transport implements Krone_Invoice_Mail_Transport
{
    private const API_PORT = 10000;
    private const SMTP_PORT = 10001;

    public static function simulatorHost(): bool
    {
        return wp_parse_url(home_url(),PHP_URL_HOST)==='krone-local.local';
    }

    public function send(array $message, string $pdfPath, string $expectedHash, int $expectedBytes): array
    {
        Krone_Accounting_Profile::check('mail');
        if (($message['profile'] ?? '') !== Krone_Accounting_Profile::name() || Krone_Accounting_Profile::mode()==='production'
            || !str_starts_with($message['invoice_number'] ?? '','TST-') || !is_email($message['recipient'] ?? '')
            || (Krone_Accounting_Profile::mode()!=='local' && !preg_match('/@example\.test$/iD',$message['recipient']))) {
            return $this->failure('profile_mismatch', 'Aktuelle Versandvorschau erforderlich.', 'blocked');
        }
        if (!function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local') {
            return $this->failure('non_local_environment', 'Nicht lokale Umgebung.', 'blocked');
        }
        if (!is_file($pdfPath) || filesize($pdfPath) !== $expectedBytes
            || !hash_equals(strtolower($expectedHash), strtolower((string) hash_file('sha256', $pdfPath)))
            || file_get_contents($pdfPath, false, null, 0, 5) !== '%PDF-') {
            return $this->failure('pdf_changed_before_send', 'Archiv-PDF hat sich unmittelbar vor Versand geändert.', 'blocked');
        }

        $identity = $this->verifyMailpitApi();
        if (($identity['status'] ?? '') !== 'ok') {
            return $this->failure('mailpit_unverified', 'Lokaler Mail-Catcher konnte nicht verifiziert werden.', 'failed');
        }
        $greeting = $this->verifySmtpGreeting();
        if (!$greeting) {
            return $this->failure('mailpit_smtp_unverified', 'Lokaler SMTP-Endpunkt ist nicht als Mailpit verifiziert.', 'failed');
        }

        require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
        require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
        require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';

        $smtp = new Krone_Tracked_SMTP();
        try {
            $mailer = new PHPMailer\PHPMailer\PHPMailer(true);
            $mailer->setSMTPInstance($smtp);
            $mailer->isSMTP();
            $mailer->Host = '127.0.0.1';
            $mailer->Port = self::SMTP_PORT;
            $mailer->SMTPAuth = false;
            $mailer->SMTPSecure = '';
            $mailer->SMTPAutoTLS = false;
            $mailer->Timeout = 8;
            $mailer->SMTPDebug = 0;
            $mailer->CharSet = 'UTF-8';
            $mailer->isHTML(true);
            $mailer->setFrom('rechnung@example.test', 'Hotel Krone', false);
            $mailer->addAddress((string) $message['recipient']);
            $mailer->Subject = (string) $message['subject'];
            $mailer->Body = (string) $message['html'];
            $mailer->AltBody = (string) $message['body'];
            if (!empty($message['logo'])) {
                $logo = base64_decode($message['logo'], true);
                if (!$logo || substr($logo, 0, 8) !== "\x89PNG\r\n\x1a\n" || strlen($logo) > 262144) {
                    return $this->failure('invalid_logo', 'Eingefrorenes Logo ist ungültig.', 'blocked');
                }
                $mailer->addStringEmbeddedImage($logo, 'krone-hotel-logo', 'krone-logo.png', 'base64', 'image/png');
            }
            $bytes=(string)file_get_contents($pdfPath);
            if (strlen($bytes)!==$expectedBytes || !hash_equals($expectedHash,hash('sha256',$bytes))) return $this->failure('pdf_changed_before_send','PDF geändert.','blocked');
            $mailer->addStringAttachment($bytes, (string) $message['filename'], 'base64', 'application/pdf');
            if (!is_file($pdfPath) || filesize($pdfPath) !== $expectedBytes
                || !hash_equals(strtolower($expectedHash), strtolower((string) hash_file('sha256', $pdfPath)))
                || file_get_contents($pdfPath, false, null, 0, 5) !== '%PDF-') {
                return $this->failure('pdf_changed_before_send', 'Archiv-PDF hat sich unmittelbar vor Versand geändert.', 'blocked');
            }

            $sent = $mailer->send();
            if ($sent && $smtp->outcome() === 'accepted_by_mailer') {
                return [
                    'status' => 'accepted_by_mailer',
                    'message_id' => (string) $mailer->getLastMessageID(),
                    'response' => 'SMTP 250',
                    'message' => 'Mailpit hat die Nachricht angenommen.',
                ];
            }
        } catch (Throwable $exception) {
            $outcome = $smtp->outcome();
            return $this->failure(
                $smtp->failureCode(),
                $outcome === 'unknown' ? 'SMTP-Annahme konnte nicht festgestellt werden.' : 'Mailpit hat die Nachricht eindeutig abgelehnt.',
                $outcome,
                $smtp->responseCode() > 0 ? 'SMTP ' . $smtp->responseCode() : ''
            );
        }

        $outcome = $smtp->outcome();
        return $this->failure(
            $smtp->failureCode(),
            $outcome === 'unknown' ? 'SMTP-Annahme konnte nicht festgestellt werden.' : 'Mailpit hat die Nachricht eindeutig abgelehnt.',
            $outcome,
            $smtp->responseCode() > 0 ? 'SMTP ' . $smtp->responseCode() : ''
        );
    }

    // VBO sends confirmations through wp_mail. Short-circuit before any SMTP plugin can select another host.
    public static function capture($previous,array $args): bool
    {
        if (wp_get_environment_type()!=='local' || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST!==true) return false;
        $transport=new self();
        if ($transport->verifyMailpitApi()['status']!=='ok' || !$transport->verifySmtpGreeting()) return false;
        try {
            $mail=new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host='127.0.0.1';
            $mail->Port=self::SMTP_PORT;
            $mail->Timeout=8;
            $mail->SMTPAutoTLS=false;
            $mail->CharSet='UTF-8';
            $mail->setFrom('hotel@example.test','Hotel Krone');
            $mail->Subject=$args['subject'];
            $mail->Body=$args['message'];
            $addresses=static function($raw,$method)use($mail) {
                foreach ((array)$raw as $line) {
                    foreach ($mail::parseAddresses($line,false,'UTF-8') as $address) $mail->$method($address['address'],$address['name']);
                }
            };
            $addresses($args['to'],'addAddress');
            $headers=$args['headers'] ?? [];
            foreach (is_array($headers)?$headers:preg_split('/\r?\n/',$headers) as $line) {
                [$key,$value]=array_pad(explode(':',$line,2),2,'');
                $key=strtolower(trim($key));
                if ($key==='content-type') $mail->isHTML(stripos($value,'text/html')!==false);
                $method=['from'=>'setFrom','reply-to'=>'addReplyTo','cc'=>'addCC','bcc'=>'addBCC'][$key] ?? '';
                if ($method) $addresses(trim($value),$method);
            }
            $files=$args['attachments'] ?? [];
            foreach (is_array($files)?$files:preg_split('/\r?\n/',$files) as $file) if ($file!=='') $mail->addAttachment($file);
            foreach ((array)($args['embeds'] ?? []) as $cid=>$file) $mail->addEmbeddedImage($file,is_string($cid)?$cid:basename($file));
            return $mail->send();
        } catch (Throwable $e) { return false; }
    }

    private function verifyMailpitApi(): array
    {
        $socket = @stream_socket_client('tcp://127.0.0.1:' . self::API_PORT, $errno, $error, 2, STREAM_CLIENT_CONNECT);
        if (!$socket) {
            return ['status' => 'unavailable'];
        }
        stream_set_timeout($socket, 2);
        fwrite($socket, "GET /api/v1/info HTTP/1.1\r\nHost: 127.0.0.1\r\nConnection: close\r\nAccept: application/json\r\n\r\n");
        $response = stream_get_contents($socket, 32768);
        fclose($socket);
        if (!is_string($response) || strpos($response, "HTTP/1.1 200") !== 0) {
            return ['status' => 'unavailable'];
        }
        $parts = preg_split("/\r\n\r\n/", $response, 2);
        $info = json_decode((string) ($parts[1] ?? ''), true);
        if (!is_array($info) || !preg_match('/^v\d+\.\d+\.\d+$/', (string) ($info['Version'] ?? ''))) {
            return ['status' => 'unverified'];
        }

        return ['status' => 'ok', 'version' => $info['Version']];
    }

    private function verifySmtpGreeting(): bool
    {
        $socket = @stream_socket_client('tcp://127.0.0.1:' . self::SMTP_PORT, $errno, $error, 2, STREAM_CLIENT_CONNECT);
        if (!$socket) {
            return false;
        }
        stream_set_timeout($socket, 2);
        $greeting = fgets($socket, 512);
        fwrite($socket, "QUIT\r\n");
        fclose($socket);

        return is_string($greeting) && preg_match('/^220 .*Mailpit ESMTP Service ready\r?\n$/', $greeting) === 1;
    }

    private function failure(string $code, string $message, string $status, string $response = ''): array
    {
        return [
            'status' => $status,
            'error_code' => $code,
            'message' => $message,
            'response' => $response,
        ];
    }
}
