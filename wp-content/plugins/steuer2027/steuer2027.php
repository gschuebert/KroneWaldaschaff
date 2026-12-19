<?php
/**
 * Plugin Name: Steuer2027
 * Description: Steueraufteilung für inkludiertes Frühstück in VikBooking. Buchungsansicht und PMS-Prüfbericht.
 * Version: 0.3.0
 * Requires PHP: 8.1
 */

declare(strict_types=1);

namespace Steuer2027;

defined('ABSPATH') || exit;
require_once __DIR__.'/Split.php';
require_once __DIR__.'/Booking.php';
require_once __DIR__.'/Invoice.php';

function money(int $value): string
{
    return number_format($value / 100, 2, ',', '');
}

function percent(int $rate): string
{
    return rtrim(rtrim(number_format($rate / 1000, 3, ',', ''), '0'), ',').' %';
}

function message(\Throwable $error): string
{
    return $error instanceof \DomainException ? $error->getMessage() : 'Berechnung nicht verfügbar. VikBooking-Daten prüfen.';
}

add_action('vikbooking_after_save_booking_history', [Invoice::class,'checkHistory']);
add_filter('gettext_vikbooking', [Invoice::class,'heading'], 10, 2);

add_action('admin_notices', static function (): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    $path = (defined('VBO_SITE_PATH') ? VBO_SITE_PATH : WP_PLUGIN_DIR.'/vikbooking/site').'/helpers/invoices/invoice_tmpl.php';
    $source = is_readable($path) ? file_get_contents($path) : '';
    $warning = '';
    if (!$source || !Invoice::compatible($source)) {
        $warning = 'VikBooking-Rechnungsvorlage nicht erkannt. PDF-Aufteilung prüfen.';
    } elseif (str_contains($source,'$steuer2027Active')) {
        $warning = 'Die frühere Vorlagenanpassung ist noch vorhanden. Bitte die ursprüngliche VikBooking-Vorlage wiederherstellen.';
    } else {
        try {
            Booking::rates((array)get_option(Booking::CONFIG, []));
        } catch (\Throwable $e) {
            $warning = 'Bitte unter Einstellungen → Steuer2027 beide Frühstücksoptionen prüfen und speichern.';
        }
    }
    $unverified = (int)get_option('steuer2027_last_unverified');
    if ($unverified) {
        $warning .= ' Letzte ungeprüfte Rechnung für Buchung #'.$unverified.'. PDF und Frühstücksaufteilung kontrollieren.';
    }
    if ($warning !== '') {
        echo '<div class="notice notice-warning"><p>Steuer2027 · '.esc_html($warning).'</p></div>';
    }
});

add_action('admin_menu', static function (): void {
    add_options_page('Steuer2027','Steuer2027','manage_options','steuer2027',__NAMESPACE__.'\settings');
});

function settings(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }
    echo '<div class="wrap"><h1>Steuer2027</h1>';
    if (!defined('VIKBOOKINGVERSION') && !class_exists('VikBooking')) {
        echo '<p>Bitte VikBooking aktivieren.</p></div>';
        return;
    }
    try {
        $all = Booking::options();
        if (isset($_POST['steuer2027_save'])) {
            check_admin_referer('steuer2027_save');
            $ids = [absint($_POST['food'] ?? 0), absint($_POST['drink'] ?? 0)];
            Booking::rates($ids);
            update_option(Booking::CONFIG, $ids, false);
            if (get_option(Booking::CONFIG) !== $ids) {
                throw new \DomainException('Auswahl konnte nicht gespeichert werden.');
            }
            echo '<div class="notice notice-success"><p>Auswahl für neue Buchungen gespeichert.</p></div>';
        }
    } catch (\Throwable $e) {
        echo '<div class="notice notice-error"><p>'.esc_html(message($e)).'</p></div>';
    }
    $ids = get_option(Booking::CONFIG, []);
    echo '<p>Die Optionen bestimmen die Anteile im Zimmerpreis. Es wird nichts hinzugebucht.</p><form method="post">';
    wp_nonce_field('steuer2027_save');
    foreach (['food','drink'] as $i=>$field) {
        echo '<p><label>'.($i ? 'Frühstück Getränke' : 'Frühstück Speisen').'<br><select required name="'.$field.'"><option value="">Option auswählen</option>';
        foreach ($all ?? [] as $o) {
            echo '<option value="'.(int)$o['id'].'" '.selected($ids[$i] ?? 0,$o['id'],false).'>'
                .esc_html($o['name'].' · '.number_format((float)$o['cost'],2,',','.').' € · '.($o['aliq'] ?? '?').' %').'</option>';
        }
        echo '</select></label></p>';
    }
    submit_button('Auswahl speichern','primary','steuer2027_save');
    echo '</form><p>Preise je Erwachsenem und Nacht. Unter VikBooking → PMS → Berichte findest du den Prüfbericht nach Abreisedatum.</p>';
    echo '<p>Steuer2027 übernimmt die Aufteilung bei der PDF-Erstellung. Bei unklaren Fällen bleibt die native Darstellung erhalten. Prüfbericht beachten.</p></div>';
}

add_filter('vikbooking_load_pms_reports', static function ($paths): array {
    $paths = (array)$paths;
    $paths[] = __DIR__.'/steuer2027_report.php';
    return $paths;
});

add_filter('display_view_vik_booking_editorder_sidebar', static function ($forms,$view) {
    $id = (int)($view->row['id'] ?? 0);
    if (!$id || !is_admin()) {
        return $forms;
    }
    try {
        $lines = Booking::read($id);
        $html = '<table class="widefat striped"><thead><tr><th>Leistung</th><th>USt.</th><th>Steuer</th><th>Brutto</th></tr></thead><tbody>';
        foreach ($lines as $item) {
            $html .= '<tr><td>'.esc_html($item['room'].' · '.$item['label']).'</td><td>'.percent($item['rate'])
                .'</td><td>'.money($item['tax']).' €</td><td>'.money($item['gross']).' €</td></tr>';
        }
        $html .= '</tbody></table><p>Gesamt '.money(array_sum(array_column($lines,'gross'))).' € · Kontrollrechnung</p>';
    } catch (\Throwable $e) {
        $html = '<p>'.esc_html(message($e)).'</p>';
    }
    if (is_string($forms)) {
        $forms = ['VBO_CUSTOM_FIELDSET'=>$forms];
    }
    return (array)$forms + ['Steuer2027'=>$html];
},10,2);

add_action('vikbooking_after_save_booking_history', [Booking::class,'remember'],10,1);
