# Phase 3a – Integrationstestbericht

## Testumgebung

- URL: `http://krone-local.local`
- Datenbank: separater lokales Schema `local`, Prefix `ntwc_`
- WordPress: 7.2
- PHP: 8.2.29
- MariaDB: 10.4.32-MariaDB
- VikBooking: 1.8.23
- Channel Manager: deaktiviert
- Stripe: deaktiviert
- WordPress-Cron: deaktiviert
- Nummernprefix: `TST-2026`

## Soll-/Ist-Matrix

| Testfall | Soll | Ist | Ergebnis |
|---|---|---|---|
| Einzelzimmer inklusive Frühstück | 70,00 Brutto; 65,14 Netto; 4,86 Steuer | TST-2026-00000001; gleiche Werte | bestanden |
| Premium-Einzelzimmer inklusive Frühstück | 140,00 Brutto; 130,56 Netto; 9,44 Steuer | TST-2026-00000002; gleiche Werte | bestanden |
| Doppelzimmer mit zwei Personen | 110,00 Brutto; 102,24 Netto; 7,76 Steuer | TST-2026-00000003; gleiche Werte | bestanden |
| Mehrere Übernachtungen | 220,00 Brutto; 204,47 Netto; 15,53 Steuer | TST-2026-00000004; gleiche Werte | bestanden |
| Mehrzimmerbuchung | 160,00 Brutto; 149,25 Netto; 10,75 Steuer | TST-2026-00000005; gleiche Werte | bestanden |
| Buchung ohne Frühstück | 70,00 Brutto; 65,42 Netto; 4,58 Steuer | TST-2026-00000006; gleiche Werte | bestanden |
| Zusätzliche Leistung | 82,00 Brutto; 75,23 Netto; 6,77 Steuer | TST-2026-00000007; gleiche Werte | bestanden |
| Wiederholung | kein neues Dokument, gleiche Nummer und gleiche PDF-Hash | Für alle sieben Fälle identischer Wiederholungsstand | bestanden |
| Blockierter Gutschein | keine Ausstellung | DomainException und kein issued-Dokument | bestanden |
| Parallelität | genau ein issued-Dokument und eine Nummer | acht Prozesse; ein Dokument, eine Nummer, Nummer TST-2026-00000008 | bestanden |
| Simulierter Fehler | status failed und Wiederanlauf möglich | status failed auf lokale Buchung 900098 simuliert | bestanden |
| Wiederanlauf | dieselbe Nummer, PDF neu archiviert, status issued | TST-2026-00000009, recovered | bestanden |
| Integrität intakt | PDF-Hash, Größe und Header ok | result=ok | bestanden |
| Integrität manipuliert | Downloadprüfung muss scheitern | result=failed nach Byte-Tampering | bestanden |
| Integrität wiederhergestellt | ursprünglicher Hash und Header ok | result=ok nach Wiederherstellung | bestanden |
| Native VikBooking-PDF | tatsächliche PDF-Datei mit synthetischen Daten | Datei erfolgreich erzeugt, 32455 Bytes | bestanden |

## PDF-Dateien

Die Test-PDFs liegen unter `wp-content/plugins/krone-accounting-manager/test-pdfs/`:

- `TST-2026-00000001-b2a7ef9fe1a5.pdf`
- `TST-2026-00000002-250c31485382.pdf`
- `TST-2026-00000003-3030a3571cd0.pdf`
- `TST-2026-00000004-abcbe309577b.pdf`
- `TST-2026-00000005-241cf0400c88.pdf`
- `TST-2026-00000006-83a3515ab03c.pdf`
- `TST-2026-00000007-0f7e38ff730c.pdf`
- `TST-NATIVE-00000001.pdf`

## Steuerliche Abweichung des nativen Parsers

Für den 70-Euro-Referenzfall wurden in Phase 1b folgende Abweichung gefunden:

- zentral: Netto 6514 Cent, Steuer 486 Cent;
- nativer VikBooking-Parser: Netto 6513 Cent, Steuer 487 Cent.

Die zentrale PDF-Ausgabe behält 6514/486 bei und wird daher nicht über die native Buchungsneuberechnung ersetzt.

## Nicht ausgeführte oder blockierte echte Produktivfälle

- Keine echte OTA-Synchronisation.
- Keine Zahlungsauslösung.
- Keine SMS oder E-Mail.
- Keine native Rechnung mit positiver VikBooking-Reservierungs-ID.
- Keine Korrekturbelege.
- Keine DATEV-Ausgabe.

## Testkommandos

```powershell
php wp-content/plugins/krone-accounting-manager/tests/draft.php
php wp-content/plugins/krone-accounting-manager/tests/admin.php
php wp-content/plugins/krone-accounting-manager/tests/run.php
```

Die vollständige lokale PDFsuite wird über WP-CLI eval mit `tests/phase3a.php` ausgeführt.
