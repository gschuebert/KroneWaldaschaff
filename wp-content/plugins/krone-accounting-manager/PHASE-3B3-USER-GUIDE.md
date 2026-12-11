# Phase 3b.3 – Benutzerhandbuch (lokaler Testbetrieb)

## Voraussetzungen

- Nur in der lokalen LocalWP-Website anmelden.
- `Krone Accounting Manager` muss aktiv sein.
- Als Administrator mit `manage_options` anmelden.
- Die zentralen Accounting-Regeln müssen für die Testbuchung gelten.
- Ausschließlich synthetische Testbuchungen verwenden. Produktivnummern oder externe Empfänger sind nicht vorgesehen.

## Regeln einrichten

1. `Krone Accounting → Rechnungsgenerator` öffnen.
2. Den Ausstellungszeitpunkt auswählen. Check-out ist nur der vorausgewählte Vorschlag und bedeutet keine fachliche Freigabe.
3. Ein Startdatum festlegen. Buchungen vor diesem Datum werden ausgeschlossen.
4. Status, beobachtete Zahlungszustände und Kanäle ausdrücklich auswählen. Eine leere Auswahl sperrt den Generator.
5. Ein Batchlimit zwischen 1 und 50 angeben.
6. Nur nach fachlicher Regelentscheidung die Bestätigungsphrase `ABRECHNUNGSREGELN LOKAL FREIGEGEBEN` eingeben und speichern. Die Admin-ID und der UTC-Zeitpunkt werden dabei protokolliert. Fehlt diese Bestätigung, ist die Verarbeitung gesperrt.
7. Versandübergabe ausgeschaltet lassen, sofern kein lokaler Mailpit-Test benötigt wird. Bei Aktivierung sind nur Adressen unter `@example.test` zulässig; die Übergabe reiht nur ein und sendet nicht.

Eine erneute Änderung der Regeln erfordert eine erneute ausdrückliche Bestätigung.

## Dry-Run prüfen

1. Ohne Testmodus zeigt die Vorschau alle Buchungen nach dem gewählten Cursor, die den Triggerzeitpunkt erreicht haben und seit dem Startdatum liegen.
2. Für einen synthetischen Testlauf zusätzlich `Ausschließlich synthetische lokale Testbuchungen` markieren. Dafür muss `synthetic_test` in den Kanälen freigegeben sein. Die Kandidatenabfrage filtert technisch auf `synthetic-local-test`.
3. `Dry-Run-Vorschau` ausführen.
4. Pro Buchung Status, Zahlung, Betrag, vorhandene Rechnungen, Ergebnis und Blockierungsgrund prüfen.
5. Bei weiteren Kandidaten über `Nächste Seite als Dry-Run prüfen` fortsetzen. Der Cursor und das Batchlimit begrenzen jeden Schritt.

Der Dry-Run schreibt weder Rechnungsnummern noch Belegdokumente, Audit-/Generatorläufe oder Versandaufträge. Er versendet keine E-Mail.

## Synthetischen Testlauf ausführen

1. Den synthetischen Modus markieren und den Dry-Run prüfen.
2. Nur wenn die angezeigte Buchung und Aktion korrekt sind, die Bestätigung `Ich bestätige die Ausstellung dieses Batches` setzen und `Ausstellung ausführen` anklicken.
3. Das Ergebnis und die Generatorhistorie kontrollieren. Fehler werden pro Buchung angezeigt; ein Fehler wird nicht als Erfolg dargestellt.
4. Die erzeugten Belege tragen den lokalen `TST-`-Nummernkreis. Bereits ausgestellte Krone-Belege werden nicht geändert oder erneut nummeriert.
5. Bei aktivierter Queue-Übergabe prüfen, dass der Auftrag `queued` ist und kein Mailer-Versuch gestartet wurde. Der eigentliche Versand ist nicht Teil dieser Generatorfunktion.

Ein Fehler nach Reservierung einer Testnummer kann einen fehlgeschlagenen Belegdatensatz hinterlassen. Ein erneuter Lauf kann ausschließlich über den zentralen Issuer und dieselbe reservierte Nummer wiederaufnehmen. Keine Nummer oder PDF manuell löschen oder ändern.

## Blockierungen und Grenzen

- Unbekannte Steuer- oder Zahlungsdaten, Refunds, native VikBooking-Rechnungen, unbestätigte/geschlossene Buchungen sowie widersprüchliche Kanalmarker bleiben blockiert.
- Die aktuelle `sid`-/`idorderota`-/`channel`-Klassifikation für direkt, manuell und OTA ist lokal fail-closed, muss aber vor einer zukünftigen Produktivfreigabe fachlich gegen sämtliche VikBooking-Erfassungspfade verifiziert werden.
- Die Administratorfreigabe ersetzt keine steuerliche oder fachliche Prüfung der Regeln.
- Es gibt keine automatische Rückwirkung, keinen Cronjob, keine automatische Rechnungserstellung und keinen produktiven Versand.
- Phase 3b.4–3b.7 bleiben gesperrt. Die finale E-Mail-Gestaltung und mögliche Wiederverwendung des nativen Editors gehören ausschließlich zu 3b.8 und benötigen eine separate Freigabe.
