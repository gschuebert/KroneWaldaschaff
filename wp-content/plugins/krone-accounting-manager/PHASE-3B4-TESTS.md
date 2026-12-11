# Phase 3b.4 – Testprotokoll

## Testumgebung und Sicherheitsrahmen

- LocalWP-Site `krone-local.local`, `WP_ENVIRONMENT_TYPE=local`.
- VikBooking `1.8.23`.
- PHP 8.4.28 für WP-CLI-Integrationen; PHP 8.2.29 und PHP 8.4.28 für Syntaxprüfungen.
- `DISABLE_WP_CRON=true`; keine automatische Cron-Ausführung.
- Versandintegration ausschließlich über den lokal verifizierten Mailpit-Transport und `@example.test`.
- Cronjob-Dispatcher-Tests verwendeten nur unveröffentlichte temporäre Cronjob-Datensätze. Nach jedem Testlauf wurden diese entfernt; es blieb keine Phase-3b.4-Instanz zurück.
- Bestehende ausgestellte Dokumente, Rechnungsnummern, Snapshots, PDF-Hashes, Mailaufträge und Versandversuche wurden vor/nach den Phase-3b.4-Dispatcher-Tests verglichen.
- PHP 8.4.28 meldete die bereits bekannte, fehlende `php_imagick.dll`. Die getesteten Abläufe liefen trotzdem erfolgreich.

## Phase-3b.4-Integrationstests

| Test | Ergebnis | Nachweis |
|---|---|---|
| Factory-Hook und Registrierung beider Jobtypen | Bestanden | Die installierte VikBooking-Factory listete `krone_generate_invoices` und `krone_send_invoices`; der WordPress-Hook lautet nach VikBookings Event-Mapping `vikbooking_create_cron_jobs_factory`. |
| Native Administration/Formulare | Bestanden | `VikBooking::displayCronParameters()` lieferte beide Formen über `VBOParamsRendering`; Generator-Mehrfachauswahl sowie englische/deutsche Feldkennzeichnungen wurden geprüft. |
| Parameter speichern und erneut laden | Bestanden | Beide Datensätze wurden unveröffentlicht in `vikbooking_cronjobs` angelegt, über das VikBooking-Modell erneut geladen und auf unveränderte JSON-Parameter geprüft. |
| Unabhängigkeit der Typen | Bestanden | Unterschiedliche Klassen-IDs und getrennte Parameterdatensätze wurden über die Factory und Datenbank geprüft. |
| Generator-Dry-Run via nativem Dispatcher | Bestanden | Ausführung über `VBOModelCronjob::dispatch(..., ['strict'=>false])`; zentrale freigegebene Regeln und synthetische Beschränkung waren aktiv. |
| Versand-Dry-Run via nativem Dispatcher | Bestanden | Keine Queue- oder Versuchsdaten verändert. |
| Acht parallele native Generator-Dispatches | Bestanden | Acht WP-CLI-Worker dispatchten denselben unveröffentlichten synthetischen Dry-Run. Kein Dokument, Counter, Snapshot, Queueeintrag oder Versuch wurde verändert. |
| Versandlauf mit leerer Queue | Bestanden | Native Dispatcher-Ausführung mit Testmodus aus und verifizierter leerer Queue; keine Rechnung, kein Queue-/Versuchseintrag und kein Maileraufruf. |
| Wiederholungsparameter | Bestanden | Batchlimit, Retrylimit und Mindestabstand wurden gespeichert/geladen; der Dry-Run führte die SQL-Abfrage der zulässigen `failed`-Kandidaten mit Delay-/Retry-Grenzen aus. |
| Bereinigung temporärer Cronjobs | Bestanden | `temporary_cronjobs_left=0`; es wurde keine Instanz veröffentlicht oder aktiviert. |
| Plugin-Upgrade/Deaktivierung | Nicht durchgeführt | Keine Aktivierungs-, Deaktivierungs- oder Upgrade-Simulation, um den bestehenden lokalen Pluginzustand nicht unnötig zu verändern. |
| Angemeldete visuelle Adminprüfung | Nicht durchgeführt | Formausgabe wurde mit der installierten VikBooking-Rendererkomponente geprüft, aber nicht im Browser visuell abgenommen. |
| Versand nichtleerer Queue via nativer Cronjob | Nicht durchgeführt | Die Queue war für den sicheren Dispatcher-Test leer. Der Versanddienst selbst wurde separat in der Phase-3b.2-Regression gegen Mailpit getestet. |
| Generator-Ausstellung via nativer Cronjob | Nicht durchgeführt | Phase 3b.4 dispatchte den Generator im Dry-Run. Synthetische Ausstellung, Parallelität und Wiederanlauf wurden in der Phase-3b.3-Regression über den zentralen Generator/Issuer geprüft. |
| Gleichzeitiger nativer VikBooking-Rechnungsgenerator | Nicht ausgeführt | Keine native Rechnungserstellung wurde gestartet. Die Krone-Jobs rufen keine nativen Rechnungsmethoden auf; native Rechnungskollisionen sind Teil der Phase-3b.3-Generatorregression. |

Der Aufruf erfolgte über das lokale WP-CLI und die eingebundene Testdatei `tests/phase3b4.php`. Für die acht parallelen Worker wurde `KRONE_PHASE3B4_WPCLI` auf die LocalWP-WP-CLI-PHAR-Datei gesetzt. Das Testskript verweigert den Lauf außerhalb der lokalen Umgebung, wenn `DISABLE_WP_CRON` oder der isolierte Testmodus nicht aktiv sind.

## Relevante Regressionen

| Testbereich | Ergebnis | Einzelheiten |
|---|---|---|
| Accounting-Draft und native VikBooking-HTML | Bestanden | `tests/run.php`: 12 synthetische Szenarien; keine PDF-Ausgabe oder Rechnungsablage. |
| Phase 3a PDF/Ausstellung und Steuerblocker | Bestanden | `tests/phase3a.php`: sieben synthetische lokale PDF-Fälle und erwarteter steuerlicher Blocker. |
| Legacy Phase-3a-Recovery-Smoke-Test | Nicht bestanden / nicht als Abnahme gewertet | `tests/phase3a-recovery.php` meldete `Der unveränderliche Rechnungsdesign-Snapshot fehlt.`. Die Testdaten entsprechen nicht dem aktuellen Issuer-Snapshotmodell. |
| Phase 3b.1 PDF-Design | Bestanden | `tests/phase3b1.php`: Kundenfälle, Positionen und Mehrseiten-PDF. |
| Phase 3b.2 Mailpit-Versand | Bestanden | `tests/phase3b2.php`: Einzelversand, Idempotenz, acht parallele Versandanforderungen, `@example.test`, PDF-Integrität, kontrollierte Wiederholung, bewusster Neuversand, `unknown`/Abbruch, Absender/Empfänger/Betreff/HTML/Dateiname/Anhang-Hash. |
| Phase 3b.3 Generator | Bestanden | `tests/phase3b3.php`: synthetische Ausstellung, Batchfortsetzung, acht parallele Worker, Queue-only, Wiederaufnahme nach PDF-Fehler, Blockierungen und Dry-Run. |

Der alte Phase-3a-Recovery-Smoke-Test meldete einen Fehler, weil er einen Beleg ohne den nun notwendigen unveränderlichen Design-Snapshot zur Wiederaufnahme verwendete. Er wird ausdrücklich nicht als bestandener Test gezählt. Der aktuelle PDF-Erstellungsfehler-/Wiederanlauftest in `tests/phase3b3.php` lief erfolgreich. Der vom Legacy-Test angesprochene synthetische Datensatz war bereits vor Phase 3b.4 vorhanden und nicht `issued`; dieser Smoke-Test belegt daher keine erfolgreiche Wiederaufnahme.

### Mailpit-Testnachweise

Die Phase-3b.2-Regressionssuite nahm während des aktuellen Laufs zwei Nachrichten im lokalen Mailpit an. Beide gingen an `@example.test`, enthielten das archivierte PDF mit Dateiname `TST-3B2-392FE13176-00000001.pdf` und dem SHA-256:

`b2a7ef9fe1a5146fcc6b484692ff6b79b77635b05a8e33940f9daeb7c8ff7129`

| Sprache | Empfänger | Betreff | Ergebnis |
|---|---|---|---|
| Deutsch | `single@example.test` | `Ihre Rechnung TST-3B2-392FE13176-00000001 – Hotel Krone` | Mailpit-Annahme, HTML und PDF-Anhang verifiziert |
| Englisch | `parallel@example.test` | `Your invoice TST-3B2-392FE13176-00000001 – Hotel Krone` | Mailpit-Annahme, HTML und PDF-Anhang verifiziert |

Der lokale Mailpit-Inhalt wurde nicht gelöscht. Die Regression prüft seit dieser Änderung nur Nachrichten-IDs, die während des jeweiligen Testlaufs neu angenommen wurden; historische lokale Mailbox-Inhalte werden weder als Versandresultat der aktuellen Tests gewertet noch entfernt.

## Nicht ausgeführte oder nur teilweise geprüfte Fälle

- Keine produktive/öffentliche Cronjob-Instanz angelegt oder aktiviert; keine Aktivierung und keine WP-Cron-Ausführung.
- Kein echter E-Mail-Versand über den nativen Send-Cronjob mit nichtleerer Queue. Der Versandpfad wurde separat mit dem lokalen Mailpit durch die 3b.2-Regression geprüft.
- Retrylimit-/Delay-SQL wurde im Sender-Dry-Run aufgerufen; ein echter kontrollierter Retry über den nativen Dispatcher wurde nicht ausgelöst. Der manuelle zentrale Retrypfad wurde in 3b.2 geprüft.
- Kein Browser-Test mit einem angemeldeten oder nicht angemeldeten VikBooking-Administrator. Die vorhandenen VikBooking-Capability-/Nonce-Gates wurden im Quellcode geprüft; der bestehende Accounting-Manager-Zugriffstest lief in der 3b.2-Suite.
- Kein Plugin-Upgrade-/Deaktivierungs-Rollback und kein produktiver Installationspfad.
- Kein paralleler Versand über Cronjob mit echter Queue; Parallelität des Versanddienstes wurde im 3b.2-Test isoliert geprüft.
- Kein produktiver Buchungssatz, keine Produktivnummer, kein externes Ziel und keine Verbindung zu einem Produktivsystem wurden verwendet.
- Für PHP 8.2.29 wurde Syntaxkompatibilität, keine Datenbankintegration, geprüft.
