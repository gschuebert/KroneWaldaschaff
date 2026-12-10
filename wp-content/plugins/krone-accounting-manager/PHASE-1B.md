# Krone Accounting Manager · Phase 1b

## Schnittstellen und Integration

Zielversion ist VikBooking 1.8.23. Für den Test wurde das [offizielle Versionsarchiv](https://downloads.wordpress.org/plugin/vikbooking.1.8.23.zip) in einen temporären Ordner entpackt. Die Workspace-Version 1.8.20 diente als Vergleich. Der Code von VikBooking, Channel Manager und Breakfast Manager blieb unverändert.

| Schnittstelle | Verifikation |
|---|---|
| `vikbooking_load_einvoicing_drivers` und `VBOEinvoicingFactory::loadDrivers()` | Die originale Factory beider Versionen instanziierte den registrierten Krone-Treiber. WordPress-Dispatcher und Datenbankzugriffe wurden simuliert. |
| `VikBookingEInvoicing::elaborateBookingDetails()` | Die originale Basisklasse wurde geladen. Der Test ruft die Methode des Krone-Treibers auf den getrennten Rechnungskopien auf. Die Aufrufreihenfolge im tatsächlichen Generator wurde anhand beider Quellversionen geprüft. |
| `VikBooking::parseInvoiceTemplate()` | Der originale Parser beider Versionen erzeugte aus den Rechnungskopien tatsächliches Rechnungs-HTML. Datenbank, WordPress-Konfiguration und Übersetzungsumgebung wurden simuliert. Das minimale Testtemplate prüft Positionen, Brutto, Netto und Steuern. |
| `VikBooking::ivaInclusa()`, `VBOTaxonomySummary` und `VBOMealplanManager` | Die originalen Klassen und Methoden beider Versionen wurden aufgerufen. Tarife und Steuerzuordnungen stammen aus synthetischen SQL-Antworten. |
| `vikbooking_before_generate_invoice`, `generateBookingInvoice()`, Nummernkreis und PDF-Ausgabe | Quellcodevergleich. Der Generator kann weiterhin einen Rechnungsdatensatz anlegen, bevor der Treiber prüft. Eine Treiber-Exception garantiert daher keinen vollständigen Abbruch ohne Nebenwirkungen. Nummernkreis, PDF-Ausgabe und Transaktionsverhalten wurden nicht ausgeführt. |
| Native PMS-Berichte | Kein Berichtstreiber registriert. Die native Auswertung liest weiterhin die operativen Felder der Buchung. Die Änderungen an der Rechnungskopie werden dort nicht übernommen. |

`Krone_Accounting_Breakfast_Provider::resolve()` bildet die Felder aus Buchungskopf und Zimmerzeile auf den bestehenden Vertrag von `Krone_Breakfast_Adapter::getBreakfastDetails()` ab. Der Adapter wird lesend aufgerufen. Es entsteht kein neuer Mahlzeitenstand. Der Accounting Manager besitzt keine zweite Erkennung und die Testfreigaben enthalten kein manuelles Inklusionsmerkmal mehr. Maßgeblich sind die nativ hinterlegte Mahlzeit und der vom Breakfast Manager gegebenenfalls bereits beobachtete Tarifstand. Das Verhalten bei fehlender Schnittstelle, unbekannter Inklusion und Widersprüchen ist ein kontrollierter Abbruch für freigegebene Testfälle. Native Options-IDs werden in dieser Phase nicht zur finanziellen Abstimmung verwendet. Mehrdeutige Zusatzleistungen bei inkludiertem Frühstück bleiben ein Abbruchfall.

Änderungen in dieser Phase sind der neue Provider, der angepasste Rechnungstreiber, die Testdaten und der CLI-Test mit `tests/native-runtime.php`. Der gemeinsame Kalkulator für Centbeträge ist unverändert. Die Testfreigabe erfordert weiterhin WP-CLI, Umgebung `local`, ein ausdrückliches Testkennzeichen und freigegebene synthetische Buchungen. Der Prototyp schreibt weder Reservierungs- noch Zahlungsdaten und verändert ausschließlich die Zimmerdaten im Arbeitsspeicher der Rechnung.

## Messergebnisse

Alle Beträge in Euro. Beide Versionen lieferten dieselben Ergebnisse. Die Bruttobeträge der ausgegebenen Positionen und der Rechnung entsprachen in allen Fällen dem erwarteten Stand. Die Rabatt- und Erstattungsaufteilung der Referenz bleibt eine Testannahme aus Phase 1.

| Fall | Beleg brutto | Zentral netto / USt | Natives HTML netto / USt | Natives HTML USt 7 % / 19 % |
|---|---:|---|---|---|
| 1 Direkt, eine Person | 70,00 | 65,14 / 4,86 | 65,13 / 4,87 | 4,39 / 0,48 |
| 2 Direkt, zwei Personen | 110,00 | 102,24 / 7,76 | 102,23 / 7,77 | 6,81 / 0,96 |
| 3 Zwei Nächte | 220,00 | 204,47 / 15,53 | 204,47 / 15,53 | 13,61 / 1,92 |
| 4 Zwei Zimmer | 160,00 | 149,25 / 10,75 | 149,24 / 10,76 | 10,28 / 0,48 |
| 5 Ohne Frühstück | 70,00 | 65,42 / 4,58 | 65,42 / 4,58 | 4,58 / 0,00 |
| 6 Synthetische Booking.com-Buchung | 70,00 | 65,14 / 4,86 | 65,13 / 4,87 | 4,39 / 0,48 |
| 7 Zusätzlicher Parkplatz | 82,00 | 75,23 / 6,77 | 75,21 / 6,79 | 4,39 / 2,40 |
| 8 Gutschein | 63,00 | 58,63 / 4,37 | 58,62 / 4,38 | 4,39 / 0,48 |
| 9 Anzahlung | 70,00 | 65,14 / 4,86 | 65,13 / 4,87 | 4,39 / 0,48 |
| 10 Teilerstattung | 60,00 | 55,83 / 4,17 | 55,83 / 4,17 | 4,39 / 0,48 |
| 11 Revidierter Stand | 140,00 | 130,27 / 9,73 | 130,27 / 9,73 | 8,77 / 0,96 |
| 12 Wiederholung | 70,00 | 65,14 / 4,86 | 65,13 / 4,87 | 4,39 / 0,48 |

Im 70‑€‑Referenzfall erzeugt der native Parser die drei Positionen 60,00 €, 7,00 € und 3,00 €. Der Unterschied bei der 7‑%‑Steuer ist jetzt in der nativen Positionsberechnung reproduziert. Bei Gutschein und Teilerstattung addieren sich die angezeigten Steuern je Satz außerdem nicht zur ausgewiesenen Gesamtsteuer. Damit ist der Treibereingriff technisch nachgewiesen. Die unveränderte native Ausgabe erfüllt die zentrale Cent-Referenz nicht in allen Fällen.

## Reproduktion und offene Abnahme

```powershell
php krone-accounting-manager/tests/run.php
php krone-accounting-manager/tests/run.php 'C:\Pfad\zum\entpackten\vikbooking'
```

Der erste Befehl nutzt die Workspace-Version. Für 1.8.23 muss der zweite auf den Ordner des entpackten Releases zeigen. Alle Tests laufen ohne WordPress-Bootstrap, Datenbankverbindung und Netzwerkzugriff. Kein nativer PDF-Generator, Zahlungsdienst, echter OTA-Import, Cronjob oder Mailversand wurde ausgeführt. Eine vollständige isolierte WordPress-Installation war nicht bestätigt. Der lokale Docker-Daemon war nicht erreichbar.

Für einen später separat freigegebenen PDF-Test bleibt eine Wegwerf-Installation mit eigener Datenbank und PDF-Ablage erforderlich. Für Phase 2 sollte der festgeschriebene zentrale Steuerstand die Referenz für jede Belegausgabe sein. Die ausgeführten Parser-Tests zeigen, dass der native Parser dafür im derzeitigen Pfad keine durchgängige Ergebnisgleichheit garantiert.
