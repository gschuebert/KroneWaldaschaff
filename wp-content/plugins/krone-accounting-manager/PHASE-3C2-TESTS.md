# Phase 3c.2 · Lokale Tests

13.12.2026 · Accounting Manager 0.3.12 · LocalWP PHP 8.4.28, MariaDB auf Loopback, WP-CLI und Mailpit. Der Abschlusslauf von 12:39:44 bis 12:40:58 endete für alle 16 Skripte mit Exitcode 0. PHP-Lint für 52 Plugin-, Cron- und Testdateien sowie die lokale wp-config.php erfolgreich.

## T02 und T03

| Test | Ausführung und Ergebnis |
|---|---|
| T02 Betriebsgrenzen | tests/phase3c2-policy.php simuliert fehlende Merkmale, unbekanntes und widersprüchliches Profil, unzulässige Betriebsarten einschließlich Produktion mit aktivem synthetischem Testkontext sowie unbekannte Aktionen. Schreibaktionen gesperrt. Kein echter Umgebungswechsel. |
| T02 Identität | Administration positiv, Rezeption und Buchhaltung ohne Produktivrechte, isolierter CLI-Dienst ohne Einstellungs-, Archiv- oder Stornorecht. Direkter ZIP-Aufruf ohne Berechtigung und Einstellungsänderung aus Dienstkontext in WordPress abgewiesen. |
| T03 Bedienung und Manipulation | tests/phase3c2.php rendert die Archivansicht mit historischem Schlussbeleg und manipuliertem Profilfeld. Download sichtbar, keine gesperrten Formulare. Sechs Advance-POST-Aktionen mit gültigen Nonces, direkte Planung, Berechnung, Vorschau, Ausstellung, Nummernreservierung und Retry abgewiesen. Sonderbelege im Standardentwurf blockiert. |
| T03 Teil- und Differenzkorrekturen | Unbekannte Aktionsnamen sowie Fallarten am Korrekturdienst abgewiesen. Für diese noch nicht implementierten Arten existieren weder spezifische Menüs noch eigene Jobs oder gültige Belege für Retry. Bestehende Vollstorno-/Ersatzfälle durch 3b.6 und 3b.6b geprüft. |
| T03 Vorschauwechsel | Gültige Generatorvorschau im isolierten Regressionsprofil erstellt, danach im Krone-Profil bestätigt. Veralteter Hash abgewiesen. Keine Ausstellung. |
| T03 Ketten, Job und Retry | Bestehende Anzahlungs- und Schlussketten sowie reservierte Anzahlung, Schluss und Storno blockierten die Standardausstellung. Batch-Auswahl, direkte Übernahme und Retry von deaktivierten Belegarten geprüft. Wartende und fehlgeschlagene Jobs unverändert. Separate native Einzeljobtests in 3b.4. |
| T03 Bestand | ZIP mit vier historischen Belegarten geöffnet und alle vier PDF-Hashes verglichen. Alle ausgestellten Datensätze und physischen PDF-Hashes vor und nach dem Test identisch. Temporäre A2-Datensätze zurückgerollt. Null TST-A2-Reservierungen und null A2-Testaufträge nach Abschluss. |

## Regression und Wiederholung

- Direkt per PHP-CLI liefen tests/admin.php, draft.php, run.php sowie phase3c2-policy.php.
- WordPress-Läufe mit explizitem KRONE_ACCOUNTING_CLI_TEST=1 und lokalem Isolationsmerkmal. Im Profil krone liefen phase3a.php, phase3a-recovery.php und phase3c2.php. Damit sind lokale Standardausstellung, idempotenter Wiederaufruf und Wiederanlauf unabhängig von der erweiterten Modulfreigabe geprüft.
- Mit KRONE_ACCOUNTING_TEST_PROFILE=regression liefen phase3b1.php bis phase3b8.php einschließlich phase3b6b.php. Abgedeckt sind PDF, Einzel- und Parallelversand, Generator, gezielte native Dispatcher, Archiv, Korrekturen, Anzahlungen, Schluss und Vorlagen. Nur synthetische Nachrichten an Mailpit. Kein globaler Cronlauf.
- Reproduktion über LocalWP-WP-CLI mit eval-file --use-include und absolutem Testpfad. Themes, krone-breakfast-manager, wp-vikstripe und vikchannelmanager im CLI-Testlauf überspringen, auch für WP-CLI-Kindprozesse. PHPRC und die Worker-Variablen KRONE_PHASE3B3_WPCLI, KRONE_PHASE3B4_WPCLI, KRONE_PHASE3B6_WPCLI, KRONE_3B6B_WPCLI und KRONE_3B7_WPCLI auf die lokale Test-INI bzw. die LocalWP-PHAR setzen. PHP-Testkonfiguration mit beschreibbarem Temp- und Sessionverzeichnis ohne die hier nicht ladbare Imagick-Erweiterung. Server-INI unverändert.
- Abweichend für 3b.2 wurde der alte Vorlagenpfad im Testprozess über WP-CLI eval isoliert. Der gespeicherte deutsche 3b.8-Standard hat einen anderen Betreff. Der Test wurde mit unveränderten Betreff- und Anhangprüfungen ausgeführt.

```php
add_filter('pre_option_krone_invoice_mail_profiles', '__return_empty_array');
require WP_PLUGIN_DIR . '/krone-accounting-manager/tests/phase3b2.php';
```

## Frühere Fehler und offene Prüfungen

Der erste Lauf zeigte einen fehlenden Kontext im PHP-Versandworker und eine falsche Reihenfolge der Nonce- und Profilprüfung. Beides korrigiert. Der historische Archivtyp correction aus 3b.5 ist nur als isolierte Testfixture zulässig. Die Prüfungen für leere Windows-Umgebungsvariablen und ZIP-Dateinamen wurden auf definierte ungültige Werte bzw. Inhalts-Hashes umgestellt. Die erste Queue-Fixture startete eine eigene Transaktion. Drei synthetische Reservierungen und ein unversendeter Testauftrag wurden gezielt entfernt. Die neue Fixture verwendet eine gemeinsame Rollback-Transaktion.

**Keine offenen automatisierten Fehler im Abschlusslauf.** Der alte 3b.2-Test ohne den beschriebenen Filter bleibt mit dem gespeicherten 3b.8-Betreff inkompatibel. Die angemeldete Sichtprüfung und manuelle Abnahme stehen aus. Keine Aussage zu produktiver Zustellung, Zahlungswegen, Restore oder Betriebsfreigabe.
