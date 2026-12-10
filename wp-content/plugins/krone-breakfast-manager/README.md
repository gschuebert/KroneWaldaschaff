# Krone Breakfast Manager

## Installation und Update auf 1.1.0

1. In einer Testkopie Datenbank und bisherigen Plugin-Ordner sichern. Eine Kopie mit vorhandenen Aufgaben und Einstellungen eignet sich zum Prüfen der Migration.
2. Unter **Krone Frühstück** die automatische Planung und automatische Zuweisung vor dem Update ausschalten, damit beim Test weder ein geplanter Schreibdurchlauf noch automatische Operator-Benachrichtigungen ausgelöst werden.
3. Den Ordner `krone-breakfast-manager` aktualisieren oder als ZIP mit diesem Ordner als oberster Ebene über **WordPress → Plugins → Installieren → Plugin hochladen** einspielen. Bei einem Update den vorhandenen Eintrag ersetzen. Bei einer Erstinstallation das Plugin aktivieren und vor dem Test die automatischen Funktionen ausschalten.
4. WordPress-Admin öffnen. Beim nächsten `init` entfernt die Migration den alten Schalter. Unter **Krone Frühstück** Projekt, Uhrzeit und die bisherigen Checkboxen für separat gebuchte Frühstücksleistungen kontrollieren. Für inkludiertes Frühstück genügt die native Mahlzeitenkonfiguration im Rate Plan.
5. Zuerst **Vorschau** ausführen. Die Warnungen prüfen und erst danach in der Testkopie manuell synchronisieren.

## Abnahmetest für 1.1.0

| Prüfung | Erwartung |
|---|---|
| Vorhandene Direktbuchung mit Frühstück im gebuchten Tarif, bisheriger Schalter aus | Die Buchung erscheint in der Übersicht und Vorschau. Die Checkboxen bleiben wie zuvor gespeichert. |
| Direktbuchung ohne Frühstück und Buchung mit separat gebuchtem Frühstück | Nur die separat gewählte Leistung erzeugt eine Menge. Speisen und Getränke für dieselben Gäste zählen einmal. |
| Einzelzimmer, Doppelzimmer, mehrere Nächte und gemischte Mehrzimmerbuchung | Menge pro Zimmer stimmt. Der Frühstückszeitraum reicht vom Tag nach Anreise bis zum Abreisetag. |
| Booking.com mit, ohne und mit unklarer Verpflegung | Bekannte Mahlzeiten werden je Zimmer erkannt. Mehrdeutige Angaben erzeugen eine Warnung. Vorhandene Aufgaben an betroffenen Tagen bleiben erhalten, wenn die Gästezahl dadurch unsicher ist. |
| Zweimal manuell synchronisieren | Je Projekt und Datum bleibt dieselbe Aufgabe erhalten. Erneut synchronisieren erzeugt keine zweite Aufgabe. Abgeschlossene Aufgaben bleiben geschützt. |
| Buchung ändern und danach stornieren | Gäste und Termine werden beim nächsten Abgleich aktualisiert. Tage ohne bestätigte Buchung werden regulär abgeglichen. |
| Tarif nach einer bereits beobachteten Buchung ändern | Die bestehende Buchung behält den beobachteten Tarifstand. Eine neue Buchung verwendet den aktuellen Tarif. Eine ältere Buchung ohne beobachteten Stand oder gespeicherte Zimmermahlzeit kann nur anhand der verfügbaren Daten beurteilt werden. |

Nach erfolgreicher Abnahme automatische Planung und Zuweisung bei Bedarf wieder auf die bisherigen Werte stellen. Für eine Rückkehr zur vorherigen Version Plugin-Dateien und den vorherigen Einstellungsstand aus der Sicherung wiederherstellen.

## Konfiguration

- Projekt-ID: Standard `2`
- Separat gebuchte Frühstück-Zusatzleistungen: Mehrfachauswahl. Eine bisher gespeicherte Zusatzleistungs-ID wird übernommen.
- Inkludiertes Frühstück wird automatisch anhand der in VikBooking gespeicherten Mahlzeiten und Rate Plans erkannt.
- Uhrzeit: Standard `07:00`
- Horizont: Standard `14` Tage
- Intervall: Standard stündlich
- Automatische Planung: Standard aktiviert
- Automatische Zuweisung: standardmäßig deaktiviert; wenn aktiviert, prüft VikBooking Arbeitstage und verbleibende Arbeitszeit
- SMS-Benachrichtigung: standardmäßig deaktiviert; nutzt den in VikBooking ausgewählten und konfigurierten SMS-Anbieter
- Operatoren: optional aus der VikBooking-Operatorliste auswählbar

Die Plugin-Konfiguration wird in WordPress gespeichert; Aktivierung und Operator-Auswahl werden zusätzlich in den Einstellungen des gewählten VikBooking-Projekts hinterlegt. Die Aufgaben-Zuordnung wird in `{$wpdb->prefix}krone_breakfast_tasks` gespeichert.

Die Konfiguration befindet sich unter **WordPress → Krone Frühstück**. Das Plugin erweitert oder ersetzt nicht den VikBooking-Projekteditor.

Falls beim Speichern eine Meldung zu Projekt- oder Zuweisungseinstellungen erscheint, bitte mit dieser Plugin-Aktualisierung erneut speichern. Die Aktualisierung behandelt jetzt auch VikBookings „keine geänderten Daten“-Rückmeldung korrekt und prüft die gespeicherten Werte nach.

## VikBooking-Integration

Für Zusatzleistung ID 1 entspricht `1:2;` zwei Frühstücksgästen. Bei inkludiertem Frühstück berücksichtigt die Planung außerdem die gebuchte Rate oder die gespeicherten Mahlzeiten der importierten Zimmerreservierung.

Frühstückstage: Tag nach Anreise bis einschließlich Abreisetag.

Aufgaben werden über `VBOTaskModelTask::save()`, `update()` und `delete()` verwaltet. Projekte werden über `VBOTaskModelArea` ausgewählt. Die maximale eindeutige Zuordnung erfolgt über:

- `tm_tasks.reference = kb-YYYYMMDD`
- Plugin-Mappingtabelle mit `breakfast_date + project_id`

Bei aktivierter automatischer Zuweisung wählt VikBooking über die Verfügbarkeitsroutine des Task-Managers einen Operator anhand seiner Arbeitstage, Arbeitszeit und bereits zugewiesenen Aufgaben aus. Die Operator-Auswahl im Plugin begrenzt, welche Mitarbeiter berücksichtigt werden; ohne Auswahl gelten alle VikBooking-Operatoren.

Ist die SMS-Benachrichtigung aktiviert, werden bei der automatischen Zuweisung SMS und E-Mail an den Operator gesendet, sofern beide Kontaktdaten hinterlegt sind. Fehlt eine der Angaben, wird nur der verfügbare Kanal verwendet. Für SMS muss in VikBooking ein SMS-Anbieter samt Zugangsdaten eingerichtet sein. Die Benachrichtigung enthält Datum, Gästezahl und Zimmer; fehlgeschlagene Versandversuche werden als Warnung im Synchronisierungsergebnis angezeigt.

Zur Diagnose gibt es unter **Krone Frühstück → SMS-Versand testen** einen manuellen Testversand an einen ausgewählten Operator. Das löst tatsächlich eine SMS aus. Die Rückmeldung zeigt nun auch verfügbare Fehlerdetails des VikBooking-Anbieters; „vom Anbieter akzeptiert“ bestätigt die API-Annahme, nicht zwingend die endgültige Zustellung ans Mobiltelefon.

Status und manuelle Zuständigkeiten werden bei Updates nicht zurückgesetzt. Bereits zugewiesene Aufgaben werden nicht neu zugewiesen. Abgeschlossene oder manuell als geschlossen markierte Aufgaben werden nicht überschrieben oder gelöscht. Sind am Tag keine Operatoren verfügbar, wird die Frühstücksaufgabe trotzdem erstellt und bleibt unzugewiesen; die Synchronisierung zeigt dazu eine Warnung.

## Cron

Der Plugin-Cron läuft standardmäßig stündlich. Bei geringer Aktivität empfiehlt sich ein Server-Cronjob:

`*/15 * * * * wget -q -O /dev/null https://zur-krone-waldaschaff.de/wp-cron.php?doing_wp_cron >/dev/null 2>&1`

Alternativ muss DISABLE_WP_CRON auf der Website aktiviert und derselbe Auftrag per Server-Cron ausgeführt werden.

## Wartung

Die VikBooking-Aufgabe wird von VikBooking selbst verwaltet. Das Plugin greift nicht in Core-Dateien ein und verändert keine VikBooking-Tabellenstrukturen. Reservierungs- und Zimmerdaten werden per lesender SQL-Abfrage ausgewertet; Task-Schreibzugriffe laufen über VikBooking-Modelle.

Bei VikBooking-Update: Projekt-ID, Zusatzleistungs-ID, Task-Spalten und verfügbaren Task-Status prüfen. Insbesondere `tm_tasks.reference` muss in der installierten VikBooking-Version vorhanden sein.

## Tests

Reproduzierbare Kernprüfungen:

`php tests/run.php`

Die administrativen Schreibaktionen müssen auf einer nicht produktiven Datenbank bzw. erst nach ausdrücklicher Freigabe ausgeführt werden.
