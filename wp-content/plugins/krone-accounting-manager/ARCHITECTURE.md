# Architecture – Krone Accounting Manager

## Ausgabepfad

`Krone_Accounting_Draft` bleibt die einzige fachliche Centberechnung. Der Draft liefert Positionen, Steuergruppen und Blockerstatus. Der `Krone_Invoice_Issuer` akzeptiert nur einen status `calculated`-Draft.

Der Ausstellungspfad ist:

1. Draft validieren.
2. bestehendes issued-Dokument prüfen.
3. benannten MySQL-Lock für die Buchungs-ID holen.
4. native VikBooking-Designquelle, Logo und Rechnungseinstellungen lesen und im Snapshot festhalten.
5. Nummer im Prefix-Counter transaktional reservieren.
6. Dokument, Positionen, Steuergruppen und Layout-Snapshot speichern.
7. PDF ausschließlich aus den gespeicherten Beträgen und Renderingdaten rendern.
8. temporäre PDF final archivieren.
9. SHA-256 und Größe speichern.
10. Integrität prüfen und status `issued` setzen.

## VikBooking-Grenze

Der Pfad liest VikBooking-Buchungsdaten nur über die bestehenden Draft-Klassen. Er verwendet keine Methoden `generateBookingInvoice()` oder `generateCustomInvoice()` für die eigene Ausgabe. Er ruft keine E-Rechnungstreiber, Channel Manager oder Zahlungsservices auf.

TCPDF wird ausschließlich als lokale Rendering-Bibliothek aus dem VikBooking-Paket geladen. Der Core wird nicht verändert.

Das Kundenlayout folgt der lokalen `invoice_tmpl.php`-Vorlage und den zugehörigen VikBooking-Einstellungen. Der Snapshot speichert die Designversion, Hashes von Vorlage und Logo, Firmenkopf, Footer und Renderingparameter. Kunden-PDFs zeigen keine Regelversion oder Diagnosewerte. Der verwendete Betragssatz stammt unverändert aus `Krone_Accounting_Draft`.

## Datenmodell

Neue Tabellen:

- `krone_invoice_documents`
- `krone_invoice_positions`
- `krone_invoice_tax_groups`
- `krone_invoice_integrity_events`
- `krone_invoice_number_counter`
- `krone_invoice_audit`

Ausgestellte Dokumente enthalten einen unveränderlichen JSON-Snapshot einschließlich Rechnungsdesign und Belegdaten. Nachträgliche Buchungsänderungen erzeugen eine neue Revision oder einen späteren Korrekturbeleg. Das Original-PDF wird nie überschrieben oder neu gerendert.

## Sicherheit

Ausstellung und Download benötigen `manage_options` und WordPress-Nonces. Der PDF-Pfad liegt unter `WP_CONTENT_DIR/krone-private-invoices` mit Webschutzdateien. Downloads werden erst nach erneutem SHA-256-, Größen- und PDF-Headercheck ausgeliefert.

Die lokale Ausstellung ist durch `WP_ENVIRONMENT_TYPE=local`, `KRONE_ACCOUNTING_ISOLATED_TEST=true` und einen expliziten Testprefix begrenzt. Phase 3b.1 ruft weder Mail-/SMS-Funktionen noch Cron-, Channel-Manager-, Zahlungs- oder Versandpfade auf. Das Archiv bleibt unter `WP_CONTENT_DIR/krone-private-invoices` mit Webschutzdateien und ohne direkte HTTP-Auslieferung.
