<?php

declare(strict_types=1);

final class Krone_Invoice_Integrity
{
    private $store;

    public function __construct(Krone_Invoice_Store $store)
    {
        $this->store = $store;
    }

    public function archiveRoot(): string
    {
        if (Krone_Accounting_Profile::mode()==='production' || wp_get_environment_type()!=='local') {
            return self::privateRoot(defined('KRONE_ACCOUNTING_ARCHIVE_ROOT') ? KRONE_ACCOUNTING_ARCHIVE_ROOT : '');
        }
        $root = WP_CONTENT_DIR . '/krone-private-invoices';
        if (!is_dir($root)) {
            if (!wp_mkdir_p($root)) throw new RuntimeException('Das private Rechnungsarchiv kann nicht angelegt werden.');
        }
        $htaccess = $root . '/.htaccess';
        if (!is_file($htaccess)) @file_put_contents($htaccess, "Deny from all\nRequire all denied\n", LOCK_EX);
        if (!is_file($htaccess) || !preg_match('/^\s*Require all denied\s*$/mi',(string)file_get_contents($htaccess))) {
            throw new RuntimeException('Lokaler Archivschutz fehlt.');
        }
        $index = $root . '/index.php';
        if (!is_file($index)) @file_put_contents($index, "<?php // Kein direkter Zugriff.\n", LOCK_EX);
        if (!is_writable($root)) throw new RuntimeException('Das private Rechnungsarchiv ist nicht schreibbar.');
        return realpath($root) ?: $root;
    }

    public static function privateRoot(string $path): string
    {
        $root=$path!=='' ? realpath($path) : false;
        if (!$root || !is_dir($root) || !is_readable($root) || !is_writable($root)) throw new DomainException('Privates Archiv nicht verfügbar.');
        foreach ([ABSPATH,WP_CONTENT_DIR,$_SERVER['DOCUMENT_ROOT'] ?? ''] as $web) {
            if ($web==='' || !realpath($web)) continue;
            $public=rtrim(realpath($web),'/\\').DIRECTORY_SEPARATOR;
            if (stripos($root.DIRECTORY_SEPARATOR,$public)===0 || stripos($public,$root.DIRECTORY_SEPARATOR)===0) {
                throw new DomainException('Archiv muss getrennt vom Webroot liegen.');
            }
        }
        return $root;
    }

    public function directory(string $name): string
    {
        if (!in_array($name,['pending','test','production'],true)) throw new DomainException('Archivbereich ungültig.');
        $root=$this->archiveRoot();
        $dir=$root.DIRECTORY_SEPARATOR.$name;
        if ((!is_dir($dir) && !wp_mkdir_p($dir)) || realpath($dir)!==$dir || !is_writable($dir)) {
            throw new RuntimeException('Unsicheres Archivverzeichnis.');
        }
        return $dir;
    }

    public function check(array $document): array
    {
        global $wpdb;
        $root = $this->archiveRoot();
        $relative = (string) ($document['pdf_relative_path'] ?? '');
        $area=Krone_Accounting_Profile::mode()==='production' && !Krone_Accounting_Profile::sandboxDocument($document) ? 'production' : 'test';
        if (Krone_Accounting_Profile::mode()!=='regression' && (strpos($relative,$area.'/')!==0
            || ($area==='test')!==(strpos($document['invoice_number'] ?? '','TST-')===0))) {
            $relative='';
        }
        $path = $relative !== '' ? $root . '/' . str_replace(['/', '\\'], '/', ltrim($relative, '/')) : '';
        $real = $path !== '' && is_file($path) ? realpath($path) : false;
        $storedHash = strtolower((string) ($document['pdf_sha256'] ?? ''));
        $storedBytes = (int) ($document['pdf_bytes'] ?? 0);
        $calculatedHash = '';
        $calculatedBytes = 0;
        $details = '';

        if ($real === false || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0
            || (Krone_Accounting_Profile::mode()!=='regression' && dirname($real)!==$root.DIRECTORY_SEPARATOR.$area)) {
            $details = 'PDF-Pfad liegt außerhalb des Archivs oder existiert nicht.';
            $result = 'failed';
        } else {
            $calculatedBytes = (int) @filesize($real);
            $calculatedHash = (string) @hash_file('sha256', $real);
            $header = @file_get_contents($real, false, null, 0, 5);
            if ($storedHash === '' || $storedHash !== strtolower((string) $calculatedHash)
                || $storedBytes !== $calculatedBytes || $header !== '%PDF-') {
                $details = 'Hash, Größe oder PDF-Struktur stimmen nicht überein.';
                $result = 'failed';
            } else {
                $result = 'ok';
            }
        }

        $sealed=$wpdb->get_var($wpdb->prepare(
            "SELECT event_message FROM {$wpdb->prefix}krone_invoice_audit WHERE document_id=%d AND event_type='snapshot_sha256' ORDER BY id LIMIT 1",
            $document['id']
        ));
        $bound=!empty(json_decode($document['draft_snapshot'] ?? '{}',true)['recipient_binding']);
        if ($wpdb->last_error || ($bound && $sealed===null) || ($sealed!==null && !hash_equals($sealed,Krone_Invoice_Store::dataHash($document)))) {
            $details='Der Datenhash des archivierten Belegs stimmt nicht überein.';
            $result='failed';
        }
        $table = $wpdb->prefix . 'krone_invoice_integrity_events';
        $wpdb->insert($table, [
            'document_id' => (int) $document['id'],
            'event_type' => 'integrity_check',
            'checked_at' => gmdate('Y-m-d H:i:s'),
            'stored_sha256' => $storedHash,
            'calculated_sha256' => $calculatedHash,
            'stored_bytes' => $storedBytes,
            'calculated_bytes' => $calculatedBytes,
            'result' => $result,
            'details' => $details,
            'checked_by' => get_current_user_id(),
        ]);
        $this->store->audit((int) $document['id'], (int) $document['booking_id'], $result === 'ok' ? 'integrity_ok' : 'integrity_failed', $details);
        return ['result' => $result, 'path' => $real ?: '', 'sha256' => $calculatedHash, 'bytes' => $calculatedBytes, 'details' => $details];
    }

    public function archive(array $document, string $temporaryPdf): array
    {
        $root = $this->archiveRoot();
        $hash = hash_file('sha256', $temporaryPdf);
        $bytes = filesize($temporaryPdf);
        $area=Krone_Accounting_Profile::mode()==='production' && !Krone_Accounting_Profile::sandboxDocument($document) ? 'production' : 'test';
        if (($area==='test') !== (strpos($document['invoice_number'],'TST-')===0)) throw new DomainException('Archivbereich und Nummer widersprechen sich.');
        $relative = $area.'/' . $document['invoice_number'] . '-' . substr($hash, 0, 12) . '.pdf';
        $relative = preg_replace('/[^A-Za-z0-9.\\/_-]/', '-', $relative);
        $this->directory($area);
        $final = $root . '/' . ltrim($relative, '/');
        if (is_file($final)) {
            @unlink($temporaryPdf);
            $existingHash = hash_file('sha256', $final);
            if ($existingHash !== $hash || filesize($final) !== $bytes) throw new RuntimeException('Archivkonflikt beim finalen PDF.');
        } else {
            if (!@rename($temporaryPdf, $final)) throw new RuntimeException('Die PDF-Datei konnte nicht atomar archiviert werden.');
        }
        return ['relative' => $relative, 'sha256' => $hash, 'bytes' => $bytes];
    }
}
