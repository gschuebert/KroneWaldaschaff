# Phase 3b.5 – Testprotokoll

Die Integration lief am 12. Dezember 2026 in LocalWP mit VikBooking 1.8.23, MariaDB 10.4 und PHP 8.4.28. WordPress-Cron war deaktiviert. Der bestehende LocalWP-PHP-Hinweis zur fehlenden Imagick-DLL beeinträchtigte die Tests nicht.

## Archivintegration

Die Suite **tests/phase3b5.php** wurde über WP-CLI mit dem Befehl **wp eval 'require "wp-content/plugins/krone-accounting-manager/tests/phase3b5.php";'** ausgeführt. Sie legt 1.004 synthetische Belege in einer Datenbanktransaktion an. Nach dem Rollback entfernt sie die eigenen PDF- und ZIP-Fixtures und vergleicht Bestandszeilen, Snapshots und physische PDF-Hashes mit dem Ausgangszustand.

| Prüfung | Ergebnis |
| --- | --- |
| Suche, kombinierte Filter und leere Trefferliste | Bestanden. Rechnungsnummer, Buchung, Kunde, Firma, Kanal, Belegart, Dokument-, Versand- und Integritätsstatus, Rechnungsdatum und überlappender Leistungszeitraum. |
| Sortierung und serverseitige Pagination | Bestanden. Auf- und absteigende Sortierung, 20/50/100 Zeilen, Seitenwechsel und Begrenzung auf die letzte Seite. |
| Kennzahlen | Bestanden. Filterbezogene Anzahlen und Beträge für EUR und USD, Ausschluss nicht ausgestellter Beträge, wartende und fehlgeschlagene Versandaufträge. |
| Detail und Sicherheit | Bestanden. Eingefrorene Daten, SHA-256, Regelversion, Belegreferenz, XSS-Escaping, manipulierte Filter, Sortierfelder und IDs, SQL-Injection-Eingabe, Capability- und Nonce-Prüfung beider Download-Handler. |
| ZIP-Originale und Fehlerfälle | Bestanden. Zwei byteidentische Originale. Kontrollierter Abbruch bei beschädigtem oder fehlendem PDF, bereichsfremdem und nicht ausgestelltem Beleg sowie doppelter und manipulierter ID. |
| Bestandstrennung und Unveränderlichkeit | Bestanden. Getrennte Treffer für Test- und übrige Belege. Bestandszeilen, Snapshots und physische PDF-Hashes blieben identisch. |

## HTTP-Prüfung mit lokalem Apache

Ein temporärer WordPress-Administrator-Sitzungstoken ermöglichte Tests über die tatsächlichen Admin-Endpunkte. Übersicht und Detailansicht lieferten HTTP 200 mit erwarteter Rechnungsnummer beziehungsweise erwartetem SHA-256. Einzel-PDF und ZIP lieferten HTTP 200. Der SHA-256 des Einzel-PDFs und des aus dem ZIP entpackten PDFs entsprach jeweils dem gespeicherten Wert des synthetischen Testbelegs. Ein ungültiger Einzel-Download-Nonce ergab HTTP 403. Der direkte HTTP-Zugriff auf dieselbe Datei im privaten Archiv ergab HTTP 403. Die temporäre Sitzung wurde entfernt.


## Regressionen

| Suite | Ergebnis |
| --- | --- |
| tests/admin.php, tests/draft.php | Bestanden. Administration, Regelhistorie, Vorschauen, Referenzfälle, Blocker und 199 Rundungsfälle. |
| tests/run.php | Bestanden. Zwölf synthetische Fälle und nativer HTML-Pfad. |
| tests/phase3a.php und tests/phase3a-recovery.php | Bestanden. Lokale PDF-Ausstellung, Steuerblocker, Wiederanlauf mit bzw. Schutz bei fehlendem Design-Snapshot. |
| tests/phase3b1.php | Bestanden. Lokales PDF-Design und Mehrseitenfall. |
| tests/phase3b2.php | Bestanden. Lokaler Mailpit, Versandzustände, Wiederholung, Idempotenz, acht parallele Anforderungen und Hash der Originalanhänge. |
| tests/phase3b3.php | Bestanden. Generator, Fortsetzung, acht parallele Läufe, Queue-only, Wiederanlauf und Dry-Run. |
| tests/phase3b4.php | Bestanden. Native Registrierung und Formulare, Parameter-Roundtrip, acht parallele Dry-Runs und leerer Versandlauf. Keine temporären Jobs übrig. |
| PHP-Syntax | Bestanden unter PHP 8.2.29 und 8.4.28. |

Die visuelle Abnahme im Browser und die Prüfung außerhalb der lokalen Installation stehen aus. Die leere Archivansicht wurde über eine leere Trefferliste geprüft. Destruktive Dateitests verwendeten neu angelegte synthetische Fixtures. Die Logs liegen neben der Sicherung.
