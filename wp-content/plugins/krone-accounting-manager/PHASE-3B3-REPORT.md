# Phase 3b.3 – Implementierungsbericht

## Status und Grenze

Phase 3b.3 wurde lokal für Accounting Manager 0.3.5 implementiert. Die Freigabe wurde auf den manuellen Rechnungsgenerator, seine Adminoberfläche, lokale synthetische Integrationstests und die dafür erforderliche Dokumentation begrenzt.

- Ausgangscommit: `759deeee96400879654721d5f4998408cfcc1b96`
- Pluginversion: `0.3.5`
- Laufzeit des lokalen Webservers und der vollständig konfigurierten CLI: PHP 8.4.28
- Git-Commit: wird in der Abschlussmeldung benannt
- Phase 3b.2: Versandfunktion abgenommen; Mailvorlage bleibt funktionale Testvorlage
- 3b.4–3b.7: nicht implementiert und weiterhin gesperrt
- 3b.8: nur in `PHASE-3B-SPEC.md` dokumentiert und weiterhin gesperrt

Die abschließenden Testresultate und ausdrücklich nicht durchgeführten Fälle sind in [PHASE-3B3-TESTS.md](./PHASE-3B3-TESTS.md) protokolliert. Die Generator- und Regressionssuiten liefen unter PHP 8.4.28 erfolgreich. Eine gezielte PDF-Erstellungsfehler-/Wiederanlaufsimulation und ein Browser-Rollentest mit unberechtigtem Benutzer wurden nicht durchgeführt; diese Fälle werden nicht als bestanden ausgewiesen.

## Vorabprüfung und Sicherungen

- Apache 2.4.43 bindet die lokale Website an PHP-CGI 8.4.28. WP-CLI verwendete mit der LocalWP-gerenderten Konfiguration ebenfalls PHP 8.4.28.
- PHP 8.2.29 ist zusätzlich installiert, aber nicht die aktive Web-/CLI-Runtime. Die unterschiedliche frühere Versionsangabe ist damit als Auswahl verschiedener installierter LocalWP-Versionen erklärbar; ob 8.2.29 früher aktiv war, ließ sich nicht belegen.
- `php -l` wurde mit PHP 8.2.29 und PHP 8.4.28 ausgeführt. Eine vollständige PHP-8.2-Datenbank-Integration war nicht möglich: Die separat installierte CLI ohne zugehörige gerenderte LocalWP-Datenbankkonfiguration konnte keine DB-Verbindung herstellen. Die PHP-8.4.28-Integrationssuite lief mit der aktiven LocalWP-Konfiguration.
- Die lokale Umgebung, `DISABLE_WP_CRON=true`, lokale Datenbankverbindung und private Archivschutzdateien wurden vor Beginn geprüft. Ein HTTP-HEAD auf das private Rechnungsarchiv lieferte `403`.
- Es wurde keine allgemeine Netzwerkausgangssperre behauptet oder geprüft. Der Generator selbst kann keine E-Mail versenden; optionale Übergabe ist ausschließlich Queue-only und `@example.test`.
- Quellsicherung: `D:\dev\kronelocal\phase3b3-backup-20261211-1107\krone-accounting-manager-759deeee.zip`
- Datenbanksicherung: `D:\dev\kronelocal\phase3b3-backup-20261211-1107\local-database-pre-3b3.sql`
- Datenbankexport: 74.441.002 Bytes, SHA-256 `064B29E40512A069EE59C92AAA10D08A29E69FCB75CB589820B0968ED07D437C`; Export aus MariaDB 10.4.32 mit MariaDB-Client 10.11.18.
- `wp-config.php` wurde weder gelesen noch geändert.

## Umsetzung

Die neue Adminseite bietet:

- Vorschau/Dry-Run mit Buchungsnummer, Kundenname, Aufenthalt, Status, beobachtetem Zahlungsstatus, zentralem Draft-Betrag, vorhandenen Krone-/VikBooking-Rechnungen, Blockierungsgrund und geplanter Aktion.
- Manuell konfigurierbaren Trigger (Check-out vorausgewählt, aber nicht freigegeben), verpflichtendes Startdatum mit gespeicherter WordPress-Zeitzone, explizite Allowlist für Buchungsstatus, Zahlung und Kanal sowie Batchlimit von 1–50.
- Eine ausdrücklich eingegebene Freigabephrase; Freigabestatus, Administrator-ID und UTC-Zeitpunkt werden gespeichert. Fehlende Freigabe sperrt Preview und Ausstellung.
- Ausdrücklich bestätigte Ausstellung des angezeigten Batches und Fortsetzung über einen begrenzten Cursor.
- Synthetischen Testmodus, dessen Kandidatenabfrage ausschließlich `channel='synthetic-local-test'` berücksichtigt.
- Generatorlaufhistorie, Ergebnis je Buchung, Fehler und Wiederanlaufstatus ohne gespeicherte Kundennamen.
- Optionale Übergabe an die vorhandene Versandwarteschlange; nur `@example.test`, nach erfolgreicher Ausstellung/Integritätsprüfung, ohne Maileraufruf.

Der Dry-Run führt nur Datenbank-Leseabfragen aus. Er erzeugt keine Nummer, keinen Beleg, keine Audit-/Laufhistorie, keinen Versandauftrag und keine E-Mail. Die bestätigte Ausstellung geht ausschließlich über `Krone_Invoice_Issuer::issueBooking()`. Globale Generator-Sperre und Issuer-Sperre verhindern parallele Beanspruchung und doppelte Nummernvergabe. Fehler beim optionalen Queue-Handoff lassen den ausgestellten Beleg unverändert bestehen und werden getrennt protokolliert.

## Buchungskanäle und offene Fachentscheidungen

Die lokale Klassifikation ist fail-closed:

- OTA: `idorderota > 0` und `channel` nicht leer.
- Direkt: keine OTA-ID, `channel` leer und `sid` vorhanden.
- Manuell: keine OTA-ID, `channel` leer und `sid` leer.
- Synthetischer Test: `channel='synthetic-local-test'`.
- Widersprüchliche Kombinationen: `unknown`, damit blockiert.

Die verwendeten Felder wurden im lokalen Schema nachgewiesen. Der vollständige fachliche VikBooking-Erfassungspfad für manuelle Buchungen war nicht eindeutig genug, um die Unterscheidung für einen späteren Produktivbetrieb zu bestätigen. Daher ist die Klassifikation keine produktive Freigabe.

Noch fachlich zu entscheiden:

1. Konkrete Ausstellungsregel je Buchungsstatus, Zahlungseingang und Kanal.
2. Ob Check-out tatsächlich der fachlich gewünschte Trigger ist.
3. Fachliche Behandlung von OTA-, manuellen, Teilzahlungs- und Erstattungsfällen.
4. Verbindliche Empfängerquelle und produktive Versandfreigabe; aktuell existiert nur `@example.test` queue-only.
5. Vorgesehene produktive PHP-Version; im Projekt war keine konkrete Version benannt.
6. Editor-/Template-Wiederverwendung für 3b.8 nach gesonderter Freigabe und Prüfung der nativen VikBooking-Komponenten.

## Geänderte Dateien

- `krone-accounting-manager.php`
- `includes/class-invoice-generator.php` (neu)
- `includes/class-invoice-store.php`
- `includes/class-invoice-mailer.php`
- `tests/phase3b3.php` (neu)
- `tests/phase3b3-worker.php` (neu)
- `ARCHITECTURE.md`
- `CHANGELOG.md`
- `PHASE-3B-SPEC.md` (nur Spezifikationsdokumentation für 3b.8 und unverbindliche Check-out-Vorgabe)
- `PHASE-3B3-REPORT.md` (neu)
- `PHASE-3B3-TESTS.md` (neu)
- `PHASE-3B3-USER-GUIDE.md` (neu)

Keine Änderung an VikBooking-Core, Breakfast Manager, ausgestellten Bestandsrechnungen, `wp-config.php`, Cronregistrierungen oder Produktivsystemen.
