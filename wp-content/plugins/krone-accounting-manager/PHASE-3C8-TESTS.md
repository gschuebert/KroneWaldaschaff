# Phase 3c.8 · T14 und Regression

14.12.2026 · LocalWP · PHP 8.4.28 · VikBooking 1.8.23 · Krone 0.3.19. Der letzte A8-Durchlauf einschließlich konkurrierender Prozesse lief von 11:49:40 bis 11:50:20 Uhr. Alle Prüfungen bestanden.

## Verfahren und Grenzen

tests/phase3c8.php läuft im isolierten CLI-Profil krone mit den A4/A5-Fixtures und lokalem Mailpit. Die Variablen KRONE_ACCOUNTING_CLI_TEST=1, KRONE_ACCOUNTING_TEST_PROFILE=krone, KRONE_A8_PARALLEL=1 und KRONE_PHASE3B4_WPCLI mit dem lokalen PHAR-Pfad aktivieren den vollständigen Test. WordPress-CLI ohne Themes, Breakfast Manager, VikStripe und Channel Manager. Der Lauf erzeugt dauerhafte synthetische TST-Belege und Versandversuche. Zur manuellen Abnahme genügt der [bestehende Mustersatz](PHASE-3C8-USER-GUIDE.md).

Die Testverbindung überschattet Buchungen, Zimmerzuordnung, Historie, native Rechnungen und Cronjobs durch temporäre Tabellen. Nur die beiden expliziten unveröffentlichten Test-IDs gehen an VBOModelCronjob::dispatch mit strict=false. Der aktive native Konflikt wurde als temporäre Tabellenzeile simuliert. Die Versandauswahl ist im Test auf das jeweilige Empfängerpräfix begrenzt. Keine produktive Veröffentlichung, kein globaler Cronlauf, keine Änderung von Systemzeit oder WP-Cron. Uhrzeit des Zahlungsabgleichs, Restbudget und Fristüberschreitungen wurden isoliert vorgegeben.

## Ergebnisse

| Fall | Nachweis |
|---|---|
| 1 und 2 | Nach vier simulierten Stunden je eine Rechnung über 90 EUR, ein Auftrag und ein lokaler Empfang. Offen 0 bzw. 90 EUR. Anhanggröße und SHA-256 direkt über Mailpit geprüft. Keine Zahlungsaufforderung |
| 3 | Neun Abreisen, drei Generator- und drei Versandbatches. Neun unterschiedliche Nummern, neun reguläre Aufträge und neun einzelne Annahmen |
| 4 | Fehlende Zahlungsfreigabe gesperrt. Spätere Freigabe und Rückkehr hinter einen fortgeschrittenen Cursor erfolgreich. Kein erneuter Versand abgeschlossener Fälle |
| 5 und T14 | Künftige Abreise, Storno, OTA und vorhandene native Rechnung ohne Standardbeleg. Kein automatischer Storno oder Refund. Aktiver nativer Rechnungsgenerator sperrt beide Läufe |
| 6 | Prüfzeit 23:50, Ausgabe und Einreihung vor dem simulierten Wechsel. 00:10 gesperrt. Erneute identische Prüfung mit unverändertem Original, verknüpftem Auftrag und genau einer Nachricht. Zahlung und Refund über Nacht gesperrt. Berliner Abrechnungstage am 29.03. und 25.10.2026 mit 23 bzw. 25 Stunden geprüft |
| 7 | Fehler nach Reservierung, PDF-Erzeugung, direkt vor und nach Queue-Übergabe. Jeweils dieselbe Nummer, nur ein Auftrag. Zusätzlich beendet sich ein eigener PHP-Prozess direkt nach dem Reservierungs-Commit. Die Verbindung verliert die Sperre. Ein anderer Prozess schließt dieselbe Nummer ab. Historie des abgebrochenen Laufs 278 steht auf interrupted |
| 8 | Isolierter temporärer Transportfehler. Keine sofortige Wiederholung, nach jeweils 16 simulierten Minuten zwei Wiederholungen, danach Ende. Unklare Annahme und abgelaufene Lease bleiben nach je einem Versuch unknown |
| Parallelität | Während der Generator die gemeinsame Sperre hielt, wurden acht weitere Generatoraufrufe, acht Versandaufrufe und ein manueller Generatorlauf abgefangen. Während des Versands wurden acht weitere Versandaufrufe abgefangen. Eigene PHP-Prozesse und DB-Verbindungen |
| Budget und Stopp | Bei 59 simulierten Sekunden kein neuer Vorgang. Getrennte Pausen und Fortsetzung erfolgreich. Abgelaufene SMTP-Kommandofrist ohne Netzwerk geprüft. Laufübersicht als HTML auf Zähler und fehlende Mailadressen geprüft |
| Integrität | Nur die neu erzeugte Testdatei 529 wurde kurzzeitig manipuliert und bytegleich zurückgeschrieben. Auftrag gesperrt. Kontaktwechsel gesperrt. Deaktivierte Belegarten und alle drei Produktionsfreigaben gesperrt |

Im finalen Satz wurden 27 Belege, 28 Aufträge einschließlich der A7-Wiederaufnahme und 20 empfangene Nachrichten abgeglichen. Davon fünf blockierte Aufträge einschließlich des Vorgängers, ein endgültig fehlgeschlagener Auftrag und zwei unklare Annahmen. Kein Auftrag im Zustand sending verblieben. Die alten 1.031 PDF-Pfade und SHA-256 blieben unverändert, nach allen Testläufen waren 1.350 PDFs vorhanden.

## Regression und Nachbesserungen

Der eigenständige 3b.3-Worker benötigte den Import der gemeinsamen Laufsteuerung über die Profilklasse. Ein früher Neustarttest hatte zwei verschiedene simulierte Geschäftstage und blieb folgerichtig gesperrt. Der reservierte Testbeleg TST-2026-00000482 wurde nach erneutem synthetischem Abgleich mit derselben Nummer und Auftrag 862 abgeschlossen. Im endgültigen Test verwendet der zweite Prozess den passenden Abrechnungstag.

Der abschließende Regressionslauf von 11:50:20 bis 11:52:26 Uhr war erfolgreich. Enthalten waren admin, draft, phase3c2-policy, phase3a und Recovery, phase3b1 bis phase3b8 inklusive phase3b6b, phase3c2 bis phase3c7 einschließlich phase3c6-issuer. Für 3b.4 und 3b.8 waren Queue und Versuche temporär isoliert. Syntaxprüfung aller 14 betroffenen PHP-Dateien und Git-Differenzprüfung bestanden.

Der Prozesswechsel prüft den Wiederanlauf nach Verlust der PHP-Verbindung. Ein realer Serverneustart, ein Netzwerkausfall bei Artfiles, der Produktivzeitgeber, ein externer SMTP-Timeout und die visuelle Browserabnahme bleiben offen.
