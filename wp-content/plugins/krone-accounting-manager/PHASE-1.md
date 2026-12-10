# Krone Accounting Manager · Phase 1

## Status und Reproduktion

Auf PHP 8.3.21 wurden zwölf synthetische Szenarien und die Schutzprüfungen ausgeführt. Eine vollständig isolierte WordPress-Installation wurde im Workspace nicht bestätigt. Die native VikBooking-Factory und die echte abstrakte Treiberklasse wurden mit in-memory Ersatzobjekten für WordPress, Datenbank und Steuerauflösung ausgeführt. Der native PDF-Generator, seine Rechnungsnummernvergabe und der Channel-Manager-Import wurden nicht ausgeführt.

```powershell
php krone-accounting-manager/tests/run.php
```

Der Lauf benötigt das Plugin und den VikBooking-1.8.20-Quellcode nebeneinander. Er lädt keine WordPress-Konfiguration. Er benötigt keine Datenbank, Zugangsdaten oder Netzwerkverbindung.

## Dateien und Schnittstellen

| Datei | Inhalt |
|---|---|
| `krone-accounting-manager.php` | WordPress-Einstieg. `krone_accounting_prototype_enabled()` prüft die Testfreigabe. Der Filter `vikbooking_load_einvoicing_drivers` registriert den vorab geladenen Treiber unter dem Kurznamen `krone_accounting_prototype.php`. |
| `includes/class-breakfast-allocation.php` | `Krone_Accounting_Breakfast_Allocation::room()` zerlegt den Bruttowert je Zimmer. `summarize()` summiert Bruttocents je Steuersatz und rundet die darin enthaltene Steuer einmal je Satz kaufmännisch. Diese Klasse hat keine WordPress- oder VikBooking-Abhängigkeit. |
| `includes/class-invoice-driver.php` | `VikBookingEInvoicingKroneAccountingPrototype` implementiert den abstrakten Treibervertrag. `elaborateBookingDetails()` passt `room_cost` oder `cust_cost` sowie `extracosts` in der Rechnungskopie an. `fingerprint()` bindet die Freigabe an den Buchungsstand. `roomTaxRate()` und `taxRate()` prüfen die Steuerzuordnung. `cents()` und `decimal()` übersetzen an der Datenformatgrenze. Die Methoden zur E‑Rechnungserzeugung und Löschung führen keine Aktion aus. |
| `tests/fixtures.php` | `accountingFixtures()` baut die zwölf synthetischen Fälle. Die dort gewählten Steuer-IDs sind ausschließlich Testdaten. |
| `tests/run.php` | Synthetische Laufzeit und Assertions. `projectNativeTax()` schätzt separat das Verhalten des nativen Parsers anhand seines Quellcodes. |
| `PHASE-1.md` | Umfang, Ergebnisse, Grenzen und empfohlene nächste Integrationsprüfung. |

Nachgewiesene VikBooking-Aufrufe sind `VBOEinvoicingFactory::loadDrivers()`, `VikBookingEInvoicing::elaborateBookingDetails()`, `VikBooking::ivaInclusa()`, `VBOMealplanManager::getPriceData()` und die Steuerauflösung mit `VBOTaxonomySummary::getTaxRateRecord()` bzw. `getTaxRecordFromRatePlan()`. Die Abhängigkeiten der Factory wurden simuliert. Ihr tatsächlicher Loader instanziierte die Treiberklasse. Ein eigener PMS-Bericht war für den Treibernachweis nicht erforderlich.

## Testmatrix

Alle Beträge in Euro. Die Spalte **Treiberpositionen** zeigt die tatsächlich geprüften Eingaben für die native Rechnung, in Reihenfolge Unterkunft, Speisen, Getränke und gegebenenfalls weitere Positionen. Es wurde kein PDF ausgegeben. **Zentral** zeigt die übereinstimmenden Soll- und Istwerte des Cent-Testlaufs. Gutschein und Erstattung werden dabei **im Test** proportional auf die Bruttobeträge je Satz verteilt. Diese Regel ist eine Testannahme und noch keine implementierte Belegkorrektur.

| Fall | Buchung / Zahlung laut Testdaten | Treiberpositionen brutto | Zentral brutto / netto / Steuer | Zentral 7 % / 19 % | Native Prognose netto / Steuer; je Satz |
|---|---|---|---|---|---|
| 1 Direkt, eine Person | 70,00 / 70,00 fällig | 60,00 + 7,00 + 3,00 | 70,00 / 65,14 / 4,86 | 4,38 / 0,48 | 65,13 / 4,87; 4,39 / 0,48 |
| 2 Direkt, zwei Personen | 110,00 / 110,00 fällig | 90,00 + 14,00 + 6,00 | 110,00 / 102,24 / 7,76 | 6,80 / 0,96 | 102,23 / 7,77; 6,81 / 0,96 |
| 3 Zwei Nächte | 220,00 / 220,00 fällig | 180,00 + 28,00 + 12,00 | 220,00 / 204,47 / 15,53 | 13,61 / 1,92 | 204,47 / 15,53; 13,61 / 1,92 |
| 4 Zwei Zimmer, gemischt | 160,00 / 160,00 fällig | 60,00 + 7,00 + 3,00 + 90,00 | 160,00 / 149,25 / 10,75 | 10,27 / 0,48 | 149,24 / 10,76; 10,28 / 0,48 |
| 5 Ohne Frühstück | 70,00 / 70,00 fällig | 70,00 | 70,00 / 65,42 / 4,58 | 4,58 / 0,00 | 65,42 / 4,58; 4,58 / 0,00 |
| 6 Booking.com simuliert | 70,00 / kein OTA-Zahlungsereignis | 60,00 + 7,00 + 3,00 | 70,00 / 65,14 / 4,86 | 4,38 / 0,48 | 65,13 / 4,87; 4,39 / 0,48 |
| 7 Parkplatz als Zusatzkosten | 82,00 / 82,00 fällig | 60,00 + 7,00 + 3,00 + 12,00 | 82,00 / 75,23 / 6,77 | 4,38 / 2,39 | 75,21 / 6,79; 4,39 / 2,40 |
| 8 Gutschein | 63,00 / 63,00 fällig | 60,00 + 7,00 + 3,00, Gutschein −7,00 im Buchungskopf | 63,00 / 58,63 / 4,37 | 3,94 / 0,43 | 58,62 / 4,38; 4,39 / 0,48 |
| 9 Anzahlung | 70,00 / 20,00 bezahlt, 50,00 Rest | 60,00 + 7,00 + 3,00 | 70,00 / 65,14 / 4,86 | 4,38 / 0,48 | 65,13 / 4,87; 4,39 / 0,48 |
| 10 Teilerstattung | 70,00 / 70,00 bezahlt, 10,00 Erstattung | 60,00 + 7,00 + 3,00, Erstattung −10,00 im Buchungskopf | 60,00 / 55,83 / 4,17 | 3,76 / 0,41 | 55,83 / 4,17; 4,39 / 0,48 |
| 11 Revidierter Stand | 140,00 / 140,00 fällig | 120,00 + 14,00 + 6,00 | 140,00 / 130,27 / 9,73 | 8,77 / 0,96 | 130,27 / 9,73; 8,77 / 0,96 |
| 12 Wiederholung | 70,00 / 70,00 fällig | 60,00 + 7,00 + 3,00 | 70,00 / 65,14 / 4,86 | 4,38 / 0,48 | 65,13 / 4,87; 4,39 / 0,48 |

**Ausgeführt:** Treiberregistrierung über die native Factory im synthetischen Lauf, vollständige Cent-Aufteilung, Übergabe der Zeilen an die Rechnungskopie, Gleichheit der Ergebnisse aus Direkt- und OTA-Testdaten und erneuter Aufruf ohne weiteren Abzug. Buchungsfelder einschließlich Zahlbeträgen, Rabatt und Erstattung blieben in allen Fällen identisch. Ein abweichender Buchungsstand, mehrdeutige Zimmer, nicht abgeglichene `optionals` und ein aufgebrauchter Unterkunftsanteil wurden abgewiesen. Fehler eines Zimmers übernahmen keine Teilergebnisse. Fall 11 prüfte auch, dass eine Änderung unter der alten Freigabe abgewiesen wird. Der Vorzustand lag dabei lediglich im Speicher des Tests.

**Quellcodeprojektion, keine native Ausgabe:** VikBooking rundet den tarifgebundenen Netto-Zimmerpreis auf Anzeigegenauigkeit. Beim individuellen Zimmerpreis und den Zusatzkosten verwendet es den kleineren Wert aus ungerundetem und gerundetem Netto. Die Prognose nimmt zwei Nachkommastellen und keinen Steuerdeckel an. Bei Gutschein und Erstattung passt der PDF-Pfad die Gesamtsteuer proportional an, während die ausgegebene Steuersatzübersicht aus den vorher aufgebauten Positionssteuern stammt. Siehe `sayCostMinusIva()`, `sayOptionalsMinusIva()`, `sayPackageMinusIva()` und `parseInvoiceTemplate()` in `vikbooking/site/helpers/lib.vikbooking.php`. Fall 1 zeigt bereits einen möglichen Cent Unterschied. In Fall 10 stimmen die Gesamtbeträge der Prognose überein, obwohl die Steuern je Satz abweichen.

**In allen zwölf Fällen offen:** tatsächliche PDF-Positionen, Checkout-Steueranzeige, PayPal- und VikStripe-Aufrufe, Ausgabe der nativen PMS-Berichte und tatsächliche Fortschreibung des Rechnungsnummernkreises. Der Treiber schreibt keine der zugrunde liegenden Daten. Laut Quellcode liest klassisches PayPal die Netto- und Steuerwerte aus dem Checkout, während VikStripe den zu zahlenden Gesamtbetrag übernimmt. Der Standard-PMS-Umsatzbericht liest `orders.tot_taxes`. Diese Pfade erhalten vom Prototyp keine korrigierten Werte. Ein realer OTA-Import ist ebenfalls offen. Im Test wurde keine Rechnungsnummer angefragt oder vergeben.

## Freigabegrenzen und Fehlerverhalten

- Die Registrierung setzt WP-CLI, WordPress-Umgebung `local`, die ausdrückliche Konstante `KRONE_ACCOUNTING_ISOLATED_TEST === true` und eine nichtleere `KRONE_ACCOUNTING_TEST_FIXTURES` voraus. Der Treiber prüft diese Bedingungen auch beim Aufruf. Der Umgebungswert allein garantiert keine getrennte Datenbank. Die tatsächliche Isolation muss vor einem Integrationslauf geprüft werden.
- Nur explizit freigegebene synthetische Buchungsstände werden verarbeitet. Im Prototyp bestätigt der Testdatensatz die Inklusion je Zimmer. Eine produktive Direktraten- oder OTA-Erkennung gehört nicht zur Phase. Der Testpfad verwendet Bruttotarife, Erwachsene, einen positiven Unterkunftsrest und eindeutige Steuerzuordnungen ohne Steuerdeckel. Kinder, Split Stays, Pakete, Netto-Tarife und die automatische Abstimmung bereits gebuchter Frühstückspositionen bleiben offen. Bestehende Zusatzkosten müssen im Testdatensatz explizit bestätigt sein. Bei nicht aufgelösten nativen Optionen oder bereits gleich benannten Frühstückspositionen bricht der Treiber ab.
- Bei einem Fehler in `elaborateBookingDetails()` wird die Rechnungskopie nicht geändert. Die Exception unterbricht im geprüften direkten Generatorpfad den nachfolgenden PDF-Aufruf, **garantiert jedoch keinen Abbruch der gesamten nativen Rechnungserstellung**. Der Generator kann zu diesem Zeitpunkt bereits einen Rechnungsdatensatz eingefügt haben. Für Aufrufer, Rückabwicklung oder parallele Ausstellungswege gibt es hier keine transaktionale Garantie. `generateEInvoice()` liefert bewusst `false`. Der native Aufrufer kann diesen Rückgabewert als Warnung melden und mit dem PDF fortfahren.
- Die Wiederholungsprüfung gilt nur für die Rechnungskopie. Der native Generator kann eine vorhandene PDF-Datei neu erzeugen und ersetzen. Der Prototyp übernimmt keine Archivierung und sperrt keine native Neuausgabe.

## Empfohlener nächster Integrationsnachweis

Für den separat freizugebenden Test eine entbehrliche, lokal gebundene WordPress-Installation mit eigener MariaDB, eigener PDF-Ablage und Kopien der installierten Erweiterungsversionen verwenden. Eine frische Datenbank ausschließlich mit synthetischen Buchungen und reservierten Testnummern befüllen. Externen Netzwerkzugriff, Mailversand, andere Rechnungstreiber und Scheduler in dieser Umgebung unterbinden. Den nativen Generator dann gezielt per WP-CLI aufrufen und Testbelege, Datenbankstände sowie den Nummernzähler vor und nach jedem Lauf vergleichen.

Zuerst den einzelnen Cent Unterschied im Referenzfall, danach die Steuersatzübersicht nach Gutschein und Erstattung prüfen. Wenn sich die Prognose bestätigt, muss Phase 2 eine Ausgabe aus dem festgeschriebenen Steuerstand oder einen nachgewiesen gleichwertigen nativen Rechenweg vorsehen. Der Prototyp liefert keinen produktionsreifen Belegpfad.
