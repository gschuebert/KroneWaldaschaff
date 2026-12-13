# Phase 3c.2 · A2 · Abschlussbericht

13.12.2026 · Lokal umgesetzt in 0.3.12 auf Basis c24981c5 / 0.3.11. Manuelle Abnahme ausstehend.

## Umfang und Betriebsgrenzen

- Die neue Klasse Krone_Accounting_Profile entscheidet über Umgebung, Profil, Aktion, Identität und Abhängigkeiten. Die bestehenden Prüfungen im Issuer, Store, Generator und Versand bleiben für den konkreten Beleg zuständig. Bestehende Belegketten behalten ihre Sperrwirkung.
- Das Standardprofil krone sperrt die Planung von Teilzahlungen, Anzahlungs- und Schlussaktionen sowie nicht unterstützte Korrekturen. Ein historischer Beleg bleibt lesbar. Ein Vollstorno mit bereits teilweise bezahltem Original ist weiterhin ein Vollstorno. A2 trifft keine Buchungsentscheidung für tatsächliche Teilrückerstattungen.
- Nur Administratoren mit manage_options erhalten lokale Bedienrechte. Rezeption und Buchhaltung erhalten keine neuen WordPress-Rechte. Die Bezeichner krone_reception und krone_accounting dienen ausschließlich der Erklärung einer Ablehnung. Ein ausdrücklich isolierter CLI-Prozess ohne angemeldeten Benutzer darf lokale Jobaktionen ausführen, keine Konfiguration, Korrekturen oder Downloads. Der übermittelte Akteur allein erteilt keine Berechtigung.
- Die lokale, unversionierte wp-config.php setzt das Isolationsmerkmal nun ausdrücklich für local mit abgeschaltetem WP-Cron. Der frühere automatische Plugin-Standard entfällt. Keine Änderung von Firewall, VBO, Breakfast Manager oder produktiven Einstellungen.
- Ausstehende profilfremde Freigaben müssen geprüft werden. Historische PDFs und abgeschlossene Belege wurden nicht migriert. Keine produktive Ausführung, kein globaler Cronlauf, keine externe Zahlungs-, Buchungs- oder Mailaktion.

## Sicherung vor der ersten Änderung

LocalWP-Ordner außerhalb des Webroots: `D:\dev\kronelocal\app\sql\krone-3c2-c24981c5`. Plugin-ZIP mit 106 Einträgen und 424.488 Bytes, SQL-Dump der lokalen Datenbank mit 80.143.664 Bytes. ZIP-Verzeichnis und Abschlussmarke des Dumps geprüft. Keine Wiederherstellungsprobe im Umfang von A2. Sicherung vertraulich behandeln.

## Tatsächlicher Zeitverlauf

Lokale Uhrzeiten, gerundet. Arbeitsbeginn gegen 12:25, technische Abschlussprüfung 12:40:58, anschließend Abschlussdokumentation und Commit. Bis zum technischen Abschluss rund 16 Minuten verstrichene Sitzungszeit. Aus den Laufprotokollen rekonstruiert entfielen rund 10 Minuten auf Bestandsprüfung, Sicherung, Entwicklung und Fehlerkorrektur sowie rund 6 Minuten auf Testausführung und Auswertung. Entwicklung von Testfällen zählt zur Entwicklung. Die Zuordnung ist näherungsweise, weil Dokumentation und Prüfungen teilweise parallel liefen. Der letzte vollständige Lauf dauerte 74 Sekunden. Keine Hochrechnung auf menschliche Entwicklungszeit. Manuelle Abnahme noch nicht erfolgt.

## Ausblick

[Testergebnisse](PHASE-3C2-TESTS.md) und [Prüfrundgang](PHASE-3C2-USER-GUIDE.md). Die Freigabe endet bei A2. Keine Aktivierung der Produktion. A3 bis A9 bleiben gesperrt.
