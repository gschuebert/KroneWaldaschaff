# Phase 3a – Anleitung zur manuellen Funktionsprüfung

## Voraussetzungen

- Lokale Umgebung `http://krone-local.local`.
- Als WordPress-Administrator angemeldet.
- Channel Manager und Stripe sind lokal deaktiviert.
- WordPress-Cron ist deaktiviert.
- Alle Testbuchungen sind synthetisch oder tragen eine lokale Test-ID.
- Nur Testprefix `TST-2026` verwenden.

## Rechnung prüfen

1. Menü `Krone Accounting` öffnen.
2. Eine vorhandene synthetische Buchungs-ID eingeben und Vorschau berechnen.
3. Positionen, Steuergruppen, Netto, Steuer und Brutto prüfen.
4. Bei Gutschein, Rabatt, Erstattung, unbekannter Mahlzeit oder Revisionsänderung muss `blocked` erscheinen.
5. Erst nach `calculated` darf unter `Krone Accounting -> Rechnungen` die Testbuchungs-ID eingegeben werden.
6. `Testrechnung festschreiben` anklicken.

## Wiederholung

1. Dieselbe Buchungs-ID erneut festschreiben.
2. Die Anzeige muss dieselbe Nummer und dasselbe Dokument zurückgeben.
3. Kein neues PDF und kein neuer Nummerncounterstand dürfen entstehen.

## Parallelität

1. Mehrere Browser-Tabs oder parallele Requests für dieselbe Buchungs-ID starten.
2. Akzeptanz: genau ein Belegstatus `issued`, genau eine Nummer, alle weiteren Antworten liefern denselben vorhandenen Beleg.

## Download und Integrität

1. In der Rechnungsliste den Eintrag mit status `issued` suchen.
2. `Integrität` anklicken.
3. Bei Erfolg `Integrität bestätigt` sehen.
4. `Download` nur für den bestätigten Beleg verwenden.
5. Die heruntergeladene PDF-Datei öffnen und prüfen:
   - Rechnungsnummer,
   - Rechnungsdatum,
   - jede Position,
   - Nettobetrag,
   - Steuerbetrag je Satz,
   - Bruttogesamtbetrag,
   - Leistungszeitraum,
   - Regelversion.

## Wiederanlauf

1. Einen synthetisch erzeugten Belegstatus über einen lokalen Testfehler auf `failed` setzen oder einen Archivfehler simulieren.
2. In der Rechnungsliste `Wiederholen` wählen.
3. Prüfen: gleiche Nummer, neues PDF, status `issued`, Integrität ok.
4. Keine erneute Fachberechnung oder Nummerneubelegung darf stattfinden.

## Nachträgliche Änderung

1. Eine synthetische Buchung ändern.
2. Die alte Rechnung muss weiterhin exakt unverändert verfügbar sein.
3. Die neue Ausstellung darf nur mit neuem Revision/Fingerabdruck erfolgen.
4. Bestehende Original-PDF darf nicht ersetzt oder überschrieben werden.

## Sicherheitsprüfung

Vor jeder manuellen Sitzung prüfen:

- Channel Manager deaktiviert.
- Stripe/WikStripe deaktiviert.
- `DISABLE_WP_CRON=true`.
- Keine produktive Nummer.
- Keine echte OTA-Buchung.
- Keine echte Kundendatenbankzeile als Rechnungskunde verwenden.
- Keine Download-URL öffentlich teilen.

## Stoppen und Eskalieren

Bei folgenden Bedingungen Ausstellung sofort stoppen:

- `status=blocked`.
- Integritätsprüfung `failed`.
- Buchungsrevision passt nicht zum Entwurf.
- Testprefix fehlt oder ist unklar.
- PDF enthält nicht den zentralen Centstand.
- externe Pluginaktivität oder Cronlauf wird erkannt.

Bei Grundsatzfragen keine Produktivnummer oder Steuerentscheidung selbst festlegen; die offene Liste in `PHASE-3A-REPORT.md` prüfen.
