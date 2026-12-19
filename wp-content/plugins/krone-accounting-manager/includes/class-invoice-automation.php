<?php
declare(strict_types=1);

// Shared execution policy for the two native jobs. No scheduler or background work here.
final class Krone_Invoice_Automation
{
    private static $started;
    private static $kind;
    private static bool $manual=false;

    public static function manual(): bool
    {
        return self::$manual && is_admin() && current_user_can('manage_options');
    }
    private static $stopped=false;
    public const LOCK='krone_invoice_generator_run';

    // Called only behind the independent release checks. No request parameter grants a service role.
    public static function scheduled(string $operation): bool
    {
        global $wpdb;
        if (!wp_doing_cron() || get_current_user_id()!==0 || !self::$kind) return false;
        if ($operation==='issue' && !self::generating()) return false;
        $name='krone_'.self::$kind.'_invoices';
        $ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}vikbooking_cronjobs
            WHERE published=1 AND class_file IN (%s,%s)",$name,$name.'.php'));
        return !$wpdb->last_error && count($ids)===1 && doing_action('vikbooking_cron_'.$name.'_'.$ids[0]);
    }

    public static function sending(): bool
    {
        return self::$kind==='send';
    }

    public static function nativeGuard(): void
    {
        global $wpdb;
        $found=$wpdb->get_var("SELECT id FROM {$wpdb->prefix}vikbooking_cronjobs
            WHERE published=1 AND class_file IN ('invoices_generator','invoices_generator.php') LIMIT 1");
        if ($wpdb->last_error || $found!==null) throw new DomainException('Native Rechnungsautomatik aktiv oder ungeklärt.');
    }

    public static function allowed(string $kind): void
    {
        Krone_Accounting_Profile::check('cron');
        Krone_Accounting_Profile::check($kind==='generate'?'generator':'mail');
        if (get_option('krone_pause_'.$kind,false)) throw new DomainException('Betriebsstopp aktiv.');
        self::nativeGuard();
    }

    public static function acquire(int $wait=0): void
    {
        global $wpdb;
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,%d)',self::LOCK,$wait))!==1) {
            throw new DomainException('Krone-Lauf aktiv oder Sperre nicht verfügbar.');
        }
    }

    public static function release(): void
    {
        global $wpdb;
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',self::LOCK));
    }

    public static function begin(string $kind,bool $manual=false): void
    {
        self::$started=hrtime(true);
        self::$kind=$kind;
        self::$manual=$manual;
        self::$stopped=false;
    }

    public static function finish(): void
    {
        self::$kind=null;
        self::$manual=false;
    }

    public static function generating(): bool
    {
        return self::$kind==='generate';
    }

    public static function elapsed(): float
    {
        return (hrtime(true)-self::$started)/1e9;
    }

    public static function stopped(): bool
    {
        return self::$stopped;
    }

    public static function canStart(): bool
    {
        if (!self::$kind) return true;
        global $wpdb;
        if (!(int)$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)=CONNECTION_ID()',self::LOCK))) {
            throw new DomainException('Laufsperre verloren.');
        }
        self::allowed(self::$kind);
        $elapsed=self::elapsed();
        if (Krone_Accounting_Profile::cliTest()) $elapsed=max(self::elapsed(),(float)apply_filters('krone_test_elapsed',$elapsed));
        if (max($elapsed,self::elapsed())>60-(self::generating()?20:30)) self::$stopped=true;
        return !self::$stopped;
    }

    public static function display(): void
    {
        global $wpdb;
        if (!current_user_can('manage_options')) return;
        echo '<h2>Automatik · '.esc_html(wp_timezone()->getName()).'</h2>';
        foreach (['generate'=>'Rechnungsgenerator','send'=>'Versand'] as $kind=>$label) {
            $name='krone_'.$kind.'_invoices';
            $rows=$wpdb->get_results($wpdb->prepare("SELECT id FROM {$wpdb->prefix}vikbooking_cronjobs
                WHERE published=1 AND class_file IN (%s,%s)",$name,$name.'.php'),ARRAY_A);
            $last=get_option('krone_last_'.$kind,[]);
            $next=count($rows)===1 ? wp_next_scheduled('vikbooking_cron_'.$name.'_'.$rows[0]['id']) : false;
            $date=static fn($ts)=>$ts ? wp_date('d.m.Y H:i:s',$ts,wp_timezone()) : '–';
            $note=!$rows?'Nicht veröffentlicht':(count($rows)>1?'Mehrere Instanzen':(!$next?'Zeitgeber prüfen':''));
            if ($next && $next<time()-60) $note='Überfällig';
            try { self::allowed($kind); } catch (DomainException $e) { $note.=' '.$e->getMessage(); }
            $counts=$last['counts'] ?? [];
            $summary=[];
            foreach (['prepayments'=>'Vorauszahlungen','processed'=>'Geprüft','issued'=>'Erstellt','queued'=>'Eingereiht','accepted_by_mailer'=>'Angenommen',
                'failed'=>'Fehler','blocked'=>'Blockiert','unknown'=>'Unklar'] as $key=>$title) {
                $summary[]=$title.' '.(int)($counts[$key] ?? 0);
            }
            $status=$last['status'] ?? '';
            if ($status==='Läuft' && time()-$last['start']>120) $status='Abbruch prüfen';
            echo '<p><strong>'.esc_html($label).'</strong> · '.esc_html(trim($note).' · Zuletzt '.$date($last['start'] ?? 0)
                .' · '.($last['duration'] ?? '–').' s · '.$status.' · Nächster Lauf '.$date($next))
                .'<br>'.esc_html(implode(' · ',$summary)).'<br>'.esc_html(implode(' · ',$last['reasons'] ?? [])).'</p>';
        }
        $pending=$wpdb->get_results("SELECT status,COUNT(*) n FROM {$wpdb->prefix}krone_invoice_mail_jobs
            WHERE status IN ('failed','unknown','blocked','queued','sending') GROUP BY status",ARRAY_A);
        echo '<p>Versandbestand einschließlich Historie · '.esc_html(implode(' · ',array_map(
            static fn($row)=>$row['status'].' '.(int)$row['n'],$pending))).'</p>';
    }
}
