# Phase 3b.7 · Umsetzungsbericht

Accounting Manager 0.3.10 · VikBooking 1.8.23 · LocalWP. Ausgangscommit 8c8da2c4. Die [Spezifikation](./PHASE-3B7-SPEC.md) und die anschließende lokale Freigabe bestimmen den Umfang.

## Sicherung vor der Umsetzung

Verzeichnis **%TEMP%/krone-phase3b7-20261212-173759**.

| Datei | SHA-256 |
| --- | --- |
| plugin-0.3.9.zip | 077801c3025b386c2b521b53e7d40b1542009607ed1e8df9da27ec9673d6eb10 |
| local.sql | 1d5ec94885b455ba1088c1d1991335e12725e07e58fa9d5511fbd3b1302827b1 |

## Bestehende Formularänderung aus 3b.6b

Die bereits vorhandene Änderung in class-invoice-correction-admin.php hält bei fehlgeschlagener Prüfung Fallart, Felder und Häkchen fest und öffnet die Ersatzangaben wieder. Die Datei ist bytegleich mit der Sicherung. Sie ist getrennt von der Phase-3b.7-Implementierung versioniert.

## Lokaler Ablauf

- Feste und prozentuale Anzahlungsraten mit eigenem TST-ANZ-Nummernkreis verwenden den eingefrorenen Bruttobelegplan. Festbeträge bei gemischten Sätzen müssen genau einer Steuergruppe zugeordnet sein. Prozentbeträge werden je genehmigter Gruppe berechnet.
- Bestätigte synthetische Eingänge bleiben in der bestehenden Ereignistabelle. Neue buchungsbezogene Einträge verwenden original_id 0. Die getrennte Zuordnungstabelle ergänzt Ereignisse um append-only Revisionen. Ein bestehender Eingang kann auf mehrere Belege oder Steuergruppen aufgeteilt werden. Das Ereignis wird dabei einmal erfasst.
- Die Schlussrechnung erhält eine TST-SCHLUSS-Nummer. Netto, Umsatzsteuer und Brutto der erbrachten Leistungen, steuerlich abzuziehende Zahlungsteile, steuerlicher Restbetrag, weitere Zahlungen und Zahlbetrag sind separat nachvollziehbar. Ausgestellte Anzahlungen bleiben archiviert. Offene Anzahlungsforderungen sind bei erfolgreicher Schlussabrechnung in der aktiven Kette abgelöst.
- Storno nach vereinnahmter Anzahlung bietet ausschließlich eine blockierte Rechenvorschau. Es gibt keinen Ausstellungsweg für Fall 11.
- Der zentrale Issuer verwendet eine Buchungssperre, Reservierung, private PDF-Ablage und transaktionale Festschreibung. Zuordnungen und steuerlich abgesetzte Zahlungsteile sind im Schlussbeleg eingefroren. Die bestehenden Download- und Einzelversandpfade verwenden die neuen Dokumente nach Ausstellung.

## Grenzen und offene Freigaben

Vorhandene oder reservierte Anzahlungsbelege sperren die reguläre Rechnungsausstellung. Schlussrechnungen werden manuell vorbereitet und bestätigt. Zahlungsereignisse und Zuordnungen können bis zur Schlussreservierung im Anzahlungsablauf erfasst werden. Nach Schlussausstellung sind entscheidungsbedürftige Änderungen oder Rückflüsse gesperrt. Vorabzahlungen am gleichen Kalendertag wie der Leistungsabschluss werden zur Klärung blockiert, da die Testquelle nur Zahlungsdaten und keine zweifelsfreie Uhrzeit liefert.

Die Verlängerung ist auf eine dokumentierte Zusatznacht bei eindeutig aufteilbarer Zimmerposition, unverändertem Empfänger und historisch stabiler Regel begrenzt. Verkürzungen, Änderungen des Leistungsempfängers, Satzwechsel, Gebühren, Kautionen, Fremdwährungen und historische offene Rückflüsse bleiben gesperrt. Ausstehende Entscheidungen betreffen insbesondere produktive Zahlungsquellen, Steuerzeitpunkt und Korrekturperiode, Ablösung offener Anzahlungsforderungen, produktive Nummernkreise und Storno nach Vereinnahmung. Gebuchte Überzahlungen bleiben zur manuellen Klärung.

Die Umsetzung führt weder externe Zahlungsaufrufe noch automatische Zahlungsanforderungen, Mahnungen oder Rückerstattungen aus. Phase 3b.6c, 3b.8 sowie Phase 4 und 5 bleiben gesperrt.
