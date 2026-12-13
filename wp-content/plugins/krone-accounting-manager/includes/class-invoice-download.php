<?php

declare(strict_types=1);

final class Krone_Invoice_Download
{
    private $store;
    private $integrity;

    public function __construct(Krone_Invoice_Store $store, Krone_Invoice_Integrity $integrity)
    {
        $this->store = $store;
        $this->integrity = $integrity;
    }

    public function single(): void
    {
        $this->authorize($_GET, 'krone_invoice_download');
        try {
            [$document, $check] = $this->verified(Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($_GET, 'document_id')));
        } catch (RuntimeException $exception) {
            wp_die(esc_html($exception->getMessage()), '', ['response' => 409]);
        }
        $this->headers('application/pdf', $this->filename($document), (int) $document['pdf_bytes']);
        readfile($check['path']);
        exit;
    }

    public function bulk(): void
    {
        $this->authorize($_POST, 'krone_invoice_zip');
        try {
            $file = $this->buildZip($_POST['documents'] ?? null, Krone_Invoice_Archive::input($_POST, 'scope'));
        } catch (RuntimeException $exception) {
            wp_die(esc_html($exception->getMessage()), '', ['response' => 409, 'back_link' => true]);
        }
        try {
            $this->headers('application/zip', 'krone-rechnungen.zip', (int) filesize($file));
            readfile($file);
        } finally {
            unlink($file);
        }
        exit;
    }

    public function buildZip($selection, string $scope): string
    {
        Krone_Accounting_Profile::check('archive');
        if (!is_array($selection) || !$selection || count($selection) > 100 || !isset(Krone_Invoice_Archive::SCOPES[$scope])) {
            throw new RuntimeException('Bitte wählen Sie 1 bis 100 Belege aus einem Archivbereich aus.');
        }
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('ZIP-Downloads benötigen die PHP-Erweiterung zip.');
        }
        $file = $this->temporaryFile();
        $zip = new ZipArchive();
        $complete = false;
        try {
            if ($zip->open($file, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Die ZIP-Datei konnte nicht geöffnet werden.');
            }
            $remaining = 32 * 1024 * 1024;
            $seen = [];
            foreach ($selection as $rawId) {
                $id = is_string($rawId) ? Krone_Invoice_Archive::id($rawId) : 0;
                if (!$id || isset($seen[$id])) {
                    throw new RuntimeException('Die Auswahl enthält eine ungültige oder doppelte Beleg-ID.');
                }
                $seen[$id] = true;
                [$document, $check] = $this->verified($id, $scope);
                $size = (int) $document['pdf_bytes'];
                if ($size > $remaining) {
                    throw new RuntimeException('Die Auswahl überschreitet 32 MiB. Bitte wählen Sie weniger PDFs aus.');
                }
                $bytes = @file_get_contents($check['path'], false, null, 0, $size + 1);
                if ($bytes === false || strlen($bytes) !== $size || !hash_equals($check['sha256'], hash('sha256', $bytes))) {
                    throw new RuntimeException('Die PDF-Datei hat sich während des Downloads geändert. Beleg-ID ' . $id);
                }
                if (!$zip->addFromString($id . '-' . $this->filename($document), $bytes)) {
                    throw new RuntimeException('Die PDF-Datei konnte nicht in das ZIP übernommen werden. Beleg-ID ' . $id);
                }
                $remaining -= $size;
            }
            $complete = $zip->close();
            if (!$complete) {
                throw new RuntimeException('Die ZIP-Datei konnte nicht fertiggestellt werden.');
            }
            return $file;
        } finally {
            if (!$complete) {
                unset($zip);
                @unlink($file);
            }
        }
    }

    private function temporaryFile(): string
    {
        $roots = array_filter(array_map('realpath', array_filter([
            ABSPATH, WP_CONTENT_DIR, $_SERVER['DOCUMENT_ROOT'] ?? '',
        ])));
        $directories = [get_temp_dir(), sys_get_temp_dir(), getenv('TEMP'), getenv('TMP')];
        if (wp_get_environment_type() === 'local') {
            $directories[] = dirname(rtrim(ABSPATH, '/\\'));
        }
        foreach (array_unique(array_filter($directories)) as $candidate) {
            $directory = realpath($candidate);
            if ($directory === false || !is_writable($directory)) {
                continue;
            }
            foreach ($roots as $root) {
                if (stripos($directory . DIRECTORY_SEPARATOR, rtrim($root, '/\\') . DIRECTORY_SEPARATOR) === 0) {
                    continue 2;
                }
            }
            $file = @tempnam($directory, 'krone-zip-');
            if ($file !== false && realpath(dirname($file)) === $directory) {
                register_shutdown_function(static function () use ($file): void {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                });
                return $file;
            }
            if ($file !== false) {
                @unlink($file);
            }
        }
        throw new RuntimeException('Die ZIP-Datei benötigt ein schreibbares temporäres Verzeichnis außerhalb des Webroots.');
    }

    private function verified(int $id, string $scope = ''): array
    {
        if (!current_user_can('manage_options')) {
            throw new RuntimeException('Keine Berechtigung für Beleg-ID ' . $id);
        }
        $document = $id ? $this->store->byId($id) : null;
        if (!$document || $document['status'] !== 'issued') {
            throw new RuntimeException('Der Beleg wurde nicht gefunden oder ist nicht ausgestellt. Beleg-ID ' . $id);
        }
        if ($scope !== '' && Krone_Invoice_Archive::isTest($document) !== ($scope === 'test')) {
            throw new RuntimeException('Der Beleg gehört zu einem anderen Archivbereich. Beleg-ID ' . $id);
        }
        $check = $this->integrity->check($document);
        if ($check['result'] !== 'ok') {
            throw new RuntimeException($check['details'] . ' Beleg-ID ' . $id);
        }
        return [$document, $check];
    }

    private function authorize(array $source, string $action): void
    {
        if (Krone_Accounting_Profile::reason('archive') !== '' || !wp_verify_nonce(Krone_Invoice_Archive::input($source, '_wpnonce'), $action)) {
            wp_die('Keine Berechtigung oder ungültiger Sicherheitsnonce.', '', ['response' => 403]);
        }
    }

    private function filename(array $document): string
    {
        return sanitize_file_name($document['invoice_number']) . '.pdf';
    }

    private function headers(string $type, string $filename, int $size): void
    {
        while (ob_get_level() && ob_end_clean()) {
        }
        nocache_headers();
        header('Content-Type: ' . $type);
        header('Content-Disposition: attachment; filename="' . str_replace(['"', "\\"], '-', $filename) . '"');
        header('Content-Length: ' . $size);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
    }
}
