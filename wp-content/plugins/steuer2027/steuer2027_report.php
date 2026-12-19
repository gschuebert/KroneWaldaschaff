<?php
use Steuer2027\Booking;
use Steuer2027\Split;
use function Steuer2027\{money,percent,message};

defined('ABSPATH') || exit;

class VikBookingReportSteuer2027Report extends VikBookingReport
{
    public $defaultKeySort = 'checkout';
    public $defaultKeyOrder = 'ASC';
    public $exportAllowed = 1;

    public function __construct()
    {
        $this->reportFile = basename(__FILE__, '.php');
        $this->reportName = 'Steuer2027 – Buchungen nach Abreise (EUR)';
        parent::__construct();
    }

    public function getName() { return $this->reportName; }
    public function getFileName() { return $this->reportFile; }

    private function dates(): array
    {
        return [
            's27from'=>VikRequest::getString('s27from', wp_date('Y-m-01'), 'request'),
            's27to'=>VikRequest::getString('s27to', wp_date('Y-m-t'), 'request'),
        ];
    }

    public function getFilters()
    {
        $filters = [];
        foreach ($this->dates() as $key=>$value) {
            $filters[] = ['name'=>$key,'type'=>'text','label'=>$key==='s27from'?'Abreise von':'bis',
                'html'=>'<input type="date" name="'.$key.'" value="'.esc_attr($value).'">'];
        }
        return $filters;
    }

    private function cells(array $values): array
    {
        $row = [];
        foreach ($this->cols as $i=>$col) {
            $value = (string)$values[$i];
            if (preg_match('/^\s*[=+@-]/u',$value)) {
                $value = "'".$value;
            }
            $row[] = ['key'=>$col['key'],'value'=>esc_html($value)];
        }
        return $row;
    }

    public function getReportData()
    {
        global $wpdb;
        $this->cols = $this->rows = $this->footerRow = [];
        foreach (['checkout'=>'Abreise','booking'=>'Buchung','invoice'=>'Belegnummern','room'=>'Zimmer Nr.',
            'item'=>'Position / Prüfhinweis','rate'=>'USt.','net'=>'Netto','tax'=>'Steuer','gross'=>'Brutto'] as $key=>$label) {
            $this->cols[] = compact('key','label') + ['sortable'=>0];
        }
        $dates = [];
        foreach ($this->dates() as $date) {
            $day = DateTimeImmutable::createFromFormat('!Y-m-d',$date,wp_timezone());
            if (!$day || $day->format('Y-m-d') !== $date) {
                $this->setError('Abreisedatum prüfen.');
                return false;
            }
            $dates[] = $day;
        }
        if ($dates[0] > $dates[1]) {
            $this->setError('Datumsbereich prüfen.');
            return false;
        }
        $p = $wpdb->prefix.'vikbooking_';
        $orders = $wpdb->get_results($wpdb->prepare("SELECT o.id,o.checkout,o.status,
            (SELECT GROUP_CONCAT(i.number ORDER BY i.id) FROM {$p}invoices i WHERE i.idorder=o.id) AS numbers
            FROM {$p}orders o WHERE o.closure=0 AND o.checkout >= %d AND o.checkout < %d ORDER BY o.checkout,o.id",
            $dates[0]->getTimestamp(),$dates[1]->modify('+1 day')->getTimestamp()));
        if (!$orders) {
            $this->setError($wpdb->last_error ? 'Abfrage fehlgeschlagen.' : 'Keine Abreisen im Zeitraum.');
            return false;
        }
        $totals = [];
        $excluded = 0;
        foreach ($orders as $o) {
            $base = [wp_date('Y-m-d',(int)$o->checkout),$o->id,$o->numbers];
            try {
                $lines = Booking::read((int)$o->id);
            } catch (Throwable $e) {
                $excluded++;
                $this->rows[] = $this->cells([...$base,'','Ausgenommen · '.$o->status.' · '.message($e),'','','','']);
                continue;
            }
            foreach ($lines as $l) {
                $this->rows[] = $this->cells([...$base,$l['room'],$l['label'],percent($l['rate']),
                    money($l['net']),money($l['tax']),money($l['gross'])]);
            }
            foreach (Split::totals($lines) as $rate=>$amounts) {
                foreach ($amounts as $field=>$amount) {
                    $totals[$rate][$field] = ($totals[$rate][$field] ?? 0) + $amount;
                }
            }
        }
        foreach ($totals as $rate=>$t) {
            $this->footerRow[] = $this->cells(['','','','','Summe ausgewertet',percent($rate),money($t['net']),money($t['tax']),money($t['gross'])]);
        }
        $this->footerRow[] = $this->cells(['','','','','Ausgenommene Buchungen · '.$excluded,'','','','']);
        return true;
    }
}
