<?php
declare(strict_types=1);

final class Krone_Mail_Recipient
{
    // Never use a request field, site administrator or a second contact as a fallback.
    public static function resolve(array $order,array $customer,bool $local): string
    {
        $channel=(string)($order['channel'] ?? '');
        $imported=!$local && Krone_OTA_Settlement::imported($order);
        if ($local && !empty($order['id']) && Krone_OTA_Settlement::local($order)) {
            Krone_OTA_Settlement::read((int)$order['id']);
        } elseif (!$imported && (!empty($order['idorderota']) || ($channel!=='' && (!$local || $channel!=='synthetic-local-test')))) {
            throw new DomainException('OTA oder unbekannter Buchungskanal. Empfänger gesperrt.');
        }
        $email=trim((string)($order['custmail'] ?? ''));
        if (Krone_Accounting_Profile::staging() && !Krone_Accounting_Profile::permitted($email)) {
            throw new DomainException('Nur ausdrücklich freigegebene eigene Testadressen sind zulässig.');
        }
        if (!is_email($email) || strlen($email)>254 || preg_match('/[\r\n,;<>]/',$email)
            || ($local && Krone_Accounting_Profile::mode()!=='local' && !preg_match('/@example\.test$/iD',$email))
            || (!$local && preg_match('/\.(test|invalid|localhost)$/iD',$email))) {
            throw new DomainException('Keine eindeutige zulässige VBO-Rechnungsadresse.');
        }
        $fields=json_decode($order['custdata'] ?? '{}',true);
        foreach ([$imported?'':($customer['email'] ?? ''),$imported?'':($fields['email'] ?? ''),$fields['invoice_email'] ?? '',$fields['billing_email'] ?? ''] as $other) {
            if ($other!=='' && (!is_string($other) || strcasecmp(trim($other),$email)!==0)) {
                throw new DomainException('Abweichenden Rechnungsempfänger in VBO klären.');
            }
        }
        return $email;
    }

    private static function current(int $id): array
    {
        global $wpdb;
        $order=$wpdb->get_row($wpdb->prepare("SELECT channel,idorderota,custmail,custdata FROM {$wpdb->prefix}vikbooking_orders WHERE id=%d",$id),ARRAY_A);
        if (!$order || $wpdb->last_error) throw new DomainException('VBO-Empfänger nicht verfügbar.');
        $contacts=$wpdb->get_results($wpdb->prepare("SELECT c.id,c.email,c.first_name,c.last_name,c.company
            FROM {$wpdb->prefix}vikbooking_customers_orders x LEFT JOIN {$wpdb->prefix}vikbooking_customers c ON c.id=x.idcustomer
            WHERE x.idorder=%d LIMIT 2",$id),ARRAY_A);
        if ($wpdb->last_error || count($contacts)>1 || ($contacts && empty($contacts[0]['id']))) {
            throw new DomainException('VBO-Kundenzuordnung ungeklärt.');
        }
        $email=self::resolve($order+['id'=>$id],$contacts[0] ?? [],Krone_Accounting_Profile::mode()!=='production');
        return [$email,hash('sha256',serialize([$id,$order,$contacts]))];
    }

    public static function binding(int $id): string
    {
        try { return self::current($id)[1]; }
        catch (DomainException $e) { return ''; } // Missing email blocks delivery only.
    }

    public static function address(array $document): string
    {
        $snapshot=json_decode($document['draft_snapshot'],true);
        if (($snapshot['issuance_mode'] ?? '')!==Krone_Accounting_Profile::mode()) {
            throw new DomainException('Beleg gehört nicht zum aktuellen Versandprofil.');
        }
        [$address,$hash]=self::current((int)$document['booking_id']);
        if (!hash_equals($snapshot['recipient_binding'] ?? '',$hash)) {
            throw new DomainException('Empfänger seit Ausstellung geändert oder ungeprüft. Belegzuordnung klären.');
        }
        return $address;
    }

    public static function check(array $document,string $recipient): void
    {
        if (Krone_Accounting_Profile::mode()==='regression') return;
        if (!hash_equals(self::address($document),$recipient)) throw new DomainException('Abweichende Empfängeradresse gesperrt.');
    }
}
