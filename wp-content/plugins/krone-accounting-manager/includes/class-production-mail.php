<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

final class Krone_Production_Mail implements Krone_Invoice_Mail_Transport
{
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
            if (!is_email($message['from_email']) || !is_email($message['recipient'])
                || preg_match('/[\r\n<>]/',$message['from_name']) || preg_match('/[\r\n]/',$message['subject'])) {
                throw new DomainException();
            }
        } catch (Throwable $e) {
            return ['status'=>'blocked','error_code'=>'mail_identity','message'=>'Absender und Empfänger mit der Versandvorschau abgleichen.'];
        }
        $bytes=(string)@file_get_contents($pdfPath);
        if (strlen($bytes)!==$expectedBytes || !str_starts_with($bytes,'%PDF-') || !hash_equals($expectedHash,hash('sha256',$bytes))) {
            return ['status'=>'blocked','error_code'=>'pdf_integrity_failed','message'=>'Archiv-PDF fehlt oder wurde verändert.'];
        }
        $logo=base64_decode($message['logo'],true);
        if (!$logo || strlen($logo)>262144 || !str_starts_with($logo,"\x89PNG\r\n\x1a\n")) {
            return ['status'=>'blocked','error_code'=>'mail_logo','message'=>'Das Logo der Versandvorschau ist ungültig.'];
        }

        // WordPress selects the transport. Keep invoice MIME parts separate from other site mail.
        $previous=$GLOBALS['phpmailer'] ?? null;
        unset($GLOBALS['phpmailer']);
        $preparing=false;
        $smtp=null;
        $init=static function(PHPMailer $mail) use ($message,$bytes,$logo,$pdfPath,&$preparing,&$smtp) {
            if ($mail->Subject!==$message['subject'] && !in_array($pdfPath,array_column($mail->getAttachments(),0),true)) return;
            $preparing=true;
            if (array_keys($mail->getAllRecipientAddresses())!==[strtolower($message['recipient'])]
                || count($mail->getToAddresses())!==1 || $mail->getCcAddresses() || $mail->getBccAddresses()) {
                throw new DomainException('Empfänger geändert.');
            }
            $mail->AltBody=$message['body'];
            $mail->clearAttachments();
            $mail->addStringEmbeddedImage($logo,'krone-hotel-logo','krone-logo.png','base64','image/png');
            $mail->addStringAttachment($bytes,$message['filename'],'base64','application/pdf');
            if ($mail->Mailer==='smtp' && get_class($mail->getSMTPInstance())===\PHPMailer\PHPMailer\SMTP::class) {
                $smtp=new Krone_Tracked_SMTP();
                $mail->setSMTPInstance($smtp);
            }
            $preparing=false;
        };
        add_action('phpmailer_init',$init,PHP_INT_MAX);
        try {
            $sender=$message['from_name'].' <'.$message['from_email'].'>';
            $ok=wp_mail($message['recipient'],$message['subject'],$message['html'],
                ['Content-Type: text/html; charset=UTF-8','From: '.$sender,'Reply-To: '.$sender],
                [$message['filename']=>$pdfPath]);
            if ($ok===true) return ['status'=>'accepted_by_mailer','message_id'=>($GLOBALS['phpmailer'] ?? null)?->getLastMessageID() ?? ''];
            if ($smtp) {
                $status=$smtp->outcome();
                if ($status==='accepted_by_mailer') return ['status'=>$status];
                return ['status'=>$status,'error_code'=>$smtp->failureCode(),
                    'message'=>$status==='unknown'?'SMTP-Annahme unklar. Manuell klären.':'SMTP-Versand fehlgeschlagen.'];
            }
            if ($ok!==false) return ['status'=>'unknown','error_code'=>'wp_mail_unknown','message'=>'Annahme durch WordPress unklar. Mailprotokoll prüfen.'];
            return ['status'=>'failed','error_code'=>'wp_mail_failed','message'=>'WordPress meldet einen Versandfehler. Mailprotokoll beim Hoster prüfen.'];
        } catch (Throwable $e) {
            if ($preparing) return ['status'=>'blocked','error_code'=>'mail_preparation','message'=>'Empfänger oder MIME-Anlagen wurden beim Versand nicht übernommen.'];
            return ['status'=>'unknown','error_code'=>'wp_mail_unknown','message'=>'WordPress-Versand unklar. Vor Neuversand Mailprotokoll prüfen.'];
        } finally {
            remove_action('phpmailer_init',$init,PHP_INT_MAX);
            $GLOBALS['phpmailer']=$previous;
        }
    }
}
