# Phase 3c.8 · A8 · Automatisierung

14.12.2026 · Ausgangspunkt e976ea40, Accounting Manager 0.3.18, VikBooking 1.8.23. A7 war manuell abgenommen. Vor Änderungen waren die versionierten Dateien unverändert. Sicherung von Plugin und lokaler Datenbank unter %TEMP%/krone-a8-20261214-1136. SHA-256 des Exports C178AED122CC981CB741ED86BF7C46496E829A8B55DC6BC77B97362F2CC7A44E.

## Ergebnis in 0.3.19

Die beiden bestehenden VBO-Cronjobs nutzen den zentralen Generator, Issuer und Mailer. Die gemeinsame Basisklasse kontrolliert Jobtyp, Zulassung und Laufzeit. Eine MySQL-Sperre koordiniert Krone-Generator und Versand einschließlich manueller Generatorläufe und manueller Mailübergabe. Buchungs-, Dokumenten- und Leasesperren schützen weiterhin einzelne Vorgänge. Andere Hotelaufgaben verwenden diese Sperre nicht.

Die Ausführung erfordert die separate Zeitsteuerungsfreigabe sowie die jeweilige Ausstellung oder den Versand. Der vorbereitete produktive Dienst verlangt den zugehörigen nativen WordPress-Cron-Hook, genau eine veröffentlichte Instanz, den vorgesehenen Zeitplan und die Berliner Zeitzone. Der Generator kann keine Mail versenden und der Versandlauf keine Rechnung ausstellen. Alle drei Freigaben bleiben geschlossen. Es wurde kein Hostingdienst eingerichtet.

Der Stichtag beschränkt die Auswahl. Der Cursor wechselt nach dem letzten Batch wieder zum Anfang des freigegebenen Zeitraums. Abgeschlossene Fälle fallen aus der automatischen Auswahl. Der neue Snapshot-Vermerk für geplante Übergaben ermöglicht das Schließen der Lücke zwischen Archivierung und Einreihung. Ein vorhandener Auftrag verhindert eine weitere automatische Übergabe. Die vorherige Prüf-ID darf nur gemäß A7 durch eine inhaltlich identische Prüfung abgelöst werden.

Der Lauf beginnt keinen weiteren Vorgang bei knappem Budget. SMTP-Verbindungszeit und einzelne Kommandos sind auf acht Sekunden ausgelegt. Eine monotone Grenze von 20 Sekunden verhindert weitere SMTP-Kommandos nach Fristablauf. Bereits laufende Netzwerkoperationen oder PDF-Festschreibungen können das Zielbudget überschreiten. Bei fehlender eindeutiger Transportantwort bleibt die Annahme ungeklärt.

Die Übersicht beim Rechnungsgenerator zeigt den letzten verarbeitenden Lauf je Typ, Dauer, Ergebnisse, Gründe und verfügbare Termine. Dry-Runs überschreiben die letzte verarbeitende Zusammenfassung nicht. Die getrennten Pausen verändern weder Zähler noch Rechnungen oder Versandhistorie. Die vier vorhandenen VBO-Instanzen sind unveröffentlicht geblieben. Die beiden lokalen Krone-Instanzen sind weiterhin auf daily eingestellt.

## Offene Voraussetzungen

- Check-out und der geplante Beginn am 01.01.2027 benötigen fachliche Bestätigung. Echte Zahlungs- und Refund-Quellen sowie alle A6/A7-Betriebsnachweise bleiben erforderlich.
- Der installierte VBO-Scheduler bietet fünf und 15 Minuten, keinen garantierten Versatz. Artfiles muss den einzigen Zeitgeber und das Verhalten bei Ausfällen bestätigen.
- Native Rechnungsautomatik wird erkannt. Manuelle VBO-Aufrufe und E-Invoicing besitzen keine gemeinsame atomare Sperre mit Krone. Rechte, Aufrufer und laufende Prozesse müssen vor dem Start kontrolliert ausgeschlossen werden.
- Ein tatsächlicher Serverneustart und externe Zustellung sind in A8 nicht durchgeführt worden. Es gab keine externen Verbindungen, keine echte Auszahlung und keine Änderungen an VBO, Breakfast Manager, Firewall oder globalem Zeitgeber. A9 bleibt gesperrt.

## Aufwand

Rund 18 Minuten lokale Sitzungszeit ab Sicherung um 11:36 Uhr bis zur Abschlussdokumentation. Davon rund elf Minuten mit laufenden Tests, Fehleranalyse und Nachprüfung, teilweise parallel zur Dokumentation. Der abschließende A8-Test mit Parallelprozessen dauerte 40 Sekunden, die anschließende Regression 126 Sekunden. Zeiten für Hotelabnahme und Hosting sind nicht enthalten.

[Tests](PHASE-3C8-TESTS.md) · [Muster und tägliche Checkliste](PHASE-3C8-USER-GUIDE.md) · [Produktionskonfiguration](PRODUCTION-CRON-CONFIGURATION.md)
