# A8 · Betriebsentwurf für Artfiles

Stand 14.12.2026 · Zieltermin 01.01.2027 · keine Betriebsfreigabe. Alle Angaben zum Hosting sind Vorschläge für A9. Der aktuelle Code sperrt produktive Ausstellung, Versand und Zeitsteuerung unabhängig voneinander.

## Ein Zeitgeber

Für A9 wird ein einzelner Artfiles-Server-Cron als regelmäßiger Auslöser des WordPress-Cron vorgesehen, bevorzugt jede Minute. WordPress verwaltet die Fälligkeit der von VikBooking registrierten Ereignisse. Den zusätzlichen besuchergetriebenen Start nach Hostingprüfung ausschließen. Keine zweite Serverregel für einzelne Krone-Jobs, kein paralleler manueller Dispatcher und kein zusätzlicher VBO-Simulator. Vorher Auswirkungen auf sämtliche anderen WordPress-Aufgaben prüfen. A8 hat weder WordPress-Cron noch die Hostingkonfiguration geändert.

Befund in VikBooking 1.8.23 unter libraries/system/cron.php, admin/helpers/src/model/cronjob.php und site/controller.php

- VikBooking übernimmt schedule_key aus den WordPress-Intervallen. Die Erweiterung liefert 5, 15 und 30 Minuten, zwei Stunden und monatlich. Weitere Optionen kommen aus wp_get_schedules(). Ohne konfigurierten Schlüssel fällt VBO auf täglich zurück.
- Für veröffentlichte Einträge registriert VBO den Hook vikbooking_cron_&lt;class_file&gt;_&lt;ID&gt; und plant ab dem Registrierungszeitpunkt. Einen stabilen zweiminütigen Versatz kann der Dialog nicht garantieren. Wenn möglich den Versand zwei Minuten später einrichten. Die gemeinsame Krone-Sperre schützt auch bei gleichzeitig fälligen Ereignissen.
- Der Hook nutzt VBOModelCronjob::dispatch. Das Modell speichert last_exec und das native Log auch nach einem abgelehnten Lauf. Die Zeit allein ist kein Erfolgssignal. Der Frontend-Aufruf cron_exec antwortet unter WordPress mit HTTP 406. Ein manueller Einzelaufruf ersetzt keinen regulären Zeitgeber.
- Lokale Bestandsaufnahme vor A8 · ID 1 invoices_generator, ID 2 task_manager_operators_reminder, ID 12 krone_generate_invoices, ID 13 krone_send_invoices. Alle unveröffentlicht. Die IDs sind installationsabhängig.

## Einstellungen nach gesonderter Freigabe

| Parameter | Krone – Generate Invoices | Krone – Send Invoices |
|---|---|---|
| VikBooking-Intervall | every_15_minutes | every_5_minutes |
| Umfang | höchstens 3 Kandidaten | höchstens 3 Aufträge inklusive Retry |
| Budget | 60 s, vor dem nächsten Fall mindestens 20 s frei | 60 s, vor dem nächsten Versuch mindestens 30 s frei |
| Standard bei Einrichtung | Dry-Run, synthetische Auswahl, Übergabe aus | Testmodus |
| Produktive Voraussetzungen | Zeitsteuerung und Ausstellung, zusätzlich Versandfreigabe für Queue-Übergabe | Zeitsteuerung und Versand |
| Wiederholung | zulässige offene Fälle beim nächsten Durchgang | nur smtp_temporary, mindestens 15 Minuten, höchstens zwei zusätzliche Versuche |

Je Typ genau eine zugelassene Instanz. Europe/Berlin als WordPress-Zeitzone. Stichtag und Auslöser müssen zum bestätigten A6-Plan passen. Check-out ist ein Vorschlag. Das Hotel muss Zeitpunkt, Startbestand, Status, Kanäle, Steuern, Zusatzleistungen, Identität, Nummernkreise und Zahlungswege verbindlich bestätigen. Nur bestätigte Direktbuchungen oder manuelle Buchungen mit belastbarer Zuordnung. Kein OTA-Automatismus. Bei Buchungsbestätigung ist der Erstellzeitpunkt allein kein Nachweis.

Die zentrale Generatorregel und VBO-Parameter müssen übereinstimmen. Für A9 den produktiven Übergabewert invoice_queue separat prüfen und freigeben. Die lokale Oberfläche bietet absichtlich nur die Testübergabe. Testprofile, Testnachweise und Testaufträge dürfen nicht übernommen werden. Zwischen Generator und Versand steht immer das private Archiv. Der Versand erzeugt keine Belege.

## Laufkontrolle und Nachholung

1. Vor dem Lauf Zahlungsquellen in beiden Richtungen mit VBO abgleichen, einschließlich Dashboard-Refunds, Bank, Terminal und Kasse. Aktive Zahlungsversuche oder fehlende Quellen sperren. Der Job stellt keinen Prüfvermerk aus. Während des Laufs keine konkurrierende manuelle Auszahlung.
2. Neue Prüfungen gelten längstens bis zur nächsten Berliner Mitternacht. Relevante Änderungen sperren sofort. Die 15 Minuten für eine manuelle Mailvorschau und die Versand-Lease von 120 Sekunden bleiben separat. Bei Tageswechsel erneut abgleichen. Nur unveränderte Fälle über A7 wieder aufnehmen. Kein zweiter Beleg.
3. Unter Rechnungsgenerator die letzten Läufe, Laufzeiten, Zähler und Gründe prüfen. Bei veröffentlichten Jobs ist ein um mehr als eine Minute überfälliges Ereignis oder ein letzter Lauf vor mehr als zwei Intervallen ein Warnsignal. Fehlender Termin, doppelte Instanzen, Abbruch oder unklare Annahme erfordern Klärung. Keine externe Alarmierung.
4. Bei Ausfall zuerst den betroffenen Lauf pausieren, laufende Einzelvorgänge auslaufen lassen und Historie, Archiv und offene Leases prüfen. Probeauswahl ab genehmigtem Stichtag mit offenen Abreisen vergleichen. Den gespeicherten Cursor beibehalten. Nach Fehlerbehebung nur den betroffenen Job fortsetzen. Die nächsten kleinen Batches verarbeiten den Rückstand. Keine parallelen Nachholläufe oder pauschalen Statusänderungen.
5. Die Suche läuft nach Buchungs-ID und kehrt am Seitenende zum Anfang des freigegebenen Zeitraums zurück. Dadurch kommen ältere, erst später freigegebene Fälle erneut zur Prüfung. Erledigte Standardbelege fallen aus der Auswahl. Eine ausstehende Übergabe darf nur bei passender eingefrorener Generatorregel ohne vorhandenen Auftrag nachgeholt werden. Nach Regelwechsel offene Übergaben manuell prüfen.
6. Bei abgelaufener Lease wird die Annahme unklar. Transporthistorie prüfen und nur nach Klärung einen bewussten Neuversand erwägen. Blockierte Nachrichten einzeln prüfen. Danach Zahlungsquellen und Fallzahlen erneut vergleichen. Externe Stripe-Änderungen können bis zur Nachkontrolle unentdeckt bleiben.

## Zwingende Prüfungen in A9

- Nativen invoices_generator deaktiviert halten. Native Einzel- und Sammelerstellung, E-Invoicing, direkte Funktionsaufrufe und Fremdautomatik durch Rechte und Betriebsabläufe ausschließen. Bereits vorhandene Rechnungen abgleichen. VBO respektiert die Krone-Sperre nicht. Ohne kontrollierten Ausschluss keine Freigabe.
- Zeitgeberrechte, erlaubte Intervalle, PHP-Laufzeit, Speicher, SMTP-Zeitgrenzen, Zertifikate, DNS, Rückläufer, Archivzugriff, Datenbank-Sperren und Wiederherstellung mit dem Betreiber nachweisen. Laufbudget und SMTP-Grenzen sind kooperativ. Blockierende Systemaufrufe und laufende Transaktionen werden nicht gewaltsam beendet.
- Nachweis über verspäteten Aufruf, Betrieb nach Serverneustart, Ausfallalarm und echte Zustellung im genehmigten Pilotbetrieb fehlt. Die lokale Simulation ersetzt diesen Nachweis nicht.
