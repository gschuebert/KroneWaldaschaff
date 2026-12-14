<?php

declare(strict_types=1);

abstract class Krone_Invoice_Cronjob_Base extends VBOCronJob
{
    use VBOCronTrackerUnused;

    protected $summary=[];
    abstract protected function runBatch(): bool;

    final protected function execute()
    {
        $kind=static::KIND;
        $dry=(string)$this->cronParameter($kind==='generate'?'dry_run':'test_mode','1');
        $locked=false;
        $recordRun=false;
        $record=['start'=>time(),'status'=>'Läuft'];
        $this->summary=[];
        try {
            if (Krone_Invoice_Automation::generating() || Krone_Invoice_Automation::sending()) throw new DomainException('Verschachtelter Lauf gesperrt.');
            if (Krone_Accounting_Profile::mode()!=='production') Krone_Accounting_Profile::check('cron');
            if ($this->cronId()<=0 || !in_array($dry,['0','1'],true)) throw new DomainException('Instanz oder Betriebsart ungültig.');
            if (Krone_Accounting_Profile::mode()==='production') {
                $job=$this->getData();
                $schedule=$kind==='generate'?'every_15_minutes':'every_5_minutes';
                if (($job->schedule_key ?? '')!==$schedule || wp_timezone()->getName()!=='Europe/Berlin') {
                    throw new DomainException('Zeitplan oder Zeitzone prüfen.');
                }
                if (!wp_doing_cron() || empty($job->published) || !doing_action('vikbooking_cron_krone_'.$kind.'_invoices_'.$this->cronId())) {
                    throw new DomainException('Produktiver Direktaufruf gesperrt.');
                }
            }
            Krone_Invoice_Automation::acquire($dry==='1'?10:0);
            $locked=true;
            Krone_Invoice_Automation::begin($kind);
            Krone_Accounting_Profile::check('cron');
            if (Krone_Accounting_Profile::mode()==='production' && !Krone_Invoice_Automation::scheduled('cron')) {
                throw new DomainException('Eindeutige veröffentlichte Instanz erforderlich.');
            }
            $recordRun=$dry==='0';
            if ($recordRun) update_option('krone_last_'.$kind,$record,false);
            Krone_Invoice_Automation::allowed($kind);
            $ok=$this->runBatch();
            $record['status']=Krone_Invoice_Automation::stopped()?'Zeitbudget erreicht':($ok?'Beendet':'Prüfung erforderlich');
            return $ok;
        } catch (Throwable $e) {
            $reason=$e instanceof DomainException ? $e->getMessage() : 'Technischer Fehler. Laufhistorie prüfen.';
            $record['status']=$reason;
            $this->appendLog($reason);
            return false;
        } finally {
            if ($locked) {
                try {
                    $record['duration']=round(Krone_Invoice_Automation::elapsed(),3);
                    $record+=$this->summary;
                    if ($recordRun) update_option('krone_last_'.$kind,$record,false);
                    $this->appendLog(wp_json_encode($record));
                } finally {
                    Krone_Invoice_Automation::finish();
                    Krone_Invoice_Automation::release();
                }
            }
        }
    }

    protected function cronParameter(string $name, $default = null)
    {
        return Krone_Accounting_Desk::overrides($this->cronId())[$name] ?? $this->params->get($name, $default);
    }

    protected function cronId(): int
    {
        $data = $this->getData();
        return is_object($data) ? (int) ($data->id ?? 0) : 0;
    }
}
