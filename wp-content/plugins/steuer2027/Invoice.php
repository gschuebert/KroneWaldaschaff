<?php
declare(strict_types=1);

namespace Steuer2027;


final class Invoice
{
    // At the last heading the four replaceable tokens are already in
    // loadInvoiceTmpl's buffer. VikBooking still supplies the gross total.
    private const TOKENS = ['{invoice_products_descriptions}', '{invoice_tax_summary}', '{invoice_totalnet}', '{invoice_totaltax}'];
    private static bool $busy = false;
    private static array $applied = [];

    // Check the actual result when VikBooking records a generated invoice.
    public static function checkHistory($event): void
    {
        $id = (int)($event->idorder ?? 0);
        if (!$id || ($event->type ?? '') !== 'BI') {
            return;
        }
        $used = isset(self::$applied[$id]);
        unset(self::$applied[$id]);
        try {
            if (!$used) {
                try {
                    $lines = Booking::read($id);
                    $used = count($lines) === count(array_unique(array_column($lines, 'room')));
                } catch (\Throwable $error) {
                    // Unknown booking data must not be reported as a successful split.
                }
            }
            if (!$used) {
                update_option('steuer2027_last_unverified', $id, false);
            } elseif ((int)get_option('steuer2027_last_unverified') === $id) {
                delete_option('steuer2027_last_unverified');
            }
        } catch (\Throwable $error) {
            error_log('Steuer2027: PDF-Prüfhinweis konnte nicht gespeichert werden.');
        }
    }

    public static function compatible(string $source): bool
    {
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT,T_DOC_COMMENT],true)) {
                $source = str_replace($token[1], '', $source);
            }
        }
        $end = strpos($source, 'VBOINVCOLGRANDTOTAL');
        if ($end === false || !str_contains(substr($source,$end), '{invoice_grandtotal}')) {
            return false;
        }
        foreach (self::TOKENS as $token) {
            if (substr_count($source,$token) !== 1 || strpos($source,$token) >= $end) {
                return false;
            }
        }
        return true;
    }

    public static function heading($translation, $original)
    {
        if ($original !== 'Grand Total' || self::$busy || !ob_get_level()) {
            return $translation;
        }
        self::$busy = true;
        try {
            $trace = debug_backtrace(0, 18);
            foreach ($trace as $index=>$frame) {
                if (($frame['function'] ?? '') !== 'loadInvoiceTmpl'
                    || ($trace[$index-1]['function'] ?? '') !== 'include'
                    || basename($trace[$index-2]['file'] ?? '') !== 'invoice_tmpl.php'
                    || ($trace[$index-2]['args'][0] ?? '') !== 'VBOINVCOLGRANDTOTAL'
                    || strcasecmp($frame['class'] ?? '', 'VikBooking') !== 0) {
                    continue;
                }
                $id = (int)($frame['args'][0]['id'] ?? 0);
                $buffer = ob_get_status();
                if (!$id || ($buffer['name'] ?? '') !== 'default output handler'
                    || !($buffer['flags'] & PHP_OUTPUT_HANDLER_CLEANABLE)) {
                    break;
                }
                $html = ob_get_contents();
                if (!is_string($html) || !str_contains($html,'{invoice_number}')
                    || !str_contains($html,'{invoice_products_descriptions}')) {
                    break;
                }
                $result = self::render($html,$id);
                if ($html !== $result && ob_get_contents() === $html && ob_clean()) {
                    echo $result;
                    self::$applied[$id] = true;
                }
                break;
            }
        } catch (\Throwable $e) {
            // Leave native rendering intact even if the integration is unavailable.
            error_log('Steuer2027: VikBooking-Rechnungsvorlage konnte nicht aufgeteilt werden.');
        } finally {
            self::$busy = false;
        }
        return $translation;
    }

    public static function render(string $html, int $id): string
    {
        $tokens = self::TOKENS;
        foreach ($tokens as $token) {
            if (substr_count($html,$token) !== 1) {
                return $html;
            }
        }
        try {
            $lines = Booking::read($id);
        } catch (\Throwable $e) {
            return $html;
        }
        if (count($lines) === count(array_unique(array_column($lines, 'room')))) {
            return $html;
        }
        $items = $taxes = '';
        foreach ($lines as $l) {
            $label = str_replace(['{','}'],['&#123;','&#125;'],esc_html($l['label']));
            $items .= '<tr><td width="40%">Zimmer '.$l['room'].' · '.$label.' ('.percent($l['rate']).')</td>';
            foreach (['net','tax','gross'] as $key) {
                $items .= '<td width="20%" align="right">'.money($l[$key]).' EUR</td>';
            }
            $items .= '</tr>';
        }
        foreach (Split::totals($lines) as $rate=>$total) {
            $taxes .= '<tr><td width="40%">USt.</td><td width="30%" align="right">'.percent($rate)
                .'</td><td width="30%" align="right">'.money($total['tax']).' EUR</td></tr>';
        }
        $values = [$items,$taxes];
        foreach (['net','tax'] as $key) {
            $values[] = money(array_sum(array_column($lines,$key))).' EUR';
        }
        return strtr($html,array_combine($tokens,$values));
    }
}
