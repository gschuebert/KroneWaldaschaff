# Phase 3b.5 – Benutzerhandbuch

Öffnen Sie im WordPress-Backend **Krone Accounting → Rechnungen** mit einem Administratorkonto.

## Finden und prüfen

1. Wählen Sie den Archivbereich. **Testbelege** ist die Standardauswahl. Er enthält Rechnungsnummern mit dem Präfix TST- oder PDFs aus dem Archivunterordner test/. **Weitere Belege** zeigt den übrigen Bestand separat.
2. Geben Sie einen Teil der Rechnungsnummer, Buchungsnummer, des Kundennamens oder der Firma ein. Kombinieren Sie die Suche mit den Datums- und Statusfiltern. Der Leistungszeitraum findet Belege, die sich mit dem eingegebenen Zeitraum überschneiden. Der Kanalfilter erwartet den gespeicherten Kanalwert, etwa direct oder synthetic-local-test.
3. Klicken Sie auf eine verlinkte Spaltenüberschrift, um die Sortierung zu ändern. Wählen Sie 20, 50 oder 100 Einträge pro Seite.
4. Öffnen Sie die Rechnungsnummer für die Belegdetails. Dort finden Sie die eingefrorenen Daten, Belegreferenzen, die ursprüngliche Buchung in VikBooking und die beiden Historien. Über **PDF-Integrität prüfen** aktualisieren Sie das protokollierte Prüfergebnis. Die bestehende Vorschau für einzelnen lokalen Testversand befindet sich am Ende der Detailansicht.

## Originale herunterladen

Klicken Sie in der Liste auf **Laden** oder im Beleg auf **Original-PDF laden**. Für ein ZIP markieren Sie die gewünschten ausgestellten Belege auf der aktuellen Seite und klicken auf **Ausgewählte Original-PDFs als ZIP laden**. Pro Auswahl sind bis zu 100 Dateien mit zusammen 32 MiB möglich. Die Dateinamen im ZIP beginnen mit der Beleg-ID, gefolgt von der Rechnungsnummer.

Vor der Ausgabe prüft WordPress Berechtigung und Sicherheitsnonce. Jede ausgewählte Datei wird auf Größe, SHA-256 und PDF-Header geprüft. Bei einem Fehler nennt die Seite den Grund und die Beleg-ID. Gehen Sie zurück und korrigieren Sie die Auswahl.

## Kennzahlen lesen

Die Kennzahlen beziehen sich auf alle gefilterten Treffer im gewählten Archivbereich, über alle Seiten hinweg. Die Anzahl und die Beträge berücksichtigen ausgestellte Rechnungsbelege. Netto, Umsatzsteuer und Brutto werden je Währung ausgewiesen. Offene Versandaufträge umfassen wartende Aufträge und solche in Bearbeitung. Beide Versandzähler zählen alle passenden Aufträge je gefiltertem Beleg. Für die Statusspalte und den Versandfilter gilt der jüngste Auftrag pro Beleg. Die Kennzahlen dienen der Archivverwaltung.
