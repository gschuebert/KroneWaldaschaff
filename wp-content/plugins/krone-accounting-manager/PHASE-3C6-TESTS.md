# A6 · Testprotokoll

13.12.2026 · PHP 8.4, LocalWP, isolierte WP-CLI. KRONE_ACCOUNTING_CLI_TEST=1 und KRONE_3B7_WPCLI als lokales PHAR. eval-file --use-include mit deaktivierten Themes und ohne Breakfast Manager, Stripe oder Channel Manager, einschließlich Kindprozessen. Keine produktiven Rechnungen.

## T12

| Test | Ergebnis |
|---|---|
| tests/phase3c6.php, CLI-Profil regression | Acht PHP-Prozesse auf acht Buchungen im zufällig benannten Testtabellensatz erhielten RE-2027-000041 bis 000048. ST und ER jeweils 000001. Getrennte Kreise 2026/27 und 2027/28. Tabellen nach Test entfernt. |
| Nummernschutz | Doppelte Präfixe, TST, Nullstart, Startwertänderung, zurückgesetzter Zähler, Krone-Altbestand, native Nummer und native Buchung gesperrt. Keine produktionsnahe Reservierung im normalen Register. |
| tests/phase3c6-issuer.php, Profil krone | Zwei parallele Prozesse für Buchung 726717929 ergaben denselben Beleg TST-2026-00000247. Direktaufruf mit nativer Rechnung vor Reservierung gesperrt. Datenhash mit in-memory geändertem Empfänger abgelehnt, Original erneut erfolgreich geprüft. |
| Wiederanlauf | 3a-Recovery und 3b3 mit simuliertem PDF-Ausfall. Nummer bei vollständigem Snapshot identisch. Fehlendes Design gesperrt. 3c5 mit Abbruch einer reservierten Belegkette erfolgreich wiederaufgenommen. |
| HTTP | Lokaler GET über 127.0.0.1 Port 10005 ohne Proxy auf archiviertes TST-PDF 224 und temporäre PDF-Testdatei unter pending jeweils HTTP 403. Temporäre Datei entfernt. Webroot als privates Ziel abgewiesen. |
| Integrität | Alle 703 zuvor erfassten PDF-Pfade und SHA-256 unverändert. Einzel- und ZIP-Prüfungen im Archiv- und Profiltest. |

## Fachliche Sperren und Regression

- Fehlende Firma und Bank bei Überweisung, fehlende Steuerfreigabe, Testnachweis, unberechtigter Konfigurationsaufruf und simuliertes Produktionsprofil abgewiesen. Speichern der Maske mit abgefangenem Optionsschreibzugriff geprüft.
- Vor Stichtag gebucht, vollständig früherer Aufenthalt, Jahreswechsel über Start, Dezember-Vorauszahlung, fehlender Jahresplan, Storno und OTA gesperrt. Check-in, Check-out und nachgewiesene Bestätigung zeitlich geprüft. Rein synthetische Daten.
- Admin, Draft, Profilrichtlinie, 3a samt Recovery, 3b1–3b8 einschließlich 3b6b, T02–T11 bestanden. Für 3b4 und 3b8 wurden leere temporäre Mailtabellen verwendet. Lokaler Mailpit-Test, kein externer Versand und kein globaler Cronlauf. PHP-Syntax geprüft.
- Die Sichtprüfung fand rohes custdata-JSON anstelle der Adresse. Generator und Issuer lesen nun custaddress oder address. Alte Muster blieben unangetastet. Neuausstellung mit Testweg 1 geprüft.
- tests/phase3c3-layout.py prüfte die Zahlenkanten der Standardbelege 247–250, Stornos 200 und 206 und Ersatz 82. Alle sieben bestanden. Gerenderte Belege 248, 250, Storno 200 und Ersatz 82 zusätzlich visuell kontrolliert.

Kein Nachweis einer atomaren Sperre eines parallel schreibenden VBO-Prozesses. Keine Produktivfreigabe aus diesen Tests.
