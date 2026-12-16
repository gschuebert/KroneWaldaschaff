<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

final class Krone_Production_Mail implements Krone_Invoice_Mail_Transport
{
    // Import only authenticated SMTP settings. Never inherit recipients or MIME parts from hooks.
    private function prepare(PHPMailer $config,array $m,string $bytes,string $hash,int $size): PHPMailer
    {
        if ($config->Mailer!=='smtp' || !$config->SMTPAuth || !$config->Username || !$config->Password
            || !preg_match('/^[a-z0-9.-]+$/iD',$config->Host)
            || !in_array($config->Port.'/'.$config->SMTPSecure,['587/tls','465/ssl'],true)
            || $config->getAllRecipientAddresses() || $config->getReplyToAddresses()
            || $config->getCustomHeaders() || $config->getAttachments()
            || !is_email($m['from_email']) || !is_email($m['recipient'])
            || strlen($bytes)!==$size || !str_starts_with($bytes,'%PDF-') || !hash_equals($hash,hash('sha256',$bytes))) {
            throw new DomainException('SMTP-Konfiguration oder Anlage prüfen.');
        }
        $logo=base64_decode($m['logo'],true);
        if (!$logo || strlen($logo)>262144 || !str_starts_with($logo,"\x89PNG\r\n\x1a\n")) throw new DomainException('Logo prüfen.');
        $mail=new PHPMailer(true);
        $mail->isSMTP();
        foreach (['Host','Port','SMTPAuth','Username','Password','SMTPSecure'] as $key) $mail->$key=$config->$key;
        $mail->Timeout=8;
        $mail->CharSet='UTF-8';
        $mail->setFrom($m['from_email'],$m['from_name'],false);
        $mail->Sender=$m['from_email'];
        $mail->addReplyTo($m['from_email'],$m['from_name']);
        $mail->addAddress($m['recipient']);
        $mail->isHTML(true);
        $mail->Subject=$m['subject'];
        $mail->Body=$m['html'];
        $mail->AltBody=$m['body'];
        $mail->addStringEmbeddedImage($logo,'krone-hotel-logo','krone-logo.png','base64','image/png');
        $mail->addStringAttachment($bytes,$m['filename'],'base64','application/pdf');
        return $mail;
    }

    public function send(array $message,string $pdfPath,string $expectedHash,int $expectedBytes): array
    {
        Krone_Accounting_Profile::check('mail');
        if (Krone_Invoice_Automation::generating()) throw new DomainException('Transport im Generatorlauf gesperrt.');
        $test=Krone_Accounting_Profile::staging();
        $sandbox=Krone_Accounting_Profile::live() && str_starts_with($message['invoice_number'] ?? '','TST-SB-')
            && str_starts_with($message['subject'] ?? '','[TEST] ');
        if ((!$test && Krone_Accounting_Profile::mode()!=='production') || ($message['profile'] ?? '')!==($test?'artfiles-test':'production')
            || empty($message['approval']) || empty($message['invoice_number']) || str_starts_with($message['invoice_number'],'TST-')!==($test || $sandbox)
            || !hash_equals(Krone_Invoice_Mail_Template::hash($message),$message['content_hash'] ?? '')) {
            throw new DomainException('Produktivversand gesperrt.');
        }
        try {
            if ($test) {
                if (!Krone_Accounting_Profile::permitted($message['recipient']) || !defined('KRONE_TEST_FROM')
                    || $message['from_email']!==KRONE_TEST_FROM || !str_starts_with($message['subject'],'[TEST] ')) throw new DomainException();
            } else {
                Krone_Mail_Recipient::resolve(['custmail'=>$message['recipient']],[],false);
                $identity=Krone_Production::identity(Krone_Production::plan(),Krone_Production::native());
                if ($message['from_email']!==$identity['email'] || $message['from_name']!==$identity['hotel']) throw new DomainException();
            }
            $config=new PHPMailer(true);
            do_action_ref_array('phpmailer_init',[&$config]);
            $mail=$this->prepare($config,$message,(string)@file_get_contents($pdfPath),$expectedHash,$expectedBytes);
            $smtp=new Krone_Tracked_SMTP();
            $mail->setSMTPInstance($smtp);
            if (!$mail->preSend()) throw new DomainException();
        } catch (Throwable $e) {
            return ['status'=>'blocked','error_code'=>'smtp_configuration','message'=>'Absender, SMTP-Konfiguration oder Anlage prüfen.'];
        }
        try { $mail->postSend(); }
        catch (Throwable $e) { /* Only use the SMTP transaction outcome. */ }
        $status=$smtp->outcome();
        if ($status==='accepted_by_mailer') return ['status'=>$status,'message_id'=>$mail->getLastMessageID()];
        return ['status'=>$status,'error_code'=>$smtp->failureCode(),
            'message'=>$status==='unknown' ? 'SMTP-Annahme unklar. Manuell klären.' : 'SMTP-Versand fehlgeschlagen.'];
    }
}
