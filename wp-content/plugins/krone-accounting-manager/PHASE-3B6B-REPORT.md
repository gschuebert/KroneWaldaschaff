# Phase 3b.6b · Lokale Storno- und Ersatzrechnungen

## Umfang und Sicherung

Ausgangsstand war Accounting Manager 0.3.8, Commit 35eb526a, VikBooking 1.8.23. Der unbezahlte lokale Vollstorno bleibt Teilpaket 3b.6a. Version 0.3.9 ergänzt die sieben in Phase 3b.6b freigegebenen synthetischen Fälle.

Die Sicherung vor der Umsetzung liegt unter **%TEMP%/krone-phase3b6b-20261212-153852**.

| Datei | Bytes | SHA-256 |
| --- | ---: | --- |
| plugin-0.3.8.zip | 307.468 | 53064d2d3409a44c958b143aedd869c27214b12b82e86c21481e05b71e08b88b |
| local.sql | 74.407.823 | 84e505dee1d1d1f7ff63e455c53b0cee534d1edce8050e045e3303e2ccbeca4b |

## Umsetzung

- Ein Administrator erfasst bestätigte synthetische Einzelzahlungen und genehmigt die daraus berechnete Vorschau. Die Zahlungsreferenz ist eindeutig. Der Vorgang speichert Freigabebenutzer, Zeit, Vorschauhash, Eingaben, bestätigte Einzelereignisse und ihre Zuordnung zum Ersatz oder zum manuellen Klärungsbetrag. VikBooking dient dem Abgleich.
- Gemeinsamer Buchungslock und Datenbanktransaktion reservieren Nummern und Relationen. Der Wiederanlauf prüft private PDF-Dateien und verwendet dieselben IDs und Nummern. Storno, Ersatz und ihre Zahlungszuordnung werden gemeinsam wirksam. Die gemeinsame Freigabe erfordert einen unveränderten Buchungs- und Zahlungsstand.
- Das Original bleibt mit Snapshot, PDF und Hash ausgestellt. Der Stornobeleg invertiert die historischen Beträge. Die Ersatzrechnung trägt eine eigene TST-ERSATZ-Nummer, beide Belegreferenzen und die berechneten Zahlungsangaben im Design krone-native-v1.0.
- Die Archivkette zeigt die Belege, den Saldo und die eingefrorene Zahlungsaufteilung. Reguläre Ausstellung und Generator respektieren den Korrekturzustand. Neue Belege verwenden die vorhandenen geschützten Downloads und den separat bestätigten lokalen Einzelversand.
- Zahlungen fallen außerhalb der Belegumsätze. Für Überzahlungen bleibt allein die manuelle Klärung. Die Korrektur startet weder Zahlungsanforderungen, Mahnungen, Rückerstattungen noch Mailversand.

## Grenzen und offene Freigaben

- Je synthetischer EUR-Buchung ist zunächst ein 3b.6b-Vorgang möglich. Wiederholte fachliche Korrekturketten und Ersatz einer bereits ausgestellten Ersatzrechnung sind gesperrt. Wiederholung desselben genehmigten Vorgangs bleibt möglich.
- Die lokale Aufenthaltsregel gilt für eine eindeutig bestimmbare Zimmerposition und genau eine zusätzliche oder entfallende Nacht. Bei Verkürzung müssen die historischen Centbeträge pro Nacht exakt teilbar sein. Bei Preisnachlass wird genau eine Position gemindert. Ein Änderungsnachweis und bei Zusatzleistungen die Bestätigung der bisherigen Nichtabrechnung sind verpflichtend.
- Unvollständige Legacy-Snapshots, unklare Zahlungsdaten, andere Währungen und Rechnungsadressaten, Gebühren, Nichtantritt, Zahlungsverrechnungen über mehrere Rechnungen, Anzahlungen, Rückerstattungen und Schlussbelege bleiben gesperrt.
- Der lokale Testpfad bestätigt den Leistungsnachweis administrativ. Die produktive Quelle, Empfängeridentitätsprüfung, Rollen, Nummernkreise, Pflichttexte, Steuersätze und steuerliche Berichtigungsperioden sind offen. Eine Steuerperiode wird nicht abgeleitet. Formelle Berichtigung ohne Vollstorno und Ergänzungsrechnung bleiben zurückgestellt.
- Ein nach Reservierung fachlich veränderter Zustand verlangt manuelle Klärung. Die vorhandene Reservierung und ihre Snapshots bleiben dabei erhalten. Eine automatische Neufreigabe oder Umnummerierung findet nicht statt.

Phase 3b.6c, 3b.7, 3b.8 sowie Phase 4 und 5 bleiben gesperrt. Die manuelle Abnahme steht aus.
