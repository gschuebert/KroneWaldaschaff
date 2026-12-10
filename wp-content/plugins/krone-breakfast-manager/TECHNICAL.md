# Architekturentscheidung

## Datenquellen

Reservierungen werden aus VikBooking gelesen:

- `{$prefix}vikbooking_orders`
- `{$prefix}vikbooking_ordersrooms`
- `{$prefix}vikbooking_rooms`
- `{$prefix}vikbooking_optionals`

Direkte Zugriffe sind lesend und nach dem tatsächlichen SQL-Export bestätigt. Task-Projekte und Task-Schreibzugriffe laufen über:

- `VBOTaskModelArea`
- `VBOTaskModelTask`
- `VBOTaskArea`

Dies erfüllt die öffentliche API-first-Anforderung, da VikBooking keine eigene öffentliche Aggregations-API für tägliche Frühstücke bereitstellt.

## Frühstückserkennung

`ordersrooms.optionals` liefert die gebuchten Mengen der ausgewählten Frühstücksleistungen. Ein Eintrag `1:2;` steht für zwei Gäste. Mehrere Frühstückspositionen desselben Zimmers werden für die Aufgabenplanung anhand der höchsten Menge zusammengeführt.

Die bisherige Erkennung übersprang die native Abfrage bei ausgeschaltetem `breakfast_included`. Die Einstellung wurde aus Formular, Speichern und Planung entfernt. `Krone_Breakfast_Plugin::migrateSettings()` räumt die gespeicherte Option ab dem nächsten WordPress-Start idempotent auf, übernimmt eine vorhandene `extra_id` in `extra_ids` und erhält eine bereits gespeicherte Mehrfachauswahl einschließlich einer leeren Liste.

`Krone_Breakfast_Recognition::resolve()` ist der lesende Einstieg für eine Zimmerreservierung. Er liefert Buchung und Zimmer, Kanal, Tarifkennung, Inklusion als `true`, `false` oder `null`, berechtigte Personen, tägliche und gesamte Frühstückszahl, Leistungsdaten, Quelle, Status und Diagnosecode. Die Berechnung verwendet die Erwachsenenanzahl für inkludierte Leistungen und für native Pro-Person-Optionen. Mehrere gleichzeitig erfasste Frühstückskomponenten werden über die höchste Einzelleistung zusammengeführt. Bei geteilten Aufenthalten nutzt der Adapter die VikBooking-Zimmerzeiträume.

VikBooking speichert Mahlzeiten im Rate Plan in `meal_plans` und zusätzlich das ältere Frühstücksmerkmal `breakfast_included`. Die Standard-Frontend-Buchung speichert `idtar` pro Zimmer. `VBOMealplanManager::getPriceData()` löst darüber den konkreten Tarifplan auf. `ratePlanMealIncluded()` wertet dessen Mahlzeiten aus. Eine explizite Mahlzeitenliste in `ordersrooms.meals` hat Vorrang. VikBooking 1.8.20 im Workspace und das separat bezogene offizielle 1.8.23-Release verwenden diese Schnittstellen sowie denselben Historien-Hook. Im geprüften Mahlzeitenmanager wurde die Auflösung der übersetzten Standardbezeichnungen geändert. Die maschinenlesbaren Schlüssel blieben gleich. Der Core im Workspace wurde nicht ersetzt.

Der installierte Channel Manager 1.9.30 schreibt Mahlzeiten aus der OTA-Rate pro Zimmer als Enum-Liste nach `ordersrooms.meals`. Bei Einzelzimmerbuchungen können zusätzlich das vom Importer serialisierte Feld `Breakfast Included:` und `VBOMealplanManager::otaDataIncludedMeals()` herangezogen werden. Ein eindeutiger negativer Wert gilt als kein inkludiertes Frühstück. Fehlende, nicht lesbare oder widersprüchliche Daten bleiben unbekannt und erscheinen je Zimmerreservierung in Vorschau und Synchronisationsprotokoll. Ein Buchungshinweis gilt bei mehreren Zimmern nicht automatisch für jedes Zimmer. Separat gebuchtes Frühstück ist über konfigurierte native Options-IDs zuordenbar. Für frei benannte OTA-Zusatzkosten ohne belastbare Leistungskennung oder Mengenangabe bleibt die automatische Zuordnung offen.

`Krone_Breakfast_Adapter::getBreakfastDetails()` ergänzt die Erkennung um native Optionsmetadaten und einen beobachteten Direktbuchungsstand. Die erste eindeutige Beobachtung je Buchung und Tarifplan wird bei Buchungsereignissen oder einem schreibenden Planungsdurchlauf als nicht automatisch geladene WordPress-Option gespeichert. Sie übersteht spätere Tarifplanänderungen und den Austausch von Zimmer- oder Tarifzeilen, solange derselbe Tarifplan noch auflösbar ist. Eine ältere Buchung ohne gespeicherte Zimmermahlzeit kann beim ersten Lesen nur nach der dann verfügbaren Tarifkonfiguration bewertet werden. Die ursprüngliche Verpflegung lässt sich nach einer früheren Tarifänderung nicht sicher rekonstruieren.

Der Accounting Manager kann später `getBreakfastDetails()` lesend nutzen, wenn die Schnittstelle verfügbar ist. Alternativ kann er der Erkennung dieselben normalisierten Zimmerdaten und eine eigene bestätigte historische Tarifentscheidung übergeben. Weder die Erkennung noch ihr Ergebnis berechnen Preise oder Steuern.

## Aggregation

Die Synchronisierung bildet pro Datum genau einen Sollzustand. Mehrere Zimmer und Reservierungen werden aggregiert:

- Gäste = Summe aller Mengen der ausgewählten Zusatzleistung
- Zimmeranzahl = Anzahl der unterschiedlichen Zimmerreservierungen
- Zimmernamen = Name aus `vikbooking_rooms`; Fallback Zimmer-ID

## Idempotenz

Das Plugin speichert eine eindeutige Zuordnung in `{$prefix}krone_breakfast_tasks`:

- Projekt-ID
- Kalenderdatum
- VikBooking-Task-ID
- SHA-256-Inhaltshash

Zusätzlich wird `tm_tasks.reference` auf `kb-YYYYMMDD` gesetzt. `tm_tasks.reference` existiert in der bestätigten VikBooking-Version 1.8.20.

Schreibende Durchläufe verwenden einen MySQL-/MariaDB-Verbindungslock je Projekt und Site. Die eindeutige Projekt-/Datum-Zuordnung und die Suche nach der Aufgabenreferenz erlauben die Wiederverwendung einer Aufgabe auch bei fehlendem oder veraltetem Mapping. Ein Fehler beim Lesen der Reservierungen bricht den Abgleich ab. Bei unklarer Verpflegung bleibt eine vorhandene Aufgabe am betroffenen Leistungstag geschützt, sofern dadurch die benötigte Menge noch offen ist. Nach Klärung oder Stornierung greift der reguläre Abgleich wieder.

## Statusschutz

Bei jedem Update prüft der Adapter den aktuellen Task:

- `completed`, `cancelled`, `archived` oder vorhandenes `finishedon` wird nicht überschrieben
- Titel und Notiz werden nicht für geschützte Tasks geändert
- Zuständige werden nie in einem Update-Payload übergeben
- Status wird bei Updates nie gesetzt
- Manuell gelöschte Tasks werden über Mapping-/Reference-Erkennung neu angelegt, wenn der Sollzustand weiterhin besteht

Beim Speichern von VikBooking-Projekteinstellungen kann die WordPress-Datenbank-Schnittstelle `false` zurückgeben, wenn ein Update keine geänderten Zeilen hat. Der Adapter vergleicht daher zunächst den bestehenden Zustand und verifiziert nach einem erfolglosen Update die tatsächlich gespeicherten Werte, statt unveränderte Einstellungen fälschlich als Fehler zu melden.

## Automatische Operator-Zuweisung

Die Option **Automatische Zuweisung** wird in der WordPress-Seite **Krone Frühstück** konfiguriert und als `autoassignment` zusammen mit den Operator-IDs in den Einstellungen des gewählten VikBooking-Projekts gespeichert. Das Plugin ersetzt oder erweitert keine VikBooking-Core-Treiberklasse. Für eine neue Aufgabe nutzt es die von der installierten VikBooking-Version bereitgestellte `VBOTaskDriveraware::getAvailableOperator(DateTime $dt, int $areaId)`-Routine über den Sprintboard-Treiber. Diese Routine filtert Operatoren nach ihren tatsächlichen Arbeitstagen und Arbeitsstunden, berücksichtigt bereits für das Datum zugewiesene Aufgaben und den im Projekt eingestellten Task-Zeitbedarf.

Die im Plugin gewählten Operator-IDs werden als Projektfilter gespeichert. Eine leere Auswahl überlässt die Auswahl allen VikBooking-Operatoren. Bei fehlender Verfügbarkeit wird die Aufgabe unzugewiesen erstellt und eine Warnung ausgegeben. Vorhandene manuelle Zuweisungen bleiben unverändert; eine automatische Zuweisung wird bei bestehenden Aufgaben nur nachgeholt, wenn sie noch unzugewiesen und nicht abgeschlossen sind.

## Benachrichtigung bei automatischer Zuweisung

Die WordPress-Einstellung `notify_sms` schaltet optionale SMS an automatisch zugewiesene Operatoren ein. Empfänger-Kontaktdaten werden über `VikBooking::getOperatorInstance()->getOne($id)` geladen (`email` und `phone`). SMS werden über den aktuell in VikBooking konfigurierten SMS-Provider aus `VBO_ADMIN_PATH/smsapi` sowie dessen gespeicherte `smsparams` versendet; E-Mails nutzen VikBookings `getVboApplication()->sendMail()`.

Sind SMS aktiviert und beide Kontaktdaten vorhanden, versucht das Plugin beide Kanäle. Ist eine Kontaktangabe nicht vorhanden, wird nur der verfügbare Kanal verwendet. Versandfehler stoppen nicht die Aufgabensynchronisierung und werden als Warnung protokolliert. Benachrichtigungen werden nur ausgelöst, wenn das Plugin eine neue Frühstücksaufgabe erstellt oder einer bestehenden unzugewiesenen Aufgabe selbst einen Operator zuweist.

Die Admin-Seite bietet zusätzlich einen nonce- und capability-geschützten manuellen Test-SMS-Versand an einen ausgewählten Operator. Bei abgelehnten Provider-Antworten werden soweit verfügbar HTTP-Status und ausgewählte Fehlerfelder zur Diagnose angezeigt. Eine erfolgreiche Provider-Annahme ist keine Zustellbestätigung des Mobilfunknetzes.

## Ereignisse

Das Plugin registriert VikBooking-WordPress-Actions für Buchungsgeschichte und Änderungen:

- `vikbooking_after_save_booking_history` für relevante Buchungsereignisse, einschließlich OTA-Neuanlage, OTA-Änderung und OTA-Stornierung

Zusätzlich läuft die periodische Absicherung als WordPress-Cronhook `krone_breakfast_sync`.

## Verifikation

Der CLI-Test `php krone-breakfast-manager/tests/run.php` prüft synthetische Direkt- und OTA-Buchungen mit und ohne Frühstück, getrennte Optionen, eine und zwei Personen, mehrere Nächte, gemischte Zimmer, fehlende und widersprüchliche OTA-Daten, Tarif- und Zimmerzeilenänderungen, ein aus der bestätigten Menge entferntes Zimmer und wiederholte Soll-Aggregation. Die Einstellungsbereinigung wurde mit Legacy-ID und mit bereits gespeicherter leerer Auswahl geprüft. Mitarbeiterzuweisung und Benachrichtigungspfade werden weiterhin im lokalen Kerntest mit Ersatzobjekten geprüft.

Ausgeführt wurden die PHP-Syntaxprüfung, der lokale Test und der Quellvergleich mit dem offiziellen 1.8.23-Archiv. `tests/native-meals.php <Pfad-zur-manager.php>` hat die originale Mahlzeitenklasse beider Versionen mit synthetischer Datenbank, Übersetzung und Konfiguration geprüft. Offen ist ein WordPress-Integrationstest mit der produktiv eingesetzten Pro-Konfiguration, tatsächlichem OTA-Import, Datenbanklock und dem Schreiben bzw. Entfernen echter Aufgaben. Es wurden keine Testbuchungen oder echten Benachrichtigungen erzeugt.
