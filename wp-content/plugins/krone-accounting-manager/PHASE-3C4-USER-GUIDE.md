# A4 · Manuelle Abnahme

Nur isoliertes LocalWP mit synthetischen Nachweisen und Administratorkonto.

1. Unter **Krone Accounting → Rechnungen** die Originale **TST-2026-00000156** und **TST-2026-00000157** öffnen. Beide ergeben 90,00 EUR. Beim ersten stehen 90,00 EUR bezahlt und 0,00 EUR offen, beim zweiten umgekehrt. Stichtag, Frühstück und Steuer prüfen. Die zugehörigen temporären VBO-Testbuchungen existieren nach dem Testlauf nicht mehr.
2. Für die Bedienprüfung eine eigene bestätigte lokale Testbuchung verwenden. Unter **Krone Accounting → Vorhandene Buchung prüfen** die interne VBO-Nummer eingeben und **Buchungsentwurf berechnen** wählen.
3. Gewählte Zahlungsart, VBO-Summe, Einzelvorgang und Register vergleichen. Bank, Bargeld oder Terminal zuerst in VBO erfassen. Dann den passenden Einzelbeleg mit eindeutiger ID und tatsächlicher Ortszeit zuordnen. Keine Kartennummern, IBAN oder Auszüge eingeben.
4. Bei Stripe anhand des synthetischen Berichts Konto, Intent, Charge, Zeitpunkt, EUR-Betrag, Buchung und erfolgreichen Einzug prüfen. Bei PU ohne Intent zusätzlich die Buchungsnummer aus dem Bericht eintragen. Bei Nullstand alle Quellen und offene Versuche prüfen und eine Kontroll-ID angeben.
5. Nur bei Übereinstimmung das Prüffeld markieren und **Prüfung speichern** wählen. Sonst den zutreffenden Sperrstatus speichern. Bei fehlgeschlagenem Versuch erst nach abgeschlossener Klärung neu prüfen. Bei Refund, Teilzahlung oder Überzahlung keine weitere Buchung auslösen.
6. Innerhalb von 15 Minuten den lokalen Generator prüfen. Nach Änderungen neu einlesen und prüfen. Veraltete Versandaufträge nicht erneut verwenden. Bei abweichendem Original die Buchhaltung einschalten.

Keine Produktionsfreigabe. A5 bis A9 bleiben gesperrt.
