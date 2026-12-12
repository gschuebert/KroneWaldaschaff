# Phase 3b.5 – Erweitertes Rechnungsarchiv

Stand 12. Dezember 2026 · Accounting Manager 0.3.7 · VikBooking 1.8.23

## Umsetzung

- Die WordPress-Seite **Rechnungen** zeigt einen gefilterten Archivbereich mit sortierbaren Spalten und serverseitiger Pagination. Die Kennzahlen gelten für alle passenden Belege des gewählten Bereichs und trennen Beträge nach Währung.
- Die Detailansicht zeigt eingefrorene Kunden-, Buchungs-, Positions-, Steuer- und Designinformationen, die Regelversion, PDF-Metadaten, Dokument- und Versandereignisse. Der Link zur VikBooking-Buchung dient der Navigation.
- Einzel- und ZIP-Downloads liefern integritätsgeprüfte Original-PDFs über geschützte WordPress-Endpunkte. Ein fehlerhafter oder bereichsfremder Beleg bricht die gesamte ZIP-Anforderung ab.
- Die Darstellung unterstützt die geplanten Typen Rechnung, Storno, Korrektur, Anzahlung und Schlussrechnung. Die bestehende Referenzspalte verbindet Ursprungsbeleg und zugehörige Dokumente. Die fachliche Ausstellung dieser zusätzlichen Typen bleibt den folgenden Phasen vorbehalten.

## Sicherung vor der Umsetzung

Ausgangscommit war 6e565aac. Die Plugin- und Datenbanksicherung liegt unter **%TEMP%/krone-phase3b5-20261212-093538**.

| Datei | Bytes | SHA-256 |
| --- | ---: | --- |
| plugin-0.3.6.zip | 261.350 | 0089105d0008a7cae3296c09b21e20a59eaa39889cfab1b6fda7560582485dcd |
| local.sql | 74.289.541 | 758ccc71df26418a75fef8299e8fc909385cff58d611f8f7046ab26efc931304 |

## Betriebsgrenzen

ZIP verwendet die PHP-Erweiterung zip und ein schreibbares temporäres Verzeichnis außerhalb des Webroots. Je Anforderung gelten bis zu 100 PDFs und 32 MiB Gesamtgröße der Originale. Der Status in der Liste bezieht sich auf die letzte protokollierte Prüfung. Details zu Testbelegen, Kennzahlen und Bedienung stehen im [Benutzerhandbuch](./PHASE-3B5-USER-GUIDE.md). Prüfungen und offene Abnahmepunkte stehen im [Testprotokoll](./PHASE-3B5-TESTS.md).

Die Phase endet mit der manuellen Abnahme. Phase 3b.6 bis 3b.8 sowie Phase 4 und 5 bleiben gesperrt.
