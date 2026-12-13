# Phase 3c.3 · Manuelle Abnahme

**Nur LocalWP, Profil krone, Produktion gesperrt.** Kein Versand und keine echten Zahlungen für diesen Prüfrundgang.

1. Unter **Krone Accounting → Rechnungen** das Original-PDF von **TST-2026-00000131** öffnen. Die älteren Belege 129 und 130 behalten den ursprünglichen Spaltenversatz.
2. Die Übernachtung muss 70,00 EUR, die Frühstücksspeisen 14,00 EUR und die Getränke 6,00 EUR ergeben. Die separate Position **TST Garage** muss genau einmal erscheinen. Sie hat 10,00 EUR netto, 1,90 EUR Steuer und 11,90 EUR brutto. Rechnungsbetrag 101,90 EUR. Gestaltung und Steuerübersicht prüfen.
3. Im Archiv die Integritätsprüfung des Belegs aufrufen. Die Testbuchung selbst existierte nur in temporären Tabellen. Die gespeicherte Rechnung und ihr PDF bleiben im Archiv.
4. Eine lokal vorhandene bestätigte Buchung mit Frühstücksoption in der Buchungsvorschau prüfen. Bei möglicher Überschneidung muss die Ausstellung gesperrt bleiben. Andere ungeklärte Buchungsmerkmale können eine frühere Sperre verursachen. Keine zweite Frühstücksposition ergänzen.
5. Bei fehlendem Nachweis oder abweichender Summe die VBO-Buchung und den ursprünglichen Leistungsbeleg prüfen. Keine ersatzweise Anpassung des Zimmerwerts oder der Zahlung vornehmen. Bei ausgestelltem Beleg den Vorgang zur manuellen Korrekturprüfung geben.

## Welche Optionen werden übernommen?

Zusätzlich **TST-2026-00000142** öffnen. Die langen Leistungsnamen laufen über zwei Zeilen. Übernachtung, Speisen und Getränke ergeben zusammen 70,00 EUR. Auf beiden Belegen die rechte Kante der Zahlen mit den Überschriften vergleichen. In der Steuerübersicht stehen 7 und 19 Prozent unter „Steuersatz“.

Nur geprüfte, separat abzurechnende Brutto-Festpreise pro Zimmeraufenthalt mit Menge eins. VikBooking verwaltet Preise und Steuern. Die technische Freigabeliste KRONE_ACCOUNTING_FIXED_OPTIONS enthält ausschließlich Zuordnungen von Options-ID zur exakten Bezeichnung. Keine Preis- oder Steuereingabe im Accounting Manager. In der vorliegenden Installation bleibt diese Liste außerhalb des isolierten Tests leer, da allein Frühstücksoptionen vorhanden sind.

Für eine spätere reale Freigabe zuerst eine echte separate VBO-Option, ihren Preisweg, die Steuer und den Buchungsablauf lokal prüfen. Die Freigabe muss vor dem ersten erfassten Buchungsereignis bestehen. Ein späterer Listeneintrag erzeugt keinen historischen Nachweis. Die Beobachtung benötigt eine berechtigte lokale A2-Identität. Gast- und sonstige unbestätigte Wege bleiben ohne Nachweis gesperrt.

Details zu den Sperren und offenen Prüfungen stehen im [Bericht](PHASE-3C3-REPORT.md). A4 bis A9 sind nicht freigegeben.
