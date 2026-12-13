# A5 · Manuelle Abnahme

In **Krone Accounting → Rechnungen** die Originalnummer suchen, Detailansicht öffnen und die verknüpfte Stornorechnung aufrufen. Alle fünf Originale haben 90,00 EUR brutto. Jede Stornorechnung kehrt 90,00 EUR einschließlich der ursprünglichen Steueranteile um. Die Forderung beträgt danach jeweils null.

| Fall | Buchung | Original | Storno | Eingang | Bestätigt zurück | Noch zurück |
|---|---:|---|---|---:|---:|---:|
| Unbezahlt | 797387508 | TST-2026-00000204 | TST-STORNO-00000165 | 0 € | 0 € | 0 € |
| Ausstehend | 792878748 | TST-2026-00000205 | TST-STORNO-00000166 | 90 € | 0 € | 90 € |
| Vollständig | 757159747 | TST-2026-00000206 | TST-STORNO-00000167 | 90 € | 90 € | 0 € |
| Teilweise | 754594232 | TST-2026-00000207 | TST-STORNO-00000168 | 90 € | 50 € | 40 € |
| Fehlgeschlagen | 742443483 | TST-2026-00000208 | TST-STORNO-00000169 | 90 € | 0 € | 90 € |

Beim ausstehenden Fall sind die vollen 90 € vorgemerkt. Keinen weiteren Auftrag erteilen. Der Rückflussstand steht in der Archivansicht. Die Stornorechnung bestätigt ausschließlich die Rechnungskorrektur.

**Ersatzfall** · Buchung 748658988, TST-2026-00000211, TST-STORNO-00000172, TST-ERSATZ-00000074. Von 200 € Eingang bleiben nach 50 € Rückfluss 150 €. Auf den Ersatz entfallen 140 €, als Guthaben verbleiben 10 €.

Die Originale und Prüfvermerke bleiben im Archiv. Die temporären VBO-Buchungen stehen nach dem CLI-Lauf nicht mehr für Live-Prüfung oder Versand zur Verfügung. Ältere Entwicklungsmuster 71 und 72 im Ersatznummernkreis enthalten einen überholten zusätzlichen Saldo. Für die Abnahme bitte Ersatz 74 verwenden.

## Bedienung mit einer eigenen synthetischen Testbuchung

1. Im Profil krone als Administrator unter **Krone Accounting → Vorhandene Buchung prüfen** die interne VBO-Nummer eingeben. Einen Eingang zuerst über A4 bestätigen. Buchungsstatus ausschließlich in VBO ändern.
2. **Storno und Rückfluss prüfen** öffnen. Original, Zahlung, VBO-Summen und Historienhinweise abgleichen. Auch ohne Rechnung kann ein Guthaben bestehen.
3. Nur bei vorliegendem Einzelbeleg Rückfluss-ID, EUR-Betrag, ursprünglichen Vorgangszeitpunkt und Status eingeben. Für Stripe Konto, Intent, Charge und Quelle prüfen. Stripe verwendet re_…, andere Wege eine eindeutige TST-Referenz. Bei Statuswechsel dieselben Vorgangsdaten verwenden. Keine Karten- oder Kontoauszugsdaten eingeben.
4. Quellenprüfung bestätigen und **Nachweis speichern**. Bei fehlender Bestätigung offen lassen. Die Maske führt keine Auszahlung aus.
5. Anspruch und Periode getrennt prüfen. Nur bei synthetisch genehmigter Grundlage eine TST-Nachweis-ID und vollständigen Anspruchswegfall oder genehmigte Leistungskorrektur wählen. **Prüfung bestätigen**. Gebühren und Nichtantritt an die Buchhaltung geben.
6. Bei bestehendem Original im Archiv den Korrekturvorgang öffnen. Fallart, neutralen Leistungsgrund und Nachweis eintragen. Bei Vollstorno vollständigen Wegfall bestätigen. Vorschau mit Original, Steuern, Zahlungssaldo und ggf. Ersatz vergleichen und gesondert ausstellen. Ohne Original entfällt dieser Schritt.
7. Bei geänderten Daten oder nach 15 Minuten erneut prüfen. Veraltete Versandaufträge nicht weiterverwenden. Bei unklarem Versandstatus zuerst den tatsächlichen Versand klären.
