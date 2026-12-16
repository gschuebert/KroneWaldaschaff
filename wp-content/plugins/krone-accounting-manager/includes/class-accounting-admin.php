<?php

declare(strict_types=1);

final class Krone_Accounting_Admin
{
    private $rules;

    public function __construct(Krone_Accounting_Rules $rules)
    {
        $this->rules = $rules;
    }

    public function register(): void
    {
        add_menu_page('Krone Accounting Manager', 'Krone Accounting', 'manage_options', 'krone-accounting', [$this, 'render'], 'dashicons-calculator');
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Keine Berechtigung.', '', ['response' => 403]);
        }
        $desk=class_exists('Krone_Accounting_Desk') && (Krone_Accounting_Profile::live() || Krone_Accounting_Profile::mode()==='local');
        $page=$_GET['page'] ?? '';
        if ($desk && $page==='krone-accounting' && empty($_POST)) {
            Krone_Accounting_Desk::screen();
            return;
        }
        if (!$desk) Krone_Accounting_Profile::display();
        $input = [];
        $draft = null;
        $refund = null;
        $message = '';
        $error = '';
        $action = '';
        if (isset($_POST['krone_accounting_action'])) {
            check_admin_referer('krone_accounting_admin');
            $input = array_map(static function ($value): string {
                return is_string($value) ? sanitize_text_field(wp_unslash($value)) : '';
            }, $_POST);
            $action = $input['krone_accounting_action'];
            try {
                if ($action === 'plan') {
                    Krone_Production::save($input);
                    $message = Krone_Accounting_Profile::live() ? 'Produktionsdaten gespeichert.' : 'Planungsentwurf gespeichert. Produktion bleibt gesperrt.';
                } elseif ($action === 'save') {
                    $this->rules->save($input);
                    $message = Krone_Accounting_Profile::live()
                        ? 'Regelstand gespeichert. Die Ausstellerdaten stehen im Formular und wurden noch nicht übernommen.'
                        : 'Regelstand gespeichert.';
                } elseif ($action === 'preview') {
                    $draft = $this->preview($input);
                } elseif (in_array($action, ['refund','decision','refund_view'], true)) {
                    Krone_Invoice_Correction_Case::authorize();
                    $id = (int) ($input['booking_id'] ?? 0);
                    $refund = Krone_Refund_Review::state($id);
                    if ($action !== 'refund_view') {
                        $input['rule'] = $action === 'decision' ? (($input['decision'] ?? '') ?: 'blocked') : '';
                        $input['evidence'] = $input['rule_evidence'] ?? '';
                        $refund = Krone_Refund_Review::save($id,$input);
                    }
                } elseif ($action === 'payment') {
                    $draft = Krone_Payment_Review::review((int) ($input['booking_id'] ?? 0), $input);
                    $draft['test_mode'] = !Krone_Accounting_Profile::live();
                } elseif ($action === 'booking') {
                    $draft = (new Krone_Accounting_Booking_Draft())->read((int) ($input['booking_id'] ?? 0), $this->rules);
                    $draft['test_mode'] = (bool) $this->rules->state()['test_mode'];
                }
            } catch (DomainException $exception) {
                $error = $exception->getMessage();
            }
        }

        $booking=$desk && $page==='krone-payments'?absint($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0):0;
        if ($booking && !$draft && !$refund) {
            try {
                global $wpdb;
                if (!empty($_GET['refund']) || in_array($action,['refund','decision','refund_view'],true)
                    || $wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}vikbooking_orders WHERE id=%d",$booking))==='cancelled') {
                    $refund=Krone_Refund_Review::state($booking);
                }
                else {
                    $draft=(new Krone_Accounting_Booking_Draft())->read($booking,$this->rules);
                    $draft['test_mode']=!Krone_Accounting_Profile::live();
                }
            } catch (DomainException $e) { $error=$error ?: $e->getMessage(); }
        }
        echo '<div class="wrap ka-wrap"><h1>'.($booking?'Buchung #'.$booking:($desk?'Einstellungen':'Krone Accounting Manager')).'</h1>';
        if ($desk) Krone_Accounting_Desk::nav();
        if ($error !== '') {
            echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
        }
        if ($message !== '') {
            echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p></div>';
        }
        if ($booking) {
            echo '<a href="'.esc_url(Krone_Accounting_Desk::booking($booking)).'">← Zurück zur VikBooking-Buchung</a>';
            echo Krone_Accounting_Desk::panel($booking);
            if ($refund) Krone_Refund_Review::form($refund);
            if ($draft) {
                $this->renderDraft($draft);
                if (!empty($draft['payment_review']['approved']) && !(new Krone_Invoice_Store())->findByBooking($booking)
                    && !Krone_Production::nativeConflict($booking)) {
                    echo '<form method="post" action="'.esc_url(Krone_Accounting_Desk::link('krone-invoices')).'">';
                    wp_nonce_field('krone_invoice_issue');
                    echo '<input type="hidden" name="booking_id" value="'.$booking.'"><input type="hidden" name="revision" value="'.esc_attr($draft['booking_revision']).'">
                        <button class="button button-primary" name="krone_invoice_issue" value="1">Rechnung erstellen</button></form>';
                }
            }
            echo '</div>';
            return;
        }
        if ($desk && Krone_Accounting_Profile::live()) {
            echo '<p><a class="button" href="'.esc_url(Krone_Accounting_Desk::link('krone-email-templates')).'">E-Mail-Vorlagen</a></p>';
        }
        if ($desk && !Krone_Accounting_Profile::live()) {
            echo '<p><a class="button" href="'.esc_url(Krone_Accounting_Desk::link('krone-email-templates')).'">E-Mail-Vorlagen · Deutsch und Englisch</a></p>';
            echo '<p><a class="button" href="admin.php?page=vikbooking&amp;task=config">Unternehmensdaten und Rechnungsdesign in VikBooking</a> <a class="button" href="'.esc_url(home_url('/krone-testbuchung/')).'">Testbuchung öffnen</a></p>';
            echo '<p>Testbetrieb · TST / TST-STORNO / TST-ERSATZ · kontrollierter Testversand. Logo und Rechnungskopf stammen aus VikBooking.</p><details><summary>Betriebsmodus und technische Einstellungen</summary>';
            Krone_Accounting_Profile::display();
            echo '</details>';
        }
        if (Krone_Accounting_Profile::live()) {
            $submitted=in_array($action,['save','plan'],true) && ($action==='save' || $error!=='');
            $values=$submitted ? $input+['test_mode'=>''] : [];
            echo '<form method="post">';
            wp_nonce_field('krone_accounting_admin');
            echo '<p>Beide Abschnitte ausfüllen und unten gemeinsam bestätigen. Für den Produktivbetrieb den Testmodus ausschalten.</p>';
            $this->renderRules($values,true);
            Krone_Production::display($this->rules,$values);
            echo '</form>';
        } else {
            if (defined('KRONE_ACCOUNTING_VERSION')) Krone_Production::display($this->rules);
            $this->renderRules($action === 'save' ? $input : []);
        }
        $this->renderPreview($action === 'preview' ? $input : []);
        echo '<h2>Vorhandene Buchung prüfen</h2><form method="post">';
        wp_nonce_field('krone_accounting_admin');
        echo '<input type="hidden" name="krone_accounting_action" value="booking"><table class="form-table"><tbody>';
        $this->input('booking_id', 'Interne VikBooking-Buchungsnummer', $action === 'booking' ? ($input['booking_id'] ?? '') : '', 'number');
        echo '</tbody></table>';
        submit_button('Buchungsentwurf berechnen', 'secondary');
        echo '<button class="button" name="krone_accounting_action" value="refund_view">Storno und Rückfluss prüfen</button>';
        echo '</form>';
        if ($refund) Krone_Refund_Review::form($refund);
        if ($draft !== null) {
            $this->renderDraft($draft);
        }
        echo '</div>';
    }

    private function renderRules(array $input,bool $combined=false): void
    {
        $state = $this->rules->state();
        $latest = end($state['versions']) ?: [];
        $input += [
            'food_price' => isset($latest['components'][0]) ? $this->amount($latest['components'][0]['unit_cents']) : '7,00',
            'drink_price' => isset($latest['components'][1]) ? $this->amount($latest['components'][1]['unit_cents']) : '3,00',
            'version' => $latest['version'] ?? '1',
            'valid_from' => $latest['valid_from'] ?? wp_date('Y-m-d'),
        ];
        $taxes = $this->rules->taxChoices();
        echo '<h2>Aufteilungsregeln</h2>';
        if (!$combined) {
            echo '<form method="post">';
            wp_nonce_field('krone_accounting_admin');
            echo '<input type="hidden" name="krone_accounting_action" value="save">';
        }
        echo '<table class="form-table"><tbody>';
        $this->input('food_price', 'Speisen brutto je Person und Nacht', $input['food_price']);
        $this->input('drink_price', 'Getränke brutto je Person und Nacht', $input['drink_price']);
        foreach (['room' => 'Unterkunft', 'food' => 'Speisen', 'drink' => 'Getränke'] as $key => $label) {
            $field = $key . '_tax';
            $selected = $input[$field] ?? ($latest['tax_ids'][$key] ?? 0);
            echo '<tr><th scope="row"><label for="' . esc_attr($field) . '">Steuerzuordnung ' . esc_html($label) . '</label></th><td>';
            echo '<select required id="' . esc_attr($field) . '" name="' . esc_attr($field) . '"><option value="">Auswählen</option>';
            foreach ($taxes as $tax) {
                echo '<option value="' . (int) $tax['id'] . '"' . selected($selected, $tax['id'], false) . '>'
                    . esc_html($tax['name'] . ' (' . $tax['aliq'] . ' %)') . '</option>';
            }
            echo '</select></td></tr>';
        }
        $this->input('version', 'Regelversion', $input['version']);
        $this->input('valid_from', 'Gültig ab', $input['valid_from'], 'date');
        echo '<tr><th scope="row">Testmodus</th><td><label><input type="checkbox" name="test_mode" value="1"'
            . checked($input['test_mode'] ?? ($state['test_mode'] ? '1' : ''), '1', false)
            . '> Vorschau als Testentwurf kennzeichnen</label><p class="description">Für den Produktivbetrieb deaktivieren und den Regelstand speichern.</p></td></tr>';
        echo '</tbody></table>';
        if ($combined) {
            echo '<button type="submit" formnovalidate class="button" name="krone_accounting_action" value="save">Nur Regelstand speichern</button>';
        } else {
            submit_button('Regelstand speichern');
            echo '</form>';
        }
        if ($state['versions']) {
            $labels = array_map(static function ($rule): string {
                return $rule['version'] . ' ab ' . $rule['valid_from'];
            }, $state['versions']);
            echo '<p>Gespeicherte Regelstände: ' . esc_html(implode(', ', $labels)) . '</p>';
        }
    }

    private function renderPreview(array $input): void
    {
        $input += ['gross' => '70,00', 'guests' => '1', 'nights' => '1', 'service_date' => wp_date('Y-m-d'), 'tariff_id' => ''];
        echo '<h2>Berechnungsvorschau</h2><form method="post">';
        wp_nonce_field('krone_accounting_admin');
        echo '<input type="hidden" name="krone_accounting_action" value="preview"><table class="form-table"><tbody>';
        echo '<tr><th scope="row"><label for="tariff_id">VikBooking-Rate-Plan</label></th><td><select required name="tariff_id" id="tariff_id"><option value="">Auswählen</option>';
        foreach ($this->rules->tariffChoices() as $id => $tariff) {
            echo '<option value="' . (int) $id . '"' . selected($input['tariff_id'], $id, false) . '>'
                . esc_html($tariff['name'] . ' (ID ' . $tariff['id'] . ')') . '</option>';
        }
        echo '</select></td></tr>';
        $this->input('gross', 'Zimmerpreis brutto für den gesamten Aufenthalt', $input['gross']);
        $this->input('guests', 'Anzahl Erwachsene', $input['guests'], 'number');
        $this->input('nights', 'Übernachtungen', $input['nights'], 'number');
        $this->input('service_date', 'Leistungsbeginn', $input['service_date'], 'date');
        echo '</tbody></table>';
        submit_button('Vorschau berechnen', 'secondary');
        echo '</form>';
    }

    private function preview(array $input): array
    {
        $tariff = (int) ($input['tariff_id'] ?? 0);
        $start = $input['service_date'] ?? '';
        $rule = $this->rules->effective($start);
        $guests = filter_var($input['guests'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        $nights = filter_var($input['nights'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 366]]);
        if (!$guests || !$nights || !isset($this->rules->tariffChoices()[$tariff])) {
            throw new DomainException('Bitte einen gültigen Tarif, eine Personenanzahl und die Übernachtungen angeben.');
        }
        if (!class_exists('Krone_Breakfast_Recognition')) {
            throw new DomainException('Die gemeinsame Frühstückserkennung ist nicht verfügbar. Für die Vorschau wird der aktive Krone Breakfast Manager benötigt.');
        }
        $checkin = new DateTimeImmutable($start, wp_timezone());
        $checkout = $checkin->modify('+' . $nights . ' days');
        $recognition = (new Krone_Breakfast_Recognition())->resolve([
            'idtar' => $tariff, 'adults' => $guests,
            'checkin' => $checkin->getTimestamp(), 'checkout' => $checkout->getTimestamp(),
        ], [], wp_timezone());
        $gross = Krone_Accounting_Rules::decimal($input['gross'] ?? '');
        $currency = strtoupper(trim(VikBooking::getCurrencyCodePp()));
        $issues = $rule['version'] === $this->rules->effective($checkout->modify('-1 day')->format('Y-m-d'))['version']
            ? [] : ['rule_changes_during_stay'];
        $draft = (new Krone_Accounting_Draft())->build(
            ['currency' => $currency, 'channel' => 'preview', 'gross' => $gross, 'issues' => $issues],
            [[
                'id' => 'preview', 'gross' => $gross, 'guests' => $guests, 'nights' => $nights,
                'first_date' => $start, 'last_date' => $checkout->format('Y-m-d'), 'breakfast' => $recognition,
            ]],
            $rule
        );
        $draft['test_mode'] = (bool) $this->rules->state()['test_mode'];
        return $draft;
    }

    private function renderDraft(array $draft): void
    {
        echo '<h3>' . ($draft['test_mode'] ? 'Testentwurf' : 'Entwurf') . '</h3>';
        echo '<p>Regel ' . esc_html($draft['rule']['version']) . ' · ' . esc_html($draft['currency']) . '</p>';
        if ($draft['booking_id']) {
            echo '<p>Buchung ' . (int) $draft['booking_id'] . ' · Ursprungspreis '
                . esc_html($this->amount($draft['original_gross'])) . ' · VBO-Summe ungeprüft '
                . esc_html($this->amount($draft['paid_observed'])) . '</p>';
            if (isset($draft['payment_review'])) Krone_Payment_Review::form($draft);
        }
        foreach ($draft['rooms'] as $room) {
            $breakfast = $room['breakfast'];
            $included = $breakfast['included'] === null ? 'unbekannt' : ($breakfast['included'] ? 'ja' : 'nein');
            echo '<p>' . (int) $room['guests'] . ' Personen · ' . (int) $room['nights'] . ' Nächte · Frühstück inklusive '
                . esc_html($included) . ' · Quelle ' . esc_html($breakfast['source']) . '</p>';
        }
        if ($draft['issues']) {
            $labels = [
                'rule_not_effective' => 'Regel zum Leistungsbeginn nicht gültig',
                'rule_changes_during_stay' => 'Regelwechsel während des Aufenthalts',
                'rule_currency_mismatch' => 'Buchung und Aufteilungsregel verwenden verschiedene Währungen',
                'breakfast_unresolved' => 'Frühstück nicht eindeutig erkannt',
                'breakfast_extra_unreconciled' => 'Mögliche doppelte Frühstücksleistung',
                'adjustment_tax_rule_unconfirmed' => 'Steuerliche Zuordnung von Nachlässen oder Erstattungen offen',
                'original_gross_mismatch' => 'Positionssumme weicht vom Buchungspreis ab',
                'existing_services_unreconciled' => 'Vorhandene Zusatzleistungen noch nicht abgeglichen',
                'child_eligibility_unconfirmed' => 'Frühstücksanspruch für Kinder ungeklärt',
                'booking_fees_unreconciled' => 'Buchungsgebühren oder Kurtaxe noch nicht abgeglichen',
            ];
            echo '<div class="notice notice-warning inline"><p>Entwurf gesperrt. Die angezeigten Beträge sind vorläufig.</p><ul>';
            foreach ($draft['issues'] as $issue) {
                [$code, $room] = array_pad(explode(':', $issue, 2), 2, '');
                echo '<li>' . esc_html(($labels[$code] ?? $code) . ($room !== '' ? ' · Zimmerreservierung ' . $room : '')) . '</li>';
            }
            echo '</ul></div>';
        }
        echo '<table class="widefat striped"><thead><tr><th>Position</th><th>Steuersatz</th><th>Netto</th><th>Steuer</th><th>Brutto</th></tr></thead><tbody>';
        foreach ($draft['positions'] as $position) {
            $this->renderAmountRow($position['name'], $this->amount($position['rate']) . ' %', $position);
        }
        echo '</tbody></table><h3>Steuerübersicht</h3>';
        echo '<table class="widefat striped"><thead><tr><th>Summe</th><th>Steuersatz</th><th>Netto</th><th>Steuer</th><th>Brutto</th></tr></thead><tbody>';
        foreach ($draft['totals_before_adjustments']['rates'] as $rate => $summary) {
            $this->renderAmountRow('Je Steuersatz', $this->amount($rate) . ' %', $summary);
        }
        $this->renderAmountRow($draft['issues'] ? 'Vorläufige Positionssumme' : 'Gesamt', '', $draft['totals_before_adjustments']);
        echo '</tbody></table>';
    }

    private function renderAmountRow(string $name, string $rate, array $values): void
    {
        echo '<tr><th scope="row">' . esc_html($name) . '</th><td>' . esc_html($rate) . '</td>';
        foreach (['net', 'tax', 'gross'] as $field) {
            echo '<td>' . esc_html($this->amount($values[$field])) . '</td>';
        }
        echo '</tr>';
    }

    private function input(string $key, string $label, string $value, string $type = 'text'): void
    {
        echo '<tr><th scope="row"><label for="' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td><input required'
            . ' type="' . esc_attr($type) . '" id="' . esc_attr($key) . '" name="' . esc_attr($key)
            . '" value="' . esc_attr($value) . '"></td></tr>';
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100) . ',' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
