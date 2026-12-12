# Phase 3b.6 – Eine lokale Testrechnung vollständig stornieren

1. Öffnen Sie in LocalWP als Administrator **Krone Accounting → Rechnungen** und wählen Sie eine ausgestellte unbezahlte synthetische Rechnung ohne Folgebelege aus.
2. Geben Sie unter **Storno und Korrektur** einen Grund ein und klicken Sie **Vollständiges Storno prüfen**.
3. Vergleichen Sie Originalbetrag, Gegenbuchung je Position und Steuersatz sowie den rechnerischen Restsaldo. Bei einem blockierten Fall erscheint der Grund unter der Vorschau.
4. Aktivieren Sie in einer freigegebenen Vorschau **Stornorechnung verbindlich ausstellen** und klicken Sie **Stornorechnung ausstellen**. Wenn sich der Zustand seit der Vorschau geändert hat, prüfen Sie den Vorgang erneut.
5. Öffnen Sie den neuen Beleg über **Zusammengehörige Belege**. Dort stehen Stornonummer, Originalreferenz, Grund, Saldo und Original-PDF. Für einen erfolglosen Renderlauf befindet sich der Wiederanlauf beim reservierten Stornobeleg.

Der Vollstorno erhält einen eigenen TST-STORNO-Nummernkreis. Die Beträge verwenden die eingefrorenen Originalcents mit umgekehrtem Vorzeichen. Die ursprüngliche Rechnung bleibt im Archiv. Versand erfolgt nur auf ausdrückliche Anforderung über den bestehenden einzelnen Mailpit-Testversand. Teilkorrektur, Betragskorrektur, formelle Korrektur und Neuausstellung benötigen eine fachliche Freigabe.
