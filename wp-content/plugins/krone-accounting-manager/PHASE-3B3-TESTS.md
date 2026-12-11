# Phase 3b.3 – Testprotokoll

## Laufzeit und Umfang

- Tests wurden ausschließlich in der lokalen LocalWP-Datenbank und mit synthetischen Testbuchungen ausgeführt.
- Webserver und vollständig konfigurierte WP-CLI: PHP 8.4.28.
- PHP 8.2.29: Syntaxprüfung der geänderten PHP-Dateien; keine Datenbank-Integration, da für diese CLI keine gerenderte LocalWP-Datenbankkonfiguration verfügbar war.
- PHP 8.4.28 gab beim Start eine bereits vorhandene Warnung über die nicht verfügbare `php_imagick.dll` aus. Die ausgeführten Testfälle liefen dennoch erfolgreich.
- Die Phase-3b.3-Suite vergleicht alle zuvor ausgestellten Dokument-Snapshots, Rechnungsnummern und gespeicherten/tatsächlichen PDF-Hashes vor und nach dem Test und prüft die Wiederherstellung des `TST-2026`-Zählers.

## Ergebnisse

| Testbereich | Ergebnis | Nachweis/Anmerkung |
|---|---|---|
| Accounting-Draft und native VikBooking-HTML-Regression | Bestanden | `tests/run.php`: 12 synthetische Szenarien; keine Rechnung wurde gespeichert oder gerendert. |
| Phase 3a-Ausstellung und Archiv | Bestanden | `tests/phase3a.php`: synthetische Testbelege, PDF-Hashes und steuerlicher Blocker. |
| Phase 3b.1-PDF-Design | Bestanden | `tests/phase3b1.php`: Kunden-/Firmenfälle, Mehrseiten-PDF und Positionen. |
| Phase 3b.2-Versandregression | Bestanden | `tests/phase3b2.php`: Mailpit, Idempotenz, acht parallele Versandanforderungen, Empfänger- und Integritätsprüfung, kontrollierter Retry, `unknown`/Abbruch und bewusster Neuversand. |
| Einzelne Generatorausstellung und Batchfortsetzung | Bestanden | Synthetische Buchungen, Batchlimit 1, anschließende Verarbeitung über Cursor. |
| Dry-Run ohne Ausstellung | Bestanden | Beleg-, Versandjob- und Nummernzähler-Snapshot vor/nach Dry-Run identisch. |
| Vorhandene Krone-Rechnung | Bestanden | Vorschau meldet `already_issued`; vorhandene Nummer und PDF-Hash bleiben identisch. |
| Native VikBooking-Rechnung | Bestanden | Vorhandene native Rechnung blockiert die synthetische Buchung. |
| Acht parallele Generatorausführungen | Bestanden | Genau ein Worker schloss die Ausstellung ab; genau ein Queue-only-Auftrag und kein Mailversuch. |
| Queue-only-Übergabe | Bestanden | Nur lokale `@example.test`-Adresse; Versandauftrag bleibt `queued`, Versuchshistorie leer. |
| Nicht freigegebene externe Queue-Adresse | Bestanden | `sanitizeSettings()` weist `external@example.com` zurück. |
| Stornierte/nicht bestätigte Buchung | Bestanden | Statusfälle werden in der Vorschau blockiert. |
| Ungeklärte Zahlung, Erstattung und unbekannte Kanäle | Bestanden | Fälle werden in der Vorschau blockiert; synthetische OTA- und Direktmarker werden nicht produktiv freigegeben. |
| Fehlender Kundenname/Anschrift | Bestanden | Unvollständige Kundenangaben blockieren die Ausstellungsvorschau. |
| Noch nicht erreichter Auslöserzeitpunkt | Bestanden | Buchung mit künftigem Bestätigungszeitpunkt wird nicht aufgenommen. |
| Buchung vor konfiguriertem Startdatum | Bestanden | Vorschau bleibt bei zukünftigem Startdatum leer. |
| Veraltete Vorschau | Bestanden | Statusänderung nach Vorschau führt beim Ausführen zur Ablehnung. |
| Fehler bei PDF-Erstellung und Wiederanlauf | Bestanden | Isolierter synthetischer Beleg: Rendererfehler nach Nummernreservierung erzeugt `failed`; Wiederanlauf stellt das PDF mit derselben Rechnungsnummer her, ohne den Zähler erneut zu erhöhen. Der bestehende Recovery-Test für vorherige Belege wurde nicht ausgeführt. |
| Unberechtigter Admin-Aufruf | Nicht separat integriert getestet | Die Admin-Renderfunktion prüft `manage_options`; kein angemeldeter Browser-Rollentest wurde durchgeführt. |
| PHP-8.2-Datenbank-Integration | Nicht durchgeführt | Fehlende gerenderte LocalWP-CLI-Konfiguration für PHP 8.2. |

## Mailpit-Nachweise aus der Phase-3b.2-Regression

Der separate Phase-3b.2-Testlauf nahm zwei Nachrichten im lokalen Mailpit an. Beide enthielten denselben archivierten PDF-Anhang und dessen SHA-256:

`b2a7ef9fe1a5146fcc6b484692ff6b79b77635b05a8e33940f9daeb7c8ff7129`

| Sprache | Empfänger | Betreff | Anhang |
|---|---|---|---|
| Deutsch | `single@example.test` | `Ihre Rechnung TST-3B2-00E7B48CAE-00000001 – Hotel Krone` | `TST-3B2-00E7B48CAE-00000001.pdf` |
| Englisch | `parallel@example.test` | `Your invoice TST-3B2-00E7B48CAE-00000001 – Hotel Krone` | `TST-3B2-00E7B48CAE-00000001.pdf` |

Der Mailpit-Test prüfte außerdem Absender, Empfänger, HTML-Nachricht und Anhang. Der Generator selbst hat in Phase 3b.3 keine E-Mail versendet; seine Übergabe war ausschließlich queue-only.

## Sicherheits- und Datenintegritätsergebnis

- Es wurden keine externen E-Mails ausgelöst; die einzige Mailpit-Integration verwendete `127.0.0.1` und `@example.test`.
- Es wurden keine Cronjobs registriert oder aktiviert.
- Bestehende ausgestellte Dokumente, Rechnungsnummern, Snapshots und PDF-Hashes blieben laut Vorher-/Nachher-Prüfung unverändert.
- Synthetische Buchungen, Dokumente, Queue-Aufträge und Generatorläufe wurden nach den Tests entfernt. Der Test-Nummernzähler wurde nur bei sicherer Übereinstimmung mit den eigens reservierten Testnummern zurückgesetzt.
- Die PHP-8.2-Prüfung belegt Syntaxkompatibilität, nicht Laufzeit- oder Datenbankkompatibilität.
