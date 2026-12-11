# Phase 3b.4 – Implementierungsbericht

## Status und Umfang

Die beiden eigenständigen VikBooking-Cronjob-Typen wurden lokal integriert. Die technische Umsetzung und die verfügbaren automatisierten Prüfungen sind abgeschlossen; die manuelle Abnahme steht noch aus.

- Ausgangsstand: Accounting Manager 0.3.5, Commit `0dc4fb30`.
- Ergebnisversion: Accounting Manager `0.3.6`.
- Lokal installiertes VikBooking: `1.8.23`.
- LocalWP-Website: `krone-local.local`, Umgebungstyp `local`.
- Webserver und Integrations-CLI: PHP `8.4.28`; zusätzliche PHP-Version `8.2.29`.
- `DISABLE_WP_CRON=true` blieb aktiviert.
- Keine Cronjob-Instanz wurde veröffentlicht, terminiert oder dauerhaft angelegt.
- Phase 3b.5 bis 3b.8 wurden nicht implementiert.

Die Implementierung ändert weder VikBooking-Core-Dateien noch Breakfast Manager, Channel Manager, Produktivsystem oder ausgestellte Rechnungen.

## Vorabprüfung und Sicherungen

Vor der Implementierung wurden Pluginversion, Git-Stand, lokale PHP-Laufzeiten, LocalWP-Datenbankverbindung, Website-Umgebung, `DISABLE_WP_CRON`, aktive Plugins und privater Rechnungsarchivschutz geprüft. Die lokale Datenbankverbindung wurde erfolgreich getestet.

- Pluginsicherung: `D:\dev\kronelocal\phase3b4-backup-20261211-1415\krone-accounting-manager-0.3.5.zip` (226.967 Bytes).
- Datenbanksicherung: `D:\dev\kronelocal\phase3b4-backup-20261211-1415\local-database-pre-3b4.sql` (74.474.318 Bytes).
- SHA-256 der Datenbanksicherung: `41E158C9E043924F11AB9DF62E760EDC622519FCC02193C2D1875DA149A74A99`.
- PHP 8.4.28 zeigt weiterhin die bereits vorhandene Startwarnung zur fehlenden `php_imagick.dll`; die lokalen Tests liefen erfolgreich.

Es wurde keine allgemeine Netzwerkausgangssperre behauptet. Der Versandcode bleibt technisch auf den lokalen Mailpit-Endpunkt, ausgestellte `TST-`-Dokumente und gültige Empfänger unter `@example.test` begrenzt; es gibt keinen externen SMTP- oder `wp_mail()`-Fallback.

## Umsetzung

### Factory-Registrierung

Der Plugin-Bootstrap erweitert über das VikBooking-Erweiterungsereignis `onCreateCronJobsFactoryVikBooking` den Include-Pfad der `VBOCronFactory` um das plugin-eigene Verzeichnis `cronjobs/`. VikBookings WordPress-Dispatcher mappt dieses Ereignis auf den WordPress-Hook `vikbooking_create_cron_jobs_factory`; dieser tatsächlich verwendete Hook wurde mit der installierten Version und der laufenden Factory verifiziert.

Die Factory erkennt:

- **Krone – Generate Invoices** (`krone_generate_invoices`)
- **Krone – Send Invoices** (`krone_send_invoices`)

Beide Klassen erweitern `VBOCronJob`, verwenden die native VikBooking-Parameterdarstellung und sind unabhängig voneinander konfigurierbar. Registrierung bedeutet nicht, dass VikBooking einen Jobdatensatz erstellt oder aktiviert.

### Krone – Generate Invoices

- Bietet zweisprachige Felder für Auslöser, Startdatum, Buchungs-/Zahlungsstatus, Kanäle, Batchlimit, Dry-Run, synthetische Testbeschränkung und optionale Queue-Übergabe.
- Übernimmt die unter **Krone Accounting → Rechnungsgenerator** ausdrücklich gespeicherten und freigegebenen Regeln als verbindliche Konfigurationsquelle. Abweichende Cronparameter blockieren die Ausführung; der Job schreibt keine globale Regelkonfiguration um.
- Dry-Run und `synthetic_only` sind standardmäßig eingeschaltet. Jede Ausstellung außerhalb des Dry-Runs bleibt auf lokale synthetische Testbuchungen und den `TST-`-Nummernkreis begrenzt.
- Ruft den bestehenden `Krone_Invoice_Generator` und dessen zentralen Issuer auf. Der Cronjob berechnet keine Beträge selbst und vergibt keine Rechnungsnummern außerhalb des bestehenden Issuers.
- Die optionale Übergabe nutzt ausschließlich den bestehenden Queue-only-Pfad. Der Generator-Cronjob ruft keinen Mailer auf.
- Ein neuer additiver Store-Status `krone_invoice_cron_state` speichert den Cursor je VikBooking-Cronjob-ID und Jobtyp. Ein Konfigurationshash setzt den Fortschritt bei geänderten Regeln zurück. Dry-Run schreibt weder Cursor noch Lauf- oder Rechnungsdaten.

### Krone – Send Invoices

- Bietet zweisprachige Felder für Batchlimit, Testmodus, maximale kontrollierte Wiederholungen und Mindestabstand.
- Verarbeitet ausschließlich vorhandene Queueeinträge und nutzt den bestehenden atomaren Versanddienst mit PDF-Integritätsprüfung, Lease-/Parallelitätsschutz und vollständiger Versuchshistorie.
- Testmodus liest Queue- und Retrykandidaten, verändert aber keine Datensätze.
- Eindeutig fehlgeschlagene Versuche können innerhalb des konfigurierten Limits und erst nach dem Mindestabstand kontrolliert wieder eingereiht werden. Die Auswahl filtert erschöpfte oder zu junge Versuche bereits datenbankseitig heraus.
- `unknown` wird nicht erneut eingereiht. Abgelaufene Versand-Leases werden entsprechend dem vorhandenen Modell als `unknown` behandelt.
- Der Job ruft weder Draft, Issuer, VikBooking-Rechnungsgenerator noch native VikBooking-Versandroutine auf. Er erstellt keine Rechnung, vergibt keine Nummern, rendert kein PDF und ändert kein Belegdokument.
- Eine leere Queue führt zu keinem Maileraufruf.

### Administration und Berechtigungen

Beide Typen werden ausschließlich in VikBookings nativer Cronjob-Auswahl sichtbar. Die Parameter werden vom installierten `VBOParamsRendering` dargestellt und als VikBooking-JSON-Parameter gespeichert. Die bestehende manuelle Generator- und Versandoberfläche bleibt unverändert verfügbar.

Die native VikBooking-Administration behält ihre vorhandenen Capability- und Nonce-Prüfungen. Kontrollierte lokale Tests verwendeten unveröffentlichte temporäre Datensätze mit `strict=false`; Testdatensätze wurden danach entfernt. Die bestehende Generatorregel-Freigabe bleibt maßgeblich und kann nicht über Cronparameter umgangen werden.

## Testergebnis

Die Ergebnisse, Befehlsform, Einschränkungen und nicht ausgeführten Fälle stehen in [PHASE-3B4-TESTS.md](./PHASE-3B4-TESTS.md).

Bestätigt wurden Factory-Erkennung, native Formularausgabe und Parameter-Roundtrip, acht parallele native Generator-Dry-Runs, native Dispatcher-Ausführung beider Dry-Runs und ein Versandlauf mit leerer Queue. Die Regressionen für Phase 3a, 3b.1, 3b.2 und 3b.3 liefen; bei der Mailpit-Regression wurden zwei neue Nachrichten ausschließlich an `@example.test` angenommen. Rechnungsnummern, Dokument-Snapshots, PDF-Hashes, Queue- und Versuchshistorie blieben in den Phase-3b.4-Dispatcher-Tests unverändert.

Die vorhandene Hilfsdatei `tests/phase3a-recovery.php` ist ein Legacy-Smoke-Test ohne passende unveränderliche Design-Snapshot-Daten. Sie meldete deshalb `Der unveränderliche Rechnungsdesign-Snapshot fehlt.` und wird nicht als bestandener Recovery-Test gewertet. Der aktuelle synthetische PDF-Fehler-/Wiederanlauftest in Phase 3b.3 lief erfolgreich.

## Geänderte Dateien

- `krone-accounting-manager.php`
- `includes/class-invoice-cronjob-base.php` (neu)
- `includes/class-invoice-store.php`
- `includes/class-invoice-mailer.php`
- `cronjobs/krone_generate_invoices.php` (neu)
- `cronjobs/krone_send_invoices.php` (neu)
- `tests/phase3b4.php` (neu)
- `tests/phase3b4-worker.php` (neu)
- `tests/phase3b2.php` (Mailpit-Prüfung auf während des aktuellen Laufs neu angenommene Nachrichten begrenzt; bestehende Mailpit-Inhalte werden nicht gelöscht)
- `ARCHITECTURE.md`
- `CHANGELOG.md`
- `PHASE-3B-CRON-ANALYSIS.md`
- `PHASE-3B4-REPORT.md` (neu)
- `PHASE-3B4-TESTS.md` (neu)
- `PHASE-3B4-USER-GUIDE.md` (neu)

## Offene Entscheidungen und Grenzen

1. Fachliche Freigabe der Ausstellungs-, Status-, Zahlungs-, Kanal- und Startdatumsregeln bleibt erforderlich. Die Cronjob-Parameter ersetzen diese zentrale Freigabe nicht.
2. Empfängerquelle und produktive Versandfreigabe sind ungeklärt. Der lokale Versand bleibt ausschließlich Mailpit und `@example.test`.
3. Beide Cronjob-Typen dürfen erst nach gesonderter manueller Freigabe als VikBooking-Instanzen angelegt oder aktiviert werden.
4. Ein produktiver Betrieb, echte Empfänger, produktive Rechnungsnummern und Versand außerhalb der lokalen Test-Allowlist sind ausdrücklich nicht freigegeben.
5. Die Finalisierung des nativen Krone-E-Mail-Templates bleibt ausschließlich Phase 3b.8.
6. Die Tests haben die Browserdarstellung mit einem angemeldeten Administrator nicht visuell abgenommen, keinen Plugin-Deaktivierungs-/Upgrade-Rollback durchgeführt und keinen Versand einer nichtleeren Queue über den nativen Dispatcher ausgelöst. Diese Einschränkungen sind in der Testdokumentation einzeln aufgeführt.

Nach diesem Bericht wird angehalten und die manuelle Abnahme abgewartet.

## Abschlussprüfung vom 11. Dezember 2026

Die ergänzende Prüfung lief über LocalWP mit VikBooking 1.8.23 und PHP 8.4.28. Die Ausführung war auf synthetische Fixtures, temporäre unveröffentlichte Jobinstanzen, TST-Nummern und Mailpit über IPv4-Loopback begrenzt. `DISABLE_WP_CRON=true` wurde im laufenden CLI-Bootstrap bestätigt. Die Windows-Firewall wurde gemäß der angepassten Freigabe weder verändert noch als Abnahmevoraussetzung behandelt. Die Firewall-Hilfsskripte gehören nicht zum Plugin-Laufzeitpfad.

Vor dem ersten Test wurden Plugin, `wp-config.php` und die vollständige lokale Datenbank unter `%TEMP%\krone-phase3b4-abschluss-20261211-170719` gesichert. Der Datenbankdump umfasst 78.333.755 Bytes und hat SHA-256 `3f8bfce61ab10de5b00799879cab37a24f1723a7a364203f35958d32b53df802`. Das Pluginarchiv umfasst 255.465 Bytes und hat SHA-256 `a2d31ce064ff4e67a94f1b89c5a1d044ced086edbe6851f8bca54926d473a84b`.

Der ursprüngliche Veröffentlichungsstatus der vier VikBooking-Jobs liegt in `cron-publication-before.json`. Job 2 wurde nach der Sicherung von `published=1` auf `published=0` gesetzt und bleibt vorsorglich unveröffentlicht. Für eine spätere Rücknahme genügt es, ausschließlich den Erinnerungsjob ID 2 wieder zu veröffentlichen. Die Jobs 1, 12 und 13 blieben unverändert und unveröffentlicht.

Ein tatsächlicher Generatorlauf über den nativen Dispatcher zeigte einen fehlenden Klassen-Import außerhalb von `admin_menu`. Der Buchungsentwurf lädt die zentrale Entwurfsklasse jetzt selbst. Der Legacy-Recovery-Test erzeugt frische, zunächst fehlgeschlagene Fixtures und deckt Wiederanlauf mit vollständigem Design-Snapshot sowie Ablehnung ohne Design-Snapshot ab. Er greift weder auf einen festen historischen Buchungsschlüssel zu noch setzt er einen ausgestellten Bestandsbeleg zurück.

Die native Kette einschließlich Wiederholung, acht tatsächlichen Generator- und acht tatsächlichen Versand-Dispatches, Retry, `unknown` und nativer Rechnungskollision wurde lokal geprüft. Deaktivierung und Reaktivierung des Accounting Managers sowie der additive Schemawechsel und die Leseverträglichkeit der 0.3.5-Datenzugriffsschicht wurden ebenfalls geprüft. Die Ergebnisse und Grenzen stehen im [Testprotokoll](./PHASE-3B4-TESTS.md). Die Browserabnahme und fachliche Freigabe bleiben offen.

### Technischer Vorschlag für eine zentrale Regelquelle

VikBooking 1.8.23 rendert das Formular aus `getForm()` und den gespeicherten Jobparametern über `VBOParamsRendering`. Gespeicherte Werte haben gegenüber den Formulardefaults Vorrang. Ein automatisches Vorbefüllen würde damit weiterhin Kopien speichern, die nach einer zentralen Änderung veralten können.

Vorschlag nach gesonderter Freigabe:

1. Den freigegebenen zentralen Regelsatz in einem `custom`-Feld des nativen Renderers als HTML-escaped, schreibgeschützte Zusammenfassung anzeigen. Die Zusammenfassung hat keine Eingabefelder für Abrechnungsregeln. Im Job bleiben die Ausführungsoptionen Dry-Run und synthetischer Modus erhalten.
2. Beim Dispatch für ausdrücklich umgestellte Instanzen den zentralen Regelsatz serverseitig laden und seine Freigabe prüfen. Bei fehlender Freigabe die Ausführung sperren. Der Cursor bleibt an den Hash des wirksamen Regelsatzes gebunden.
3. Bestehende Jobdatensätze zunächst mit der heutigen strikten Übereinstimmungsprüfung weiterführen. Den Wechsel auf zentrale Regeln pro Instanz bewusst bestätigen. Dadurch kann eine alte abweichende Konfiguration nicht durch ein Upgrade stillschweigend lauffähig werden.
4. Anschließend die Anzeige nach zentraler Änderung, den Parameter-Roundtrip, manipulierte POST-Felder, Freigabeentzug, Cursorwechsel und die Behandlung alter Jobinstanzen prüfen.

Der Vorschlag wurde nicht implementiert.
