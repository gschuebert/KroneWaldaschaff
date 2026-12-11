# Phase 3b.4 – Benutzerhandbuch für den lokalen Testbetrieb

## Voraussetzungen und Grenzen

- Nur in der lokalen LocalWP-Site mit dem aktiven Accounting Manager und VikBooking 1.8.23 arbeiten.
- `DISABLE_WP_CRON=true` bleibt aktiv. Die Integration aktiviert weder WP-Cron noch VikBooking-Cronjob-Instanzen.
- Die Jobtypen sind im nativen VikBooking-Cronjob-Formular auswählbar, werden aber nicht automatisch angelegt, veröffentlicht oder terminiert.
- Die Implementierung ist auf lokale synthetische Testrechnungen, lokale Mailpit-Übertragung und `@example.test` begrenzt. Keine produktiven Rechnungsnummern oder externen Empfänger verwenden.
- Das finale E-Mail-Design ist nicht Teil dieser Phase; Phase 3b.8 bleibt gesperrt.

## Cronjob-Typen finden und konfigurieren

1. In der lokalen Website als VikBooking-Administrator anmelden.
2. Die native VikBooking-Verwaltung **Cron Jobs** öffnen und erst nach gesonderter Freigabe eine Instanz anlegen.
3. Im Feld für den Cronjob-Typ **Krone – Generate Invoices** oder **Krone – Send Invoices** wählen.
4. Die zweisprachigen Parameter werden mit VikBookings nativer Parameterdarstellung angezeigt.
5. Instanzen bis zur manuellen Abnahme unveröffentlicht lassen und nicht terminieren. Für die automatisierten Tests verwendete temporäre Datensätze wurden nach dem Dispatcher-Aufruf entfernt.

## Krone – Generate Invoices

Die Konfiguration in **Krone Accounting → Rechnungsgenerator** ist verbindlich. Der Cronjob führt keine eigene Regelverwaltung ein und überschreibt die manuelle Konfiguration nicht.

1. Im manuellen Rechnungsgenerator Ausstellungszeitpunkt, Startdatum, Status, Zahlungen, Kanäle, Batchlimit und optionale Queue-Übergabe ausdrücklich setzen und fachlich bestätigen.
2. Dieselben Werte im Cronjob eintragen. Der Job blockiert, wenn Trigger, Startdatum, Filter, Batchlimit, Versandübergabe, Empfänger oder Sprache nicht exakt mit den zentral freigegebenen Regeln übereinstimmen.
3. `Dry-Run ohne Änderungen` und `Nur synthetische Testbuchungen` eingeschaltet lassen. Diese Optionen sind standardmäßig aktiv.
4. In der Jobhistorie die Kandidatenzahl und Ergebnisprotokolle prüfen. Ein Dry-Run stellt keine Rechnung aus, vergibt keine Nummer und schreibt keinen Fortschrittscursor.
5. Eine tatsächliche lokale Ausstellung ist ausschließlich für synthetische `synthetic-local-test`-Buchungen und den `TST-`-Nummernkreis zulässig. Keine produktiven Buchungen verwenden.
6. Die optionale Queue-Übergabe ist nur queue-only. Sie kann einen Auftrag einreihen, versendet aber keine Nachricht.

Der gespeicherte Cursor gehört zur VikBooking-Cronjob-ID. Eine Änderung der freigegebenen Konfiguration setzt ihn über den Konfigurationshash zurück. Das Batchlimit ist auf 1–50 begrenzt.

## Krone – Send Invoices

1. Ein Batchlimit zwischen 1 und 50 festlegen.
2. `Testmodus – nur Vorschau, kein Versand` aktiviert lassen, um wartende und retryfähige Aufträge zu prüfen.
3. Für kontrollierte Wiederholungen eine Obergrenze von 0–5 und einen Mindestabstand von 1–10080 Minuten eintragen.
4. Nur nach ausdrücklicher lokaler Testabsicht den Testmodus ausschalten. Der Job bleibt trotzdem auf Mailpit, gültige `@example.test`-Empfänger und bereits ausgestellte `TST-`-Dokumente begrenzt.
5. Ergebnisse in der VikBooking-Cronjob-Historie und die vollständige Versandhistorie im Accounting Manager prüfen.

Nur der Status `failed` kann nach Ablauf des Mindestabstands und innerhalb des konfigurierten Wiederholungslimits kontrolliert wieder eingereiht werden. `unknown` wird niemals automatisch wiederholt. `accepted_by_mailer` ist keine Zustellbestätigung.

Der Versandjob darf keine Rechnung erstellen, Nummer vergeben, PDF rendern oder Belegdaten verändern. Fehlt die Queue, erfolgt kein Maileraufruf.

## Verbindliche Konfigurationsquellen

| Bereich | Verbindliche Quelle |
|---|---|
| Ausstellungsregeln, Startdatum, Filter, Batch und Queue-Handoff | Freigegebene Einstellungen unter **Krone Accounting → Rechnungsgenerator**; Cronparameter müssen übereinstimmen |
| Tatsächlicher Generator-Ausführungsmodus | VikBooking-Jobparameter; Dry-Run und synthetische Beschränkung sind Standard |
| Queueverarbeitung, Retrylimit und Mindestabstand | Jeweilige Parameter der **Krone – Send Invoices**-Instanz |
| E-Mail-Vorschau, Inhalt und Versandintegrität | Bestehender Accounting-Manager-Versanddienst; Phase 3b.8 finalisiert das Design später |
| Zeitpunkt und Häufigkeit eines Cronlaufs | VikBooking-Instanz; bleibt bis zur manuellen Freigabe unveröffentlicht und ungetaktet |

## Sicherheits- und Betriebsverhalten

- Jobinstanzen erst nach manueller Freigabe veröffentlichen. Die Pluginaktivierung registriert nur die Jobklassen und erstellt keine Instanzen.
- Keine Änderung an VikBooking-Core-Dateien, WP-Cron-, Produktiv- oder E-Mail-Konfiguration vornehmen.
- Bei Fehlern den Cronjob-Logtext und die Accounting-Manager-Historie prüfen. Fehler und Blockierungsgründe werden nicht als Erfolg dargestellt.
- Unklare Versandresultate nicht wiederholen. Erst manuell klären, ob der lokale Mailpit-Empfang stattgefunden hat.
- Ein Wechsel der Regeln oder die Abweichung vom zentral bestätigten Profil blockiert den Generator. Nicht versuchen, dies durch veränderte Cronparameter zu umgehen.
- Phase 3b.5 bis 3b.8 erfordern jeweils eine separate Implementierungsfreigabe.
