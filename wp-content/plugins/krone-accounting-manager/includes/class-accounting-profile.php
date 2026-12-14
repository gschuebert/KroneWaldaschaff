<?php

declare(strict_types=1);

require_once __DIR__.'/class-invoice-automation.php';

final class Krone_Accounting_Profile
{
    // Independent deployment gates. No local option can open them.
    private const RELEASE = ['issue'=>false,'mail'=>false,'cron'=>false];

    public static function mode(): string
    {
        if (self::name()==='production') return 'production';
        if (self::name()==='regression' && self::cliTest()) return 'regression';
        return self::name()==='krone' ? 'local' : 'invalid';
    }

    public static function productionReason(string $operation): string
    {
        if (empty(self::RELEASE[$operation])) return 'Produktivfreigabe gesperrt · '.$operation;
        if (self::mode()!=='production' || wp_get_environment_type()!=='production' || self::cliTest()
            || defined('KRONE_ACCOUNTING_ISOLATED_TEST')
            || (!current_user_can('manage_options') && !Krone_Invoice_Automation::scheduled($operation))) {
            return 'Produktionsumgebung oder Berechtigung fehlt.';
        }
        return implode(' · ', Krone_Production::checks(Krone_Production::plan(), Krone_Production::native(),
            (new Krone_Accounting_Rules())->state()));
    }
    private const LOCAL = ['settings', 'invoice', 'correction', 'generator', 'mail', 'cron'];
    private const DEPENDENCIES = [
        'generator' => ['invoice'], 'correction' => ['invoice'],
        'deposit' => ['invoice', 'correction'], 'final' => ['deposit'], 'advance_payment' => ['deposit'],
    ];
    private const TEST = ['deposit', 'final', 'advance_payment', 'archive_fixture'];
    private const JOBS = ['cron', 'generator', 'invoice', 'mail'];

    public static function cliTest(): bool
    {
        return PHP_SAPI === 'cli'
            && getenv('KRONE_ACCOUNTING_CLI_TEST') === '1';
    }

    public static function name(): string
    {
        $cli = self::cliTest() ? getenv('KRONE_ACCOUNTING_TEST_PROFILE') : false;
        if (defined('KRONE_ACCOUNTING_PROFILE') && $cli !== false && $cli !== KRONE_ACCOUNTING_PROFILE) return 'invalid';
        $profile = defined('KRONE_ACCOUNTING_PROFILE') ? KRONE_ACCOUNTING_PROFILE : ($cli === false ? 'krone' : $cli);
        return is_string($profile) ? $profile : 'invalid';
    }

    // Only the isolated CLI regression harness may request the extended profile.
    public static function reason(string $action): string
    {
        if (!function_exists('current_user_can')) return 'WordPress fehlt.';
        $admin = current_user_can('manage_options');
        if ($action === 'archive') return $admin ? '' : 'Keine Archivberechtigung.';
        if (self::mode()==='production') {
            if (!$admin && $action==='correction') return 'Keine automatische Korrektur.';
            $operation=['invoice'=>'issue','correction'=>'issue','generator'=>'issue','mail'=>'mail','cron'=>'cron'][$action] ?? '';
            return $operation ? self::productionReason($operation) : 'Produktivaktion gesperrt.';
        }
        if (!function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local'
            || (defined('WP_ENVIRONMENT_TYPE') && WP_ENVIRONMENT_TYPE !== 'local')) {
            return 'Nur LocalWP, keine Produktionsfreigabe.';
        }
        if (!defined('DISABLE_WP_CRON') || DISABLE_WP_CRON !== true
            || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST !== true) {
            return 'Lokale Isolation fehlt oder WP-Cron ist aktiv.';
        }
        $test = self::name() === 'regression' && self::cliTest();
        if (!$test && self::name() !== 'krone') return 'Profil unbekannt oder Testkontext fehlt.';
        if (!in_array($action, self::LOCAL, true) && !($test && in_array($action, self::TEST, true))) {
            return 'Aktion im Betriebsprofil gesperrt.';
        }
        foreach (self::DEPENDENCIES[$action] ?? [] as $required) {
            $reason = self::reason($required);
            if ($reason !== '') return $reason;
        }
        if ($admin) return '';
        // No role grants. Neither a submitted actor ID nor a cron URL authenticates a service.
        if (get_current_user_id() === 0 && self::cliTest()
            && in_array($action, self::JOBS, true)) return '';
        if (current_user_can('krone_reception')) return 'Rezeption hat noch keine Freigabe.';
        if (current_user_can('krone_accounting')) return 'Buchhaltung hat noch keine Freigabe.';
        return 'Keine lokale Freigabe für diese Rolle oder diesen Dienst.';
    }

    public static function check(string $action): void
    {
        $reason = self::reason($action);
        if ($reason !== '') throw new DomainException($reason);
    }

    public static function document(array $document): void
    {
        $type = $document['document_type'] ?? '';
        if (!in_array($type, ['invoice', 'cancellation', 'replacement', 'deposit', 'final'], true)) {
            throw new DomainException('Unbekannte Belegart.');
        }
        self::check('mail');
        if (in_array($type, self::TEST, true)) self::check($type);
    }

    public static function standardBlock(Krone_Invoice_Store $store, int $bookingId): string
    {
        self::check('invoice');
        return $store->correctionBlockReason($bookingId);
    }

    public static function display(): void
    {
        $reason = self::reason('invoice');
        echo '<div class="notice notice-info inline"><p><strong>Profil ' . esc_html(self::name())
            . '</strong> · Betriebsart ' . esc_html(wp_get_environment_type()) . ' · Produktion gesperrt</p>';
        echo '<p>Archiv und historische Downloads für Berechtigte. ';
        if ($reason !== '') {
            echo 'Bearbeitung gesperrt. ' . esc_html($reason);
        } else {
            echo 'Lokal vorgesehen sind Frühstücksaufteilung, Zahlungs- und Rückflussprüfung mit Testnachweisen, Standardrechnung, Vollstorno, Ersatz, Vorlagen, Generator, Testversand und beide Jobs. Keine Auszahlung.';
        }
        echo '</p><p>Deaktiviert: Teil- und Differenzkorrekturen';
        if (self::reason('deposit') !== '') echo ', Teilzahlungsplanung, Anzahlungs- und Schlussrechnungen';
        echo '.</p></div>';
    }
}
