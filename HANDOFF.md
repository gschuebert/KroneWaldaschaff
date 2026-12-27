Freigabe erteilt.
Hinweis: Den bestehende Gästetext in der DB passend korrigieren oder ergänzen.
Worked for 2m 37s
Phase 1 und 2 – Umsetzung abgeschlossen
Die historische Preisermittlung für neue Direktbuchungen wurde erweitert.
1. Umgesetzte Änderungen
Krone Finance speichert jetzt zusätzlich:
- Den ermittelbaren Preis der ersten Übernachtung je Zimmer, einschließlich enthaltenem Frühstück.
- Die Anzahl der Erwachsenen und Kinder.
- Beide nativen Frühstückskennzeichnungen.
- Tagespreise unter Berücksichtigung saisonaler Preisunterschiede.
Nicht eindeutig ermittelbare Preise bleiben als ungeklärt gekennzeichnet.
2. Geänderte Dateien
Unter wp-content/plugins/krone-finance/:
Datei	Änderung
krone-finance.php	Nativen Buchungshook registriert
includes/Events.php	Tarifdaten der Buchung zugeordnet
includes/CancellationSnapshot.php	Historische Preisspeicherung erweitert
tests/CancellationSnapshotTest.php	Testfälle ergänzt
3. Testergebnisse
Prüfung	Ergebnis
PHP-Syntax aller vier Dateien	✅ Bestanden
Bestehende Stornierungsregeln	✅ Bestanden
Unterschiedliche Tagespreise	✅ Bestanden
Gleichbleibende Tagespreise	✅ Bestanden
Mehrere Zimmer	✅ Bestanden
Frühstücksmerkmale	✅ Bestanden
Historischer Bestandsschutz	✅ Bestanden
Unklare Preiszuordnung	✅ Bestanden
OTA-Trennung	✅ Bestanden
Zuordnung zur richtigen Buchungs-ID	✅ Bestanden
SQL-Abfragen gegen lokale Datenbank	✅ Bestanden
Git-Diff-Prüfung	✅ Bestanden
Ein vollständiger Buchungstest über das Frontend steht noch aus.

Die eigentliche Gebührenberechnung, der Frühstücksabzug und die automatische Rückerstattung sind noch nicht implementiert.
4. Zusätzliche Feststellungen
In der lokalen Datenbank konnte ich bestätigen:
- Steuer2027 ist aktiviert.
- Beide Frühstücksoptionen sind konfiguriert.
- Die kostenfreie Stornierungsfrist beträgt einen Tag.
- Die ergänzenden Stornierungseinstellungen von Krone Finance wurden noch nicht gespeichert.
5. Korrektur des Gästetextes
Ich habe den von dir genannten Text eindeutig in der Datenbank gefunden.
Eigenschaft	Wert
Tabelle	ntwc_vikbooking_prices
Datensatz	ID 1
Feld	canc_policy
Mein Vorschlag für den neuen Gästetext
Kostenfreie Stornierung

Eine kostenfreie Stornierung Ihrer Reservierung ist bis einschließlich des Vortages Ihrer geplanten Anreise um 23:59 Uhr möglich.

Verspätete Stornierung

Bei einer späteren Stornierung berechnen wir 80 % des vereinbarten reinen Übernachtungspreises der ersten Nacht je gebuchtem Zimmer.

Nichtanreise (No-Show)

Bei einer Nichtanreise ohne vorherige Stornierung berechnen wir ebenfalls 80 % des vereinbarten reinen Übernachtungspreises der ersten Nacht je gebuchtem Zimmer.

Frühstück und Zusatzleistungen

Im Übernachtungspreis enthaltene Frühstücksleistungen sowie gebuchte Zusatzleistungen bleiben bei der Berechnung der Stornierungsgebühr unberücksichtigt. Eine zusätzliche Bearbeitungsgebühr wird nicht erhoben.

Weitervermietung und ersparte Aufwendungen

Eine anderweitige Vermietung des Zimmers sowie ersparte Aufwendungen werden entsprechend berücksichtigt. Ihnen bleibt ausdrücklich der Nachweis vorbehalten, dass uns kein oder ein wesentlich geringerer Schaden entstanden ist.

Rückerstattung

Bereits geleistete Zahlungen werden nach Abzug einer gegebenenfalls anfallenden Stornierungsgebühr erstattet.
Den Absatz zur Weitervermietung und zum geringeren Schaden würde ich bis zur rechtlichen Klärung beibehalten. Die Vereinbarkeit mit deiner gewünschten abschließenden automatischen Abrechnung bleibt offen.
6. Änderungsplan für den Gästetext
Gemäß AGENTS.md benötigt die zusätzliche Datenbankänderung eine separate Freigabe.
- Ziel: Korrekte Frist und eindeutige Berechnungsgrundlage.
- Änderung: Ausschließlich das Feld ntwc_vikbooking_prices.canc_policy bei ID 1.
- Auswirkung: Aktualisierung des nativen Tariftextes. Bereits gespeicherte historische Snapshots bleiben unverändert. Die Darstellung bei bestehenden Buchungen muss geprüft werden.
- Prüfung: Originalwert sichern, Änderung kontrolliert durchführen und anschließend zurücklesen.
- Rückrollmöglichkeit: Ursprünglichen Feldinhalt wiederherstellen.
Die vier bereits umgesetzten Dateiänderungen können unabhängig davon gezielt auf ihren vorherigen Stand zurückgeführt werden.

Gibst du die Änderung des Gästetextes in der lokalen Datenbank mit dem oben vorgeschlagenen Wortlaut frei?
Edited 4 files+91-11View changesUndoView changes
wp-content/plugins/krone-finance/includes/CancellationSnapshot.phpwp-content/plugins/krone-finance/includes/CancellationSnapshot.php+46-4
wp-content/plugins/krone-finance/includes/Events.phpwp-content/plugins/krone-finance/includes/Events.php+13-1
wp-content/plugins/krone-finance/krone-finance.phpwp-content/plugins/krone-finance/krone-finance.php+1-0
Show 1 more file

ja
Worked for 33s
✅ Der freigegebene Gästetext wurde erfolgreich in der lokalen Datenbank aktualisiert.
- Kostenfreie Stornierung bis einschließlich Vortag, 23:59 Uhr
- 80 % des reinen Übernachtungspreises der ersten Nacht je Zimmer
- Frühstück und Zusatzleistungen ausgeschlossen
- Weitervermietung und Nachweismöglichkeit beibehalten
- Rückerstattung sprachlich präzisiert
Prüfergebnis: Genau ein Datensatz wurde geändert und anschließend erfolgreich zurückgelesen. Alle übrigen Felder sind unverändert.

Der ursprüngliche Text wurde für eine mögliche Rücksetzung festgehalten. Historische Snapshots bleiben unverändert. Bestehende Buchungsansichten können allerdings den aktualisierten Tariftext anzeigen.

Keine Dateien, Buchungen oder Zahlungen wurden verändert. Die Frontend-Darstellung wurde noch nicht praktisch getestet.

Nächster Schritt gemäß unserer Reihenfolge: Phase 3 – automatische Berechnung der Stornogebühr.

weiter
Worked for 54s
Phase 3 – Automatische Stornogebührenberechnung
Bei der Prüfung der lokalen Datenbank konnte ich jetzt auch die tatsächlich hinterlegten Frühstückspreise ermitteln.
1. Aktuelle Konfiguration
Einstellung	Tatsächlicher Wert
Kostenfreie Stornierungsfrist	1 Tag
Frühstück im Tarif enthalten	Ja
Frühstück Speisen	8,50 €
Frühstück Getränke	1,50 €
Frühstück je erwachsener Person und Nacht	10,00 €
Stornogebühr Krone Finance	Noch nicht gespeichert
No-Show-Gebühr Krone Finance	Noch nicht gespeichert
Die Frühstückspreise werden aus der bestehenden Konfiguration von Steuer2027 übernommen. Es ist keine zusätzliche Preiseinstellung notwendig.
2. Berechnung mit euren tatsächlichen Frühstückspreisen
Beispiel A – Einzelzimmer
Drei Übernachtungen zu jeweils 80 € inklusive Frühstück.
Position	Betrag
Buchungswert	240,00 €
Bereits bezahlt	240,00 €
Erste Übernachtung	80,00 €
Frühstück	−10,00 €
Reiner Übernachtungspreis	70,00 €
Stornogebühr 80 %	56,00 €
Rückerstattung	184,00 €
Damit korrigiert sich unser ursprüngliches Rechenbeispiel, da die 80 € bereits Frühstück enthalten.
Beispiel B – Doppelzimmer mit zwei Erwachsenen
Position	Betrag
Drei Übernachtungen	360,00 €
Erste Übernachtung	120,00 €
Frühstück für zwei Personen	−20,00 €
Reiner Übernachtungspreis	100,00 €
Stornogebühr 80 %	80,00 €
Rückerstattung	280,00 €
Beispiel C – Beide Zimmer zusammen
Position	Betrag
Gesamtbuchungswert	600,00 €
Stornogebühr Einzelzimmer	56,00 €
Stornogebühr Doppelzimmer	80,00 €
Gesamte Stornogebühr	136,00 €
Rückerstattung	464,00 €
Jeweils vollständige Vorauszahlung vorausgesetzt.
3. Wichtiger Befund zu automatischen Stornierungen
VikBooking unterscheidet mehrere Stornierungsereignisse.
Ereignis	Bedeutung
CW	Kundenstornierung
CB	Backend-Stornierung
CC	OTA-Stornierung
CA	Automatische Systemstornierung
AR	App-Stornierung
RZ	Nichtanreise
Das Ereignis CA kann auch beim automatischen Verfall einer unbezahlten Reservierung entstehen.

Eine solche Reservierung darf nicht versehentlich als gebührenpflichtige Kundenstornierung behandelt werden.

Für RZ konnte ich die Ereignisdefinition nachweisen. Der tatsächliche Auslöser muss noch verifiziert werden.
4. Änderungsplan Phase 3
Ziel
Automatische, reproduzierbare Berechnung der Stornogebühr anhand der zum Buchungszeitpunkt gespeicherten Vertragsbedingungen.
Berechnungsablauf
1. Historische Stornierungsbedingungen laden.
2. Stornierungsdatum mit dem letzten kostenfreien Kalendertag vergleichen.
3. Bei kostenfreier Stornierung 0,00 € ermitteln.
4. Bei verspäteter Stornierung oder No-Show den historischen ersten Nachtpreis je Zimmer laden.
5. Historische Frühstücksanteile je erwachsener Person abziehen.
6. Den hinterlegten Prozentsatz anwenden.
7. Je Zimmer centgenau runden und anschließend summieren.
Fehlende historische Preisangaben werden als ungeklärt ausgewiesen. Damit wird kein Betrag aus aktuellen Preisen oder erfundenen Standardwerten berechnet.
Vorgesehene Dateien
Alle Dateien unter wp-content/plugins/krone-finance/.
Datei	Änderung
includes/CancellationPolicy.php	Vorhandene Stornierungsregeln um die Berechnung erweitern
includes/CancellationSnapshot.php	Gespeicherte Vertragsdaten und historische Frühstückspreise bereitstellen
tests/CancellationPolicyTest.php	Berechnungs- und Grenzfälle ergänzen
tests/CancellationSnapshotTest.php	Historische Frühstückspreise und Tarifänderungen prüfen
admin/views/settings.php	Bezeichnung der Prozentsätze von „Maximale Gebühr“ auf die tatsächliche Gebühr anpassen
Ergänzende lokale Backend-Konfiguration
Ich schlage vor, gleichzeitig die bereits vereinbarten Einstellungen in krone_finance_cancellation zu speichern.
Einstellung	Wert
Alle Stornos kostenlos	Nein
Stornierungsgebühr	80 %
No-Show-Gebühr	80 %
Berechnungsgrundlage	Erste Übernachtung
Frühstück berücksichtigen	Nein
Zusatzleistungen berücksichtigen	Nein
Kulanzentscheidung	Nein
Automatische Rückerstattung vorgesehen	Ja
Weitervermietung berücksichtigen	Noch fachlich offen
Steuerliche Klassifizierung	Offen
Die Einstellung zur automatischen Rückerstattung löst in dieser Phase noch keine Zahlung aus.
5. Vorgesehene Tests
- Kostenfreie Stornierung am Vortag um 23:59 Uhr
- Gebührenpflichtige Stornierung am Anreisetag um 00:00 Uhr
- No-Show
- Einzelzimmer und Doppelzimmer
- Mehrere Zimmer
- Unterschiedliche Tagespreise
- Inklusive und ausgeschlossene Frühstücksleistungen
- Nachträgliche Änderung der Frühstückspreise
- Nachträgliche Änderung der Stornoprozentsätze
- Fehlende historische Daten
- Centgenaue Rundung
- Bestehende Regressionstests und PHP-Syntaxprüfung
Unverändert bleiben
- VikBooking und Vik Channel Manager
- Steuer2027 und Krone Breakfast Manager
- Bestehende Buchungen und historische Snapshots
- Rechnungen und deren steuerliche Behandlung
- Stripe und tatsächliche Zahlungsvorgänge
- Native Stornogebühren in canc_fee
Die Rücknahme erfolgt über die gezielte Wiederherstellung der fünf Dateien und des vorherigen Zustands der genannten Backend-Option.
Freigabe für Phase 3 erforderlich.

Soll ich die Berechnungslogik einschließlich der genannten lokalen Backend-Konfiguration umsetzen und die Weitervermietung entsprechend deiner bisherigen Entscheidung zur automatischen abschließenden Abrechnung deaktiviert lassen?

Bislang wurde in dieser Phase ausschließlich lesend geprüft.

ja, genau so
Worked for 4m 18s
Phase 3 – Berechnungslogik umgesetzt ✅
Die Stornogebührenberechnung ist implementiert und die vereinbarten Einstellungen wurden in der lokalen WordPress-Datenbank gespeichert.
1. Gespeicherte Einstellungen
Einstellung	Wert
Stornierungsgebühr	80 %
No-Show-Gebühr	80 %
Berechnungsgrundlage	Erste Übernachtung
Frühstück berücksichtigen	Nein
Zusatzleistungen berücksichtigen	Nein
Kulanzentscheidung	Nein
Weitervermietung berücksichtigen	Nein
Automatische Rückerstattung vorgesehen	Ja
Steuerliche Klassifizierung	Offen
Die Speicherung wurde über die WordPress-API durchgeführt und anschließend unabhängig zurückgelesen.
2. Berechnungsergebnisse
Mit euren tatsächlich konfigurierten Frühstückspreisen von 10 € je Erwachsenen wurden folgende Ergebnisse verifiziert.
Zimmer	Erste Nacht	Frühstück	Stornogebühr
Einzelzimmer	80 €	10 €	56 €
Doppelzimmer	120 €	20 €	80 €
Gesamt	200 €	30 €	136 €
Für eine vollständig bezahlte Buchung über 600 € ergibt sich damit rechnerisch eine Rückerstattung von 464 €.
3. Testergebnisse
Prüfung	Ergebnis
Kostenfreie Stornierung um 23:59 Uhr	✅
Gebührenpflicht ab 00:00 Uhr	✅
No-Show	✅
Mehrere Zimmer	✅
Frühstücksabzug	✅
Historische Preisänderungen	✅
Historische Prozentsätze	✅
Centgenaue Rundung je Zimmer	✅
Fehlende Preisangaben	✅
OTA-Abgrenzung	✅
Bestehende Finance- und Refund-Tests	✅
PHP-Syntax aller fünf Dateien	✅
Lokale Konfiguration mit nativer Frühstückserkennung	✅
Die gezielte Diff-Prüfung war erfolgreich. Die projektweite Prüfung meldet bereits vorhandene Leerzeichenfehler im Vik Channel Manager. Diese wurden unverändert gelassen.
4. Geänderte Dateien
Unter wp-content/plugins/krone-finance/:
- includes/CancellationPolicy.php
- includes/CancellationSnapshot.php
- admin/views/settings.php
- tests/CancellationPolicyTest.php
- tests/CancellationSnapshotTest.php
Zusätzlich wurde die WordPress-Option krone_finance_cancellation angelegt.
5. Aktueller Funktionsumfang
Die Berechnungsfunktion steht bereit. Ihre automatische Ausführung bei tatsächlichen Stornierungsereignissen und die Verbuchung der Ergebnisse sind noch nicht angeschlossen. Der vollständige Buchungsablauf wurde noch nicht im Browser getestet.

Bestehende Buchungen, Rechnungen, historische Snapshots und Zahlungsprozesse bleiben unverändert. Es wurden keine Erstattungen ausgelöst.

Die Rücknahme ist durch Wiederherstellung der fünf vorherigen Dateistände und Entfernung der neu angelegten Option möglich.
Projektfortschritt
Phase	Status
1. Native Preisermittlung	✅
2. Historische Speicherung für Direktbuchungen	✅
3. Gebührenberechnungslogik	✅
4. Steuerliche Klassifizierung	⏳ Als Nächstes
5. Stornogebührenbeleg	Offen
6. Automatische Verbuchung und Rückerstattung	Offen
7. Bestätigung und Archivierung	Offen
8. Reporting	Offen
9. Gesamtprüfung	Offen
Nächster Schritt ist Phase 4 – die steuerliche Unterscheidung zwischen echtem Schadensersatz, steuerpflichtigem Leistungsentgelt und No-Show.
Edited 5 files+157-4View changesUndoView changes
wp-content/plugins/krone-finance/admin/views/settings.phpwp-content/plugins/krone-finance/admin/views/settings.php+1-1
wp-content/plugins/krone-finance/includes/CancellationPolicy.phpwp-content/plugins/krone-finance/includes/CancellationPolicy.php+63-2
wp-content/plugins/krone-finance/includes/CancellationSnapshot.phpwp-content/plugins/krone-finance/includes/CancellationSnapshot.php+12-0
Show 2 more files

weiter
Worked for 1m 9s
Phase 4 – Steuerliche Klassifizierung
Ich habe die steuerlichen Grundlagen und die vorhandene Belegstruktur von Krone Finance geprüft.

Meine Empfehlung ist, Stornierung und No-Show steuerlich getrennt konfigurierbar zu machen. Die bereits vereinbarte Gebührenhöhe von 80 % bleibt davon unabhängig.
1. Steuerliche Grundlagen
Verspätete Stornierung
Der Europäische Gerichtshof hat für einen konkreten Hotelfall entschieden, dass ein bei Ausübung eines Rücktrittsrechts einbehaltenes Angeld als pauschalierter Schadensersatz außerhalb der Umsatzsteuer liegen kann.

Quelle: EuGH, Urteil vom 18.07.2007 – C-277/05

Auch der Bundesfinanzhof stellt auf den tatsächlichen Zusammenhang zwischen Zahlung und Leistung ab. BFH – Abgrenzung von Schadensersatz und Leistungsentgelt

Ob eure konkrete 80-Prozent-Regelung sämtliche Voraussetzungen erfüllt, muss fachlich bestätigt werden.
Nichtanreise (No-Show)
Hier besteht eine wichtige Besonderheit. Bleibt der Leistungsanspruch des Gastes bestehen und wird die Leistung zur Verfügung gehalten, kann auch bei Nichtinanspruchnahme ein steuerpflichtiges Entgelt vorliegen.

Der EuGH hat diesen Grundsatz beispielsweise bei nicht genutzten Flugtickets angewendet. Die Übertragbarkeit auf euren Beherbergungsvertrag ist gesondert zu beurteilen.

Quelle: EuGH – C-250/14 und C-289/14
Bereits abgerechnete Übernachtungen
Für bereits bezahlte, anschließend nicht ausgeführte Leistungen ist die Berichtigung nach § 17 UStG relevant.
2. Vorgeschlagene steuerliche Zuordnung
Geschäftsvorfall	Vorgesehene Behandlung	Status
Kostenfreie Stornierung	Gegebenenfalls vollständige Steuerkorrektur	Grundsätzlich geklärt
Verspätete Stornierung	Echter Schadensersatz, nicht umsatzsteuerbar	Fachliche Freigabe offen
No-Show	Abhängig vom fortbestehenden Leistungsanspruch	Fachliche Freigabe offen
Vorzeitige Abreise	Einzelfallabhängig	Spätere Klärung
Tatsächliche Übernachtung	Native Steuerberechnung	Unverändert
Frühstück	Bestehende Steueraufteilung	Unverändert
Wichtig ist die technische Unterscheidung zwischen:
- Nicht umsatzsteuerbar
- Umsatzsteuerpflichtig
- Steuerlich noch ungeklärt
Ein Steuersatz von 0 % reicht für diese Unterscheidung nicht aus.
3. Auswirkungen auf unsere Beispielbuchung
Drei Übernachtungen zu jeweils 80 € einschließlich Frühstück.
Position	Betrag
Ursprünglicher Buchungswert	240,00 €
Frühstück erste Nacht	10,00 €
Reine Übernachtung erste Nacht	70,00 €
Stornogebühr	56,00 €
Rückerstattung	184,00 €
Variante A – Echter Schadensersatz
Unter der Voraussetzung entsprechender steuerlicher Bestätigung:
Dokument	Betrag
Originalrechnung	240,00 €
Stornorechnung einschließlich Steuerkorrektur	−240,00 €
Abrechnungsbeleg Schadensersatz	56,00 €
Umsatzsteuer auf Schadensersatz	0,00 €
Rückerstattung	184,00 €
Der Schadensersatz wird separat als nicht umsatzsteuerbarer Betrag ausgewiesen.
Variante B – Steuerpflichtiges Leistungsentgelt
Dokument	Betrag
Originalrechnung	240,00 €
Stornorechnung einschließlich Steuerkorrektur	−240,00 €
Neuer steuerpflichtiger Abrechnungsbeleg	56,00 €
Rückerstattung	184,00 €
Der anzuwendende Steuersatz muss anhand der fachlich bestätigten Leistung und der vorhandenen Steuerkonfiguration bestimmt werden.

Für den Gast bleibt der Erstattungsbetrag in beiden Beispielen gleich.
4. Prüfung der bisherigen Implementierung
Folgende Ausgangssituation besteht in Krone Finance:
Funktion	Stand
Allgemeines Textfeld zur steuerlichen Klassifizierung	Vorhanden
Historische Speicherung der Einstellungen	Vorhanden
Getrennte Klassifizierung Storno und No-Show	Fehlt
Originalrechnung	Vorhanden
Stornorechnung	Vorhanden
Rechnungskorrektur	Vorhanden
Ersatzrechnung	Vorhanden
Schadensersatzbeleg	Fehlt
Separate Reporting-Kategorie für Schadensersatz	Fehlt
Die bestehende Datenbankstruktur der Belegpositionen erwartet einen numerischen Steuersatz. Für einen späteren Schadensersatzbeleg muss deshalb eine eindeutige zusätzliche Klassifizierung vorgesehen werden.
5. Vorgeschlagene Backend-Einstellungen
Im bestehenden Bereich Stornierung & No-Show würde ich das bisherige allgemeine Textfeld durch zwei getrennte Auswahlfelder ergänzen beziehungsweise ablösen.
Steuerliche Behandlung bei Stornierung
Auswahl	
◉	Noch nicht festgelegt
○	Echter Schadensersatz – nicht umsatzsteuerbar
○	Umsatzsteuerpflichtiges Leistungsentgelt
Steuerliche Behandlung bei Nichtanreise
Auswahl	
◉	Noch nicht festgelegt
○	Echter Schadensersatz – nicht umsatzsteuerbar
○	Umsatzsteuerpflichtiges Leistungsentgelt
Die Auswahl wird zusammen mit den übrigen Stornierungsbedingungen historisch gespeichert.

Bestehende historische Buchungsdaten bleiben unverändert.
6. Änderungsplan Phase 4
Ziel
Eine eindeutige, getrennte und historisch nachvollziehbare steuerliche Klassifizierung von Stornierung und Nichtanreise ermöglichen.
Vorgesehene Dateien
Unter wp-content/plugins/krone-finance/:
Datei	Änderung
includes/CancellationPolicy.php	Steuerliche Auswahlmöglichkeiten und Auswertung
includes/CancellationSnapshot.php	Historische Klassifizierung verfügbar machen
admin/views/settings.php	Zwei getrennte Auswahlfelder
tests/CancellationPolicyTest.php	Prüfung der Klassifizierungen
tests/CancellationSnapshotTest.php	Bestandsschutz und historische Zuordnung
Vorgesehene Tests
- Stornierung als echter Schadensersatz
- Stornierung als Leistungsentgelt
- No-Show als Schadensersatz
- No-Show als Leistungsentgelt
- Unterschiedliche Klassifizierung beider Vorgänge
- Fehlende steuerliche Zuordnung
- Nachträgliche Änderung der Konfiguration
- Unveränderte Gebührenberechnung
- Bestehende Regressionstests und PHP-Syntaxprüfung
Unverändert bleiben
- Native Steuerkonfiguration von VikBooking
- Steuer2027
- Frühstücksaufteilung
- Gebührenhöhe und Stornierungsfristen
- Bestehende Rechnungen und Buchungen
- Zahlungs- und Erstattungsprozesse
- Datenbanktabellenstruktur
Die Rücknahme erfolgt über die gezielte Wiederherstellung der fünf Dateien. Eine automatische Änderung bestehender steuerlicher Einstellungen ist nicht vorgesehen.
7. Freigabeentscheidung
Ich empfehle, die technische Konfigurationsmöglichkeit jetzt vollständig umzusetzen und zunächst beide steuerlichen Zuordnungen offen zu lassen. Dadurch können wir anschließend die Belegentwicklung vorbereiten, ohne einer steuerlichen Entscheidung vorzugreifen.

Soll ich Phase 4 genau so umsetzen und beide steuerlichen Auswahlfelder zunächst auf „Noch nicht festgelegt“ belassen?

Bisher wurde in dieser Phase ausschließlich lesend geprüft.

ja
Worked for 1m 53s
Phase 4 – Steuerliche Klassifizierung abgeschlossen ✅
Im Backend unter Krone Finance → Einstellungen → Stornierung & No-Show stehen jetzt zwei getrennte Auswahlfelder zur Verfügung.
Einstellung	Aktuelle Auswahl
Steuerliche Behandlung bei verspäteter Stornierung	Noch nicht festgelegt
Steuerliche Behandlung bei Nichtanreise	Noch nicht festgelegt
Beide Felder bieten folgende Auswahlmöglichkeiten:
- Noch nicht festgelegt
- Echter Schadensersatz – nicht umsatzsteuerbar
- Umsatzsteuerpflichtiges Leistungsentgelt
Die Zuordnungen werden bei neuen Direktbuchungen historisch gespeichert. Bestehende Buchungen behalten ihren ursprünglichen Stand.
Testergebnisse
Prüfung	Ergebnis
Alle neun Kombinationen der Steuerzuordnung	✅
Historischer Bestandsschutz	✅
Unveränderte Gebührenberechnung	✅
Ungültige Eingaben	✅
Bestehende Finance- und Refund-Tests	✅
PHP-Syntax aller fünf Dateien	✅
Isolierte Darstellung beider Auswahlfelder	✅
Die Darstellung wurde mit lokal geladenen WordPress-Funktionen geprüft. Ein vollständiger Browsertest steht noch aus.
Geänderte Dateien
Unter wp-content/plugins/krone-finance/:
- includes/CancellationPolicy.php
- includes/CancellationSnapshot.php
- admin/views/settings.php
- tests/CancellationPolicyTest.php
- tests/CancellationSnapshotTest.php
Die bestehenden Datenbankwerte wurden unverändert gelassen. Eine Rücknahme ist durch Wiederherstellung der fünf vorherigen Dateistände möglich.

Keine steuerliche Entscheidung wurde vorweggenommen. Rechnungen, Zahlungen und Erstattungen bleiben unverändert.
Projektfortschritt
Phase	Status
1. Native Preisermittlung	✅
2. Historische Speicherung für Direktbuchungen	✅
3. Gebührenberechnungslogik	✅
4. Steuerliche Klassifizierung	✅
5. Stornogebührenbeleg	⏳ Als Nächstes
6. Automatische Verbuchung und Rückerstattung	Offen
7. Bestätigung und Archivierung	Offen
8. Reporting	Offen
9. Gesamtprüfung	Offen
Phase 5 behandelt den separaten Stornogebührenbeleg. Damit können wir die noch offene Belegdifferenz aus unserem ursprünglichen Testfall E schließen.
Edited 5 files+98-2View changesUndoView changes
wp-content/plugins/krone-finance/admin/views/settings.phpwp-content/plugins/krone-finance/admin/views/settings.php+9-1
wp-content/plugins/krone-finance/includes/CancellationPolicy.phpwp-content/plugins/krone-finance/includes/CancellationPolicy.php+32-1
wp-content/plugins/krone-finance/includes/CancellationSnapshot.phpwp-content/plugins/krone-finance/includes/CancellationSnapshot.php+10-0
Show 2 more files

ok, weiter
Worked for 1m 1s
Phase 5 – Separater Stornogebührenbeleg
Die Prüfung der bestehenden Belegverwaltung ist abgeschlossen.

Wir können die vorhandene PDF-Erstellung, Nummernverwaltung und Archivierung von Krone Finance grundsätzlich weiterverwenden. Eine eigenständige Belegverwaltung ist nicht erforderlich.
1. Ausgangssituation – Testfall E
Der bisher offene Testfall zeigt das Problem.
Vorgang	Betrag
Originalrechnung	330,00 €
Zahlung	330,00 €
Stornorechnung	−330,00 €
Rückerstattung	−250,00 €
Verbleibende Zahlung	80,00 €
Verbleibender Belegwert	0,00 €
Ungeklärte Differenz	80,00 €
Der separate Stornogebührenbeleg soll diese Differenz schließen.
2. Zukünftige Dokumentenstruktur
Belegart	Nummernpräfix	Status
Originalrechnung	VikBooking	Vorhanden
Rechnungskorrektur	K	Vorhanden
Stornorechnung	S	Vorhanden
Ersatzrechnung	E	Vorhanden
Stornogebührenbeleg	G	Vorgeschlagen
Für den neuen Beleg schlage ich einen eigenen Nummernkreis mit dem Präfix G vor. Die bestehende Nummerierungslogik bleibt erhalten.
3. Beispiel eines Stornogebührenbelegs
Bei bestätigter Klassifizierung als echter Schadensersatz könnte der Beleg folgendermaßen aussehen.
STORNIERUNGSGEBÜHR
Abrechnungsbeleg
	
Belegnummer	G-2026-000001
Belegdatum	23.12.2026
Buchungsnummer	12345
Ursprüngliche Rechnung	2026-00452
Zugehörige Stornorechnung	S-2026-000012
Gebuchter Aufenthalt	23.12.–26.12.2026
Stornierungsdatum	23.12.2026
Berechnung der Stornierungsgebühr
Position	Betrag
Premium-Einzelzimmer, erste Nacht	80,00 €
Enthaltener Frühstücksanteil	−10,00 €
Reiner Übernachtungspreis	70,00 €
Stornierungsgebühr gemäß Buchungsbedingungen, 80 %	56,00 €
Gesamtbetrag	56,00 €
Echter Schadensersatz. Der Betrag ist nicht umsatzsteuerbar. Es wird keine Umsatzsteuer ausgewiesen.

Zahlungsübersicht
	Betrag
Bereits geleistete Zahlung	240,00 €
Verrechnete Stornierungsgebühr	−56,00 €
Erstattungsbetrag	184,00 €
Das Beispiel dient der Abstimmung. Die tatsächlichen Angaben sollen aus der Buchung und den historischen Vertragsbedingungen stammen.
4. Steuerabhängige Belegausgabe
Klassifizierung	Vorgesehene Ausgabe
Echter Schadensersatz	Abrechnungsbeleg ohne Umsatzsteuerausweis
Steuerpflichtiges Leistungsentgelt	Beleg mit entsprechender Steueraufteilung
Noch nicht festgelegt	Keine endgültige steuerliche Belegausgabe
Die vorhandene PDF-Vorlage enthält derzeit fest vorgesehene Spalten für Netto, Umsatzsteuer und Brutto sowie eine Umsatzsteuerübersicht. Für echten Schadensersatz muss die Darstellung entsprechend angepasst werden.
5. Technische Besonderheit
Bei der Prüfung habe ich festgestellt, dass die bestehende Belegkette nach einer vollständigen Stornorechnung bislang nur eine Ersatzrechnung als Folgebeleg zulässt.

Außerdem berücksichtigt der finanzielle Abgleich ausschließlich die vorhandenen Belegarten.

Deshalb reicht es nicht aus, lediglich ein zusätzliches PDF zu erzeugen. Der neue Beleg muss später auch in der Belegkette, im Zahlungsabgleich und im Reporting berücksichtigt werden.

Ich empfehle daher eine Umsetzung in zwei Teilschritten.
6. Phase 5a – Belegvorschau und Berechnungsgrundlage
Zunächst eine prüfbare PDF-Vorschau ohne endgültige Belegnummer und ohne finanzielle Auswirkungen.
Änderungsplan
Alle Dateien unter wp-content/plugins/krone-finance/:
Datei	Änderung
includes/CancellationPolicy.php	Bestehende Berechnung um die Aufschlüsselung je Zimmer ergänzen
includes/CancellationSnapshot.php	Historische Berechnungsdetails bereitstellen
includes/DocumentPdf.php	Entwurf des Stornogebührenbelegs erzeugen
templates/document.php	Bestehendes Design für den neuen Beleg erweitern
tests/CancellationPolicyTest.php	Positions- und Summenprüfung ergänzen
tests/CancellationSnapshotTest.php	Historische Berechnungsgrundlage prüfen
tests/DocumentPdfTest.php	PDF-Ausgabe mit isolierten Beispieldaten prüfen
Vorgesehene Prüfungen
- Einzelzimmer und Doppelzimmer
- Mehrere Zimmer mit unterschiedlichen Preisen
- Frühstücksabzug
- Stornierung und No-Show
- Schadensersatz ohne Umsatzsteuerausweis
- Fehlende steuerliche Klassifizierung
- Korrekte Summen und Rundungen
- Bestehende Rechnungs- und Korrekturvorlagen
- Keine endgültige Nummernvergabe
Der steuerpflichtige Beleg benötigt zusätzlich eine bestätigte Grundlage für die anzuwendende Steuerzuordnung. Diese werde ich nicht vorwegnehmen.
7. Phase 5b – Endgültige Integration
Nach Prüfung der Vorschau folgt ein separater Änderungsplan für:
- Endgültige Belegnummer und Nummernkreis
- Integration in die bestehende Belegkette
- Backend-Vorschau und Ausstellung
- Schutz vor doppelter Ausstellung
- Archivierung und Belegzuordnung
- Finanziellen Abgleich
- Wiederholung des Testfalls E
Erwartetes Endergebnis für Testfall E
Kennzahl	Betrag
Originalrechnung	330,00 €
Stornorechnung	−330,00 €
Stornogebührenbeleg	80,00 €
Verbleibender Belegwert	80,00 €
Verbleibende Zahlung	80,00 €
Differenz	0,00 €
8. Bestandsschutz und Rückrollmöglichkeit
In Phase 5a bleiben sämtliche bestehenden Rechnungen, Nummernkreise, Datenbanktabellen, Buchungen und Zahlungsprozesse unverändert.

Die Rücknahme erfolgt über die gezielte Wiederherstellung der sieben genannten Dateien.
Gibst du Phase 5a mit der vorgeschlagenen Belegdarstellung frei?

Ich würde dabei das bestehende Krone-Finance-Design mit Logo, Farben, Schriftbild und Fußzeile beibehalten.

Bislang wurde in Phase 5 ausschließlich lesend geprüft.

freigegeben
Worked for 3m 20s
Phase 5a – PDF-Vorschau abgeschlossen ✅
Die Entwürfe für Stornierungsgebühren und No-Show-Gebühren sind implementiert. Das bestehende Krone-Finance-Design mit Logo, Farben und Fußzeile wurde beibehalten.
Inhalt der Vorschau
- Buchungsnummer und Empfänger
- Bezug zur Original- und Stornorechnung
- Aufenthalt und Stornierungsdatum
- Einzelaufstellung je Zimmer
- Frühstücksabzug und Berechnungsgrundlage
- Gebühr und Erstattungsbetrag
- Kennzeichnung als Entwurf
Bei bestätigtem echtem Schadensersatz wird keine Umsatzsteuer ausgewiesen. Bei offener steuerlicher Klassifizierung wird kein Schadensersatzbeleg erzeugt.
Geprüfte Berechnungsbeispiele
Testfall	Zahlung	Gebühr	Erstattung
Einzelzimmer	240 €	56 €	184 €
Einzel- und Doppelzimmer	600 €	136 €	464 €
42 Zimmer, mehrseitiges PDF	5.040 €	3.360 €	1.680 €
Alle drei Berechnungen wurden erfolgreich geprüft.
Testergebnisse
Prüfung	Ergebnis
Stornierungsgebühren-PDF	✅
No-Show-PDF	✅
Frühstücksabzug	✅
Historische Berechnungsgrundlage	✅
Mehrseitige Dokumente	✅
Fehlende steuerliche Zuordnung	✅
Keine endgültige Nummernvergabe	✅
Bestehende Rechnungskorrekturen	✅
Bestehende Storno- und Ersatzrechnungen	✅
PHP-Syntax aller sieben Dateien	✅
Finance- und Refund-Regressionstests	✅
Beim Laden des vorhandenen Logos meldet die Bildbibliothek eine Farbprofilwarnung. Das Logo wird trotzdem eingebunden. Die Originaldatei blieb unverändert.
Geänderte Dateien
Unter wp-content/plugins/krone-finance/:
- includes/CancellationPolicy.php
- includes/CancellationSnapshot.php
- includes/DocumentPdf.php
- templates/document.php
- tests/CancellationPolicyTest.php
- tests/CancellationSnapshotTest.php
- tests/DocumentPdfTest.php
Ausschließlich die sieben freigegebenen Dateien wurden bearbeitet. Die Rücknahme erfolgt über deren vorherigen Stand.

Die PDF-Entwürfe wurden im Arbeitsspeicher erzeugt und inhaltlich geprüft. Eine visuelle Browserprüfung und die Einbindung der Vorschau ins Backend stehen noch aus.

Keine endgültigen Belege, Rechnungsnummern, Datenbankänderungen, Zahlungen oder E-Mails wurden ausgelöst.
Projektfortschritt
Phase	Status
1. Native Preisermittlung	✅
2. Historische Speicherung für Direktbuchungen	✅
3. Gebührenberechnungslogik	✅
4. Steuerliche Klassifizierung	✅
5a. PDF-Entwurf für Schadensersatz	✅
5b. Belegverwaltung und finanzielle Integration	⏳ Als Nächstes
6. Automatische Verbuchung und Rückerstattung	Offen
7. Bestätigung und Archivierung	Offen
8. Reporting	Offen
9. Gesamtprüfung	Offen
Nächster Schritt ist Phase 5b. Dort werden die Backend-Vorschau, der eigene Nummernkreis, die endgültige Belegausstellung und der finanzielle Abgleich behandelt. Damit soll die ursprüngliche Belegdifferenz aus Testfall E geschlossen werden.
Edited 7 files+160-13View changesUndoView changes
wp-content/plugins/krone-finance/includes/CancellationPolicy.phpwp-content/plugins/krone-finance/includes/CancellationPolicy.php+21-4
wp-content/plugins/krone-finance/includes/CancellationSnapshot.phpwp-content/plugins/krone-finance/includes/CancellationSnapshot.php+8-7
wp-content/plugins/krone-finance/includes/DocumentPdf.phpwp-content/plugins/krone-finance/includes/DocumentPdf.php+44-0
Show 4 more files

Was muss ich jetzt tun?
Worked for 29s
Du musst momentan nichts anklicken. Ich habe die Buchung in der lokalen Datenbank geprüft und die Ursache gefunden.
1. Tatsächlicher Buchungsstand
Position	Betrag
Ursprüngliche Rechnung	210,00 €
Rechnungskorrektur	−70,00 €
Aktueller Rechnungswert	140,00 €
Zahlungseingänge	210,00 €
Bereits erstattet	70,00 €
Verbleibende Zahlung	140,00 €
Stornogebühr	Nicht hinterlegt
2. Die Buchung wurde kostenfrei storniert
- Stornierung durch den Gast: 23.12.2026
- Geplante Anreise: 04.01.2027
- Letzter kostenfreier Stornierungstag nach unserer Regel: 03.01.2027
Damit liegt die Stornierung eindeutig innerhalb der vereinbarten kostenfreien Frist, sofern diese auch für die damalige Buchung galt.
3. Warum erscheint „Handlungsbedarf“?
VikBooking hat die Buchung storniert, aber das Datenbankfeld canc_fee enthält NULL.

Krone Finance unterscheidet zwischen:
- 0,00 € – ausdrücklich kostenfreie Stornierung
- NULL – Stornierungsentgelt ungeklärt
Außerdem wurde diese Buchung bereits am 21.12.2026 erstellt, bevor wir die historische Speicherung der Stornierungsbedingungen implementiert haben. Für diese Buchung existiert deshalb kein entsprechender Snapshot.
4. Erwarteter Ablauf
Bei bestätigter kostenfreier Stornierung müsste das Ergebnis folgendermaßen aussehen:
Vorgang	Betrag
Stornogebühr	0,00 €
Noch erforderliche Stornorechnung	−140,00 €
Noch erforderliche Rückerstattung	140,00 €
Verbleibender Rechnungswert	0,00 €
Verbleibender Zahlungsstand	0,00 €
5. Meine Empfehlung
Lass diese Buchung bitte genau so stehen. Sie eignet sich hervorragend als konkreter Testfall für unsere weitere Entwicklung.

Auch das manuelle Eintragen von 0 € in VikBooking würde nach Prüfung des nativen Codes voraussichtlich nicht helfen, weil der bestehende Vergleich NULL bereits numerisch als null behandelt.

Wir sollten diesen Fall bei Phase 5b berücksichtigen und klären, wie Krone Finance eine nachweislich kostenfreie Stornierung bei älteren Buchungen erkennt.

Bitte vorerst keine weitere Erstattung, keine Stornorechnung und keine manuelle Änderung vornehmen.

Ich habe ausschließlich lesend geprüft und nichts verändert.

ok, weiter
Worked for 1m 9s
Prüfung der aktuellen Testbuchung abgeschlossen
Ich habe die Buchung und den nativen Stornierungsablauf von VikBooking genauer untersucht. Dabei gibt es zwei wichtige Erkenntnisse für unsere weitere Entwicklung.
1. VikBooking hat die Selbststornierung zugelassen
Die Buchungshistorie bestätigt folgende Vorgänge:
Datum	Vorgang	Betrag
21.12.2026	Buchung und Erstzahlung	140,00 €
21.12.2026	Buchungserweiterung	+70,00 €
21.12.2026	Originalrechnung	210,00 €
21.12.2026	Buchungsreduzierung	−70,00 €
21.12.2026	Rückerstattung	70,00 €
23.12.2026	Selbststornierung durch Gast	
04.01.2027	Ursprüngliche Anreise	
Im installierten VikBooking-Code wird vor einer Selbststornierung geprüft, ob der Tarif erstattungsfähig ist und die Stornierungsfrist eingehalten wurde.

Erst danach wird das Ereignis CW gespeichert.

Damit haben wir einen verwertbaren nativen Nachweis für die zugelassene Selbststornierung, auch wenn der historische Krone-Finance-Snapshot fehlt. Die ursprünglich vereinbarten Vertragsbedingungen lassen sich daraus allerdings nicht vollständig rekonstruieren.
2. VikBooking besitzt bereits eine automatische Stripe-Erstattung
Das ist für unsere weitere Architektur besonders wichtig.

Die installierten Plugins enthalten bereits:
- Eine native Erstattungsfunktion in VikBooking.
- Eine Erstattungsfunktion im installierten Stripe-Zahlungsplugin.
- Einen Erweiterungspunkt vor der Erstattung namens vikbooking_init_refund_transaction.
Bei einer Selbststornierung versucht VikBooking unter bestimmten Voraussetzungen, den verbleibenden Zahlungsbetrag automatisch zurückzuerstatten.

In unserer Testbuchung ist nach der Selbststornierung keine weitere erfolgreiche Erstattung in der Buchungshistorie dokumentiert. Die Ursache ist noch ungeklärt.

Wir müssen deshalb bei Phase 6 unbedingt eine doppelte Rückerstattung vermeiden.
Phase 5b – Vorgeschlagene Reihenfolge
Ich empfehle, zunächst die aktuelle Testbuchung fachlich lösbar zu machen und anschließend den kostenpflichtigen Stornierungsbeleg zu integrieren.
Schritt	Aufgabe
5b.1	Kostenfreie Selbststornierung erkennen
5b.2	Bestehende Rechnung vollständig stornieren können
5b.3	Separaten Stornogebührenbeleg integrieren
5b.4	Nummernkreis G und Archivierung
5b.5	Beleg- und Zahlungsabgleich abschließen
Änderungsplan 5b.1 – Kostenfreie Selbststornierung
Ziel
Die aktuelle Buchung soll bei eindeutig erkannter kostenfreier Selbststornierung folgenden Finanzstatus erhalten.
Anzeige	Aktuell	Erwartet
Buchungswert	140,00 €	140,00 €
Zahlbarer Betrag	—	0,00 €
Aktueller Rechnungswert	140,00 €	140,00 €
Zahlungsstand	140,00 €	140,00 €
Rechnungsdifferenz	—	−140,00 €
Zahlungsdifferenz	—	+140,00 €
Rechnerischer Erstattungsbedarf	Ungeklärt	140,00 €
Damit würde Krone Finance den konkreten Handlungsbedarf anzeigen.
Vorgeschlagene Entscheidungslogik
Situation	Behandlung
Native Stornogebühr ausdrücklich vorhanden	Gespeicherten Betrag verwenden
Historische Stornierungsbedingungen vorhanden	Historische Berechnung verwenden
Ältere Direktbuchung mit eindeutigem CW und ohne hinterlegte Gebühr	Als kostenfreie Selbststornierung behandeln
Backend-Stornierung ohne ausreichende Informationen	Ungeklärt
Automatische Systemstornierung	Keine pauschale Zuordnung
OTA-Stornierung	Bestehende Kanalzuordnung erhalten
No-Show	Separate Berechnungslogik
Die Behandlung älterer Selbststornierungen ist eine neue fachliche Festlegung, die deiner ausdrücklichen Zustimmung bedarf.
Vorgesehene Dateien
Unter wp-content/plugins/krone-finance/:
Datei	Änderung
includes/CancellationPolicy.php	Einheitliche Ermittlung des Stornoentgelts
includes/CancellationSnapshot.php	Historische Bedingungen für die Ermittlung bereitstellen
includes/Finance.php	Ermitteltes Stornoentgelt im Finanzstatus verwenden
includes/VikBooking.php	Gleiche Grundlage für den Rechnungsabgleich verwenden
tests/CancellationPolicyTest.php	Entscheidungslogik prüfen
tests/FinanceTest.php	Aktuelle Buchungskonstellation nachstellen
tests/CorrectionsTest.php	Reststornierung nach vorheriger Rechnungskorrektur prüfen
Prüfungen
- Aktuelle Testkonstellation mit 210 €, 70 € und 140 €.
- Kostenfreie Selbststornierung ohne historischen Snapshot.
- Stornierung mit ausdrücklich hinterlegter Gebühr.
- Kostenpflichtige Stornierung mit Snapshot.
- Fehlende oder widersprüchliche Informationen.
- Backend-, OTA- und Systemstornierungen.
- Bestehende Finanz- und Erstattungstests.
- Kontrolle der tatsächlichen lokalen Testbuchung ohne Schreibzugriff.
Bestandsschutz
- Keine Änderung der nativen Buchungsdaten.
- Keine Änderung von canc_fee.
- Keine automatische Ausstellung einer Stornorechnung.
- Keine Erstattung oder Stripe-Transaktion.
- Keine Änderung an VikBooking oder am Zahlungsplugin.
Die Rücknahme erfolgt über die Wiederherstellung der sieben betroffenen Dateien.
Gibst du Phase 5b.1 einschließlich der Behandlung älterer, eindeutig dokumentierter Selbststornierungen als kostenfrei frei?

Danach können wir anhand deiner bestehenden Testbuchung unmittelbar überprüfen, ob der bisher ungeklärte Erstattungsbedarf korrekt mit 140 € angezeigt wird.

Bislang wurde ausschließlich lesend geprüft.

ja
Worked for 2m 56s
Phase 5b.1 erfolgreich umgesetzt ✅
Du kannst jetzt die geöffnete Buchungsseite mit F5 aktualisieren.

Ich habe deine konkrete Testbuchung bereits lesend gegen die neue Berechnungslogik geprüft.
Erwartete Anzeige nach dem Aktualisieren
Position	Vorher	Jetzt geprüft
Aktueller Buchungswert	140,00 €	140,00 €
Zahlbarer Betrag	—	0,00 €
Originalrechnung	210,00 €	210,00 €
Änderungen laut Belegen	−70,00 €	−70,00 €
Aktueller Rechnungswert	140,00 €	140,00 €
Zahlungseingänge	210,00 €	210,00 €
Rückerstattungen	70,00 €	70,00 €
Zahlungsstand	140,00 €	140,00 €
Rechnungsdifferenz	—	−140,00 €
Zahlungsdifferenz	—	+140,00 €
Erstattungsbedarf	Ungeklärt	140,00 €
Der Finanzstatus sollte nun folgende Hinweise anzeigen:
- Rechnungskorrektur prüfen.
- Rückerstattung erforderlich.
Testergebnisse
Prüfung	Ergebnis
Bestehende Testbuchung	✅
Kostenfreie Selbststornierung ohne Snapshot	✅
Historische Stornierungsbedingungen	✅
Ausdrücklich hinterlegte Stornogebühr	✅
Unvollständige und widersprüchliche Daten	✅
Reststornierung über 140 €	✅
Integrität beider archivierten Belege	✅
Bestehende Finanz- und Erstattungstests	✅
PHP-Syntax und Diff-Prüfung	✅
Die Browserdarstellung selbst steht noch zur Kontrolle aus.
Geänderte Dateien
Ausschließlich die sieben freigegebenen Dateien unter wp-content/plugins/krone-finance/:
- includes/CancellationPolicy.php
- includes/CancellationSnapshot.php
- includes/Finance.php
- includes/VikBooking.php
- tests/CancellationPolicyTest.php
- tests/FinanceTest.php
- tests/CorrectionsTest.php
Die Rücknahme erfolgt über die Wiederherstellung ihrer vorherigen Dateistände.

Es wurden keine Buchungsdaten verändert, keine Stornorechnung ausgestellt und keine Erstattung ausgelöst.

Die freigegebene Behandlung älterer Selbststornierungen greift bei eindeutigem Kundenstorno ohne Snapshot. Sie kann technisch nicht unterscheiden, ob ein Snapshot altersbedingt fehlt oder seine Speicherung fehlgeschlagen ist.
Was du jetzt tun sollst
1. Buchungsseite mit F5 aktualisieren.
2. Den Bereich Krone Finance kontrollieren.
3. Mir einen neuen Screenshot schicken.
Bitte noch keine Rückerstattung und keine Rechnungskorrektur ausführen. Wir prüfen zuerst gemeinsam das Ergebnis.
Edited 7 files+132-6View changesUndoView changes
wp-content/plugins/krone-finance/includes/CancellationPolicy.phpwp-content/plugins/krone-finance/includes/CancellationPolicy.php+29-0
wp-content/plugins/krone-finance/includes/CancellationSnapshot.phpwp-content/plugins/krone-finance/includes/CancellationSnapshot.php+17-2
wp-content/plugins/krone-finance/includes/Finance.phpwp-content/plugins/krone-finance/includes/Finance.php+11-1
Show 4 more files

Die Anzeige ist jetzt korrekt. Phase 5b.1 ist auch im Browser erfolgreich bestätigt. ✅

Alle Beträge entsprechen dem erwarteten Ergebnis.
Position	Erwartet	Angezeigt
Zahlbarer Betrag	0,00 €	✅ 0,00 €
Rechnungswert	140,00 €	✅ 140,00 €
Zahlungsstand	140,00 €	✅ 140,00 €
Rechnungsdifferenz	−140,00 €	✅ −140,00 €
Zahlungsdifferenz	140,00 €	✅ 140,00 €
Erstattungsbedarf	140,00 €	✅ 140,00 €
Auch die beiden Handlungsempfehlungen werden korrekt angezeigt.
Nächster Schritt – Phase 5b.2
Klicke jetzt bitte auf „Rechnungskorrektur vorbereiten“ im gelben Bereich von Krone Finance.

Wir prüfen anschließend, ob die bestehende Funktion folgende Werte korrekt ermittelt:
- Originalrechnung über 210 €
- Bereits erfolgte Korrektur über −70 €
- Verbleibende Stornorechnung über −140 €
- Neuer Rechnungswert 0 €
- Vollständige Rücknahme der verbleibenden Umsatzsteuer
Bitte noch keinen endgültigen Beleg ausstellen und keine Rückerstattung durchführen.

Schick mir zunächst einen Screenshot der nächsten Ansicht.

Worked for 21s
Die Dokumentenkette ist korrekt. Die bereits erfolgte Rechnungskorrektur über 70 € wird berücksichtigt.
Jetzt bitte folgendermaßen vorgehen
1. Etwas weiter nach unten scrollen.
2. Unter Korrekturverfahren die Option „Vollständige Stornorechnung“ auswählen.
3. Als Korrekturgrund eintragen:
   Kostenfreie Stornierung der Reservierung durch den Gast innerhalb der vereinbarten Stornierungsfrist.
4. Auf „Vorschau berechnen“ klicken.
Erwartetes Ergebnis
Ich habe die verbleibenden Positionen bereits anhand der archivierten Belege geprüft.
Position	Netto	Steuer	Brutto
Übernachtung 7 %	−112,15 €	−7,85 €	−120,00 €
Frühstück Speisen 7 %	−15,89 €	−1,11 €	−17,00 €
Frühstück Getränke 19 %	−2,52 €	−0,48 €	−3,00 €
Gesamt	−130,56 €	−9,44 €	−140,00 €
Der verbleibende Rechnungswert muss anschließend in der Vorschau 0,00 € betragen.

Bitte noch nichts endgültig ausstellen oder erstatten. Schick mir zunächst den Screenshot der berechneten Vorschau.

Die Korrekturvorschau ist vollständig korrekt. ✅
1. Steuerliche Berechnung
Steuersatz	Netto	Steuer	Brutto
7 %	−128,04 €	−8,96 €	−137,00 €
19 %	−2,52 €	−0,48 €	−3,00 €
Gesamt	−130,56 €	−9,44 €	−140,00 €
Alle Beträge stimmen centgenau mit der vorherigen Prüfung überein.
2. Dokumentenkette
Dokument	Betrag
Originalrechnung 61/WEB	210,00 €
Rechnungskorrektur K-2026-0007	−70,00 €
Vorgesehene Stornorechnung	−140,00 €
Verbleibender Rechnungswert	0,00 €
3. Aufenthaltszeiträume
Auch die unterschiedlichen Aufenthaltszeiträume werden korrekt berücksichtigt.
- Originalaufenthalt vom 04.01. bis 07.01.2027
- Geänderter Aufenthalt vom 04.01. bis 06.01.2027
Die vorherige Buchungsverkürzung bleibt damit nachvollziehbar.
Nächster Schritt
Klicke jetzt bitte auf „PDF-Vorschau öffnen“.

Schick mir anschließend einen Screenshot des vollständigen PDF-Entwurfs. Wir prüfen noch das Layout, die Belegreferenzen, die Steuerübersicht und den Korrekturgrund.

Das Bestätigungskästchen bitte weiterhin leer lassen und die Stornorechnung noch nicht verbindlich erstellen.

Das ist ein Anmeldefenster von Adobe Acrobat im Browser.
1. Schließe es oben rechts über das ×.
2. Eine Anmeldung ist nicht erforderlich.
3. Schick mir anschließend einen Screenshot der vollständigen PDF-Vorschau.
Bitte weiterhin keine verbindliche Stornorechnung erstellen.

Die PDF-Vorschau sieht sehr gut aus. Die Berechnungen und Belegreferenzen stimmen vollständig mit unseren Erwartungen überein.
1. Inhaltliche Prüfung
Prüfpunkt	Ergebnis
Logo und Geschäftsdaten	✅
Rechnungsempfänger	✅
Originalrechnung 61/WEB	✅
Vorbeleg K-2026-0007	✅
Ursprünglicher Aufenthalt	✅
Geänderter Aufenthalt	✅
Stornierungsgrund	✅
Getrennte Steuerpositionen	✅
Entwurfskennzeichnung	✅
Seitenaufteilung und Fußzeile	✅
2. Rechnerische Prüfung der gesamten Belegkette
Dokument	Netto	Umsatzsteuer	Brutto
Originalrechnung	195,83 €	14,17 €	210,00 €
Rechnungskorrektur	−65,27 €	−4,73 €	−70,00 €
Stornorechnung	−130,56 €	−9,44 €	−140,00 €
Verbleibend	0,00 €	0,00 €	0,00 €
Auch die Rundung auf Positionsebene stimmt.
Nächster Schritt – Verbindliche Ausstellung im lokalen Testsystem
Du kannst jetzt:
1. Den PDF-Tab schließen.
2. Zur Korrekturvorschau zurückkehren.
3. Das Bestätigungskästchen aktivieren.
4. „Stornorechnung verbindlich erstellen“ anklicken.
Dadurch soll eine endgültige Stornorechnungsnummer vergeben und der Beleg archiviert werden.

Noch keine Rückerstattung ausführen.

Schick mir anschließend einen Screenshot der neuen Dokumentenkette. Dann kontrollieren wir, ob der Rechnungswert auf 0,00 € steht und ausschließlich die Rückerstattung von 140,00 € offen bleibt.

Worked for 23s
Phase 5b.2 erfolgreich abgeschlossen. ✅

Die Stornorechnung wurde korrekt erstellt, nummeriert und archiviert. Ich habe zusätzlich die lokale Datenbank und das Finanzjournal überprüft.
1. Dokumentenkette
Dokument	Betrag	Status
61/WEB	210,00 €	✅ Archiviert
K-2026-0007	−70,00 €	✅ Archiviert
S-2026-0002	−140,00 €	✅ Archiviert
Verbleibender Rechnungswert	0,00 €	✅
Die Integritätsprüfung aller drei Belege ist erfolgreich.
2. Aktueller Finanzstatus
Position	Betrag
Zahlbarer Betrag	0,00 €
Rechnungswert	0,00 €
Rechnungsdifferenz	0,00 €
Zahlungsstand	140,00 €
Erstattungsbedarf	140,00 €
Es besteht aktuell kein offener Erstattungsauftrag in Krone Finance.
3. Verteilung auf die Zahlungen
Zahlung	Eingang	Bereits erstattet	Noch offen
Erstzahlung #46	140,00 €	70,00 €	70,00 €
Weitere Zahlung #48	70,00 €	0,00 €	70,00 €
Gesamt	210,00 €	70,00 €	140,00 €
Nächster Schritt – Stripe-Sandbox
1. Zur Buchung 760051344 zurückkehren.
2. Die Buchungsseite aktualisieren.
3. Im Bereich Krone Finance auf „Rückerstattung vorbereiten“ klicken.
4. „Stripe-Sandbox abgleichen“ anklicken.
Schick mir anschließend einen Screenshot der vollständigen Rückerstattungsübersicht.

Noch keine Erstattung bestätigen. Wir prüfen zuerst, ob Stripe für beide Zahlungsvorgänge jeweils die erwarteten 70 € als erstattbaren Restbetrag ausweist.

Es wurden von mir keine Änderungen oder Zahlungsvorgänge ausgelöst.

Worked for 33s
Wir haben hier einen wichtigen Fehler im Zusammenspiel zwischen VikBooking und dem Stripe-Plugin entdeckt.

Bitte vorerst keine weitere Rückerstattung auslösen.
1. Abweichung zwischen Stripe und Krone Finance
Dein Screenshot zeigt folgende Situation:
Zahlung	Eingang	Lokal erstattet	Stripe erstattet	Tatsächlicher Rest laut Stripe
#46	140 €	70 €	70 €	70 €
#48	70 €	0 €	70 €	0 €
Gesamt	210 €	70 €	140 €	70 €
Der tatsächliche verbleibende Erstattungsbedarf beträgt laut Stripe-Abgleich somit 70 €.
2. Wahrscheinliche Ursache gefunden
Ich habe den installierten Quellcode des Stripe-Plugins und von VikBooking geprüft.

Der native Ablauf erklärt die beobachtete Abweichung sehr genau.
1. Der Gast storniert seine Buchung.
2. VikBooking fordert eine Rückerstattung über 140 € an.
3. Das Stripe-Plugin prüft die bisherigen Zahlungen.
4. Zahlung #46 wird übersprungen, weil bereits eine Teilerstattung existiert.
5. Zahlung #48 wird wahrscheinlich erfolgreich über 70 € erstattet.
6. Weitere 70 € bleiben offen.
7. Das Stripe-Plugin meldet den gesamten Erstattungsvorgang als unvollständig.
8. VikBooking übernimmt deshalb die erfolgreiche Teilerstattung nicht in seine Buchungshistorie.
Die entscheidenden Stellen befinden sich in:
- wp-content/plugins/wp-vikstripe/stripe.php, Zeilen 927–1015
- wp-content/plugins/vikbooking/site/controller.php, Zeilen 2906–2991
Das ist eine durch den Quellcode gestützte Erklärung. Der konkrete Auslöser muss noch anhand der Stripe-Transaktionsdaten bestätigt werden.
3. Krone Finance reagiert richtig
Die Meldung in deinem Screenshot lautet:
Abweichung vom lokalen Journal. Bitte prüfen.

Bitte zuerst den Stripe-Abgleich klären.

Genau diese Kontrolle verhindert momentan eine ungeprüfte weitere Erstattung. Der vorhandene Abgleich funktioniert damit wie vorgesehen.
4. Was wir jetzt benötigen
Für solche Fälle benötigt Krone Finance eine Möglichkeit, bereits erfolgreich durchgeführte externe Erstattungen abzugleichen und nachträglich korrekt zuzuordnen.

Der gewünschte Ablauf wäre:
Schritt	Ergebnis
Erfolgreiche Stripe-Erstattung identifizieren	70 €
Zugehörige Zahlung ermitteln	#48
Fehlende Erstattung lokal nachtragen	70 €
Bereits erfolgte Erstattungen insgesamt	140 €
Verbleibender Erstattungsbedarf	70 €
Anschließend Zahlung #46 vollständig erstatten	70 €
Abschließender Zahlungsstand	0 €
Dabei darf die Nachtragung selbst keinerlei erneuten Geldtransfer auslösen.
5. Empfehlung für die weitere Entwicklung
Diesen Fehler sollten wir vor der weiteren Automatisierung behandeln.

Ich würde als nächsten Schritt ausschließlich lesend untersuchen:
- Welche einzelnen Erstattungsinformationen Stripe bereitstellt.
- Wie Krone Finance externe Erstattungen eindeutig erkennen kann.
- Wie eine bereits erfolgte Erstattung dem Finanzjournal zugeordnet werden kann.
- Welche vorhandenen Funktionen zur Aktualisierung von VikBooking wiederverwendbar sind.
- Wie doppelte Erstattungen und doppelte Verbuchungen verhindert werden können.
- Wie sich künftig die native und die eigene automatische Erstattung koordinieren lassen.
Die aktuell betroffene Testbuchung ist dafür ideal. Bitte unverändert stehen lassen.

Bisher habe ich ausschließlich lesend geprüft. Keine Dateien oder Datenbankwerte wurden verändert und keine Stripe-Transaktionen ausgelöst.

weiter
Worked for 55s
Prüfung des Stripe-Abgleichs abgeschlossen
Dein Screenshot aus dem Stripe-Dashboard bestätigt die Abweichung. Beide Zahlungen gehören zur Buchung 760051344.
1. Tatsächlicher Zahlungsstand
Zahlung	Ursprünglich	Stripe erstattet	Lokal verbucht	Noch erstattbar laut Abgleich
#46	140 €	70 €	70 €	70 €
#48	70 €	70 €	0 €	0 €
Gesamt	210 €	140 €	70 €	70 €
Ich habe zusätzlich die lokale Erstattungstabelle geprüft. Dort ist ausschließlich die Erstattung für Zahlung #46 mit einer Stripe-Erstattungs-ID hinterlegt.

Für Zahlung #48 fehlt dieser Eintrag vollständig.

Der Fehler liegt damit in der fehlenden lokalen Verbuchung. Ob die zweite Erstattung tatsächlich durch VikBooking ausgelöst wurde, muss anhand der einzelnen Stripe-Erstattung noch bestätigt werden.
2. Gute Nachricht zur vorhandenen Architektur
Krone Finance verfügt bereits über wesentliche Funktionen, die wir für die Lösung benötigen.
Funktion	Vorhanden
Stripe-Sandbox-Verbindung	✅
Zahlungsabgleich	✅
Eindeutige Stripe-Erstattungs-ID	✅
Datenbankschutz gegen doppelte Erstattungs-IDs	✅
Zuordnung zur ursprünglichen Zahlung	✅
Aktualisierung des VikBooking-Zahlungsstands	✅
Eintrag in die native Buchungshistorie	✅
Übernahme in das Finanzjournal	✅
Erkennung einzelner externer Erstattungen	❌
Nachträgliche Übernahme externer Erstattungen	❌
Die vorhandene Datenbankstruktur bietet bereits eine geeignete Grundlage.

Stripe ermöglicht über seine API die Abfrage einzelner Erstattungen zu einer bestimmten Zahlung einschließlich Betrag, Status und Erstattungs-ID.

Stripe – Erstattungen auflisten · Stripe – Erstattungsdaten
3. Vorgeschlagene Erweiterung der Rückerstattungsübersicht
Bei deiner aktuellen Buchung könnte die Anzeige zukünftig so aussehen.
Stripe-Sandbox – Weitere Zahlung #48
Position	Betrag
Zahlungseingang	70,00 €
Erstattung laut Stripe	70,00 €
Lokal verbuchte Erstattung	0,00 €
Abweichung	70,00 €
Externe Erstattung erkannt

Stripe meldet eine bereits ausgeführte Erstattung, die im lokalen Finanzjournal fehlt.

[ Erstattung lokal übernehmen ]

Die Übernahme aktualisiert ausschließlich die lokale Buchhaltung. Es wird keine weitere Erstattung bei Stripe ausgelöst.
4. Ergebnis nach erfolgreicher Übernahme
Kennzahl	Vorher	Nachher
Zahlungseingänge	210 €	210 €
Rückerstattungen	70 €	140 €
Zahlungsstand	140 €	70 €
Rechnungswert	0 €	0 €
Rechnungsdifferenz	0 €	0 €
Zahlungsdifferenz	140 €	70 €
Erstattungsbedarf	140 €	70 €
Danach wäre ausschließlich die verbleibende Erstattung von 70 € auf Zahlung #46 erforderlich.
5. Änderungsplan – Abgleich externer Stripe-Erstattungen
Ich empfehle, diese Erweiterung vor Phase 5b.3 umzusetzen.
Ziel
Bereits durch VikBooking oder anderweitig über Stripe ausgeführte Erstattungen eindeutig erkennen und nach ausdrücklicher Bestätigung lokal übernehmen können.
Vorgesehene Dateien
Unter wp-content/plugins/krone-finance/:
Datei	Änderung
includes/StripeReadOnly.php	Einzelne Stripe-Erstattungen auslesen
includes/Refunds.php	Externe und lokal erfasste Erstattungen vergleichen
includes/RefundOperations.php	Bereits ausgeführte Erstattungen eindeutig übernehmen
includes/StripeRefund.php	Bestehende Stripe-Erstattung verifizieren
includes/VikBooking.php	Vorhandene lokale Erstattungsverbuchung wiederverwenden
admin/Admin.php	Bestätigte Übernahme verarbeiten
admin/views/booking-finance.php	Abweichungen und Übernahmebutton anzeigen
tests/RefundsTest.php	Abgleich externer Erstattungen prüfen
tests/RefundOperationsTest.php	Verbuchung und Wiederholungen prüfen
Vorgesehene Prüfungen
- Erfolgreiche externe Vollerstattung
- Erfolgreiche externe Teilerstattung
- Mehrere Zahlungen je Buchung
- Mehrere Erstattungen je Zahlung
- Bereits lokal erfasste Erstattung
- Doppelte Übernahme derselben Stripe-Erstattungs-ID
- Fehlgeschlagene oder noch ausstehende Stripe-Erstattung
- Abweichende Währung oder Zahlungszuordnung
- Aktualisierung von VikBooking und Finanzjournal
- Bestehende Erstattungs- und Regressionstests
Bestandsschutz
- Keine Änderungen am Stripe-Plugin.
- Keine Änderungen an VikBooking.
- Keine neuen Datenbanktabellen vorgesehen.
- Keine erneute Stripe-Erstattung bei der lokalen Übernahme.
- Keine automatische Übernahme beim Öffnen einer Buchung.
- Keine Veränderung bestehender Rechnungen oder Stornorechnungen.
- Keine tatsächliche Nachbuchung deiner Testbuchung während der Entwicklung.
Die eigenen Codeänderungen können durch Wiederherstellung der neun vorherigen Dateistände zurückgenommen werden.
6. Bedeutung für die spätere Automatisierung
Die aktuelle Testbuchung hat einen wichtigen Sonderfall aufgedeckt. Bei der späteren automatischen Rückerstattung müssen wir bereits durch VikBooking ausgeführte Erstattungen berücksichtigen, bevor Krone Finance weitere Zahlungen veranlasst.

Damit vermeiden wir konkurrierende Erstattungsvorgänge.
Gibst du die Erweiterung zum Erkennen und manuellen Übernehmen bereits ausgeführter Stripe-Erstattungen gemäß diesem Änderungsplan frei?

Deine aktuelle Testbuchung lassen wir bis zur erfolgreichen Prüfung der neuen Funktion unverändert.

Bisher wurden ausschließlich lesende Prüfungen durchgeführt. Keine Dateien oder Datenbankwerte wurden verändert und keine Stripe-Transaktionen ausgelöst.

ok
Worked for 4m 59s
Externe Stripe-Erstattungen – Umsetzung abgeschlossen ✅
Krone Finance kann jetzt bereits ausgeführte Stripe-Erstattungen erkennen und nach ausdrücklicher Bestätigung lokal übernehmen.

Dabei werden der Zahlungsstand, die VikBooking-Buchungshistorie und das Finanzjournal aktualisiert.

Die lokale Übernahme löst keine weitere Stripe-Erstattung und keinen E-Mail-Versand aus.
Testergebnisse
Prüfung	Ergebnis
Deine Zahlungskonstellation mit 140 € und 70 €	✅
Externe Voll- und Teilerstattungen	✅
Mehrere Erstattungen zur gleichen Zahlung	✅
Schutz vor doppelter Übernahme	✅
Fehlgeschlagene und ausstehende Erstattungen	✅
Falsche Zahlungszuordnung und Währung	✅
Rücknahme bei fehlgeschlagener Journalbuchung	✅
Keine zusätzliche Stripe-Transaktion	✅
Darstellung des Übernahmebuttons	✅
PHP-Syntax und bestehende Regressionstests	✅
Die Tests erfolgten mit temporären Datenbanktabellen und simulierten Stripe-Antworten. Der tatsächliche Sandbox-Abgleich im Browser steht noch aus.

Alle neun freigegebenen Dateien wurden bearbeitet. Die nativen Plugins und die Datenbankstruktur blieben unverändert. Deine Testbuchung wurde nicht verändert. Die Rücknahme der Codeänderungen ist über die vorherigen Dateistände möglich.
Was du jetzt tun sollst
1. Die Buchungsseite mit F5 aktualisieren.
2. Zur Rückerstattungsübersicht scrollen.
3. „Stripe-Sandbox abgleichen“ anklicken.
Bei Zahlung #48 sollte jetzt zusätzlich erscheinen:

Externe Erstattung für Zahlung #48 erkannt

Stripe hat 70,00 € bereits erstattet.

☐ Ich bestätige die lokale Verbuchung.

[ Erstattung lokal übernehmen ]

Schick mir bitte zunächst einen Screenshot dieser Ansicht.

Noch nicht auf „Erstattung lokal übernehmen“ klicken. Wir kontrollieren zuerst die tatsächliche Zuordnung durch Stripe.
Edited 9 files+293-46View changesUndoView changes
wp-content/plugins/krone-finance/includes/Refunds.phpwp-content/plugins/krone-finance/includes/Refunds.php+37-0
wp-content/plugins/krone-finance/includes/StripeReadOnly.phpwp-content/plugins/krone-finance/includes/StripeReadOnly.php+5-1
wp-content/plugins/krone-finance/includes/StripeRefund.phpwp-content/plugins/krone-finance/includes/StripeRefund.php+30-0
Show 6 more files

Die neue Funktion arbeitet wie vorgesehen. ✅

Die externe Erstattung wurde eindeutig erkannt.
Prüfung	Ergebnis
Zahlung #46 – bereits erstattet	70,00 € ✅
Zahlung #46 – verbleibend	70,00 € ✅
Zahlung #48 – vollständig erstattet	70,00 € ✅
Fehlende lokale Verbuchung erkannt	✅
Stripe-Erstattungs-ID erkannt	✅
Weitere Erstattung bis zur Klärung blockiert	✅
Was du jetzt tun sollst
1. Das Kästchen „Ich bestätige die lokale Verbuchung“ aktivieren.
2. Auf „Erstattung lokal übernehmen“ klicken.
3. Anschließend erneut „Stripe-Sandbox abgleichen“ anklicken.
Dabei wird ausschließlich die bereits erfolgte Erstattung lokal nachgetragen. Es wird keine neue Stripe-Erstattung angefordert.
Erwartetes Ergebnis
Position	Danach
Zahlungseingänge	210,00 €
Rückerstattungen	140,00 €
Zahlungsstand	70,00 €
Rechnungsdifferenz	0,00 €
Zahlungsdifferenz	70,00 €
Erstattungsbedarf	70,00 €
Die Meldung „Abweichung vom lokalen Journal“ sollte anschließend verschwunden sein.

Bitte die verbleibenden 70 € noch nicht erstatten. Schick mir zunächst den Screenshot nach der lokalen Übernahme und dem erneuten Stripe-Abgleich.

Worked for 44s
Die lokale Übernahme hat funktioniert. Stripe und Krone Finance stimmen jetzt überein.
Zahlung	Bezahlt	Erstattet	Noch offen
#46	140 €	70 €	70 €
#48	70 €	70 €	0 €
Gesamt	210 €	140 €	70 €
Auch die Rechnungsdifferenz beträgt korrekt 0,00 €.
Nächster Schritt
Scrolle jetzt weiter nach unten zur Rückerstattungsvorschau.
1. Wähle die ursprüngliche Zahlung #46.
2. Klicke auf „Betrag vorschlagen“.
3. Erwartet werden 70,00 €.
4. Klicke auf „Rückerstattung prüfen“.
Schick mir anschließend einen Screenshot der Vorschau.

Die Rückerstattung bitte noch nicht verbindlich ausführen.

Die Rückerstattungsvorschau ist korrekt. ✅
Prüfpunkt	Ergebnis
Ursprüngliche Zahlung	#46
Erstattungsbetrag	70,00 €
Rest dieser Zahlung danach	0,00 €
Zahlungsstand danach	0,00 €
Verbleibende Überzahlung	0,00 €
Die bereits vollständig erstattete Zahlung #48 wird korrekt berücksichtigt.
Nächster Schritt
Öffne jetzt „Rückerstattung bestätigen“ und schicke mir einen Screenshot des aufgeklappten Bereichs.

Noch nicht verbindlich ausführen. Wir prüfen zuerst die abschließende Bestätigung und den möglichen E-Mail-Versand.

Die Rückerstattung wurde erfolgreich durchgeführt und verbucht. ✅
Ergebnis der kostenfreien Stornierung
Prüfpunkt	Ergebnis
Originalrechnung	210,00 €
Rechnungskorrektur	−70,00 €
Stornorechnung	−140,00 €
Verbleibender Rechnungswert	0,00 €
Zahlungseingänge	210,00 €
Rückerstattungen	210,00 €
Zahlungsstand	0,00 €
Rechnungsdifferenz	0,00 €
Zahlungsdifferenz	0,00 €
Finanzstatus	🟢 Ausgeglichen
Auch die Zuordnung beider Zahlungen ist vollständig.
Abschließende Kontrolle
Bitte jetzt noch:
1. „Stripe-Sandbox abgleichen“ anklicken.
2. „Benachrichtigungen zur Buchung · Mailpit“ aufklappen.
3. „Historie im Zeitverlauf“ aufklappen.
Schick mir davon bitte die Screenshots.

Danach können wir diesen Testfall abschließend bewerten und mit der kostenpflichtigen Stornierung einschließlich separatem Stornogebührenbeleg weitermachen.

✅ Testfall kostenfreie Stornierung bestanden
Die abschließenden Screenshots bestätigen den erfolgreichen finanziellen Abschluss der Buchung 760051344.
1. Stripe-Abgleich
Zahlung	Eingang	Erstattet	Rest
#46	140,00 €	140,00 €	0,00 €
#48	70,00 €	70,00 €	0,00 €
Gesamt	210,00 €	210,00 €	0,00 €
Stripe-Sandbox und lokales Finanzjournal stimmen vollständig überein.
2. Abschließende Bewertung
Prüfpunkt	Ergebnis
Kostenfreie Stornierung erkannt	✅
Originalrechnung erhalten	✅
Vorherige Rechnungskorrektur berücksichtigt	✅
Stornorechnung erstellt und archiviert	✅
Rechnungsdifferenz 0,00 €	✅
Externe Stripe-Erstattung übernommen	✅
Verbleibende Rückerstattung durchgeführt	✅
Zahlungsdifferenz 0,00 €	✅
Drei Erstattungsvorgänge à 70 € in der Historie	✅
Testmails für Gast und Verwaltung von Mailpit angenommen	✅
Kein weiterer Erstattungsbedarf	✅
Finanzstatus ausgeglichen	✅
3. Noch offene Automatisierung
Der Testfall wurde unter manueller Mitwirkung erfolgreich abgeschlossen. Für den späteren automatischen Betrieb müssen wir insbesondere die externe Erstattungserkennung und die vollständige Rückabwicklung ohne Bedienereingriff berücksichtigen.
Nächster Entwicklungsschritt
Kostenpflichtige Stornierung mit separatem Stornogebührenbeleg.

Dabei stehen folgende Punkte an:
- Berechnung von 80 % des reinen Übernachtungspreises der ersten Nacht.
- Ausschluss von Frühstück und Zusatzleistungen.
- Vollständige Korrektur der Übernachtungsrechnung.
- Separater Stornogebührenbeleg entsprechend der freigegebenen steuerlichen Klassifizierung.
- Berücksichtigung der Gebühr im Finanzstatus.
- Automatische Rückerstattung des verbleibenden Betrags.
- Dokumentenarchivierung und Benachrichtigung.
Als Nächstes würde ich zunächst den bestehenden Entwicklungsstand zum separaten Stornogebührenbeleg ausschließlich lesend prüfen und anschließend den konkreten Änderungsplan vorlegen.

Bis hierhin wurden von mir keine weiteren Änderungen vorgenommen.

weiter
Worked for 37s
Schritt 5b.3 – Separater Stornogebührenbeleg
Die lesende Prüfung ist abgeschlossen.
1. Aktueller Entwicklungsstand
Funktion	Stand
Historische Speicherung der Stornobedingungen	✅ Vorhanden
Berechnung der 80 %	✅ Vorhanden
Ausschluss des Frühstücks	✅ Vorhanden
Steuerliche Klassifizierung	✅ Vorbereitet
PDF-Entwurf für echten Schadensersatz	✅ Vorhanden
Einbindung in das Dokumentenarchiv	🔴 Offen
Verbindliche Belegerstellung	🔴 Offen
Berücksichtigung im Finanzstatus	🔴 Offen
Vollautomatische Rückabwicklung	🔴 Offen
Die vorhandene PDF-Funktion DocumentPdf::fee_draft() wird bisher ausschließlich in Tests verwendet.
2. Vorgeschlagener Änderungsplan
Zunächst integrieren wir die PDF-Vorschau des Stornogebührenbelegs in das bestehende Dokumentenarchiv.

Bei einer kostenpflichtigen Stornierung soll die Vorschau folgende Angaben enthalten:
- Bezug zur Originalrechnung und Stornorechnung
- Buchungsnummer und Aufenthaltszeitraum
- Maßgeblicher Übernachtungspreis der ersten Nacht
- Berechnungsprozentsatz gemäß gespeicherten Tarifbedingungen
- Stornierungsgebühr
- Bereits geleistete Zahlungen
- Verbleibender Erstattungsbetrag
Die bestehende steuerliche Freigabe bleibt maßgeblich. Eine ungeklärte Klassifizierung darf keinen Schadensersatzbeleg erzeugen.
3. Betroffene Dateien
Unter wp-content/plugins/krone-finance/:
Datei	Änderung
includes/CancellationPolicy.php	Bestehende Ereignisprüfung für die Gebührendetails wiederverwenden
admin/Admin.php	Vorschau aus tatsächlichen Buchungs- und Belegdaten erzeugen
admin/views/document.php	Schaltfläche und Berechnungsübersicht integrieren
tests/CancellationPolicyTest.php	Ereigniszuordnung prüfen
tests/DocumentPdfTest.php	Vorschau und Betragsberechnung prüfen
4. Auswirkungen und Prüfungen
- Keine verbindliche Belegerstellung oder Nummernvergabe.
- Keine Zahlungen, Erstattungen oder E-Mails.
- Keine Änderung bestehender Rechnungen oder Datenbankwerte.
- Keine Änderung an VikBooking oder Stripe.
- Prüfung kostenfreier und kostenpflichtiger Stornierungen sowie fehlender historischer Daten und ungeklärter Steuerzuordnungen.
- PHP-Syntaxprüfung, Regressionstests und Git-Diff-Prüfung.
Bestehende uncommittete Änderungen bleiben erhalten. Ein Rückbau erfolgt ausschließlich durch Rücknahme der neu hinzugefügten Änderungen.
5. Anschließende Reihenfolge
1. 5b.3 – Integrierte PDF-Vorschau
2. 5b.4 – Verbindliche Belegerstellung und Archivierung
3. 5b.5 – Integration in den Finanzstatus
4. 6 – Automatische Rückerstattung
5. 7 – Automatische Benachrichtigung
6. 8 – Steuerberater-Reporting
Gibst du Schritt 5b.3 gemäß diesem Änderungsplan frei?

ja
Worked for 2m 56s
✅ Schritt 5b.3 umgesetzt
Die PDF-Vorschau für den separaten Stornogebührenbeleg ist jetzt in das Dokumentenarchiv integriert.
Funktionsumfang
Bei einer vollständig stornierten Rechnung mit nachgewiesener Stornogebühr zeigt das Plugin die Berechnungsübersicht und die Schaltfläche „PDF-Vorschau der Gebühr öffnen“ an.

Dabei werden die historischen Tarifbedingungen, die Rechnungsbezüge und der aktuelle Zahlungsstand berücksichtigt.

Bei fehlender oder abweichender steuerlicher Klassifizierung wird kein Schadensersatzbeleg erzeugt.
Testergebnisse
Prüfung	Ergebnis
PHP-Syntax aller fünf Dateien	✅
Historische Stornobedingungen	✅
Kostenfreie Stornierung	✅
Gebührenberechnung	✅
PDF-Erstellung und Beträge	✅
Fehlende steuerliche Freigabe	✅
Ungültige Zugriffsbestätigung	✅
Isolierter Integrationstest	✅
Git-Diff-Prüfung	✅
Der PDF-Test meldete eine Farbprofilwarnung beim verwendeten Testbild. Die Betrags- und Inhaltsprüfungen waren erfolgreich. Der praktische Test im WordPress-Backend steht noch aus.
Geänderte Dateien
Ausschließlich die fünf freigegebenen Dateien unter wp-content/plugins/krone-finance/:
- includes/CancellationPolicy.php
- admin/Admin.php
- admin/views/document.php
- tests/CancellationPolicyTest.php
- tests/DocumentPdfTest.php
Keine Datenbankänderungen, Zahlungen, E-Mails oder verbindlichen Belegerstellungen. Bestehende Änderungen wurden erhalten. Ein Rückbau ist durch gezielte Entfernung der neuen Änderungen möglich.
Nächster Schritt
5b.4 – Verbindliche Erstellung und Archivierung des Stornogebührenbelegs.

Hierzu gehören die eigene Belegnummer, die Zuordnung zur Stornorechnung und der Schutz vor doppelter Ausstellung.

Die automatische Rückerstattung bleibt einem späteren Entwicklungsschritt vorbehalten.
Edited 5 files+137-2View changesUndoView changes
wp-content/plugins/krone-finance/admin/Admin.phpwp-content/plugins/krone-finance/admin/Admin.php+66-0
wp-content/plugins/krone-finance/admin/views/document.phpwp-content/plugins/krone-finance/admin/views/document.php+26-0
wp-content/plugins/krone-finance/includes/CancellationPolicy.phpwp-content/plugins/krone-finance/includes/CancellationPolicy.php+11-1
Show 2 more files

ok, weite
Worked for 34s
Schritt 5b.4 – Verbindliche Gebührenbelege
Die Prüfung ist abgeschlossen. Die vorhandene Infrastruktur für Nummernvergabe, Archivierung und Schutz vor doppelter Ausstellung lässt sich wiederverwenden.

Eine Besonderheit müssen wir berücksichtigen. Das bisherige Archiv verarbeitet Rechnungspositionen mit Umsatzsteuerzuordnung. Ein Gebührenbeleg für echten Schadensersatz benötigt eine separate Behandlung, damit er die stornierte Rechnung und die Umsatzsteuersummen unverändert lässt.
1. Vorgeschlagene Nummernvergabe
Belegart	Beispiel
Originalrechnung	61/WEB
Rechnungskorrektur	K-2026-0007
Stornorechnung	S-2026-0002
Gebührenbeleg	G-2026-0001
Der Gebührenbeleg erhält einen eigenen fortlaufenden Jahresnummernkreis.
2. Geplanter Ablauf
1. Stornorechnung wurde vollständig archiviert.
2. Historische Gebührenberechnung und steuerliche Zuordnung werden geprüft.
3. PDF-Vorschau wird angezeigt.
4. Verbindliche Erstellung wird bestätigt.
5. Belegnummer wird vergeben.
6. PDF und Berechnungsgrundlagen werden archiviert.
7. Gebührenbeleg wird mit Original- und Stornorechnung verknüpft.
Eine erneute Ausstellung desselben Gebührenbelegs wird verhindert. Unterbrochene Vorgänge sollen mit derselben Nummer fortgesetzt werden können.
3. Betroffene Dateien
Unter wp-content/plugins/krone-finance/:
Datei	Änderung
includes/DocumentNumbers.php	Nummernkreis G
includes/DocumentIssue.php	Ausstellung und Wiederaufnahme
includes/DocumentPdf.php	Verbindliches Gebühren-PDF
includes/Documents.php	Archivierung und Belegzuordnung
includes/Reports.php	Gebührenbelege von bisherigen Umsatzsteuersummen ausnehmen
templates/document.php	Endgültige Belegdarstellung
admin/Admin.php	Gesicherte Ausstellungsfunktion
admin/views/document.php	Bestätigung und Archivansicht
tests/DocumentNumbersTest.php	Nummernvergabe
tests/DocumentIssueTest.php	Ausstellung und Wiederholungsschutz
tests/DocumentPdfTest.php	PDF-Prüfung
tests/ReportsTest.php	Abgrenzung der bisherigen Berichtssummen
4. Abgrenzung
In diesem Schritt bleiben folgende Bereiche unverändert:
- Zahlungsabwicklung und Rückerstattungen
- Finanzstatusberechnung
- Automatischer E-Mail-Versand
- Bestehende Rechnungen und Archivbelege
- VikBooking und Stripe
- Steuerliche Einstellungen
Eine Datenbankstrukturänderung ist nach bisheriger Prüfung nicht erforderlich.
5. Tests und Rückrollmöglichkeit
Geprüft werden insbesondere Nummernvergabe, Doppelverarbeitung, Wiederaufnahme, PDF-Inhalte, Archivintegrität und unveränderte Rechnungssummen.

Die Tests erfolgen mit isolierten Daten. Bestehende Änderungen bleiben erhalten. Die Codeänderungen können gezielt zurückgenommen werden. Bereits verbindlich ausgestellte Belege würden dabei erhalten bleiben.

Gibst du Schritt 5b.4 einschließlich des neuen Nummernkreises G-2026-0001 frei?

ja
Worked for 4m 57s
✅ Schritt 5b.4 umgesetzt
Die verbindliche Erstellung und Archivierung separater Stornogebührenbelege ist implementiert.
Neue Funktionen
- Eigener jährlicher Nummernkreis G-2026-0001
- Verbindliche Ausstellung nach Bestätigung
- PDF mit Bezug zur Original- und Stornorechnung
- Archivierung der Berechnungsgrundlagen
- Schutz vor doppelter Ausstellung
- Wiederaufnahme unterbrochener Vorgänge mit derselben Belegnummer
- Berücksichtigung der historischen steuerlichen Klassifizierung
- Trennung von den bisherigen Umsatzsteuersummen
Testergebnisse
Prüfung	Ergebnis
Nummernvergabe und Jahreswechsel	✅
PDF mit verbindlicher G-Nummer	✅
Schutz vor Doppelverarbeitung	✅
Wiederaufnahme nach simuliertem Abbruch	✅
Identischer PDF-Inhalt bei Wiederaufnahme	✅
Unveränderte Rechnungskette	✅
Unveränderte Umsatzsteuerberichte	✅
PHP-Syntax aller zwölf Dateien	✅
Git-Diff-Prüfung	✅
Die Tests erfolgten mit isolierten Daten. Beim Wiederaufnahmetest wurde der Archivspeicher simuliert. Der vollständige praktische Test im WordPress-Backend steht noch aus.
Bestandsschutz
Ausschließlich die zwölf freigegebenen Dateien wurden bearbeitet. Keine Änderungen an VikBooking, Stripe, bestehenden Belegen oder der Datenbankstruktur. Keine Zahlungen oder E-Mails ausgelöst.

Ein Rückbau ist durch gezielte Rücknahme der neuen Codeänderungen möglich.
Nächster Schritt 5b.5 – Finanzstatus
Jetzt fehlt noch die finanzielle Berücksichtigung des Gebührenbelegs.

Unser bisher offener Testfall E soll anschließend folgendes Ergebnis liefern:
Position	Betrag
Originalrechnung	330,00 €
Stornorechnung	−330,00 €
Gebührenbeleg	80,00 €
Zahlungseingang	330,00 €
Rückerstattung	−250,00 €
Verbleibender Zahlungsstand	80,00 €
Rechnungsdifferenz	0,00 €
Zahlungsdifferenz	0,00 €
Finanzstatus	Ausgeglichen
Dieser Testfall ist derzeit noch offen. Schritt 5b.5 wurde noch nicht begonnen.
Edited 12 files+178-34View changesUndoView changes
wp-content/plugins/krone-finance/includes/DocumentNumbers.phpwp-content/plugins/krone-finance/includes/DocumentNumbers.php+2-2
wp-content/plugins/krone-finance/includes/DocumentPdf.phpwp-content/plugins/krone-finance/includes/DocumentPdf.php+16-3
wp-content/plugins/krone-finance/includes/Documents.phpwp-content/plugins/krone-finance/includes/Documents.php+31-4
Show 9 more files

weiter
Worked for 30s
Schritt 5b.5 – Integration in den Finanzstatus
Die Prüfung ist abgeschlossen. Die Ursache des noch offenen Testfalls E ist eindeutig.

Krone Finance vergleicht derzeit den zahlbaren Betrag ausschließlich mit dem verbleibenden Rechnungswert. Der separate Gebührenbeleg wird dabei noch nicht berücksichtigt.
1. Vorgesehene Berechnung
Künftig soll die Rechnungsdifferenz unter Berücksichtigung des archivierten Gebührenbelegs berechnet werden.

Testfall E
Position	Betrag
Originalrechnung	330,00 €
Stornorechnung	−330,00 €
Aktueller Rechnungswert	0,00 €
Stornierungsgebühr laut Beleg	80,00 €
Zahlbarer Betrag	80,00 €
Zahlungseingänge	330,00 €
Rückerstattungen	−250,00 €
Zahlungsstand	80,00 €
Rechnungsdifferenz	0,00 €
Zahlungsdifferenz	0,00 €
Finanzstatus	🟢 Ausgeglichen
Der Gebührenbeleg bleibt separat ausgewiesen. Die Umsatzsteuersummen bleiben unverändert.
2. Vorgesehenes Verhalten
Situation	Finanzstatus
Kostenfreie Stornierung vollständig erstattet	🟢 Ausgeglichen
Gebührenbeleg fehlt	🟠 Gebührenbeleg erforderlich
Gebührenbeleg vorhanden, Erstattung offen	🟠 Rückerstattung erforderlich
Gebührenbeleg und Zahlungsstand stimmen überein	🟢 Ausgeglichen
Gebührenbeleg widerspricht dem zahlbaren Betrag	🟠 Prüfung erforderlich
Archivintegrität fehlerhaft	🟠 Prüfung erforderlich
Bei fehlendem Gebührenbeleg soll ein direkter Link zur zugehörigen Stornorechnung angeboten werden.
3. Änderungsplan
Unter wp-content/plugins/krone-finance/:
Datei	Änderung
includes/FinancialStatus.php	Gebührenbeleg prüfen und in die Differenzberechnung einbeziehen
admin/Admin.php	Gebührenbeleg zuordnen und Handlungslink bereitstellen
admin/views/booking-finance.php	Gebührenbetrag separat anzeigen
includes/Reports.php	Finanzabgleich entsprechend erweitern
admin/views/reports.php	Gebührenbetrag und Berechnung darstellen
tests/FinancialStatusTest.php	Statuskombinationen prüfen
tests/CorrectionsTest.php	Offenen Testfall E vervollständigen
tests/ReportsTest.php	Berichtsabgleich prüfen
4. Bestandsschutz und Tests
- Keine Änderung bestehender Rechnungen oder Gebührenbelege.
- Keine Änderung der Steuerberechnung.
- Keine Änderung der Zahlungs- oder Erstattungslogik.
- Keine Datenbankmigration.
- Keine E-Mails oder externen Schreibzugriffe.
- Isolierte Funktionstests, Regressionstests, PHP-Syntaxprüfung und Git-Diff-Prüfung.
- Rückbau durch gezielte Rücknahme der neuen Codeänderungen.
5. Danach
Nach erfolgreichem Abschluss von 5b.5 folgt Phase 6 – Vollautomatische Stornierungsabwicklung mit Gebührenberechnung und automatischer Rückerstattung.

Gibst du Schritt 5b.5 gemäß diesem Änderungsplan frei?

ja
Worked for 3m 3s
✅ Schritt 5b.5 abgeschlossen
Der separate Gebührenbeleg ist jetzt in den Finanzstatus und den Buchungsabgleich der Finanzberichte integriert.
Testfall E bestanden
Position	Ergebnis
Originalrechnung	330,00 €
Stornorechnung	−330,00 €
Rechnungswert	0,00 €
Gebührenbeleg	80,00 €
Zahlungseingang	330,00 €
Rückerstattung	−250,00 €
Zahlungsstand	80,00 €
Rechnungsdifferenz	0,00 €
Zahlungsdifferenz	0,00 €
Finanzstatus	🟢 Ausgeglichen
Weitere Testergebnisse
Prüfung	Ergebnis
Kostenfreie Stornierung	✅
Fehlender Gebührenbeleg erkannt	✅
Direkter Link zur Stornorechnung	✅
Abweichender Gebührenbetrag erkannt	✅
Doppelter Gebührenbeleg erkannt	✅
Beschädigter Archivbeleg erkannt	✅
Offene Rückerstattung erkannt	✅
Umsatzsteuersummen unverändert	✅
Alle sieben ausgeführten Testreihen	✅
PHP-Syntax und Git-Diff-Prüfung	✅
Die Integrationstests liefen mit isolierten Daten und simuliertem Archivspeicher. Der praktische Gesamttest im WordPress-Backend steht noch aus.
Bestandsschutz
Ausschließlich die acht freigegebenen Dateien wurden bearbeitet. Zahlungslogik, Steuerberechnung, bestehende Belege und Datenbankstruktur bleiben unverändert. Ein Rückbau ist durch gezielte Rücknahme dieser Änderungen möglich.
Entwicklungsstand
Phase	Status
Historische Stornobedingungen	✅
Gebührenberechnung	✅
Steuerliche Klassifizierung technisch vorbereitet	✅
Kostenfreie Stornierung	✅
Gebührenbeleg und Archivierung	✅ Implementiert
Integration in den Finanzstatus	✅ Implementiert
Vollautomatische Stornierungsabwicklung	⏳ Offen
Automatische Benachrichtigung für den Gesamtprozess	⏳ Offen
Erweiterte Steuerberaterberichte	⏳ Offen
Als Nächstes folgt Phase 6 – Vollautomatische Stornierungsabwicklung.

Dabei ist insbesondere die bereits beobachtete teilweise automatische Erstattung durch VikBooking und Stripe zu berücksichtigen, damit keine Doppelzahlungen entstehen.

Phase 6 wurde noch nicht begonnen.
Edited 8 files+133-18View changesUndoView changes
wp-content/plugins/krone-finance/admin/Admin.phpwp-content/plugins/krone-finance/admin/Admin.php+4-1
wp-content/plugins/krone-finance/admin/views/booking-finance.phpwp-content/plugins/krone-finance/admin/views/booking-finance.php+7-2
wp-content/plugins/krone-finance/includes/FinancialStatus.phpwp-content/plugins/krone-finance/includes/FinancialStatus.php+33-4
Show 5 more files

leg los
Worked for 49s
Phase 6 – Vollautomatische Stornierungsabwicklung
Die erste technische Prüfung ist abgeschlossen. Dabei habe ich einen wichtigen Punkt für die Automatisierung festgestellt.
1. Verhalten von VikBooking und Stripe
VikBooking führt bei einer zugelassenen Gaststornierung folgende Schritte aus:
1. Buchung stornieren.
2. Stornierung in der Historie speichern.
3. Rückerstattung beim Zahlungsanbieter anfordern.
4. Bei erfolgreicher Rückmeldung die Erstattung lokal verbuchen.
Das installierte Stripe-Plugin überspringt Zahlungen, für die bereits eine Teilerstattung existiert.

Damit lässt sich die Abweichung aus unserem letzten Testfall erklären. Stripe hatte bereits einen weiteren Betrag erstattet, während die lokale Verbuchung fehlte.

Eine zusätzliche Automatik muss deshalb die bereits erfolgten Erstattungen zuverlässig berücksichtigen.
2. Aktuelle Konfiguration
Einstellung	Ist-Zustand
Stornierungsgebühr	80 %
No-Show-Gebühr	80 %
Berechnungsgrundlage	Erste Nacht
Frühstück einbeziehen	Nein
Zusatzleistungen einbeziehen	Nein
Automatische Rückerstattung vorgesehen	Ja
Steuerliche Klassifizierung	Offen
Historisch gespeicherte Stornobedingungen in der lokalen DB	0 Buchungen
Für den praktischen Test der historischen Bedingungen benötigen wir daher eine neue Testbuchung.
3. Vorgesehener automatischer Ablauf
Stornierung oder Nichtanreise

↓ Historische Tarifbedingungen ermitteln
↓ Stornierungsgebühr berechnen
↓ Bereits erfolgte Stripe-Erstattungen abgleichen
↓ Fehlende externe Erstattungen lokal übernehmen
↓ Verbleibenden Erstattungsbetrag berechnen
↓ Restbetrag automatisch erstatten
↓ Finanzstatus aktualisieren
↓ Dokumenten- und Benachrichtigungsprozess abschließen

Bei eindeutigem Sachverhalt soll keine manuelle Bearbeitung erforderlich sein.
4. Vorgeschlagene Umsetzung
Schritt	Funktion
6.1	Automatische Erstattungsberechnung und Ablaufprüfung
6.2	Automatische Übernahme externer Stripe-Erstattungen
6.3	Automatische Ausführung verbleibender Erstattungen in der Sandbox
6.4	Anbindung an die nativen Stornierungsereignisse
6.5	Automatische Belegerstellung
6.6	Vollständiger Praxistest
Änderungsplan für Schritt 6.1
Zunächst implementieren wir die automatische Berechnung einschließlich der Verteilung auf mehrere ursprüngliche Zahlungen.

Dabei werden bereits erfolgte Erstattungen und die vereinbarte Stornogebühr berücksichtigt.
Testfall	Bezahlt	Bereits erstattet	Gebühr	Erstattungsbedarf
Kostenfrei	240 €	0 €	0 €	240 €
Verspätet	240 €	0 €	64 €	176 €
No-Show	240 €	0 €	64 €	176 €
Teilerstattung vorhanden	210 €	140 €	0 €	70 €
Bereits ausgeglichen	330 €	250 €	80 €	0 €
Betroffene Dateien
Unter wp-content/plugins/krone-finance/:
Datei	Änderung
includes/CancellationPolicy.php	Historische Einstellung zur automatischen Erstattung auswerten
includes/CancellationSnapshot.php	Gespeicherte Automatisierungseinstellung bereitstellen
includes/Refunds.php	Automatische Berechnung und Zahlungsverteilung
tests/CancellationPolicyTest.php	Historische Einstellungen testen
tests/CancellationSnapshotTest.php	Gespeicherte Konfiguration prüfen
tests/RefundsTest.php	Erstattungsfälle und Mehrfachzahlungen testen
Auswirkungen und Rückbau
- Keine tatsächliche Rückerstattung.
- Keine Datenbankänderungen.
- Keine E-Mails.
- Keine Änderung an VikBooking oder Stripe.
- Keine Aktivierung der Automatik im laufenden Buchungsbetrieb.
- Isolierte Funktionstests, Regressionstests und Syntaxprüfung.
- Rückbau durch gezielte Rücknahme der neuen Änderungen.
Gibst du Schritt 6.1 gemäß diesem Änderungsplan frei?

ja
Worked for 2m 39s
✅ Schritt 6.1 abgeschlossen
Die automatische Berechnung des Erstattungsbetrags und dessen Verteilung auf mehrere ursprüngliche Zahlungen ist implementiert.
Testergebnisse
Testfall	Erwartete Erstattung	Ergebnis
Kostenfreie Stornierung	240,00 €	✅
Verspätete Stornierung	176,00 €	✅
No-Show	176,00 €	✅
Bereits erfolgte Teilerstattungen	70,00 €	✅
Bereits ausgeglichene Buchung	0,00 €	✅
Berücksichtigte Bedingungen
- Historisch gespeicherte Stornierungsbedingungen
- Automatische Erstattung zum Buchungszeitpunkt aktiviert
- Bereits erfolgte Rückerstattungen
- Verteilung auf mehrere Zahlungen in chronologischer Reihenfolge entsprechend VikBooking
- Einmaliger Abzug der Stornogebühr
Bei widersprüchlichen Zahlungsdaten, fehlenden historischen Einstellungen oder offenen Erstattungsvorgängen wird kein automatischer Erstattungsplan erstellt.
Technische Prüfung
Alle sieben Testreihen, die PHP-Syntaxprüfung der sechs freigegebenen Dateien und die Git-Diff-Prüfung waren erfolgreich.

Es wurden keine Datenbankwerte verändert, Zahlungen ausgelöst oder E-Mails versendet. Die Berechnung ist noch nicht mit dem laufenden Buchungsbetrieb verbunden. Ein Rückbau ist durch gezielte Rücknahme der Änderungen möglich.
Nächster Schritt 6.2
Automatische Übernahme bereits extern erfolgter Stripe-Erstattungen.

Damit soll der manuelle Arbeitsschritt „Erstattung lokal übernehmen“, den wir bei unserer letzten Testbuchung durchführen mussten, künftig bei eindeutiger Zuordnung entfallen.

Schritt 6.2 wurde noch nicht begonnen.
Edited 6 files+154-2View changesUndoView changes
wp-content/plugins/krone-finance/includes/CancellationPolicy.phpwp-content/plugins/krone-finance/includes/CancellationPolicy.php+9-0
wp-content/plugins/krone-finance/includes/CancellationSnapshot.phpwp-content/plugins/krone-finance/includes/CancellationSnapshot.php+6-2
wp-content/plugins/krone-finance/includes/Refunds.phpwp-content/plugins/krone-finance/includes/Refunds.php+38-0
Show 3 more files

leg los
Worked for 30s
Schritt 6.2 – Automatische Übernahme externer Stripe-Erstattungen
Die technische Prüfung ist abgeschlossen. Wir können die bereits erfolgreich getestete manuelle Übernahme weitgehend wiederverwenden.
1. Vorgesehener Ablauf
Anhand unserer letzten Testbuchung ergibt sich folgendes Verhalten:
Vorgang	Betrag
Ursprüngliche Zahlungen	210,00 €
Bereits lokal erfasste Erstattung	70,00 €
Zusätzlich von Stripe erstattet	70,00 €
Automatisch lokal zu übernehmen	70,00 €
Verbleibender Erstattungsbedarf	70,00 €
Der bisher erforderliche Klick auf „Erstattung lokal übernehmen“ soll bei eindeutiger Zuordnung künftig entfallen.
2. Bestehende Prüfungen
Folgende Prüfungen werden wiederverwendet:
- Eindeutige Zuordnung zur ursprünglichen Zahlung
- Übereinstimmung von Betrag und Währung
- Erfolgreicher Erstattungsstatus bei Stripe
- Prüfung der eindeutigen Stripe-Erstattungs-ID
- Ausschluss bereits verbuchter Erstattungen
- Gemeinsame Speicherung von Zahlungsstand, Historie und Finanzjournal mit Rücknahme bei Fehlern
3. Technische Besonderheit
Die bisherige manuelle Übernahme setzt einen angemeldeten WordPress-Benutzer voraus.

Für die spätere automatische Verarbeitung schlage ich vor, automatische Übernahmen mit der Benutzer-ID 0 als Systemvorgang zu kennzeichnen. Die manuelle Übernahme behält ihre bisherigen Berechtigungsprüfungen.

Eine Änderung der Datenbankstruktur ist dafür nicht erforderlich.
4. Änderungsplan
Unter wp-content/plugins/krone-finance/:
Datei	Änderung
includes/StripeRefund.php	Automatischer Abgleich und Übernahme bestätigter Erstattungen
includes/RefundOperations.php	Getrennte Behandlung automatischer Systemvorgänge
includes/VikBooking.php	Automatische Übernahme in der Historie kennzeichnen
tests/RefundsTest.php	Zuordnung und Mehrfacherstattungen prüfen
tests/RefundOperationsTest.php	Automatische Verbuchung, Wiederholungsschutz und Fehlerfälle testen
5. Abgrenzung und Tests
- Keine neue Rückerstattung bei Stripe.
- Keine E-Mails.
- Keine Änderung an Drittanbieter-Plugins.
- Keine Aktivierung im laufenden Buchungsbetrieb.
- Ausschließlich isolierte Tests mit simulierten Stripe-Antworten und temporären Datenbanktabellen.
- Rückbau durch gezielte Rücknahme der Änderungen.
Die tatsächliche automatische Ausführung verbleibender Erstattungen folgt in Schritt 6.3. Die Anbindung an Stornierungsereignisse folgt in Schritt 6.4.

Gibst du Schritt 6.2 einschließlich der Kennzeichnung automatischer Übernahmen als Systemvorgang mit Benutzer-ID 0 frei?

ja
Worked for 1m 16s
Ich setze Schritt 6.2 um. Dabei prüfe ich gezielt, ob die automatische Übernahme ohne angemeldeten Benutzer funktioniert und die manuelle Übernahme weiterhin eine Benutzerfreigabe verlangt.
You've hit your usage limit. Upgrade your plan or add credits to continue, or try again at Dec 27, 2026, 10:37 AM.
Edited 3 files+91-21View changesUndoView changes
wp-content/plugins/krone-finance/includes/RefundOperations.phpwp-content/plugins/krone-finance/includes/RefundOperations.php+47-21
wp-content/plugins/krone-finance/includes/StripeRefund.phpwp-content/plugins/krone-finance/includes/StripeRefund.php+41-0
wp-content/plugins/krone-finance/includes/VikBooking.phpwp-content/plugins/krone-finance/includes/VikBooking.php+3-0

weiter
Worked for 3m 23s
Schritt 6.2 ist umgesetzt.

Krone Finance kann bereits bei Stripe erfolgte Rückerstattungen automatisch ins lokale Finanzjournal übernehmen.
- Keine doppelte Erstattung
- Keine erneute E-Mail
- Automatische Zuordnung zur ursprünglichen Zahlung
- Kennzeichnung als Systemvorgang
- Vollständiger Abbruch bei Unstimmigkeiten
Prüfergebnisse
Prüfung	Ergebnis
PHP-Syntax	✅
Sieben bestehende Tests	✅
Integrationstest mit SQLite	✅
Git-Diff-Prüfung	✅
Integrationstest mit MariaDB	⏳ Local läuft derzeit nicht
Geändert wurden ausschließlich die fünf freigegebenen Dateien StripeRefund.php, RefundOperations.php, VikBooking.php, RefundOperationsTest.php und RefundsTest.php. Die Änderungen lassen sich einzeln zurücknehmen.

VikBooking, Einstellungen und bestehende Buchungen bleiben unverändert. Die automatische Auslösung ist noch nicht angebunden.

Bitte starte jetzt Local mit der Website „krone-local“. Danach können wir den abschließenden MariaDB-Test durchführen.
Edited 2 files+73-0View changesUndoView changes
wp-content/plugins/krone-finance/tests/RefundOperationsTest.phpwp-content/plugins/krone-finance/tests/RefundOperationsTest.php+67-0
wp-content/plugins/krone-finance/tests/RefundsTest.phpwp-content/plugins/krone-finance/tests/RefundsTest.php+6-0

ist gestartet
Worked for 25s
Schritt 6.2 ist erfolgreich abgeschlossen. ✅

Der Integrationstest mit der lokalen Datenbank ist vollständig bestanden.
Test	Ergebnis
Automatische Übernahme externer Erstattungen	✅
Mehrere Teilerstattungen	✅
Schutz vor Doppelbuchungen	✅
Vollständiges Zurückrollen bei Fehlern	✅
Systemkennzeichnung und Historie	✅
Keine zusätzliche Stripe-Erstattung	✅
Bestehende Testfälle A–E	✅
Die Tests liefen mit isolierten temporären Tabellen und simulierter Stripe-Kommunikation. Bestehende Buchungen blieben unverändert.
Nächster Schritt 6.3
Automatische Ausführung der verbleibenden Rückerstattung über die Stripe-Sandbox, einschließlich der Berücksichtigung bereits erfolgter Teilerstattungen.

Soll ich mit der ausschließlich lesenden Prüfung für Schritt 6.3 beginnen?

ja
Worked for 24s
Schritt 6.3 – Prüfung abgeschlossen
Die vorhandenen Funktionen reichen aus, um die automatische Rückerstattung umzusetzen. Eine Änderung an VikBooking oder am Stripe-Zahlungsplugin ist nicht erforderlich.
1. Vorgesehener Ablauf
1. Historisch gespeicherte Stornierungsbedingungen prüfen.
2. Bereits erfolgte Stripe-Erstattungen automatisch übernehmen.
3. Verbleibenden Erstattungsbetrag berechnen.
4. Erstattung automatisch auf die ursprünglichen Zahlungen verteilen.
5. Stripe-Sandbox-Erstattung ausführen und bestätigen.
6. Finanzjournal und Buchungshistorie aktualisieren.
Keine manuelle Betragseingabe oder Bestätigung.
2. Erwartete Ergebnisse
Testfall	Bezahlt	Stornogebühr	Erstattung
Fristgerechte Stornierung	210 €	0 €	210 €
Verspätete Stornierung, erste Nacht 60 € ohne Frühstück	210 €	48 €	162 €
Verspätete Stornierung, erste Nacht 80 € ohne Frühstück	240 €	64 €	176 €
Kostenfrei, bereits 140 € erstattet	210 €	0 €	70 €
3. Änderungsplan
Alle Pfade relativ zu wp-content/plugins/krone-finance/.
Datei	Änderung
includes/StripeRefund.php	Automatische Ausführung und Stripe-Bestätigung
includes/RefundOperations.php	Reservierung automatischer Erstattungsvorgänge
includes/VikBooking.php	Kennzeichnung automatischer Erstattungen in der Historie
tests/RefundOperationsTest.php	Integrationstests und Fehlerfälle
4. Schutz vor Doppelzahlungen
Die bestehenden Schutzmechanismen werden wiederverwendet. Bei einer unterbrochenen Stripe-Kommunikation wird der offene Vorgang abgeglichen. Eine erneute Auszahlung auf Verdacht bleibt ausgeschlossen.
5. Abgrenzung
VikBooking besitzt eine eigene Erstattungsfunktion. Deshalb erfolgt die Anbindung an das tatsächliche Stornierungsereignis erst in Schritt 6.4.

Schritt 6.3 umfasst ausschließlich die interne Ausführungsfunktion und isolierte Tests mit simulierter Stripe-Kommunikation.
- Keine echten Zahlungen oder E-Mails
- Keine Änderungen bestehender Buchungen
- Keine Datenbankstrukturänderungen
- Rückrollbar durch Rücknahme der vier gezielten Dateiänderungen
Bisher wurde nichts geändert.

Gibst du Schritt 6.3 in diesem Umfang frei?

ja
Worked for 1m 52s
Schritt 6.3 abgeschlossen ✅
Die automatische Rückerstattung für die Stripe-Sandbox ist implementiert.
Testergebnisse
Prüfung	Ergebnis
Bereits erfolgte Teilerstattungen berücksichtigt	✅
Automatische Erstattung über mehrere Zahlungen	✅
210 € bezahlt, 48 € Stornogebühr, 162 € Erstattung	✅
Schutz vor Doppelzahlungen	✅
Wiederaufnahme nach Verbindungsabbruch	✅
Historische Stornierungsbedingungen berücksichtigt	✅
Bestehende Regressionstests	✅
PHP-Syntax und Git-Prüfung	✅
Die Integrationstests liefen mit lokaler Datenbank und simulierter Stripe-Kommunikation.

Geändert wurden ausschließlich die vier freigegebenen Dateien. Die Änderungen können einzeln zurückgenommen werden.

Bestehende Buchungen, Einstellungen und Fremdplugins blieben unverändert. Es wurden keine Zahlungen oder E-Mails ausgelöst.
Nächster Schritt 6.4
Anbindung an das tatsächliche Stornierungsereignis von VikBooking. Dabei muss insbesondere eine doppelte Erstattung durch VikBooking und Krone Finance ausgeschlossen werden.

Gibst du die zunächst ausschließlich lesende Prüfung für Schritt 6.4 frei?
Edited 4 files+106-1View changesUndoView changes
wp-content/plugins/krone-finance/includes/RefundOperations.phpwp-content/plugins/krone-finance/includes/RefundOperations.php+6-0
wp-content/plugins/krone-finance/includes/StripeRefund.phpwp-content/plugins/krone-finance/includes/StripeRefund.php+43-1
wp-content/plugins/krone-finance/includes/VikBooking.phpwp-content/plugins/krone-finance/includes/VikBooking.php+2-0
Show 1 more file

ok
Worked for 41s
Schritt 6.4 – Prüfung abgeschlossen
Ich habe eine wichtige Besonderheit in VikBooking gefunden, die wir bei der Automatisierung berücksichtigen müssen.
1. Stornierung durch den Gast
VikBooking führt bei einer zulässigen Online-Stornierung folgende Schritte aus.
1. Buchung stornieren.
2. Historieneintrag CW erstellen.
3. Eigene Stripe-Rückerstattung ausführen.
4. Bei erfolgreicher Erstattung den Historieneintrag RF erstellen.
5. Benachrichtigungen versenden.
Eine automatische Erstattung unmittelbar beim Ereignis CW könnte eine doppelte Rückerstattung auslösen.

Außerdem überspringt das installierte Stripe-Plugin Zahlungen, für die bereits eine Teilerstattung existiert. Das erklärt den zuvor getesteten Fall mit der verbliebenen Erstattung von 70 €.
2. Stornierung durch die Verwaltung
Bei der geprüften Backend-Stornierung CB erfolgt keine vergleichbare automatische Stripe-Erstattung. Hier können wir die bereits entwickelte Funktion anbinden.
3. Empfohlene Reihenfolge
Schritt	Aufgabe
6.4a	Automatische Rückerstattung bei Backend-Stornierungen
6.4b	Online-Stornierungen mit nativer Stripe-Erstattung abstimmen
6.4c	App-Stornierungen und No-Show gesondert prüfen
6.5	Automatische Belegerstellung
6.6	Vollständiger Praxistest
Änderungsplan 6.4a
Ausschließlich innerhalb von wp-content/plugins/krone-finance/.
Datei	Änderung
includes/Events.php	Backend-Stornierung erkennen und nach erfolgreicher Journalerfassung die Automatik anstoßen
includes/StripeRefund.php	Vorhandene Sandbox-Ausführung für den Ereignisaufruf nutzen
tests/RefundOperationsTest.php	Automatische Auslösung und Schutz vor mehrfacher Verarbeitung testen
Die bestehenden historischen Tarifbedingungen und Freigaben bleiben maßgeblich. Manuelle Erstattungen bleiben verfügbar.

Keine Änderungen an VikBooking, Stripe-Plugin, Datenbankstruktur oder Einstellungen. Die Änderungen können einzeln zurückgenommen werden.

Bislang wurde ausschließlich gelesen und nichts geändert.

Gibst du Schritt 6.4a frei?

ja
Worked for 2m 4s
Schritt 6.4a abgeschlossen ✅
Die automatische Rückerstattung ist jetzt an die Backend-Stornierung von VikBooking angebunden.

Bei einer Stornierung prüft Krone Finance die hinterlegten Bedingungen und führt am Ende der Anfrage die erforderliche Sandbox-Erstattung automatisch aus.
Testergebnisse
Prüfung	Ergebnis
Automatische Auslösung bei Backend-Stornierung	✅
210 € bezahlt, 48 € Gebühr, 162 € erstattet	✅
Doppelte Ereignisübermittlung	✅
Keine erneute Auslösung durch Erstattung	✅
Keine Auslösung bei Gaststornierung	✅
Sieben Regressionstests	✅
PHP-Syntax und Git-Prüfung	✅
Geändert wurden ausschließlich die drei freigegebenen Dateien.
- includes/Events.php
- includes/StripeRefund.php
- tests/RefundOperationsTest.php
Die Änderungen sind einzeln rückgängig zu machen. Fremdplugins, Einstellungen und bestehende Buchungen blieben unverändert.

Wichtig: Die Integrationstests liefen mit lokaler Datenbank und simulierter Stripe-Kommunikation. Der praktische Test über die WordPress-Oberfläche mit der Stripe-Sandbox steht noch aus.

Die Online-Stornierung durch den Gast bleibt bis Schritt 6.4b unverändert.
Edited 3 files+94-1View changesUndoView changes
wp-content/plugins/krone-finance/includes/Events.phpwp-content/plugins/krone-finance/includes/Events.php+9-1
wp-content/plugins/krone-finance/includes/StripeRefund.phpwp-content/plugins/krone-finance/includes/StripeRefund.php+18-0
wp-content/plugins/krone-finance/tests/RefundOperationsTest.phpwp-content/plugins/krone-finance/tests/RefundOperationsTest.php+67-0

weiter
Worked for 14s
Schritt 6.4b – Prüfung abgeschlossen
Ich konnte die Ursache für die unvollständige Rückerstattung unserer Testbuchung 760051344 im installierten Stripe-Plugin nachvollziehen.

Das Plugin überspringt Zahlungen, für die bereits eine Erstattung existiert. Das gilt auch bei Teilerstattungen.
Unser damaliger Testfall
Zahlung	Bezahlt	Bereits erstattet	Noch offen
Erstzahlung #46	140 €	70 €	70 €
Nachzahlung #48	70 €	70 €	0 €
Gesamt	210 €	140 €	70 €
Hinzu kommt, dass VikBooking bei einer erfolgreichen Erstattung im geprüften Ablauf lediglich den Gesamtbetrag in der Historie speichert. Die eindeutige Stripe-Zuordnung fehlt.
Empfohlene Lösung
VikBooking führt zunächst seine native Rückerstattung aus. Anschließend übernimmt Krone Finance automatisch den Abgleich.
1. Tatsächlich erfolgte Stripe-Erstattungen feststellen.
2. Bestehende Journalbuchungen berücksichtigen.
3. Fehlende Erstattungen eindeutig zuordnen und lokal verbuchen.
4. Ausschließlich den nachweislich noch offenen Betrag erstatten.
5. Finanzstatus aktualisieren.
Bei einer ungeklärten Stripe-Transaktion darf keine weitere Auszahlung erfolgen.
Änderungsplan 6.4b
Alle Pfade relativ zu wp-content/plugins/krone-finance/.
Datei	Änderung
krone-finance.php	Erstattungsfunktionen für das Frontend verfügbar machen
includes/Events.php	Gaststornierung erkennen und nachgelagerten Abgleich auslösen
includes/StripeRefund.php	Native und externe Erstattungen abgleichen
includes/RefundOperations.php	Bereits erfolgte native Erstattungen eindeutig zuordnen
includes/Refunds.php	Zahlungszuordnung und Restbetrag berücksichtigen
tests/RefundOperationsTest.php	Integrationstests einschließlich unseres damaligen Testfalls
tests/RefundsTest.php	Berechnungs- und Regressionstests
Wichtige Abgrenzung: Dieser Schritt betrifft zunächst die kostenfreie Online-Stornierung. Die native Gaststornierung wird bei überschrittener Frist von VikBooking derzeit abgelehnt. Die verspätete Online-Stornierung müssen wir deshalb gesondert behandeln.

Keine Änderungen an Fremdplugins, Datenbankstruktur oder Einstellungen. Ausschließlich lokale Sandbox-Tests mit simulierten Stripe-Antworten. Rücknahme durch gezieltes Entfernen der eigenen Änderungen.

Bislang wurde nichts geändert.

Gibst du Schritt 6.4b in diesem Umfang frei?

Aktuell steht der Parameter Min. Tage im Voraus Für Stornierungen auf 0.
Somit dürfte es ja zu keiner Ablehnung kommen oder?
Worked for 13s
Leider doch. Auch bei der Einstellung 0 verhindert VikBooking die Online-Stornierung am Anreisetag.

Ich habe den installierten Originalcode sowohl im Frontend als auch bei der serverseitigen Verarbeitung geprüft.

VikBooking enthält eine zusätzliche, fest programmierte Bedingung:
$resmodcanc = $days_to_arrival < 1 ? 0 : $resmodcanc;
Diese deaktiviert die Stornierung am Anreisetag unabhängig von deiner Einstellung.
Beispiel bei Anreise am Freitag um 16 Uhr
Stornierungszeitpunkt	VikBooking bei 0 Tagen	Unsere gewünschte Regel
Mittwoch	✅ Möglich*	Kostenfrei
Donnerstag 18:00 Uhr	✅ Möglich*	Kostenfrei
Donnerstag 23:59 Uhr	✅ Möglich*	Kostenfrei
Freitag 00:01 Uhr	❌ Gesperrt	80 % Stornogebühr
Freitag 12:00 Uhr	❌ Gesperrt	80 % Stornogebühr
*Sofern die Tarifbedingungen und übrigen Einstellungen dies zulassen.

Die gute Nachricht: VikBooking rechnet hier bereits mit Kalendertagen, wie von uns gewünscht.

Das Problem: Der Gast kann über die native Funktion genau dann nicht mehr stornieren, wenn unsere Stornogebühr greifen soll.

Wir sollten deshalb vor der Umsetzung von Schritt 6.4b prüfen, ob sich diese Einschränkung über eine unterstützte Schnittstelle lösen lässt, ohne VikBooking selbst zu verändern.

Bisher wurde nichts geändert.

Prüfe das mal
Worked for 28s
Prüfung abgeschlossen
Ja, es gibt einen technisch geeigneten Lösungsweg, ohne VikBooking zu verändern. Allerdings lässt sich die Sperre am Anreisetag nicht unmittelbar über eine vorhandene Einstellung oder einen dafür vorgesehenen Filter aufheben.
1. Ergebnis der Codeprüfung
Geprüfter Bereich	Ergebnis
Mindesttage auf 0 setzen	Reicht nicht aus
Native Stornierung am Anreisetag	Gesperrt
Filter zur Aufhebung dieser Sperre	Keinen gefunden
Native Stornierungsanfrage per E-Mail	Keine automatische Stornierung
Native Schnittstelle zur Stornierung	Vorhanden
Änderung am VikBooking-Originalcode erforderlich	Nein
2. Meine Empfehlung
Wir ergänzen Krone Finance um eine eigene Stornierungsmöglichkeit für den Gast am Anreisetag.

Dabei verwenden wir die vorhandene native VikBooking-Methode VBOModelReservation::delete() mit deaktivierter endgültiger Löschung. Diese kann unter anderem den Buchungsstatus ändern, die Zimmer freigeben, die Historie fortschreiben und den Channel Manager berücksichtigen.

Die Einbindung in die Gästeseite und die sichere Berechtigungsprüfung müssen wir noch konkret prüfen.
3. So könnte es für den Gast aussehen
Anreise Freitag, 16:00 Uhr
Zeitpunkt	Funktion	Stornogebühr
Bis Donnerstag 23:59 Uhr	Native VikBooking-Stornierung	0 %
Freitag ab 00:00 Uhr	Krone-Finance-Stornierung	80 % der ersten Übernachtung
Nichtanreise	No-Show-Verarbeitung	80 % der ersten Übernachtung
Bei einer kostenpflichtigen Stornierung erhält der Gast vor der Bestätigung beispielsweise folgende Übersicht:
Reservierung stornieren

Die kostenfreie Stornierungsfrist ist abgelaufen.

Bereits bezahlt: 210,00 €
Stornierungsgebühr: 48,00 €
Ihre Rückerstattung: 162,00 €

Die Rückerstattung erfolgt automatisch über das ursprünglich verwendete Zahlungsmittel.

[Kostenpflichtig stornieren] [Zurück]

4. Eine fachliche Entscheidung ist noch erforderlich
Bis wann soll der Gast am Anreisetag selbstständig kostenpflichtig stornieren können?
- A – Bis zur vorgesehenen Check-in-Zeit, beispielsweise 16:00 Uhr.
- B – Bis zum Ende des Anreisetages, also 23:59 Uhr.
- C – Bis das Hotel die Buchung ausdrücklich als No-Show kennzeichnet.
Ich empfehle B, sofern der Gast noch nicht eingecheckt hat. Damit bleibt die kalenderbasierte Regelung konsequent.

Es wurde ausschließlich geprüft. Keine Dateien, Einstellungen oder Datenbankeinträge wurden verändert.

Ja, B ist OK
Damit ist Variante B verbindlich festgelegt.
Zeitraum	Stornierungsregel
Bis zum Vortag, 23:59 Uhr	Kostenfrei
Anreisetag, 00:00–23:59 Uhr	80 % des reinen Übernachtungspreises der ersten Nacht
Nach erfolgtem Check-in	Keine Selbststornierung mehr
Ab dem Folgetag ohne Anreise	No-Show-Regelung
Frühstück und Zusatzleistungen bleiben unberücksichtigt. Der verbleibende Betrag wird automatisch erstattet.
Weitere Reihenfolge
1. 6.4b – Kostenfreie Online-Stornierung und automatischer Stripe-Abgleich.
2. 6.4c – Kostenpflichtige Online-Stornierung am Anreisetag.
3. 6.4d – No-Show und App-Stornierungen.
4. 6.5 – Automatische Belegerstellung.
5. 6.6 – Vollständiger Praxistest.
Den Gästetext berücksichtigen wir bei der Umsetzung entsprechend.

Soll ich mit dem bereits vorgestellten Änderungsplan für Schritt 6.4b beginnen?

ja
Worked for 3m 42s
Schritt 6.4b abgeschlossen ✅
Die automatische Verarbeitung kostenfreier Online-Stornierungen ist implementiert.
Unser damaliger Problemfall
Der Fall der Buchung 760051344 wurde mit isolierten Testdaten nachgebildet.
Vorgang	Betrag
Ursprüngliche Zahlungen	210,00 €
Frühere Teilerstattung	−70,00 €
Native Stripe-Erstattung	−70,00 €
Automatische Resterstattung	−70,00 €
Verbleibender Zahlungsstand	0,00 €
Der Test wurde erfolgreich bestanden.
Weitere Prüfergebnisse
Prüfung	Ergebnis
Vollständige native Erstattung erkannt	✅
Zuordnung mehrerer Zahlungen	✅
Keine doppelte Erstattung im Test	✅
Ungeklärte Transaktion blockiert	✅
Sieben Regressionstests	✅
PHP-Syntax und Git-Prüfung	✅
Geändert wurden ausschließlich die sieben freigegebenen Dateien. Die Änderungen können einzeln zurückgenommen werden.

VikBooking, Stripe-Plugin, bestehende Buchungen und Einstellungen blieben unverändert.

Offen bleibt der Praxistest über das tatsächliche Gäste-Frontend. Die bisherigen Integrationstests verwendeten eine lokale Datenbank und simulierte Stripe-Kommunikation.
Nächster Schritt 6.4c
Kostenpflichtige Online-Stornierung am Anreisetag bis 23:59 Uhr entsprechend unserer vereinbarten Variante B.

Soll ich mit der ausschließlich lesenden technischen Prüfung beginnen?
Edited 7 files+252-17View changesUndoView changes
wp-content/plugins/krone-finance/includes/Events.phpwp-content/plugins/krone-finance/includes/Events.php+36-5
wp-content/plugins/krone-finance/includes/RefundOperations.phpwp-content/plugins/krone-finance/includes/RefundOperations.php+27-0
wp-content/plugins/krone-finance/includes/Refunds.phpwp-content/plugins/krone-finance/includes/Refunds.php+27-7
Show 4 more files

ja
Worked for 45s
Schritt 6.4c – Technische Prüfung abgeschlossen
Die kostenpflichtige Selbststornierung am Anreisetag ist technisch umsetzbar, ohne die Originaldateien von VikBooking zu verändern.
1. Ergebnisse der Prüfung
Funktion	Ergebnis
Erweiterung der Gästeseite	✅ WordPress-Schnittstelle vorhanden
Identifikation der Buchung	✅ Buchungslink mit SID und Zeitstempel
Prüfung des Check-in-Status	✅ Natives Datenbankfeld vorhanden
Historische Stornierungsbedingungen	✅ Bereits implementiert
Berechnung der Stornogebühr	✅ Bereits implementiert
Automatische Stripe-Erstattung	✅ Bereits implementiert
Native Zimmerfreigabe	✅ VikBooking-Methode vorhanden
Speicherung der Stornogebühr	⚠️ Gesondert zu integrieren
Besonders erfreulich ist, dass wir die Gästeseite über den vorhandenen WordPress-Filter do_shortcode_tag ergänzen können. Eine Kopie des VikBooking-Templates ist dafür voraussichtlich nicht erforderlich.
2. Verbindliche Stornierungslogik
Zeitpunkt beziehungsweise Status	Verhalten
Bis zum Vortag, 23:59 Uhr	Kostenfreie Stornierung
Anreisetag, 00:00–23:59 Uhr	Kostenpflichtige Stornierung
Bereits eingecheckt	Selbststornierung gesperrt
Bereits ausgecheckt	Selbststornierung gesperrt
Bereits storniert	Keine erneute Stornierung
Als No-Show gekennzeichnet	Keine Selbststornierung
Maßgeblich sind die hinterlegten historischen Tarifbedingungen.
3. Darstellung für den Gast
Ich empfehle folgende Gestaltung direkt auf der bestehenden Buchungsseite.
Reservierung stornieren
Die Frist für eine kostenfreie Stornierung ist abgelaufen. Bei einer Stornierung berechnen wir 80 % des vereinbarten reinen Übernachtungspreises der ersten Nacht.

Frühstück und sonstige Zusatzleistungen bleiben unberücksichtigt.
	Betrag
Bereits bezahlt	210,00 €
Stornierungsgebühr	−48,00 €
Ihre Rückerstattung	162,00 €
Die Rückerstattung erfolgt automatisch über das ursprünglich verwendete Zahlungsmittel.

[Kostenpflichtig stornieren]　[Abbrechen]
4. Empfohlene Umsetzung
Ich würde diesen Schritt in drei überschaubare Abschnitte aufteilen.
Schritt	Inhalt
6.4c.1	Gästeseite, Sichtbarkeit und verbindliche Betragsberechnung
6.4c.2	Stornierungsbestätigung, native Stornierung und Gebührenzuordnung
6.4c.3	Automatische Rückerstattung und vollständiger Funktionstest
Änderungsplan 6.4c.1
Alle Dateien innerhalb von wp-content/plugins/krone-finance/.
Datei	Änderung
krone-finance.php	Registrierung der Frontend-Erweiterung
includes/GuestCancellation.php	Neue Datei für Berechtigungsprüfung, Sichtbarkeit und Berechnung
templates/guest-cancellation.php	Neue Datei für die Gästeansicht
tests/GuestCancellationTest.php	Neue Datei für Grenzfälle und Berechnungstests
Zunächst erstellen wir eine funktionsfähige Vorschau. Die verbindliche Stornierung bleibt bis zum nächsten Abschnitt deaktiviert.

Keine Änderungen an Buchungen, Datenbankwerten, Zahlungsabläufen oder Fremdplugins. Rückrollbar durch Entfernung der drei neuen Dateien und der ergänzten Registrierung.

Die bisherige Prüfung war ausschließlich lesend.

Gibst du Schritt 6.4c.1 frei?

ja
Worked for 2m 58s
Schritt 6.4c.1 abgeschlossen ✅
Die Vorschau für die kostenpflichtige Selbststornierung ist im lokalen Gästebereich integriert.

Sie berücksichtigt die historischen Tarifbedingungen, den reinen Übernachtungspreis der ersten Nacht und bereits erfolgte Rückerstattungen.
Prüfergebnisse
Prüfung	Ergebnis
Anreisetag 00:00–23:59 Uhr	✅
Ausschluss nach Check-in und Check-out	✅
Ausschluss bereits stornierter Buchungen	✅
Frühstück herausgerechnet	✅
Frühere Teilerstattungen berücksichtigt	✅
Ungültiger Buchungslink	✅
WordPress-Shortcode-Integration	✅
24 Einzelprüfungen und sieben Regressionstests	✅
Geänderte Dateien
- krone-finance.php
- includes/GuestCancellation.php – neu
- templates/guest-cancellation.php – neu
- tests/GuestCancellationTest.php – neu
Alle Änderungen sind gezielt rückgängig zu machen.

Der Stornierungsbutton ist bewusst deaktiviert. Es wurden keine Buchungen, Zahlungen, Einstellungen oder Fremdplugins verändert.

Die tatsächliche Darstellung im Browser wurde noch nicht geprüft.
Nächster Schritt
Ich empfehle jetzt einen Praxistest mit einer lokalen Testbuchung für den heutigen Anreisetag, bevor wir die verbindliche Stornierung aktivieren.
Edited 4 files+262-0View changesUndoView changes
wp-content/plugins/krone-finance/includes/GuestCancellation.phpwp-content/plugins/krone-finance/includes/GuestCancellation.php+92-0
wp-content/plugins/krone-finance/krone-finance.phpwp-content/plugins/krone-finance/krone-finance.php+5-0
wp-content/plugins/krone-finance/templates/guest-cancellation.phpwp-content/plugins/krone-finance/templates/guest-cancellation.php+42-0
Show 1 more file

Warum steht da:
Bisher gezahlt nach Erstattungen  ?
Ich habe diese Formulierung gewählt, weil bei einer Buchungsänderung bereits Teilerstattungen erfolgt sein können. Angezeigt wird der tatsächlich noch gezahlte Betrag.

Für den Gast ist die Formulierung allerdings unnötig kompliziert und könnte den Eindruck erwecken, es habe bereits eine Erstattung gegeben.

„Bereits bezahlt“ wäre verständlicher.
	Betrag
Bereits bezahlt	220,00 €
Stornierungsgebühr	−72,00 €
Ihre Rückerstattung	148,00 €
Die Berechnungslogik bleibt unverändert. Frühere Erstattungen werden weiterhin automatisch berücksichtigt.

Soll ich die Beschriftung entsprechend ändern?

ja
Worked for 21s
Die Beschriftung wurde auf „Bereits bezahlt“ geändert.

Die Berechnung bleibt unverändert. Alle 24 Tests und die Syntaxprüfung sind bestanden.

Bitte die Buchungsseite aktualisieren, um die Änderung zu sehen.
Edited guest-cancellation.php+1-1View changesUndoView changes

OK
Weiter
Worked for 18s
Die Darstellung auf deinem Screenshot passt. Auch die Berechnung ist rechnerisch korrekt.
Position	Betrag
Bereits bezahlt	220,00 €
Reiner Übernachtungspreis der ersten Nacht, rechnerisch	90,00 €
Stornierungsgebühr 80 %	−72,00 €
Rückerstattung	148,00 €
Schritt 6.4c.2 – Verbindliche Stornierung
Die technische Prüfung ist abgeschlossen.
Vorgesehener Ablauf
1. Der Gast klickt auf „Kostenpflichtig stornieren“.
2. Eine Sicherheitsabfrage erscheint.
Reservierung verbindlich stornieren?

Bei dieser Stornierung fällt eine Stornierungsgebühr von 72,00 € an.

Ihre Rückerstattung beträgt 148,00 €.

Die Stornierung kann nicht rückgängig gemacht werden.

[Verbindlich stornieren] [Abbrechen]

3. Buchungsstatus, Berechtigung und Beträge werden erneut serverseitig geprüft.
4. VikBooking storniert die Reservierung und gibt das Zimmer frei.
5. Die Stornogebühr wird im nativen Feld canc_fee gespeichert.
6. Der Vorgang wird im Finanzjournal dokumentiert.
Änderungsplan
Innerhalb von wp-content/plugins/krone-finance/:
Datei	Änderung
krone-finance.php	Verarbeitung der Bestätigung registrieren
includes/GuestCancellation.php	Berechtigungsprüfung, Stornierung und Gebührenzuordnung
templates/guest-cancellation.php	Bestätigungsdialog und aktive Schaltflächen
tests/GuestCancellationTest.php	Funktions- und Fehlerprüfungen
Wichtiger Befund: Die native Stornierungsfunktion kann auch den Channel Manager aufrufen. Deshalb wird die Umsetzung zunächst ausschließlich unter isolierten lokalen Testbedingungen geprüft.

Die automatische Auszahlung folgt wie vereinbart in Schritt 6.4c.3. Bis dahin bleibt die verbindliche Stornierung außerhalb der isolierten Tests gesperrt.

Keine Fremdpluginänderungen, keine echten Zahlungen und keine externen Übertragungen. Die Codeänderungen sind gezielt rückgängig zu machen.

Bisher wurde ausschließlich geprüft.

Gibst du Schritt 6.4c.2 frei?

Bevor wir weitermachen:
Ihre Reservierung bleibt bestehen. In dieser Vorschau können Sie keine Stornierung oder Rückerstattung auslösen.

Warum steht das da?
Dieser Hinweis ist ausschließlich für unsere aktuelle Testphase vorgesehen.

Er soll deutlich machen, dass momentan nur die Berechnung und Darstellung getestet werden und der Button noch keine Stornierung auslöst.

Sobald die verbindliche Stornierung funktioniert, entfällt dieser Hinweis ebenso wie die Überschrift „Vorschau · Anreisetag“.

Für die endgültige Gästeansicht ist stattdessen folgender Text vorgesehen:
Die Rückerstattung erfolgt automatisch über das ursprünglich verwendete Zahlungsmittel.

Der Gast sieht dann ausschließlich die für seine Stornierung relevanten Informationen.

ok, weiter.
Teste auch, soweit als möglich, gegen den Channelmanager.
Es gibt noch keine aktive Verbindung zu booking.com.
Hier handelt es sich um eine völlig isolierte Testumgebung.
Worked for 5m 17s
Schritt 6.4c.2 abgeschlossen ✅
Die verbindliche Stornierung einschließlich Bestätigungsdialog, Gebührenberechnung und nativer Zimmerfreigabe wurde implementiert und isoliert getestet.
1. Stornierungstest
Position	Ergebnis
Bereits bezahlt	220,00 €
Stornierungsgebühr	72,00 €
Vorgesehene Rückerstattung	148,00 €
Buchungsstatus	Storniert
Zimmerfreigabe	✅
Finanzjournal	✅
2. Channel-Manager-Test
Ich konnte die tatsächlich installierten VikBooking- und VikChannelManager-Klassen mit isolierten Testdaten prüfen.
Prüfung	Ergebnis
Stornierungsereignis übergeben	✅
Simulierte Booking.com-Zimmerzuordnung erkannt	✅
Verfügbarkeit für beide Nächte neu berechnet	✅
Jeweils eine freie Einheit gemeldet – intern	✅
Rücknahme bei simuliertem Übertragungsabbruch	✅
Externe Übertragung an Booking.com	Nicht durchgeführt
Wichtiger Befund: In deiner lokalen Datenbank sind die automatische Synchronisierung und die Booking.com-Verfügbarkeitsübertragung bereits eingeschaltet. Das bestätigt noch keine aktive externe Verbindung.
3. Weitere Prüfungen
- 36 Einzelprüfungen erfolgreich
- Sieben Regressionstests bestanden
- PHP-Syntax und Git-Prüfung bestanden
- Schutz vor doppelter Bestätigung geprüft
- Zwischenzeitlichen Check-in berücksichtigt
Ausschließlich die vier freigegebenen Dateien wurden geändert. Die Änderungen sind gezielt rückgängig zu machen.

Bestehende Buchungen, Fremdplugins und Einstellungen blieben unverändert.
4. Nächster Schritt 6.4c.3
Jetzt fehlt noch die Verbindung zwischen der kostenpflichtigen Gaststornierung und der bereits entwickelten automatischen Stripe-Erstattung.

Danach können wir den vollständigen Ablauf im Browser testen. Bis dahin bleibt der Button auf deiner Gästeseite deaktiviert.

Soll ich mit der Prüfung für Schritt 6.4c.3 beginnen?

Schritt 6.4c.3 abgeschlossen ✅
Die kostenpflichtige Gaststornierung löst jetzt die bereits vorhandene automatische Stripe-Sandbox-Erstattung aus.

1. Geänderte Dateien
Datei	Änderung
includes/GuestCancellation.php	Freigabe nur noch über die Umgebung (local); Bestätigung übergibt nach dem COMMIT an StripeRefund::backend_cancellation(); Erfolgsmeldung an den tatsächlichen Saldo gekoppelt; History-Prüfung nutzt die history_id aus dem Journal
krone-finance.php	Frontend-Hook für die Stornobestätigung wird bei aktiver Freigabe registriert
templates/guest-cancellation.php	Endgültige Gästeansicht; Automatikhinweis nur bei freigegebener Automatik
tests/GuestCancellationTest.php	Erwartungen an Freigabe, Automatikaufruf und History-Zuordnung angepasst

2. Verhalten
- Ohne Freigabe der Automatik bleibt der Button deaktiviert, die Stornierung ist weiterhin ohne Automatik möglich; der Gast sieht dann den Hinweis, dass die Rückerstattung nach der Stornierung veranlasst wird.
- Nach der nativen Stornierung wird die Erstattung ausgelöst. Der Gast liest wörtlich: Die Rückerstattung erfolgt automatisch über das ursprünglich verwendete Zahlungsmittel.
- Die Bestätigungsmeldung richtet sich nach dem tatsächlichen Ergebnis: veranlasst, nach Prüfung veranlasst oder verbleibender Zahlbetrag.

3. Live-Test im Browser (Buchung #760051345, Seite krone-testbuchung)
Position	Ergebnis
Bereits bezahlt	220,00 €
Stornierungsgebühr	72,00 €
Rückerstattung	148,00 € über die Stripe-Sandbox
Buchungsstatus	Storniert, canc_fee 72,00 €
VikBooking Beträge	totpaid 72,00 €, refund 148,00 €
Finanzjournal	CB-Eintrag und RF-Eintrag über 148,00 € als recorded
Saldo	0,00 €, Status Ausgeglichen
Zweite Bestätigung	abgelehnt (409)
Stornoformular nach der Stornierung	nicht mehr sichtbar

Testdaten: Für die Bedingung Anreisetag wurde bei dieser einen Testbuchung die Anreise auf den 25.12.2026 16:00 gesetzt und im Storno-Snapshot das Anreisedatum auf 2026-12-25 angepasst. Sicherung: %TEMP%\krone-760051345-backup.json. Die Buchung ist nach dem Test dauerhaft storniert.

4. Prüfungen
- Gaststorno-Test: 39 Einzelprüfungen bestanden
- 20 isolierte Tests bestanden, 3 reine Datenbanktests unverändert nicht ausführbar
- PHP-Syntaxprüfung bestanden
- Git-Prüfung: keine Fehler, nur freigegebene Dateien geändert
- Praxisprüfung: Gästeansicht geladen, Stornierung ausgelöst, Erstattung, Journal und Saldo kontrolliert

5. Offene Punkte
- Der Hinweis bei fehlender Automatik ist selbst formuliert und nicht wörtlich vorgegeben.
- Die Erstattung erfolgt ausschließlich in der Stripe-Sandbox; eine Produktivverbindung wurde nicht geprüft.

6. Rückgängig machen
Ausschließlich die vier oben genannten Dateien zurücknehmen. Der bereits ausgeführte Teststorno der Buchung #760051345 lässt sich nicht per Dateiänderung zurücknehmen; dafür liegt die Sicherung aus dem Testspeicher vor.

---

Schritt 6.4c.3 · Nachbefund: Stripe-Erstattungs-IDs mit Präfix pyr_ (25.12.2026) ✅

1. Befund (Buchung #760051346)
Die Gaststornierung lief vollständig durch: Status cancelled, canc_fee 72,00 €, CB-Eintrag im Journal. Stripe hat die Erstattung auch ausgeführt (pyr_1UqYDPFde7GKNHBafLEG7P1K, 14.800 Cent, succeeded, Metadata kf_request = unser Vorgang). Die lokale Bestätigung schlug jedoch fehl, weil die ID-Prüfung nur das Präfix re_ akzeptierte. Der Vorgang blieb offen (refund_id leer), die Buchung zeigte totpaid 220,00 €, refund 0,00 € und damit scheinbar eine Überzahlung. Der Gast sah korrekt den Hinweis, dass die Rückerstattung nach der Stornierung veranlasst wird.

2. Ursache
Stripe liefert in derselben Sandbox zwei ID-Schemata. Buchung #760051345: Charge ch_3UqDk…, Erstattung re_3UqDk…. Buchung #760051346: Charge py_3UqY9…, Erstattung pyr_1UqYDP…. Die Payment-Intent-Kennung bleibt in beiden Fällen pi_.

3. Änderungen
Datei	Änderung
includes/RefundOperations.php	ID-Prüfung in import_verified_batch() und confirm() akzeptiert re_ und pyr_
includes/Refunds.php	ID-Prüfung in verified_receipts() akzeptiert re_ und pyr_
admin/Admin.php	optionaler Erstattungs-ID-Teil im Aktionsschlüssel akzeptiert re_ und pyr_
tests/RefundOperationsTest.php	zweite Erstattung im Verbuchungslauf nutzt eine pyr_-ID
tests/RefundsTest.php	Drei Fälle ergänzt: pyr_-ID zugeordnet, pyr_-ID als fehlender Beleg erkannt, ungültige ID abgelehnt

4. Wiederherstellung von #760051346
Der offene Vorgang wurde über StripeRefund::reconcile() abgeglichen. Die Wiederherstellung ruft niemals eine neue Erstattung ab; sie liest nur den vorhandenen Stripe-Beleg.

Position	Ergebnis
Vorgang	aufgelöst, kein offener Vorgang mehr
VikBooking Beträge	totpaid 72,00 €, refund 148,00 €, canc_fee 72,00 €
Finanzjournal	RF-Eintrag über 148,00 €, Status recorded (Historie 394)
Saldo	0,00 €, Status Ausgeglichen
Gästeansicht	HTTP 200, Stornoformular nicht mehr vorhanden, Hinweis Buchung storniert

5. Prüfungen
- RefundsTest: bestanden, einschließlich der drei neuen Fälle
- RefundOperationsTest: 89 Prüfungen bestanden, einschließlich der pyr_-Verbuchung; der letzte Abschnitt (Backend-Ereignis in der Shutdown-Warteschlange) ist in der isolierten Testumgebung nicht ausführbar, weil dort die VikBooking-Abfrage fehlschlägt. Dieser Abschnitt war bereits vor der Änderung nicht ausführbar; im Live-Test an #760051346 hat die Auslösung nachweislich funktioniert (Stripe-Erstattung mit unserer Anfragekennung).
- Gaststorno-Test: 40 Prüfungen bestanden
- FinanceTest 71, ReportsTest 34, FinancialStatusTest 44 Prüfungen bestanden
- PHP-Syntaxprüfung bestanden
- Git-Prüfung: keine Fehler, ausschließlich freigegebene Dateien geändert

6. Offene Punkte
- Das Charge-Präfix py_ wird nirgends per Muster geprüft, nur auf Vorhandensein; dort besteht kein Handlungsbedarf.
- Ändert Stripe die ID-Präfixe erneut, betrifft das dieselben vier Prüfstellen.
- VikBooking hat beim Storno zur Buchung #760051346 Rechnungs-PDFs erzeugt (plugins/vikbooking/site/helpers/invoices/generated und uploads/vikbooking/invoices); sie stammen aus dem Plugin, nicht aus einer Änderung an Dateien.

7. Rückgängig machen
Ausschließlich die fünf oben genannten Dateien zurücknehmen. Die Verbuchung von #760051346 bleibt danach bestehen; der Zustand vor der Stornierung liegt in %TEMP%\krone-760051346-backup.json.

---

# Go-Live-Regeln, No-Show-Verarbeitung und Gaststorno-Layout · 27.12.2026

## 1. Auftrag

VikBooking auf die Go-Live-Regeln einstellen (keine Teilzahlung, Rechnung bei Check-out, kostenfreie Stornierung bis einen Tag vor Anreise, verspätete Stornierung und Nichtanreise kostenpflichtig), die manuelle No-Show-Verarbeitung im Backend ergänzen und die Gaststorno-Seite im normalen Seitenlayout ausgeben.

## 2. VikBooking-Konfiguration (Datenbank)

| Parameter | Vorher | Jetzt | Wirkung |
|---|---|---|---|
| `multipay` | 1 | 0 | Keine Teilzahlungen mehr, fälliger Betrag wird vollständig verlangt |
| `payaccpercent` | 50 | 100 | Anzahlung entspricht dem vollen Betrag, falls `typedeposit=pcent` genutzt wird |

Unverändert: `typedeposit=pcent`, `paytotal=1`, `resmodcanc=4`, `resmodcancmin=0`, `currencyname=EUR` sowie Tarif „Standard Rate“ (`free_cancellation=1`, `canc_deadline=1`, Wortlaut mit 80 % No-Show-Gebühr). Die native Rechnung bei Check-out kommt weiterhin aus dem VikBooking-Cronjob „Send Invoices“ (`published=1`, `checktype=checkout`, `skipotas=ON`, `emailsend=ON`); er wurde nicht geändert.

Rückgängig: `multipay=1`, `payaccpercent=50` in `wp_vikbooking_config` setzen.

## 3. No-Show-Verarbeitung (Krone Finance)

- Neuer Zustand: VikBooking führt eine Nichtanreise als `status=confirmed` mit `checked=-1` und Historieneintrag `RZ`. `CancellationPolicy::is_no_show()` und `closed()` fassen „storniert oder No-Show“ zusammen.
- Neuer Handler `admin_post_krone_finance_noshow` (`Admin::noshow()`, Berechtigung `com_vikbooking_vbo_bookings` und `manage_options`, Nonce, Bestätigungspflicht). Er ruft `NoShow::record()`: Buchung sperren, Vorbedingungen prüfen (`NoShow::allowed()`: `confirmed`, `checked=0`, `closure=0`, Anreise plus Wartezeit überschritten, kein offener Erstattungs- oder Belegvorgang), `checked=-1` setzen und `RZ` schreiben – identisch zum nativen VikBooking-Status. Danach löst `StripeRefund::backend_cancellation()` eine automatische Erstattung nur aus, wenn der Snapshot die Freigabe `refund` enthält.
- Neuer Abschnitt „Nichtanreise (No-Show) erfassen“ in der Buchungsseitenleiste (`admin/views/booking-finance.php`), sichtbar nur bei erfüllten Vorbedingungen.
- Die Belege bleiben die bestätigten Schritte des Panels: ohne native Rechnung der Gebührenbeleg (`fee`-Wurzel), mit nativer Rechnung die Storno- und Korrekturkette im Dokumentenarchiv. Neu ist, dass beide Wege auch für No-Show-Buchungen angeboten werden (vorher nur `status=cancelled`).
- Neue Einstellungen in „Krone Finance – Einstellungen“: `no_show_hours` (Wartezeit nach Anreise, Standard 24, 0–720) und `no_show_reason` (vorbelegte Begründung der steuerlichen Einordnung im Gebührenbeleg). Beide werden über `CancellationPolicy::sanitize()` validiert.
- Entscheidung des Auftraggebers zur nativen Check-out-Rechnung: **nichts blockieren**. `closure=1` ist ungeeignet, weil VikBooking damit eine Kalenderblockade kennzeichnet (Buchung verschwindet aus Buchungsliste und aus Krone-Finance-Übersichten). Erzeugt der VikBooking-Cron später doch eine native Rechnung zu einer Buchung mit Gebührenbeleg, zeigt Krone Finance „Gebührenbeleg und Archivzuordnung prüfen“ als Handlungsbedarf an.

## 4. Gaststorno im Seitenlayout

`GuestCancellation::submit()` beendete den Request mit `wp_die()`; dadurch erschien die WordPress-Fehlerseite statt der Website. Neu: `submit()` ruft `cancel()` auf, leitet mit `303` auf die Buchungsseite zurück (`kf_cancelled=ok|error`), und `append_preview()` zeigt die Quittung oder den Fehlerhinweis als Abschnitt im normalen Layout. Die Quittung (`receipt()`) liest den gespeicherten Zustand (`canc_fee`, Zahlungsstand, Saldo), damit sie auch nach dem Redirect identisch ist.

## 5. Geänderte Dateien (Krone Finance)

- `includes/CancellationPolicy.php` (No-Show-Zustand, Einstellungen, `closed()` für Kanäle und Automatik)
- `includes/Finance.php` (`due_cents` für No-Show, `no_show`-Kennzeichen, Refund-Prüfung nicht mehr für No-Show)
- `includes/VikBooking.php` (`checked`, `closure`, `checkin` in der Buchungsabfrage; Korrekturbasis für No-Show)
- `includes/FinancialStatus.php` (No-Show wie eine beendete Buchung behandeln)
- `includes/NoShow.php` (neu)
- `includes/GuestCancellation.php` (Redirect, Quittung, Hinweis)
- `admin/Admin.php` (Handler, Freigaben für No-Show, Vorbelegung der Begründung)
- `admin/views/booking-finance.php`, `admin/views/settings.php`
- `krone-finance.php` (NoShow laden)
- `tests/GuestCancellationTest.php` (Aufrufpfad Redirect/`cancel()`, zusätzliche Prüfungen), `tests/NoShowTest.php` (neu)

## 6. Prüfungen

- `php -l` für alle geänderten Dateien: keine Syntaxfehler.
- CLI-Tests: FinanceTest, CancellationPolicyTest, FinancialStatusTest, FeeDocumentTest, GuestCancellationTest (inklusive neuer Fälle), NoShowTest, CorrectionsTest, CancellationSnapshotTest, DocumentPdfTest, DocumentPreviewTest, DocumentIssueTest, DocumentMailTest, RefundsTest, ReportsTest – alle bestanden. (DocumentChainTest benötigt WP-CLI und ist hier nicht ausführbar.)
- Live im lokalen Backend (Handler mit Nonce, Rechten und Transaktion aufgerufen):

| Buchung | Fall | Ergebnis |
|---|---|---|
| 760051900 (Website, 330 EUR bezahlt, keine Rechnung, Check-out offen) | No-Show ohne Rechnung | `checked=-1`, `RZ`, Gebühr 72 EUR (80 % der ersten Nacht ohne Frühstück), Beleg `G-2026-0001`, Status „Überzahlung 258 EUR“; kein Zahlungseingang im Journal nachweisbar, weil die Testbuchung keine Stripe-Zahlung hat |
| 760051901 (OTA, Kanalgebühr 72 EUR) | No-Show mit Kanalgebühr | `checked=-1`, `RZ`, Gebühr 72 EUR unverändert übernommen, Beleg `G-2026-0002`, keine Automatik (Kanal zuständig) |
| 760051348 (Website, 110 EUR per Stripe-Sandbox, native Rechnung 63/WEB) | No-Show mit Rechnung | `checked=-1`, `RZ`, Gebühr 72 EUR, Erstattung 38 EUR in der Sandbox ausgeführt und verbucht (`totpaid` 72, `refund` 38, `RF`-Historie, Saldo 0), Korrekturvorschau „Storno −110 EUR, Rest 0“, Korrekturangebot in der Seitenleiste |

- Beim ersten Lauf von 760051348 blieb der Erstattungsvorgang offen (Stripe hatte 38 EUR bereits erstattet). Die Wiederaufnahme über `StripeRefund::reconcile()` hat den Vorgang ohne neue Anforderung verbucht; das entspricht dem Button „Erstattungsstatus erneut prüfen“.
- `git diff --check`: keine neuen Whitespace-Fehler (die eine Meldung betrifft eine bestehende Sprachdatei).

## 7. Offene Punkte

- Sichtprüfung der Gaststorno-Seite im Browser (Erfolgs- und Fehlerhinweis nach dem Redirect) steht aus; geprüft sind Redirect-Logik und Hinweistext per Test.
- Für Bestandsbuchungen ohne `krone_finance_cancellation_<id>`-Snapshot bleibt die Gebühr ungeklärt („Zahlbarer Betrag oder Stornoentgelt ungeklärt“) – wie bisher bei Stornierungen.
- No-Show bei OTA-Buchungen ohne gemeldete `canc_fee` ergibt keine Gebühr (kein eigener OTA-No-Show-Anteil).
- Testbuchungen 760051900 und 760051901 bleiben als Testdaten im Bestand; ihre Belege sind archiviert und werden nicht gelöscht.

## 8. Rückgängig machen

Ausschließlich die oben genannten Dateien zurücknehmen (bzw. `includes/NoShow.php` und `tests/NoShowTest.php` löschen) und `multipay=1`, `payaccpercent=50` zurücksetzen. Die No-Show-Statusänderungen an 760051348, 760051900 und 760051901, die Belege G-2026-0001/G-2026-0002 sowie die Sandbox-Erstattung über 38 EUR bleiben danach bestehen und müssen bei Bedarf separat geklärt werden.
