# A6 · Manuelle Abnahme

1. **Krone Accounting → Produktionsvorbereitung** öffnen. Die neun Voraussetzungen und Sperrgründe prüfen. Ausstellung, Versand und Jobs müssen gesperrt bleiben.
2. Vorschläge für Stichtag, Auslöser, Ausstellungsjahr und drei Kreise mit [Produktionskonfiguration](PRODUCTION-CONFIGURATION.md) vergleichen. Keine echten Bankdaten in LocalWP eingeben. Ein gespeicherter Testentwurf bestätigt keine fachliche Entscheidung.
3. Unter **Krone Accounting → Rechnungen** im Bereich Test die folgenden Nummern suchen. Original-PDF öffnen und Kopf, Logo, Anschrift, Zahlungsstand und Spalten prüfen. Die Leistungsdaten sind synthetisch und liegen absichtlich vor dem geplanten Stichtag.
4. Über die verknüpften Belege die Inversion und den Ersatz prüfen. In der Testauswahl zusätzlich einen ZIP-Download prüfen.

| Buchung | Beleg | Erwartung |
|---|---|---|
| 726717929 | TST-2026-00000247 | Parallele Ausstellung, genau einmal 90 € bezahlt |
| 897662425 | TST-2026-00000248 | Frühstück, Garage 11,90 €, insgesamt 101,90 € offen |
| 804793410 | TST-2026-00000249 | 90 € bezahlt, 0 € offen |
| 804793411 | TST-2026-00000250 | 0 € bezahlt, 90 € offen |
| 743489470 | TST-2026-00000252 und TST-STORNO-00000200 | 90 € und −90 €, Rückfluss ausstehend |
| 732687726 | TST-2026-00000258, TST-STORNO-00000206 und TST-ERSATZ-00000082 | 200 € und −200 €, Ersatz 140 €, nach 50 € Rückfluss verbleiben 10 € Guthaben |

Die zugehörigen temporären VBO-Buchungen sind nach dem CLI-Lauf nicht mehr für Live-Vorschau oder Versand vorhanden. Rechnungen und Snapshots bleiben im Archiv. Bitte diese Belege für die Abnahme verwenden. Frühere Entwicklungsmuster wie 224 zeigen noch JSON in der Empfängeranschrift.

A7, A8 und A9 bleiben gesperrt.
