# Phase 3b.1 – Implementierungsbericht

**Status:** lokal implementiert und technisch getestet; manuelle Designabnahme steht aus.  
**Produktivfreigabe:** nicht erteilt.  
**Umfang:** ausschließlich finales Rechnungsdesign (3b.1). Die Arbeitspakete 3b.2 bis 3b.7 wurden nicht implementiert oder aktiviert.

## 1. Ausgangszustand und Sicherungen

Die Versionsangabe im Auftrag (0.3.0) stimmte nicht mit dem lokalen Plugin überein. Vor Beginn war der installierte und im Quellcode deklarierte Stand **0.3.2**. Dieser wurde unverändert gesichert. Nach 3b.1 ist der Pluginstand **0.3.3**.

| Komponente | Lokaler Stand |
|---|---|
| WordPress | 7.2 |
| PHP-CLI / LocalWP-PHP-Dienstpaket | 8.4.28 |
| Datenbank | MariaDB 10.4.32-MariaDB |
| VikBooking | 1.8.23 |
| Krone Breakfast Manager | 1.1.0 |
| Krone Accounting Manager vor/nach 3b.1 | 0.3.2 / 0.3.3 |
| WP-CLI | 2.12.0, als LocalWP-PHAR verfügbar; nicht im PATH |

Sicherungen außerhalb des Webroots:

- Accounting-Manager-Stand vor Umsetzung: `D:\dev\kronelocal\phase3b1-backup-20261210-1904\krone-accounting-manager-0.3.2-pre-3b1.zip`
- lokale Datenbank vor Integrationstests: `D:\dev\kronelocal\phase3b1-backup-20261210-1904\local-database-pre-3b1-retry3.sql`
- Hashinventar der zuvor ausgestellten Dokumente: `D:\dev\kronelocal\phase3b1-backup-20261210-1904\pre-design-invoice-hashes.json`

Der Datenbankexport umfasst 74.060.414 Bytes. LocalWP verwendet für MariaDB den Loopback-Port 10004; der Export wurde ausdrücklich gegen diesen lokalen Endpunkt erstellt. Das PHP-CLI meldet eine nicht ladbare `php_imagick.dll`. GD, `intl`, `mysqli` und `pdo_mysql` sind vorhanden; die TCPDF-Erstellung samt Logo funktionierte mit GD. Es wurde weder ein Produktivsystem noch eine produktive Datenbank verwendet.

Der Ausgangs-Quellstand war `e8da5ccb`. Der vorgeschaltete Dokumentations-/Baseline-Commit für die freigegebenen Phase-3b-Spezifikationen ist `f864395b`.

## 2. Hardening und Betriebsgrenzen

- `WP_ENVIRONMENT_TYPE=local` und `DISABLE_WP_CRON=true` sind in der lokalen WordPress-Konfiguration gesetzt.
- VikChannelManager und Stripe sind nicht aktiv. Die Testläufe wurden per WP-CLI mit übersprungenen Plugins und Themes ausgeführt; nur die benötigten Accounting-Klassen und das lokale TCPDF wurden geladen.
- Kein Test hat E-Mail-, SMS-, Zahlungs-, Channel-Manager-, Cron- oder Versandfunktionen aufgerufen. Es wurden keine externen Verbindungen initiiert.
- Die native VikBooking-Rechnungsnummer `51` mit Suffix `/WEB` wurde nicht verwendet oder verändert. Alle neuen Testbelege verwenden den getrennten lokalen Nummernkreis `TST-3B1F`.
- Das Rechnungsarchiv liegt in `wp-content/krone-private-invoices`. Ein lokaler HTTP-HEAD-Aufruf auf eine Test-PDF-Datei ergab **403 Forbidden**.
- Die vorhandenen Schutzdateien `.htaccess` und `index.php` blieben erhalten.

Die Prüfung bestätigt die Isolation des ausgeführten Testpfads; eine allgemeine Betriebssystem-Regel, die sämtlichen möglichen ausgehenden Netzwerkverkehr blockiert, wurde nicht eingerichtet oder behauptet.

## 3. Analyse der nativen Krone-Vorlage

Der native Buchungsrechnungsweg lädt `vikbooking/site/helpers/invoices/invoice_tmpl.php`. Die separate `custom_invoice_tmpl.php` gehört zum VikBooking-Weg für manuelle Einzelrechnungen und ist nicht die Standard-Buchungsvorlage.

Ermittelte lokale Einstellungen und Gestaltung:

- Logo: `vikbooking/admin/resources/16.png`, PNG, 500 × 246 Pixel.
- Firmenkopf aus `invcompanyinfo`: `Hotel Gasthaus Zur Krone - Aschaffenburger Str. 33 - 63857 Waldaschaff`.
- Native Gestaltungsmerkmale: helles Sandfarben für Tabellenköpfe, hellgraue Summen-/Footerflächen, dunkelblauer Rahmen, Rechnungsnummer und Datum rechts.
- Native Kundenfelder 6–8: `ORDER_ADDRESS`, `ORDER_ZIP`, `ORDER_CITY`.
- Native Datums-/Währungseinstellungen: `%d/%m/%Y`, Trennzeichen `.`, Währung `EUR`, Dezimalformat `2:,:.`.
- Der native Template-Footer nennt Gasthaus Zur Krone, Anschrift, Telefon, E-Mail, BZ Bau und Gastro GmbH und die USt-IdNr. `DE221544146`; die vierte Footer-Spalte ist leer.
- Es waren keine Bankverbindung, Zahlungsfrist oder Zahlungsreferenz in der geprüften Vorlage bzw. den relevanten Rechnungseinstellungen vorhanden.

Es wurden keine Unternehmens- oder Steuerangaben ergänzt oder erfunden. Die im Template vorhandenen Angaben wurden als lokaler Vorlageninhalt übernommen, nicht steuerlich bestätigt.

## 4. Umsetzung

- Das technische Phase-3a-PDF wurde durch ein TCPDF-Layout nach der nativen Krone-Vorlage ersetzt: originales Logo, Firmenkopf, Kundenanschrift, Nummer/Datum, Aufenthaltsdaten, Zimmerdetails, Einzelpositionen, Steuer je Position, Steuerzusammenfassung, Summen und Firmenfooter.
- Preise werden weiterhin ausschließlich aus den vom zentralen Accounting-Modell berechneten Positionen und Summen übernommen. Das Layout berechnet keine Steuer neu.
- Beträge erscheinen centgenau im deutschen Format. Mehrseitige Positionstabellen wiederholen ihren Tabellenkopf.
- Interne Regelversionen und Diagnosewerte werden nicht auf Kundenrechnungen ausgegeben.
- Vor Nummernreservierung werden Empfänger-, Zimmer- und Designangaben validiert. Fehlende Pflichtdaten blockieren die Nummernvergabe.
- `draft_snapshot` speichert `krone-native-v1.0`, Vorlagen- und Logohash, Firmenkopf, Footer, Seiten-/Formatparameter, Zimmernamen, Aufenthaltszeiträume, Nächte und Personen.
- Bestehende `issued`-Belege werden weiterhin idempotent zurückgegeben; das PDF wird nicht neu gerendert. Es erfolgte keine Schemaänderung an Nummerierung oder Integritätsmechanismen.
- Der Accounting Manager wurde auf 0.3.3 aktualisiert. Die allgemeine Abnahmebedingung in `PHASE-3B-SPEC.md` verweist auf B01–B37 und die jeweils relevanten C01–C18.

## 5. Geänderte Dateien

- `PHASE-3B-SPEC.md`
- `ARCHITECTURE.md`
- `CHANGELOG.md`
- `krone-accounting-manager.php`
- `includes/class-invoice-issuer.php`
- `includes/class-invoice-pdf.php`
- `tests/phase3b1.php` (neu)
- `PHASE-3B1-REPORT.md` (dieser Bericht)
- `PHASE-3B1-TESTS.md`

Keine Änderungen wurden an VikBooking-Core, Channel Manager, Breakfast Manager, nativen Rechnungsdateien oder bereits ausgestellten Rechnungs-PDFs vorgenommen.

## 6. Offene technische und fachliche Entscheidungen

1. **Manuelle Designabnahme:** Logo, Größen, Seitenumbrüche, Lesbarkeit und Footer müssen durch den Auftraggeber visuell freigegeben werden. Bis dahin bleibt das Layout eine lokale Testgestaltung.
2. **Zahlungsinformationen:** Bankverbindung, Zahlungsziel, Zahlungsreferenz und die fachlich korrekte Darstellung bereits eingegangener Zahlungen fehlen in der nativen Vorlage bzw. sind nicht freigegeben. Sie wurden deshalb nicht erfunden oder als Zahlungsforderung dargestellt.
3. **Pflichtangaben des Unternehmens:** Die im nativen Footer vorhandenen Rechts-/Steuerangaben sind nicht auf Aktualität oder Vollständigkeit geprüft. Handelsregister, Registergericht, Geschäftsführung, Steuernummer und weitere etwaige Pflichtangaben benötigen fachliche Bestätigung.
4. **Steuerliche Behandlung:** Die bereits dokumentierten Rundungsabweichungen des nativen VikBooking-Parsers bleiben bestehen. Die zentrale Berechnung ist maßgeblich; ungeklärte Fälle bleiben blockiert.
5. **Reale Kundendaten:** PDF-Tests verwendeten ausschließlich synthetische Kunden. Das Mapping realer Firmen-/Privatkundendaten und individueller VikBooking-Kundenfelder ist vor produktiver Verwendung mit fachlich freigegebenen Testdaten zu bestätigen.
6. **Mehrsprachigkeit:** Texte sind über das WordPress-Textdomain übersetzbar vorbereitet. Übersetzungskataloge, Auswahl der Belegsprache und länderspezifische Format-/Pflichtangaben sind nicht Bestandteil von 3b.1.
7. **PHP-Konfiguration:** Die LocalWP-PHP-Konfiguration versucht `php_imagick.dll` zu laden, obwohl die Datei fehlt. Die getestete PDF-Ausgabe war davon nicht beeinträchtigt; die LocalWP-Konfiguration sollte dennoch bereinigt werden.
8. **Wiederherstellung:** Die Datenbank wurde gesichert, aber eine Wiederherstellung in eine zweite lokale Instanz wurde in 3b.1 nicht getestet.

## 7. Manuelle Designprüfung

Die zehn PDFs sind im privaten Testarchiv abgelegt und können dort lokal geöffnet werden. Für die Abnahme sind mindestens die Einzelzimmer-, Firmenkunden- und Mehrseiten-PDF zu prüfen: Briefkopf/Logo, Empfängerblock, Zimmer-/Aufenthaltsangaben, alle Positionen, Steuer je Position, Steuerzusammenfassung, Summen, Wiederholung des Tabellenkopfs und Footer. Die Abnahme dieser Dokumente ist keine Freigabe für Versand, automatische Ausstellung oder Produktivbetrieb.

Nach der manuellen Designabnahme ist anzuhalten. Erst eine gesonderte Freigabe darf 3b.2 oder ein späteres Arbeitspaket starten.
