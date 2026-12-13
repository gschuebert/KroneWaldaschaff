# Phase 3c.3 · A3 · Native Zusatzleistungen

13.12.2026 · Lokal umgesetzt in 0.3.13 auf Basis 91dad7ff und VikBooking 1.8.23. A2 ist manuell abgenommen. A3 wartet auf die manuelle Abnahme. Keine Produktionsfreigabe.

## Lokaler Befund

Die einzigen nativen Stammsätze sind ID 1 Frühstück Speisen (7,00 EUR, Steuer-ID 2) und ID 2 Frühstück Getränke (3,00 EUR, Steuer-ID 1). Beide haben perday und perperson aktiviert. In 45 Zimmerzeilen steht Option 1, davon 23 mit Menge eins und 22 mit Menge zwei. Keine befüllten freien Zusatzkosten gefunden. Die vier Zimmerstammsätze enthalten aktuell keine zugehörige auswählbare Option in idopt. Die bestehenden historischen Zuordnungen bleiben unberührt. Keine der beiden Frühstücksoptionen wurde zur separaten Abrechnung freigegeben.

**Historische Grenze.** In ordersrooms.optionals stehen ID und Menge, kein Einzelpreis und kein historischer Steuersatz. In den lokalen orderhistory.data wurde kein entsprechender Options- oder idiva-Nachweis gefunden. Eine Differenz zwischen Zimmerpreis und total beweist weder Art noch Steuer. Eine rückwirkende Freigabe über heutige Stammdaten ist ausgeschlossen. Die vorhandenen 45 Zimmerzeilen brauchen eine fachliche Prüfung der Frühstückszuordnung. Eine reale Nicht-Frühstücksoption für die Positivabnahme fehlt.

## Varianten und Datenherkunft

| Variante | Ergebnis in A3 | Grundlage |
|---|---|---|
| Fester Bruttobetrag je Zimmeraufenthalt, Menge 1 | Unterstützt für explizit geprüfte ID und Bezeichnung in EUR, lokal 7 oder 19 Prozent | VBO-Zimmerzeile und zum Buchungsereignis gesicherter Festpreis, Steuer-ID und Satz |
| Mehrere unterschiedliche Festpreise und mehrere Zimmer | Unterstützt je eindeutiger Zimmerreservierung und Options-ID | Eigene Position je Zuordnung. Kein weiterer Gäste- oder Nächtefaktor |
| Frühstück als Option | Gesperrt | Gefahr doppelter Abrechnung. Die inkludierte Aufteilung bleibt unverändert |
| Menge, Personen, Nächte, Altersstaffeln, Prozentpreis, Deckel, Gebühren, Sonderparameter oder erkannter Preisfilter | Gesperrt | Kein zuverlässig gespeicherter einzelner Endwert für diese Varianten |
| Freie extracosts, unbekannte ID, fehlende Steuer oder Preisgrundlage | Gesperrt | Keine belastbare eindeutige historische Zuordnung |
| Nachträglich geänderte Positionen | Aktuelle Vorschau vor Ausstellung erforderlich. Danach manuelle Prüfung | Original, Snapshot und PDF bleiben erhalten. Keine automatische Ersatzrechnung |

## Technische Umsetzung

1. VBO bleibt für Auswahl und Berechnung verantwortlich. `vikbooking/site/helpers/lib.vikbooking.php:4646–4660,5243–5270,6410–6490` liefert getSingleOption und sayOptionalsPlusIva. Im geprüften Bruttomodus entspricht der einzelne Festpreis ohne Multiplikatoren dem gesetzten Optionspreis. Die Steuer wird getrennt über idiva und vikbooking_iva.aliq geprüft. Keine Rückrechnung aus einer Zahlung. Keine eigene Preisformel.
2. `vikbooking/admin/helpers/src/room/helper.php:930–1056,1141–1210` ermittelt heute zulässige Optionen. Bei regulären Optionen stehen quantity und der berechnete Kostenwert getrennt. Das liefert keine zuverlässige historische Mengenabrechnung. Die dortige Neuberechnung wird nicht als historischer Beweis benutzt.
3. `vikbooking/site/helpers/history.php:713–746` und `vikbooking/admin/helpers/src/platform/org/wordpress/dispatcher.php:32–65,97–115` liefern Filter und Aktion. Der Filter vikbooking_before_save_booking_history erhält zuerst das Filterergebnis, die Aktion vikbooking_after_save_booking_history dagegen direkt das Ereignis. Krone_Native_Services verbindet dasselbe Objekt vor und nach dem Insert und prüft die gespeicherte Historien-ID. Ein isolierter nachträglicher Aufruf des After-Hooks genügt nicht.
4. Nur im zulässigen lokalen A2-Kontext und mit konfigurierter Freigabeliste entsteht beim ersten NB, NC oder NP ein Nachweis. MB oder MW benötigt den unmittelbar vorigen erfassten Leistungsstand. Ein anfänglich leerer Stand ermöglicht eine spätere Ergänzung. Ohne vollständige Kette bleibt die neue Zusatzleistung gesperrt. Ein fehlgeschlagener Nachweis unterbricht die VBO-Buchung nicht. Die spätere Rechnungsprüfung sperrt.
5. Die nicht automatisch geladenen WordPress-Optionen `krone_vbo_services_<Buchung>_<Historien-ID>` enthalten Ereigniszeit, Gesamtbetrag und die damaligen Leistungszeilen einschließlich Zimmerbezug, ID, Name, Menge, Einzel- und Gesamtpreis in Cent, Steuer-ID, Basispunkten und Definitionshash. Keine Gastnamen oder Zahlungsdaten. Je Ereignis nur add_option, kein Überschreiben. Der Nachweis ist eine lokale Beobachtung mit Summenabgleich, kein von VBO geliefertes unveränderliches Einzelpreisarchiv.
6. Booking Draft prüft den Nachweis, aktuelle Variante und Gesamtsumme. Accounting Draft verarbeitet die Festpreise über den vorhandenen Weg separate_service nach der Zimmeraufteilung. Damit verwenden Vorschau, Steuergruppen und PDF dieselbe Centberechnung. Die Positionstabelle enthält die Steuer-ID, der Snapshot zusätzlich den Optionsbezug. Generator und Issuer vergleichen die Revision und lesen unter der Buchungssperre erneut. Die VBO-Schreibwege teilen diese Sperre nicht. Ein paralleler externer Schreibvorgang ist daher nicht transaktional ausgeschlossen.
7. Bei positiver Erstattung wird kein neuer Leistungswert aus dem veränderten total übernommen. Vollstorno bleibt an die bisherigen Voraussetzungen gebunden. Ersatz bei nativen Extras oder geänderter Optionszuordnung bleibt zur manuellen Prüfung gesperrt. Kein Vorgriff auf A4 oder A5.

## Sicherung, Zeit und Grenzen

Vor der ersten Änderung wurden Plugin und Datenbank unter `D:\dev\kronelocal\app\sql\krone-3c3-91dad7ff` gesichert. Das ZIP enthält 112 Einträge (438.911 Bytes), der SQL-Dump 81.678.412 Bytes mit Abschlussmarke. Kein Restore-Test in A3.

Lokale Sitzungszeit vom ersten Standcheck 13:04:01 bis zur abschließenden technischen Prüfung gegen 13:13:20 rund neun Minuten. Nach Zeitstempeln rekonstruiert etwa sieben Minuten für Analyse, Sicherung, Entwicklung einschließlich Testcode und Fehlerkorrektur sowie gut zwei Minuten für Tests und Auswertung. Der zusammenhängende Regressionslauf dauerte 71 Sekunden. Dokumentation und Commit folgten separat. Keine manuelle Abnahmezeit enthalten.

[Tests](PHASE-3C3-TESTS.md) · [Prüfrundgang](PHASE-3C3-USER-GUIDE.md). Es wurden weder VikBooking noch Breakfast Manager geändert. Kein externer Versand, keine Zahlungsaktion, kein globaler Cronlauf. A4–A9 bleiben gesperrt.
