# Phase 3c.7 · A7 · Versandvorbereitung

13.12.2026 · 0.3.18 · LocalWP · Grundlage e3245a63, 0.3.17 und VikBooking 1.8.23. Vor Änderungen wurden Plugin und Datenbank lokal unter %TEMP%/krone-a7-20261213161926 gesichert. SHA-256 des SQL-Exports 9FC10B12F701BEFF1C3BB0022AAE7852AB6058554E7EE051E267465178555009.

## Transportentscheidung

VikBooking delegiert in libraries/adapter/mail/mail.php an WordPress. wp_mail erlaubt Filter, vorzeitige Erfolgsmeldungen und Eingriffe in die Empfängerliste. Für die bestehende Queue übernimmt der gesperrte Adapter deshalb nur die authentifizierte SMTP-Konfiguration aus phpmailer_init. Der WordPress-PHPMailer erhält eine frische Nachricht mit genau einem Empfänger, UTF-8, HTML, Textalternative, PNG per CID und dem archivierten PDF aus geprüften Bytes. Absender, Antwortadresse und Rückläufer verwenden die A6-Identität. Keine Übernahme zusätzlicher Header, Kopien oder Anhänge. Fehlende Voraussetzungen sperren. Der Adapter speichert weder SMTP-Zugangsdaten noch rohe Serverfehler.

Die drei getrennten Sperren für Ausstellung, Versand und Zeitsteuerung bleiben geschlossen. Ein Profilwechsel reicht nicht aus. Nur der lokale Transport spricht mit Mailpit auf 127.0.0.1. Die Regression benötigt zusätzlich den isolierten CLI-Kontext. Es gibt keinen Transportwechsel bei Fehlern. Der spätere zentrale SMTP-Dienst ist noch nicht nachgewiesen. [Konfiguration und Abnahmepunkte](PRODUCTION-CONFIGURATION.md).

## Empfänger und Nachricht

Bei Direktbuchungen und manueller Erfassung ist die Adresse custmail der Buchung maßgeblich. Eine verknüpfte Privatperson oder Firma und strukturierte Rechnungsadressen müssen dazu passen. Unklare Verknüpfung, OTA, Booking.com, fehlende oder abweichende Adresse sperren. Lokale Muster müssen auf example.test enden. Abweichende Rechnungsempfänger vor Ausstellung in VBO klären. Der Beleg bindet Buchung und Kontakt. Änderungen oder Altdokumente ohne Bindung erfordern manuelle Klärung. A7 bietet keine nachträgliche Adressumschreibung.

Die 3b.8-Vorlagen behalten Sprachwahl und Gestaltung. Die Zusammenfassung nennt Belegnummer, Aufenthalt, Gesamtbetrag und bei Standard oder Ersatz den offenen Betrag oder das Guthaben zum Belegdatum. Storno bleibt neutral. Die Prüfungen auf Zahlungsaufforderungen und Rückzahlungstexte sind sprachliche Schutzregeln. Freitext muss vor Einsatz fachlich abgenommen werden. Anzahlungs- und Schlussvorlagen bleiben deaktiviert.

## Gültigkeit und Wiederanlauf

- Register und Prüfvermerk bleiben als Nachweis erhalten. Die fachliche Zuordnung hängt am unveränderten Stand von Buchung, Leistungen, Zahlungen und Rückflüssen. Widersprüche oder Änderungen verlangen erneuten Abgleich.
- Für neue Prüfungen gilt als konservative lokale Betriebsregel der bestätigte Abrechnungstag bis zur nächsten Mitternacht Europe/Berlin. Diese Grenze gilt einheitlich auch für offene Fälle und Korrekturen. Alte Fristen bleiben gespeichert. Keine automatische Verlängerung. Vor dem Lauf alle Quellen einschließlich externer Refunds prüfen und danach nachkontrollieren. Ohne Providerabfrage können externe Änderungen bis dahin verborgen bleiben. Bei laufenden Zahlungen oder unvollständigen Berichten keine Freigabe.
- Die manuelle Mailvorschau ist 15 Minuten an Benutzer und Nachrichtenhash gebunden. Die Queue braucht keine offene Browseransicht. Der Versuch hat einen eigenen Lease von 120 Sekunden. Unbestätigter Ablauf führt zu unknown.
- Vor Übergabe werden Profil, Belegart, Status, Korrekturkette, Kontakt, Freigabe, Datenhash, Nachrichtenhash, Archivbereich, PDF-Header, Größe, SHA-256 und Lease geprüft. Kein erneutes Rendern des PDFs.
- Der Vergleich des Prüfvermerks lässt ausschließlich die Frist und die separate Audit-ID außen vor. Gleicher Inhalt mit neuer ID führt zu mail_review_rebound. Bei bereits blockierter Zahlungskontrolle erzeugt die manuelle Wiederaufnahme einen idempotenten Folgeauftrag mit identischem Snapshot. mail_job_link verbindet Vorgänger und Nachfolger. Geänderter Inhalt verlangt eine neue geprüfte Vorschau und einen zulässigen Beleg. Kein automatischer Ersatz blockierter Aufträge.
- Nur eindeutig temporäre Ablehnungen am Ende der SMTP-Datenübertragung kommen in die automatische Wiederholung. Bei unklarer Annahme erst Transporthistorie prüfen. Die Annahme belegt keine Zustellung.

## A8 · Empfehlung für neun Zimmer

Voraussetzungen sind ein abgenommener Tagesabgleich, geprüfte Empfänger, eindeutige Zuständigkeit, ein Zeitgeber, gegenseitiger Laufausschluss, deaktivierte native Parallelfakturierung und überwachte Rückläufer. Generator alle 15 Minuten, Versand alle fünf Minuten zeitlich versetzt. Je Lauf höchstens drei Belege oder Nachrichten. Zielbudget 60 Sekunden, bei knappem Restbudget keinen weiteren Versuch starten. Maximal zwei Wiederholungen mit mindestens 15 Minuten Abstand. Laufzeitgrenze und produktive Jobfreigabe gehören zu A8.

Nach Ausfall zuerst Historie und überfällige Leases kontrollieren. Offene Abreisen ab letztem bestätigten Stand im Probelauf prüfen, dann kleine Batches nachholen. Keine parallelen Nachholläufe. Bereits angenommene und unklare Fälle auslassen. Blockierte Fälle einzeln mit Grund und Zuständigkeit klären. Nach Tageswechsel zuerst Quellen erneut abgleichen. Kein globaler Cronlauf in A7.

## Aufwand

Rund 16 Minuten lokale Sitzungszeit ab Sicherung um 16:19 Uhr bis zur Abschlussprüfung um 16:35 Uhr. Davon rund neun Minuten mit Testläufen, Fehleranalyse und Nachbesserungen, teilweise parallel zur Dokumentation. Der zusammenhängende letzte Regressionslauf dauerte 116 Sekunden. Externe Inbetriebnahme und manuelle Abnahme sind offen.

[Tests](PHASE-3C7-TESTS.md) · [Manuelle Sichtprüfung](PHASE-3C7-USER-GUIDE.md)
