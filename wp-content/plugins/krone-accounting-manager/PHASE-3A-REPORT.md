# Phase 3a – Implementierungsbericht

## Umsetzungsstand

Phase 3a wurde ausschließlich lokal implementiert. Der Accounting Manager hat die Version 0.3.0.

Umgesetzt:

- Datenbankmigration für Dokumente, Positionen, Steuergruppen, Nummerncounter, Integritätsereignisse und Audit.
- Lokale Ausstellung über den centgenauen `Krone_Accounting_Draft`.
- TCPDF-basierte eigene PDF-Ausgabe mit dem bestehenden Tabellen-/Farbschema der VikBooking-Rechnung.
- Private PDF-Archivierung unter `wp-content/krone-private-invoices/test`.
- SHA-256-, Größen- und PDF-Strukturprüfung.
- Testnummernpräfix `TST-2026`, atomare Reservierung und benannte Sperre je Buchungs-ID.
- Wiederholungsschutz; acht parallele Prozesse erzeugten genau ein Dokument und genau eine Nummer.
- Statusmodell `number_reserved`, `rendered_pending_archive`, `failed` und `issued`.
- Wiederanlauf mit Übernahme einer reservierten Nummer und neuem PDF ohne erneute Fachberechnung.
- Administration unter `Krone Accounting -> Rechnungen` mit Ausgabe, Integrität, Wiederanlauf und Download.
- Blockierung nicht bestätigter Steuerfälle, darunter Gutschein-/Rabattfälle.
- Keine Änderungen am VikBooking-Core, Channel Manager oder Breakfast Manager.

## Sicherheitsstand

- WordPress-Umgebung `local`.
- `DISABLE_WP_CRON=true`.
- Channel Manager und `wp-vikstripe` deaktiviert.
- E-Rechnungstreiber des synthetischen nativen VikBooking-PDFpfads durch lokalen Filter deaktiviert.
- Keine externe Buchungssynchronisation, Zahlung, SMS oder E-Mail wurde ausgelöst.
- Keine produktiven Nummern verwendet.
- Keine vorhandenen Originalrechnungen überschrieben.

## Softwarestand

- WordPress: 7.2
- PHP: 8.2.29
- MariaDB: 10.4.32-MariaDB
- VikBooking: 1.8.23
- Krone Breakfast Manager: 1.1.0
- Krone Accounting Manager: 0.3.0
- WP-CLI: verfügbar und lokal erfolgreich getestet

## Datenbank-Sicherungsstand

- Plugin-Sicherung: `D:\dev\kronelocal\phase3a-backup-20261210\krone-accounting-manager-baseline.zip`
- Datenbank-Dump: `D:\dev\kronelocal\phase3a-backup-20261210\local-database.sql`
- Versionsdokument: `D:\dev\kronelocal\phase3a-backup-20261210\software-versions.txt`
- Git-Baseline: Commit `da3a85ec` für die technische Phase-3a-Spezifikation.

## VikBooking-Native PDF-Prüfung

Der native VikBooking-Generator wurde mit einer synthetischen negativen manuell erzeugten Rechnung und synthetischem Kunden-ID getestet. Der E-Rechnungstreiberpfad wurde lokal aus dem Filter genommen. Die native custom-PDF-Ausgabe wurde erfolgreich erzeugt.

Die im Quelltest nachgewiesene 70-Euro-Abweichung bleibt dokumentiert:

- zentrale Berechnung: netto 65,14 EUR, Steuer 4,86 EUR;
- originaler nativer Parser aus Phase 1b: netto 65,13 EUR, Steuer 4,87 EUR.

Die Phase-3a-Ausgabe verwendet für die PDF-Positionen den festgeschriebenen zentralen Wert und nicht den nativen Parser.

## Geänderte Dateien

- `wp-content/plugins/krone-accounting-manager/krone-accounting-manager.php`
- `includes/class-invoice-store.php`
- `includes/class-invoice-pdf.php`
- `includes/class-invoice-integrity.php`
- `includes/class-invoice-issuer.php`
- `includes/class-invoice-admin.php`
- `tests/phase3a.php`
- `tests/phase3a-parallel-worker.php`
- `tests/phase3a-recovery.php`
- `CHANGELOG.md`
- `ARCHITECTURE.md`
- `PHASE-3A-REPORT.md`
- `PHASE-3A-TESTS.md`
- `PHASE-3A-USER-GUIDE.md`

## Offene technische Fragen

- Produktivprefix und Laufwertbereich sind steuerlich noch nicht freigegeben.
- Endgültiges Hotel-Logo, Anschrift und Bank-/Kontaktdaten fehlen.
- PDF-Aufbewahrungsort außerhalb des WordPress-Content-Verzeichnisses soll für Produktion bewertet werden.
- Der Datenbankschutz verwendet benannte Locks zusätzlich zur transaktionalen Nummernreservierung; für Multi-Webserver-Knoten ist ein gemeinsamer Datenbank-Lock zu bestätigen.

## Offene steuerliche Fragen

- Gutschein-, Rabatt- und Erstattungspositionen.
- Kinder- und Frühstücksberechtigung.
- Kurtaxe, Pfand, Paketbestandteile und andere Gebühren.
- Stornobelege und Korrekturbezug.
- Steuerliche Freigabe des finalen Rechnungsdesigns.

## Empfehlung Phase 3b

Phase 3b erst nach steuerlicher Freigabe starten. Vor Phase 3b sind produktive Nummernvergabe, manuelle Steuerfreigabe, Korrekturbelege, Versand und DATEV-Anbindung gesondert zu planen und freizugeben.
