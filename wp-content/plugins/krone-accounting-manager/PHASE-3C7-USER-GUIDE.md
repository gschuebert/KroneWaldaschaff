# A7 · Versand manuell abnehmen

Öffnen Sie [Mailpit in LocalWP](http://127.0.0.1:10000/) und suchen Sie nach der Empfängeradresse. Bei mehreren Durchläufen die PDF-Nummer vergleichen. Alle Muster sind synthetisch.

| Empfänger | Rechnung | Erwartung |
|---|---|---|
| a7-paid@example.test | TST-2026-00000336 | Deutsch, Frau Mira Test, 90,00 EUR, offen 0,00 EUR |
| a7-open@example.test | TST-2026-00000337 | Englisch, offen 90.00 EUR |
| a7-pending@example.test | TST-STORNO-00000262 | Rückzahlung ausstehend, neutraler Text |
| a7-confirmed@example.test | TST-STORNO-00000263 | Rückzahlung bestätigt, neutraler Text |
| a7-due@example.test | TST-ERSATZ-00000104 | Offen 140,00 EUR |
| a7-credit@example.test | TST-ERSATZ-00000105 | Guthaben 10,00 EUR |
| a7-source@example.test | TST-2026-00000346 | Wiederaufnahme nach neuem Quellenabgleich |

1. Anrede, Betreff, Sprache, Logo, Umlaute, Absender, Kontaktdaten und Darstellung auf schmalem Bildschirm prüfen. Die gespeicherte deutsche Standardvorlage verwendet im Betreff „deine“ und im Text die Sie-Form. Bitte bei der Textfreigabe vereinheitlichen. In A7 wurden die gespeicherten Vorlagen nicht überschrieben.
2. PDF öffnen und Nummer, Person, Aufenthalt und Betrag mit dem Original im Rechnungsarchiv vergleichen. Es darf nur eine PDF-Datei geben. Das Logo ist eingebettet.
3. Im Archiv die Versandhistorie kontrollieren. Für den letzten Fall muss der gesperrte Erstauftrag erhalten sein. Die Testbuchungen selbst existierten nur während des Testlaufs. Ein erneuter Versand ist danach mangels aktueller VBO-Zuordnung gesperrt.

## Bedienung für lokal vorhandene Buchungen

- Vor dem Lauf alle Zahlungsquellen und Rückflüsse prüfen. Bei Unklarheit anhalten. Nach Tageswechsel den Abgleich wiederholen. Keine bloße Bestätigung ohne Quellenprüfung.
- Im Rechnungsarchiv den Beleg öffnen und den aus VBO ermittelten Empfänger kontrollieren. Bei einer Abweichung keine Ersatzadresse verwenden. Sprache wählen, Vorschau öffnen, PDF vergleichen und innerhalb von 15 Minuten einmal bestätigen.
- **Versand ausstehend** oder **Versand läuft** erfordert keinen zweiten Auftrag. **Vom Mailtransport angenommen** lässt die tatsächliche Zustellung offen.
- **Erneute Prüfung erforderlich** zeigt den Grund. Nach identischer neuer Freigabe den unveränderten Auftrag einmal über „Erneut prüfen und unverändert senden“ fortsetzen. Bei geändertem Inhalt zuerst Beleg und Zuordnung klären und eine frische Vorschau prüfen.
- **Versand fehlgeschlagen** erfordert Fehlerprüfung vor kontrollierter Wiederholung. Bei **Versandstatus unklar** zuerst anhand von Zeitpunkt, Empfänger und Mailer-ID klären. Nur nach dokumentierter Entscheidung einen bewussten Neuversand auslösen. Eine doppelte Nachricht ist möglich.

Keine Produktionsfreigabe. Die [Testnachweise](PHASE-3C7-TESTS.md) betreffen ausschließlich die lokale Umgebung.
