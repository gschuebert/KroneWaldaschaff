# Krone Accounting Manager - Phase 3b Spezifikation

**Status:** technische Spezifikation, keine Implementierungsfreigabe  
**Analysebasis:** lokale VikBooking-Installation 1.8.23, WordPress-Plugin `krone-accounting-manager`, Phase-3a-Spezifikation und -Architektur  
**Grenze:** keine produktive Rechnungsausstellung, keine externen E-Mails, keine produktiven Cronjob-Aktivierungen, kein DATEV-Export. Diese Spezifikation beschreibt zwei automatische VikBooking-Cronjob-Typen; Implementierung und produktiver Betrieb bleiben bis zu gesonderter Freigabe gesperrt.

## 1. Ziel und Freigabegrenze

Phase 3b soll die Phase-3a-Ausstellung um kontrollierten Rechnungsversand und erweiterte Archivfunktionen ergänzen. Das ausgestellte Dokument bleibt ein unveränderlicher Beleg-Snapshot. Versand ist ein eigener, nachgelagerter Prozess und darf weder Rechnungsausstellung noch Rechnungsnummernvergabe auslösen.

Ziele:

- Ausschließlich ein bereits festgeschriebenes und integritätsgeprüftes Phase-3a-PDF versenden.
- Automatische und manuelle Versandläufe strikt von der Belegausstellung trennen.
- Versandversuche, Empfänger, Anhänge, Mailerantwort und Wiederanläufe nachvollziehbar protokollieren.
- Native VikBooking-Erstellungs- und Versandwege weder als Nummernquelle noch als Ersatz für den Krone-Archivbeleg verwenden.
- Das private Archiv mit Suche, Filtern und nachvollziehbaren Aktionen administrierbar machen.
- Ungeklärte Steuerfälle und unvollständige Belege weiterhin blockieren.

Nicht Bestandteil dieser Spezifikation/Freigabe:

- Produktive Ausstellung oder Produktivnummern, Aktivierung automatisierter Rechnungsläufe oder automatischen Versands, DATEV-Anbindung oder Produktivserver-Bereitstellung.
- Ersetzung oder Überschreiben bereits ausgestellter PDFs.
- Änderungen an VikBooking-Core, Channel Manager oder Breakfast Manager.
- Steuerliche Festlegung nicht freigegebener Fälle.

## 2. Integrationsentscheidung

### 2.1 Vorgeschlagene Architektur

Phase 3b ergänzt den Accounting Manager um einen eigenen Versanddienst und einen getrennten Versandstatus. Für geplante Stapelläufe wird ein eigener VikBooking-Cronjob-Typ als bevorzugter Ausführungspfad vorgesehen. Eine administrative Einzelaktion kann denselben Dienst mit expliziter Bestätigung aufrufen.

Die Cronjob-Klasse liegt im Accounting-Manager-Plugin und wird über VikBookings dokumentierten Dispatcher-Hook `onCreateCronJobsFactoryVikBooking` in die Include-Pfade der `VBOCronFactory` aufgenommen. VikBooking bildet den Dateinamen auf eine Klasse mit Präfix `VikBookingCronJob` ab und lädt sie über die Cronjob-Factory. Die konkrete Klassendatei und deren Parameterformular sind im Implementierungsschritt gegen die installierte VikBooking-Version zu testen. Es wird keine Core-Datei verändert.

Der Versanddienst verarbeitet nur Dokumentdatensätze mit:

1. Ausstellungsstatus `issued`,
2. vorhandenem privaten PDF,
3. übereinstimmender SHA-256-Prüfsumme und Dateigröße,
4. freigegebenem Versandstatus,
5. gültigem, explizit bestätigtem Empfänger,
6. keinem bestehenden erfolgreichen oder ungeklärten Versandversuch mit demselben Idempotenzschlüssel.

Der Dienst liest Daten und PDF aus dem festgeschriebenen Accounting-Manager-Datensatz; er ruft weder `generateBookingInvoice()` noch `generateCustomInvoice()` auf. VikBookings globaler Rechnungszähler und `#__vikbooking_invoices` werden nicht verändert.

### 2.2 Warum der vorhandene „Invoices - Generator“-Job ungeeignet ist

Der Job `admin/cronjobs/invoices_generator.php` sucht Buchungen ohne VikBooking-Rechnung, erzeugt zunächst mit `VikBooking::generateBookingInvoice()` eine native Rechnung und sendet diese nur bei erfolgreicher Erstellung und aktivierter Option `emailsend`. Bereits vorhandene Rechnungen werden durch die Abfrage ausgeschlossen. Der Testmodus verhindert die Erstellung und führt dadurch ebenfalls nicht zum Versand einer bereits vorhandenen Rechnung. Es ist deshalb keine Konfiguration erkennbar, mit der dieser Job zu einem reinen Versandjob für Accounting-Manager-PDFs wird.

Der native Job darf in Phase 3b nicht als Ersatz verwendet werden. Das optionale `skipotas` ist kein allgemeiner OTA-Schutz. Es betrifft nur den nativen Job und muss dort explizit eingeschaltet sein.

### 2.3 Mailer-Integration

VikBookings `sendBookingInvoice()` lädt den nativen VikBooking-Rechnungseintrag, baut den nativen Medienpfad und ruft anschließend die VikBooking-Anwendungsmethode `sendMail()` auf. Die Methode setzt danach `emailed=1` und `emailed_to`, ohne das Ergebnis von `sendMail()` auszuwerten. Das native Feld ist daher kein belastbarer Zustell- oder Versandnachweis für Phase 3b.

Im untersuchten Quellstand hat `sendMail()` die Parameterfolge `attachments, is_html, encoding`. Der Aufruf aus `sendBookingInvoice()` übergibt an der siebten Position einen HTML-Boolean, an der achten `'base64'` und den PDF-Pfad als zusätzliches Argument. Das stimmt nicht mit der deklarierten Signatur überein. Die Anlage ist daher im Quellcode nicht verlässlich nachgewiesen. Vor einer Umsetzung ist dies in einem ausschließlich lokalen Mail-Catcher-Test der installierten Version zu verifizieren. Phase 3b soll `sendBookingInvoice()` nicht für den Accounting-Manager-Versand aufrufen.

Falls VikBookings `sendMail()` als Transport verwendet wird, muss die Implementierung dessen deklarierte Argumentfolge einhalten und eine Liste vorhandener Archivdateipfade als Attachment übergeben. Ein auf `true` endender Maileraufruf darf ausschließlich als Annahme durch den Transport gewertet werden, nicht als Zustellbestätigung. Alternativer Transport ist nur nach dokumentierter lokaler Verifikation zulässig. Keine Transportkonfiguration darf externe Empfänger erreichen, bevor eine gesonderte Freigabe erfolgt.

## 3. Zustandsmodelle und Versandregeln

### 3.1 Ausstellung und Versand bleiben getrennt

Der vorhandene Ausstellungszustand wird nicht für Versandinformationen wiederverwendet. Vorgeschlagene Versandzustände:

| Status | Bedeutung | Automatischer Übergang |
|---|---|---|
| `not_requested` | Es wurde kein Versand angefordert. | keiner |
| `queued` | Versand wurde explizit angefordert; Prüfung steht aus. | zu `sending` nach erneuter Integritäts- und Empfängerprüfung |
| `sending` | Ein einzelner Worker besitzt den Versuch; Lease/Lock ist aktiv. | nur der besitzende Versuch darf abschließen |
| `accepted_by_mailer` | Transport hat die Nachricht angenommen. Keine Aussage über Zustellung. | kein automatischer erneuter Versand |
| `failed` | Transport hat einen eindeutigen Fehler zurückgegeben, bevor Annahme bestätigt wurde. | erneuter Versuch nur nach Regelprüfung |
| `unknown` | Verbindung/Prozess endete, Ergebnis der Annahme ist nicht feststellbar. | keine automatische Wiederholung; manuelle Klärung |
| `blocked` | Integrität, Steuerfreigabe, Empfänger oder Dokumentstatus nicht zulässig. | nur nach Behebung und expliziter neuer Anforderung |

Ein erneuter Versuch erzeugt einen neuen Versuchseintrag und überschreibt keinen vorherigen. Der Dokumentdatensatz und dessen PDF bleiben unverändert. Ein Status `delivered` darf nicht behauptet werden, sofern ein Transport keine belastbare Zustellbestätigung liefert.

### 3.2 Datenmodell

Die Umsetzung soll additive Tabellen/Spalten nach dem WordPress-Plugin-Migrationsmuster verwenden. Konkrete Namen und Indizes sind vor Implementierung mit dem vorhandenen `Krone_Invoice_Store` abzugleichen.

Mindestens zu speichern:

- Dokument-ID, Versandzweck, Idempotenzschlüssel, Zustand, Erstellungs-/Änderungszeitpunkt.
- Jeden Versandversuch: Attempt-ID, Start/Ende, Worker-/Lease-Token, Ergebnis, kontrollierter Fehlercode und redigierte Diagnose.
- Empfänger-Snapshot, optional dokumentierter manueller Empfänger-Override und auslösender Benutzer/Cronjob.
- Attachment-Dokument-ID, relativer privater Pfad, SHA-256 und Bytezahl zum Versandzeitpunkt.
- Mailerantwort und Nachricht-ID, sofern vom Transport verfügbar; niemals Mailpasswort, API-Schlüssel oder vollständige vertrauliche Mailinhalte.
- Auditereignis für Queue, Versand, Fehler, manuelle Freigabe, Wiederholung, Abbruch und Download.

Eindeutiger Schlüssel: eine Kombination aus Dokument, Versandzweck und stabiler Versandanforderung. Eine doppelte Cronausführung darf denselben Versandauftrag nicht ein zweites Mal versenden. Ein nach einem unklaren Ausgang erforderlicher manueller Neuversand ist eine neue, explizit protokollierte Anforderung.

### 3.3 Parallelität und Wiederanlauf

- Eine atomare Datenbank-Änderung oder ein belastbarer DB-Lock beansprucht einen Auftrag; Worker dürfen `sending` nicht parallel übernehmen.
- Der Worker prüft den Lock-/Lease-Besitz vor Statusänderungen. Ein abgelaufener Lease wird nicht automatisch als sicher fehlgeschlagener Versand interpretiert: zuerst wird der Versuch auf `unknown` gesetzt.
- PDF wird vor dem Versand in einem geschützten Pfad auf Hash und Bytezahl geprüft. Ein abweichendes PDF wird blockiert und als Integritätsereignis protokolliert.
- Bei einem klaren negativen Transportergebnis kann ein kontrollierter Retry geplant werden. Begrenzung, Mindestabstand und maximale Versuche müssen vor einer produktiven Freigabe konfiguriert und abgenommen werden.
- Bei Timeout, Prozessabbruch oder unvollständigem Transportresultat keine automatische Wiederholung, da die Nachricht bereits angenommen worden sein könnte.
- Wiederanlauf setzt keinen Rechnungszähler zurück und rendert kein neues PDF.

### 3.4 Empfänger- und Inhaltsregeln

- Standardempfänger ist der beim Versandauftrag festgehaltene Empfänger aus dem Beleg-Snapshot oder eine nachvollziehbar neu bestätigte Adresse.
- Ein Empfänger-Override benötigt Berechtigung, Bestätigung und Audit-Eintrag; keine unbemerkte Nutzung aktueller, nachträglich geänderter Buchungsdaten.
- Vor Freigabe sind Betreff, Absender, Reply-To, Sprache, E-Mail-Text, Datenschutztext und zulässige Platzhalter fachlich abzustimmen.
- Die PDF-Anlage ist immer das unveränderte, integritätsgeprüfte Original des Accounting Managers. Keine nativen VikBooking-PDFs, temporären Dateien oder neu gerenderten Varianten.
- Bei fehlender gültiger Adresse, fehlgeschlagener Integritätsprüfung oder nicht freigegebenem Steuerfall kein Versand.
- Versand darf nicht implizit durch Rechnungsausstellung oder nachträgliche Buchungsänderung gestartet werden.

## 4. Zwei getrennte VikBooking-Cronjob-Typen

Beide Typen werden unabhängig voneinander in der VikBooking-Cronjob-Verwaltung angeboten und über `onCreateCronJobsFactoryVikBooking` in die `VBOCronFactory` eingebunden:

1. **Krone – Generate Invoices**: ermittelt geeignete Buchungen und ruft ausschließlich die zentrale Phase-3a-Ausstellung (`Krone_Invoice_Issuer`) auf.
2. **Krone – Send Invoices**: liest ausschließlich die freigegebene Versandwarteschlange und ruft ausschließlich den Versanddienst auf. Er erzeugt, nummeriert oder rendert keine Rechnung.

Die beiden Klassen verwenden eigene Konfigurationen, Logs und Sperren. Kein Job wird bei Plugin-Aktivierung veröffentlicht oder aktiviert. Das Speichern eines Cronjob-Datensatzes und sein geplanter Betrieb benötigen eine bewusste, spätere Freigabe. Der VikBooking-Factory-Hook ist belegt; Registrierung, Dateinamensauflösung, Erstellungsformular, nicht veröffentlichter Dispatch und Ausführung sind vor Freigabe lokal zu testen.

### 4.1 Krone – Generate Invoices

Der Generator darf nur den zentralen Issuer aufrufen. Direkte Inserts in Rechnungs- oder Nummerntabellen, VikBooking-Generatoren, native E-Rechnungstreiber und das globale VikBooking-Nummernfeld sind unzulässig.

Konfigurationsfelder je Cronjob:

- **Ausstellungszeitpunkt**: Check-in, Check-out oder Buchungsbestätigung. Check-out darf als vorgeschlagener UI-Standard vorausgewählt sein, ist dadurch aber nicht fachlich freigegeben. Ohne ausdrücklich gespeicherte Regelbestätigung und Startdatum bleibt die Ausstellung gesperrt.
- **Startdatum**: zwingend explizit konfiguriertes Datum inklusive klar definierter Zeitzone. Es wird auf den konfigurierten Auslöser-Zeitpunkt angewendet; Buchungen mit Auslöser vor dem Datum werden ausgeschlossen, auch wenn sie beim Lauf bereits überfällig sind. Kein impliziter Rückgriff auf den gesamten Bestand oder unbegrenzter Backfill. Eine spätere Änderung des Startdatums darf überfällige Fälle nicht stillschweigend nachholen.
- **Buchungsstatus**: explizite Allowlist. `confirmed` ist ein technischer Startwert für Tests, aber keine fachliche Produktionsfreigabe. Stornierte, geschlossene, abgelehnte und unvollständige Buchungen sind standardmäßig ausgeschlossen.
- **Zahlungsstatus/Abrechnungsfähigkeit**: explizite Regel-Auswahl nach Freigabe (z.B. unabhängig vom Zahlungseingang, nur bezahlt oder definierte Teilzahlung); nicht bestätigte Auswahl sperrt den Job. Vor Implementierung sind VikBooking-Zahlungsereignisse/-status und deren Bedeutung anhand der installierten Version zu verifizieren. Zahlung und steuerliche Abrechnungsfähigkeit sind getrennte Kriterien.
- **Direkt/OTA**: getrennte Auswahl `Direkt`, `OTA`, `beide` oder `keine`; Default `keine`. OTA-Markierung allein ändert weder Steuerbehandlung noch Rechnungsempfänger. Fehlende/ungeklärte OTA-Abrechnungsregeln blockieren betroffene Fälle.
- **Maximalzahl pro Lauf**: positive, begrenzte Batchgröße; stabile Reihenfolge und Fortsetzung im nächsten Lauf. Keine unbegrenzte Massenausstellung.
- **Testmodus**: dry-run zeigt Kandidaten, Ausschlussgründe und erwartete Aktion, erzeugt aber weder Nummer noch Beleg und reiht nichts zum Versand ein. Separater lokaler Integrationstest verwendet ausschließlich synthetische Buchungen, den isolierten Testnummernkreis und darf mit klarer Kennzeichnung echte Testdokumente erzeugen.
- **Versandregel**: explizite Auswahl `nicht automatisch einreihen` oder eine freigegebene Regel. Standard ist `nicht automatisch einreihen`. Bei Regelwahl wird erst nach Rückgabe eines erfolgreich festgeschriebenen, integritätsgeprüften `issued`-Dokuments ein Versandauftrag erstellt; niemals vorher.

Kandidatenauswahl und Ausschlüsse:

1. Der konfigurierte Triggerzeitpunkt muss erreicht und nach dem Startdatum liegen.
2. Status, Zahlungsregel, Abrechnungsfähigkeit und Buchungskanal müssen den expliziten Jobfiltern entsprechen.
3. Nicht bestätigte Steuerfälle, ungültige Daten, fehlende Zimmer-/Kundeninformationen und ungültige Währung werden mit Grund protokolliert und blockiert.
4. Ein vorhandener Accounting-Manager-Beleg für dieselbe Buchung/Revision verhindert eine zweite Ausstellung. Bei Revision oder bereits ausgestelltem Beleg ist eine Korrekturprüfung erforderlich; keine stille Neuausstellung.
5. Ein vorhandener nativer VikBooking-Rechnungssatz zur Buchung ist ein Konflikt. Der Job überspringt und protokolliert ihn als `native_invoice_conflict`; er importiert, überschreibt, versendet oder löscht ihn nicht. Administratorische Klärung ist erforderlich, um Doppelbelege zu vermeiden.
6. Nur nach allen Prüfungen darf der zentrale Issuer atomar Nummer reservieren und ausstellen.

Idempotenzschlüssel ist mindestens Buchungs-ID plus fachliche Revision/Abrechnungsperiode und Belegzweck. Benannte DB-Sperre und Unique-Constraints des zentralen Issuers schützen zusätzlich bei zeitgleichen Läufen. Job-Lock und pro-Buchung-Lock schützen unterschiedliche Ebenen; exakte Regeln/Indexe sind vor Implementierung mit dem vorhandenen Store abzugleichen.

Der Lauf protokolliert Start/Ende, Konfigurations-Snapshot, Kandidatenzahl, ausgestellte/übersprungene/blockierte Buchungen, native Konflikte, Versandaufträge, Nummer (nur nach erfolgreicher Issuance), kontrollierten Fehlercode und Wiederanlaufstatus. Logs enthalten keine unnötigen Kundendaten.

Kontrollierte Fehler:

- Fachlicher Blocker: keine Nummernreservierung und kein Versandauftrag; nächster Datensatz wird verarbeitet.
- Eindeutig technischer Fehler vor Nummernreservierung: protokollieren und fortfahren.
- Fehler nach Reservierung: Phase-3a-Recovery mit derselben reservierten Nummer; kein erneuter Issuer-Aufruf, der eine zweite Nummer erzeugt.
- Fehler nach erfolgreicher Ausstellung beim Einreihen zum Versand: Beleg bleibt `issued`; Auftrag lässt sich idempotent nachholen, ohne das PDF neu zu erzeugen.
- Unerwarteter schwerer Fehler: Joblauf als fehlgeschlagen markieren, Fehler sichtbar melden und keine Erfolgssummary vortäuschen.

### 4.2 Krone – Send Invoices

Der Versandjob liest nur Versandaufträge, deren Beleg bereits `issued` und deren PDF privat archiviert und integritätsgeprüft ist. Er darf keine Booking-Draft-Berechnung, Issuer-Methode, VikBooking-Generatoren oder Nummernvergabe ausführen.

Konfiguration: maximaler Batch, Retry-Grenze/Abstand für eindeutige Fehler, Job-Testmodus mit Mail-Catcher-Allowlist sowie explizit freigegebene Versandwarteschlange. Standardmäßig gibt es keine produktive Empfängerroute und keine aktive Queueverarbeitung.

Testmodus sendet ausschließlich an den lokalen Mail-Catcher bzw. eine technisch erzwungene Allowlist; ist das nicht beweisbar, bricht der Job vor dem Maileraufruf ab. Der Job nutzt Idempotenz, Lease/Lock, Versuchshistorie und die Zustände aus Abschnitt 3. Ein unklarer Ausgang wird `unknown` und nie automatisch erneut versendet.

### 4.3 Übergabe vom Generator an den Versand

Die Übergabe ist eine separate, transaktional/idempotent geschützte Aktion und nie Teil der Belegnummernvergabe:

1. Der Generator stellt einen Beleg aus und erhält nach Integritätsprüfung den Status `issued`.
2. Eine ausdrücklich konfigurierte und zuvor fachlich freigegebene Versandregel prüft Belegtyp, Buchungskanal, Empfängerquelle und Versandzeitpunkt.
3. Nur bei erfolgreicher Regelprüfung wird ein Queueauftrag mit Dokument-ID, Empfänger-Snapshot, Regel-ID/-Version und Idempotenzschlüssel angelegt. Die Nachricht wird nicht im Generatorjob verschickt.
4. Fehler beim Queue-Eintrag lassen die Rechnung unverändert `issued`; ein Wiederanlauf kann den fehlenden Auftrag genau einmal nachtragen.
5. Ist keine Regel aktiviert, bleibt der Versandstatus `not_requested`. Ein erfolgreicher Generatorlauf bedeutet niemals automatischen Versand.

Regeln dürfen erst konfiguriert werden, nachdem Fachverantwortliche Ausstellungszeitpunkt, Empfänger, Direkt-/OTA-Fälle und Nachricht freigegeben haben. Eine spätere Regeländerung gilt nicht rückwirkend für bereits ausgestellte Belege.

### 4.4 Lokale Betriebs- und Sicherheitsgrenzen

Die lokale Umgebung muss `DISABLE_WP_CRON=true`, Channel Manager, Zahlungs-/E-Rechnungstreiber und externe Mail-/HTTP-Transporte vor jedem Test erneut nachweislich isolieren. Tests mit Dry-run dürfen keine Nummer und keinen Queueauftrag erzeugen. Ausstellende Integrationstests dürfen nur synthetische Buchungen und einen separaten Testnummernkreis verwenden. Testversand muss an einen lokalen Mail-Catcher gehen. Diese Anforderungen sind keine Produktionsfreigabe.

### 4.5 Finalisierung der E-Mail-Vorlagen (zusätzliches Arbeitspaket 3b.8)

Die Phase-3b.2-E-Mail-Vorlage ist eine funktionale Testvorlage und gilt nicht als fachlich oder gestalterisch abgenommenes finales Krone-E-Mail-Design. Arbeitspaket 3b.8 ist zusätzlich zu 3b.1–3b.7 vorgesehen und bleibt bis zu einer gesonderten Implementierungsfreigabe gesperrt. Die Anforderung an eine endgültige Gestaltung erweitert oder ersetzt nicht die bestehenden Versand-, Integritäts- und Sicherheitsvorgaben.

Vor der Umsetzung muss anhand des installierten VikBooking-Quellcodes und der aktiven lokalen Konfiguration dokumentiert werden, ob und wie das bestehende individuelle Krone-E-Mail-Template des nativen Rechnungsgenerators, dessen Logo und Kontaktangaben sowie die nativen Editor-Komponenten sicher wiederverwendbar sind. Quellcode allein genügt nicht als Nachweis der aktiven Vorlagen- und Datenbankkonfiguration. VikBooking-Core-Dateien werden nicht geändert.

Die finale Lösung muss:

- das bestehende individuelle Krone-E-Mail-Template des nativen VikBooking-Rechnungsgenerators möglichst vollständig übernehmen, einschließlich Logo, Gestaltung/Formatierungen und vorhandener Kontaktinformationen;
- die tatsächlich verwendeten und relevanten VikBooking-Platzhalter unterstützen, nach einer verifizierten Allowlist auflösen und fehlende, unbekannte oder mehrdeutige Werte vor Versand sichtbar blockieren;
- konfigurierbare Betreffzeilen und fachlich freigegebene deutsche und englische Betreff-/Nachrichtenversionen anbieten;
- einen visuellen Editor und einen HTML-Editor, möglichst analog zur nativen VikBooking-Oberfläche, sowie eine Vorschau für beide Sprachversionen bereitstellen;
- gespeicherte Vorlagen und alle dynamischen Inhalte kontextgerecht bereinigen/escapen; nicht vertrauenswürdiges HTML, Skripte und unzulässige Platzhalter dürfen nicht ausführbar werden;
- die vor Versand angezeigte Empfänger-, Betreff-, Inhalts- und Anhangsvorschau unverändert an den Versandauftrag binden;
- die bestehende Loopback-/Mail-Catcher-Allowlist in der lokalen Phase, Capability-/Nonce-Prüfungen, Idempotenz, Historie, Lease-/Parallelitätsschutz, SHA-256-/Größenprüfung und `unknown`-Behandlung beibehalten. Kein Vorlageneditor darf den Transport oder die Integritätsprüfung umgehen.

Das Paket benötigt einen lokalen visuellen Abnahmetest für Deutsch und Englisch einschließlich Logo, Formatierungen, Kontaktangaben, Platzhalterwerten, fehlenden/ungültigen Platzhaltern, Vorschau/gespeicherter Vorlage und Mail-Catcher-Nachricht. Editor-Wiederverwendung und Aufwand sind nach der vorgeschriebenen Quellcode-/Konfigurationsprüfung zu bewerten; die Schätzung für 3b.8 ist bis dahin offen und nicht in der bisherigen Gesamtschätzung 25–42 PT enthalten.

## 5. Administration und Archiv

Die vorhandene Seite `Krone Accounting -> Rechnungen` wird um getrennte Bereiche für Belege und Versand ergänzt.

### 5.1 Archivfunktionen

- Serverseitige Pagination und Sortierung; keine ungefilterte Ausgabe des gesamten Archivs.
- Filter: Rechnungsnummer, Buchungs-ID, Kunde, Belegtyp, Ausstellungsdatum von/bis, Ausstellungsstatus, Versandstatus, Integritätsstatus und OTA-Markierung.
- Suche und Filter müssen vorbereitete/escapte Datenbankabfragen verwenden; Ausgabe wird kontextgerecht escaped.
- Ansicht zeigt Snapshot-Summen, Netto/Steuer/Brutto, Regelversion, PDF-Hash/Dateigröße, Ausstellung, Korrekturbezug und letzte Integritätsprüfung.
- Sichere Einzelansicht, geschützter Download und Audit-Ansicht.
- Bulk-Download nur nach Integritätsprüfung jedes Dokuments; private Archivdateien niemals direkt per URL ausliefern.
- Bestehende Originalrechnungen bleiben unverändert. Keine Lösch-, Überschreib- oder Änderungsaktion für ausgestellte Belege.

### 5.2 Versandaktionen

- Vorschau des Empfängers, Betreffs, Nachrichtentyps und anzuhängenden Belegs.
- Einzelversand erfordert eine Bestätigungsaktion mit Capability- und Nonce-Prüfung sowie Prüfung gegen Integritätsstatus.
- Bulk-Versand ist standardmäßig nicht verfügbar; erst nach gesonderter Abnahme kann er auf explizit ausgewählte und freigegebene Dokumente erweitert werden.
- Anzeige von `accepted_by_mailer` mit erklärendem Hinweis, dass dies keine Zustellung belegt.
- `unknown`-Fälle bieten nur manuelle Klärung/Quittierung oder bewusst neuen Versandauftrag, nie einen stillen Retry-Button ohne Warnung.
- Kein Verwaltungsweg verändert den nativen VikBooking-Wert `emailed` als Ersatz für den Accounting-Versandstatus.

Rollen und Capabilities sind anhand des bestehenden Plugin-Musters festzulegen. `manage_options` kann als Ausgangspunkt dienen, soll aber für Ausstellung, Versand, Archivansicht und Integritätsprüfung getrennt bewertet werden. Jeder mutierende Endpunkt benötigt Capability-Prüfung, Nonce, serverseitige Statusprüfung und Audit-Eintrag.

### 5.3 Finales Kunden-Rechnungsdesign (Arbeitspaket 3b.1)

Das bestehende Phase-3a-PDF ist eine technische Testrechnung und kein freigegebenes Kundenlayout. Vor Versand oder produktiver Ausstellung ist die möglichst vollständige Übernahme der vorhandenen nativen Krone-Rechnungsvorlage und eine fachliche Sichtabnahme erforderlich. Zu sichern und gegen reale lokale VikBooking-Vorlage/Settings zu verifizieren sind Logo, Briefkopf, Farben, Abstände und Footer; ein Quellcode-Template allein beweist nicht, welche aktiven Datenbank-/Dateieinstellungen verwendet werden.

Das endgültige Design soll mindestens folgende freigegebene Angaben unterstützen:

- originales Logo und Briefkopf;
- Firmenname, Rechtsform, Anschrift, Kontakt sowie steuerliche Pflichtangaben;
- vollständige Kundenanschrift;
- Zimmerbezeichnung(en), Aufenthaltszeitraum, Übernachtungen und Personen;
- nachvollziehbare Mengen und Einzelpreise, sofern fachlich/steuerlich erforderlich;
- Steuersatz pro Position und Steuerzusammenfassung;
- Zahlungsinformationen und Zahlungsreferenz, soweit freigegeben;
- deutsche Datums- und EUR-Formatierung, Dezimalkomma und definierte Rundung;
- Seitenumbrüche, wiederholte Tabellenköpfe und Summen auf mehrseitigen Rechnungen;
- übersetzte Texte und freigegebene Beträge/Formatierung nach Belegsprache.

Interne Implementierungsdetails wie Regelversion, Parsername, interne Revision-Hashes und Diagnosecodes gehören nicht auf Kundenrechnungen. Erforderliche Pflichtangaben werden ausschließlich nach fachlicher Freigabe ergänzt.

PDF-Designversion und Renderingparameter werden vor Ausstellung festgehalten. Bei jeder Designänderung gilt: bestehendes `issued`-PDF, Hash, Nummer und Snapshot bleiben unverändert. Geänderte Gestaltung gilt nur für neue, noch nicht ausgestellte Belege oder eine neue, eigenständige Korrektur-/Ersatzdokumentation mit korrektem Bezug; niemals durch Überschreiben oder stilles Neuerzeugen einer bestehenden Rechnung.

### 5.4 Storno, Korrektur und Anzahlungs-/Schlussbelege

Storno- und Korrekturrechnungen sind für den regulären Hotelbetrieb notwendige Funktionen und dürfen nicht nur als spätere Archivoption vorbereitet werden. Technische Abläufe, Beziehungen, Unveränderlichkeit und Audit sind in [PHASE-3B-CORRECTIONS-SPEC.md](./PHASE-3B-CORRECTIONS-SPEC.md) spezifiziert. Diese Datei trennt implementierbare Beleg-Workflows von steuerlich offenen Berechnungsregeln. Anzahlungs- und Schlussrechnungen werden ebenfalls dort spezifiziert; ihre produktive Berechnung/Nummerierung benötigt eine gesonderte fachliche Freigabe.

## 7. Nicht bestätigte Steuerfälle und offene Entscheidungen

Der Blockierungsmechanismus aus Phase 3a bleibt verbindlich. Kein Versand ist möglich, wenn der Beleg nicht `issued` und vollständig freigegeben ist. Neue Steuerlogik ist in Phase 3b nicht als technische Annahme zu implementieren.

Vor produktiver Nutzung sind mindestens schriftlich zu entscheiden:

- Umsatzsteuerbehandlung von inkludiertem Frühstück, weiteren Leistungen und Pauschalpaketen.
- Kinder-/Personenregeln, Frühstückserkennung, Rabatte, Gutscheine, Storno und Erstattung.
- Kurtaxe, Pfand, durchlaufende Posten und sonstige Gebühren.
- OTA-Fälle: Vertragspartner, Rechnungsempfänger, Plattformentgelte und etwaige Self-Billing-Dokumente.
- Anzahlungen, Teilzahlungen, Leistungsdatum/-zeitraum, Rechnungskorrektur und Nummernkreise.
- Inhalt und Pflichtangaben des finalen Rechnungsdesigns sowie Anforderungen an Aufbewahrung/Unveränderbarkeit.
- Versandfreigabe, E-Mail-Text, Empfängerquelle, Aufbewahrung der Versandprotokolle und Datenschutz.

Bis zur Freigabe gilt: betroffene Buchung blockieren; keinen Versand, keine Nummer und keine native Ersatzrechnung auslösen.

## 8. Sicherheitsanforderungen

- Phase-3b-Entwicklung ausschließlich in der lokalen WordPress-Installation; vor Tests Isolation erneut verifizieren.
- Keine Verbindung zur produktiven Datenbank oder Produktivservern. Keine Dateiübertragung.
- Keine externen E-Mails, HTTP-Aufrufe, Zahlung, SMS, Buchungssynchronisation oder Channel-Manager-Aktionen.
- Keine Core-, Channel-Manager- oder Breakfast-Manager-Änderungen.
- Testdaten synthetisch; test-only Nummernkreis und Mail-Catcher-Allowlist.
- Keine produktive Nummer und kein vorhandener Originalbeleg wird in Tests verändert.
- Archivzugriff nur über autorisierte und protokollierte Endpunkte; keine nicht vertrauenswürdigen Pfade oder Dateinamen.
- Geheimnisse nicht in Code, Protokolle, E-Mail-Inhalte oder Testberichte schreiben.
- Produktions- und Automatikfunktionen bleiben standardmäßig deaktiviert; Aktivierung erfordert zusätzliche Freigabe.

## 9. Migration und Rollback

### Migration

1. Plugin- und Datenbankbaseline sichern und Versionen dokumentieren.
2. Neue Versandtabellen/-indizes additiv mit Plugin-Migrationsmechanik anlegen; keine Änderung an VikBooking-Tabellen.
3. Bestehende Belege unangetastet lassen. Versandstatus für bestehende Dokumente als `not_requested` behandeln.
4. Neue Cronjob-Klasse verfügbar machen, aber keinen veröffentlichten/aktiven Cronjob automatisch anlegen.
5. Installation und Downgrade auf einem lokalen Datenbankklon prüfen; Bestandszeilen, Hashes, Nummernkreise und PDFs vergleichen.
6. Plugin-Version erhöhen und Migrationsstatus erst nach verifizierter Installation speichern.

### Rollback

- Cronjob deaktivieren/unveröffentlichen und geplante Ausführung kontrolliert beenden.
- Keine bereits ausgestellten Dokumente, Versandversuche oder Auditdaten löschen.
- Plugin-Code auf vorherige kompatible Version zurückstellen; additive Tabellen bleiben zunächst bestehen.
- Falls ein Schema-Rollback ausdrücklich erforderlich ist, erst nach Sicherung und unabhängigem Nachweis, dass keine Versand-/Auditdaten mehr benötigt werden. Keine automatische destruktive Deinstallation.
- Unklare Mailerresultate und bereits angenommene Nachrichten sind nicht rückgängig zu machen; im Rollbackbericht als solche ausweisen.

## 10. Aufwandsschätzung

Schätzung für lokale Implementierung, Integration und Verifikation. Werte sind Personentage (PT), enthalten Paket-Tests, jedoch keine Steuerberatung, Produktivkonfiguration oder Drittanbieter-Migration.

| Paket | Abhängigkeiten | Aufwand | Hotelstart 01.01.2027 |
|---|---|---:|---|
| **3b.1 Finales Rechnungsdesign** | Freigegebene Unternehmens-/Kundendaten, Logo, steuerliche Pflichtangaben, Designabnahme | 3-5 PT | **Zwingend** |
| **3b.2 Versanddienst und Versandstatus** | 3b.1; lokaler Mailer-/Attachmenttest; freigegebener Empfänger-/Nachrichtentext | 3-5 PT | **Zwingend**, falls Rechnungen elektronisch versendet werden sollen; Versand bleibt bis gesonderter Freigabe deaktiviert |
| **3b.3 Automatischer Rechnungsgenerator** | 3b.1; zentrale Regeln/Abrechnungsfähigkeit, Trigger, Zahlungs- und Kanalregeln freigegeben | 4-6 PT | **Zwingend** für den ausdrücklich gewünschten Betrieb ohne manuelle Einzelausstellung |
| **3b.4 Integration beider VikBooking-Cronjob-Typen** | 3b.2 und 3b.3; bestätigter Factory-Hook-/Dispatchtest | 2-4 PT | **Zwingend** für geplante Automatik; beide Jobs bleiben bis Freigabe deaktiviert |
| **3b.5 Erweiterung des Rechnungsarchivs** | 3b.1; für Versandstatus zusätzlich 3b.2; Grundstruktur für Belegbeziehungen | 2-4 PT | **Zwingend** mindestens in Grundform für Suche, Integrität, Belegzugriff und Audit |
| **3b.6 Storno- und Korrekturrechnungen** | 3b.1, Archivgrundlage 3b.5; freigegebene Dokument- und Steuerregeln | 5-8 PT | **Zwingend** für regulären Hotelbetrieb; betroffene Fälle bis Abnahme blockiert |
| **3b.7 Anzahlungs- und Schlussrechnungen** | 3b.1, 3b.5, 3b.6; freigegebene Zahlungs-/Steuerregeln und Zahlungsereignisse | 3-5 PT | **Zwingend**, wenn Anzahlungen/Teilzahlungen angenommen werden; andernfalls vor Start ausdrücklich ausschließen |
| **3b.8 Finalisierung der E-Mail-Vorlagen (zusätzlich)** | 3b.2; Analyse des installierten VikBooking-Mailtemplates, der aktiven lokalen Konfiguration und wiederverwendbarer Editor-Komponenten | nach Analyse zu schätzen | vor fachlicher Freigabe des finalen E-Mail-Designs; bis gesonderter Freigabe gesperrt |
| Querschnitt: Integration, Regression, Parallelität, Mail-Catcher, Migration/Rollback und Abnahme | 3b.1-3b.7 | 3-5 PT | **Zwingend** |
| **Gesamtschätzung** |  | **25-42 PT** |  |

Die Arbeitspakete können teilweise parallelisiert werden, aber ihre Abhängigkeiten dürfen nicht übersprungen werden. Bei aktuellem Planungsstand und verbleibender Zeit bis 01.01.2027 ist der Umfang zeitlich risikobehaftet; Steuerfreigaben, Designinhalte und Versand-/Zahlungsentscheidungen liegen außerhalb dieser Aufwandsschätzung. Ohne rechtzeitige Entscheidungen ist eine sichere Vollinbetriebnahme zum Stichtag nicht belastbar zusagbar. Es gibt keine automatische Rückfallfreigabe auf native VikBooking-Rechnungen.

### 10.1 Arbeitspaket-Abnahmen und gezielte Tests

| Paket | Mindesttests | Abnahme |
|---|---|---|
| 3b.1 | Einzel-/Doppelzimmer, Zusatzpositionen, lange Positionstabellen, mehrseitig, deutsche Summen-/Datumswerte, verfügbare freigegebene Sprache | Fachliche Sichtprüfung und Summenvergleich; Pflichtangaben bestätigt; Test-PDFs unveränderlich archiviert; kein interner Regeltext sichtbar |
| 3b.2 | Mail-Catcher mit Attachmenthash; Erfolg, eindeutiger Fehler, Timeout/`unknown`, Retry, Doppelversand | Versandstatus korrekt getrennt; kein Versand bei Integritäts-/Empfänger-/Steuerblocker; externes Routing technisch ausgeschlossen |
| 3b.3 | Trigger Check-in/Checkout/Bestätigung, Startdatum, Status/Zahlung/Kanalfilter, Batchlimit, native/Krone-Duplikat, parallele Läufe, steuerlicher Blocker, Dry-run und Testkreis | ausschließlich zentraler Issuer; keine Nummer im Dry-run; Duplikat höchstens ein Beleg; Ausschlüsse/Fehler begründet protokolliert |
| 3b.4 | beide Typen in VikBooking auffindbar/dispatchbar; unabhängige Konfiguration; deaktivierter Zustand nach Migration; Versandjob ohne Issuer; Generator ohne Mailer | beide Jobs registriert, unabhängig und im Testmodus sicher; keine Core-Änderung oder implizite Aktivierung |
| 3b.5 | Suche, Filter, Pagination, Autorisierung, Integrität, Download, Original-Unveränderlichkeit und Audit | nur autorisierte, begrenzte Ergebnisse; unveränderte Hashes; nachvollziehbare Vorgänge |
| 3b.6 | volle Stornierung, Teilkorrektur, Korrekturfolge, geänderte Buchung, Parallel- und Wiederholungsversuch, Rückerstattungstrennung | Original bleibt lesbar/unverändert; Beziehung und Gründe vollständig; nur freigegebene Regelversionen |
| 3b.7 | Anzahlung, mehrere Anzahlungen, Schlussbeleg, Überzahlung/Unterzahlung, Storno/Refund, Retry und Parallelität | Betragsverknüpfungen stimmen; kein Doppelansatz/keine Doppelnummer; ungeklärte Konstellationen geblockt |
| 3b.8 | native Vorlage und aktive lokale Einstellungen verglichen; DE/EN, visueller/HTML-Editor, erlaubte VikBooking-Platzhalter, fehlende/ungültige Werte, Vorschau und Mail-Catcher-Nachricht | Logo, Formatierung und Kontaktangaben fachlich visuell abgenommen; Platzhalter sicher aufgelöst; gespeicherte Nachricht entspricht Vorschau; Versand-/Integritätsmechanismen bleiben wirksam |

Nicht enthalten und separat zu schätzen: steuerliche Klärung, E-Rechnung, produktiver Mailprovider, DATEV, umfangreiche Rollen-/Datenschutzprüfung sowie spätere Produktionsfreigabe.

## 11. Test- und Abnahmematrix

Alle Versandtests verwenden synthetische Belege, Testnummern und einen lokalen Mail-Catcher oder einen nachweislich nicht zustellenden Transport. Kein Test sendet an externe Empfänger.

| Nr. | Test | Soll |
|---|---|---|
| B01 | Plugin-Migration auf leerer lokaler DB | Tabellen/Indizes korrekt; kein aktiver Cronjob, keine externe Aktion |
| B02 | Upgrade mit vorhandenen issued-Testbelegen | Hash, Nummer, PDF und Snapshot unverändert; Versand `not_requested` |
| B03 | Cronjob-Klasse registrieren/auflisten/dispatchen | Klasse über den offiziellen Factory-Hook gefunden; keine Core-Änderung |
| B04 | Run mit leerer Queue | keine Ausstellung, keine Nummernänderung, kein Maileraufruf |
| B05 | Dokumentstatus nicht `issued` | Versand blockiert und Auditgrund gesetzt |
| B06 | PDF fehlt oder SHA/Bytezahl weicht ab | Versand blockiert; Integritätsereignis; keine E-Mail |
| B07 | Empfänger fehlt/ungültig/nicht freigegeben | blockiert; kein Maileraufruf |
| B08 | Korrektes PDF an Mail-Catcher | exakt ein Attachment; Hash stimmt mit Archiv; Status `accepted_by_mailer` |
| B09 | Doppelte und parallele Cronausführung | genau ein Auftrag/Transportaufruf pro Idempotenzschlüssel |
| B10 | Eindeutiger Transportfehler | Versuch `failed`; keine Änderung des Belegstatus; kontrollierter Retry nach Regel |
| B11 | Timeout/Abbruch nach Transportaufruf | `unknown`; keine automatische Wiederholung |
| B12 | Recovery abgelaufener Lease | Auftrag wird nicht blind erneut versendet; Ergebnis auf `unknown`/manuelle Prüfung |
| B13 | Manuelle Empfängeränderung | Capability/Nonce erforderlich; alter und neuer Empfänger auditiert |
| B14 | Nachträgliche Buchungsänderung | PDF/Beleg unverändert; Versand nutzt Snapshot, nicht ungeprüfte Live-Daten |
| B15 | OTA-Simulation | kein Sondersteuerverhalten; unveränderte Blockierungs- und Empfängerregeln |
| B16 | Archivsuche/Filter/Pagination | korrekte, begrenzte Ergebnisse; kein Datenleck in URL/Markup |
| B17 | Download/Bulk-Download | Berechtigung, Nonce und Integritätsprüfung; Original unverändert |
| B18 | Native „Invoices - Generator“ gleichzeitig konfiguriert | Phase-3b-Job ruft keinen nativen Generator auf; Konflikt wird dokumentiert/Job deaktiviert |
| B19 | Testkonfiguration ohne Mail-Catcher-Nachweis | Abbruch vor Maileraufruf |
| B20 | Rollback/Downgrade | additive Daten bleiben erhalten; keine issued PDFs oder Auditdaten gelöscht |
| B21 | Steuerlich nicht bestätigter Fall | Beleg-/Versandpfad blockiert; keine Nummer oder Nachricht |
| B22 | Lokale Isolationsprüfung | WP-Cron/Channel Manager/Zahlung/SMS/externes Mailen weiterhin sicher deaktiviert |
| B23 | Generator dry-run und separater Issuer-Test | Dry-run erzeugt weder Beleg noch Nummer/Queue; synthetischer Testausstellungslauf nutzt nur den lokalen Testkreis |
| B24 | Trigger Check-in, Check-out und Bestätigung | je gewähltem Zeitpunkt nur fällige Kandidaten; Auswahl erfordert explizite Freigabe |
| B25 | Startdatum und Zeitzonenrand | vor Startdatum liegende Buchungen werden ausgeschlossen; Grenzzeit wird reproduzierbar interpretiert |
| B26 | Status, Zahlung und Abrechnungsfähigkeit | nur explizit konfigurierte Kombinationen werden verarbeitet; ungeklärte Zahlung/Steuerfähigkeit blockiert |
| B27 | Direkt-/OTA-Filter | erlaubte Kanäle verarbeitet; nicht erlaubter oder ungeklärter Kanal übersprungen und begründet protokolliert |
| B28 | Batchlimit und Fortsetzung | höchstens konfigurierte Menge pro Lauf; nächste Ausführung setzt deterministisch fort |
| B29 | Vorhandene Krone-Rechnung gleicher Buchungsrevision | keine zweite Ausstellung; bestehender Beleg unverändert |
| B30 | Vorhandene native VikBooking-Rechnung | `native_invoice_conflict`; keine Krone-Neuausstellung, kein Import, keine Überschreibung |
| B31 | Paralleler Generator plus manuelle Ausgabe | höchstens ein zentraler Beleg und eine Nummer pro Idempotenzschlüssel |
| B32 | Versandregel aus Generator | Queueauftrag nur nach `issued` und Integritätsprüfung; bei deaktivierter Regel `not_requested` |
| B33 | Versandjob erhält beliebige Queuefälle | nur freigegebene `issued`-Dokumente; niemals Rechnungsgenerator oder Nummernvergabe |
| B34 | Dokumentdesign/Mehrseitigkeit | alle Pflichtfelder korrekt, Summen-/Steuersätze konsistent; interne Regelversion fehlt |
| B35 | Designänderung nach Ausstellung | historische PDF-Bytes und SHA-256 bleiben unverändert |
| B36 | Korrektur/Storno-Belegfolge | jede Korrektur hat eigenen Bezug und Snapshot; Original nicht verändert; unfreigegebene Steuerregeln blockiert |
| B37 | Anzahlung/Schlussrechnung | kumulierte Verknüpfung ohne Doppelansatz; ungültige/ungeklärte Zahlungskonstellation blockiert |

Gesamtabnahme setzt bestandene, für den freizugebenden Umfang relevante Tests aus B01-B37 und C01-C18 voraus, außerdem überprüfte Logs/Hashes, dokumentierte Soll-/Istwerte, getestete Wiederherstellung sowie eine separate Freigabe der vorgesehenen Betriebsart. Nicht aktivierte Fallgruppen dürfen nur dann ausgenommen werden, wenn sie im Hotelbetrieb ausdrücklich ausgeschlossen und technisch blockiert sind. Die Abnahme dieser Spezifikation genehmigt weder produktive Rechnungsausstellung noch produktiven Versand.

## 12. Entwicklungsreihenfolge und Freigabegrenzen

1. **3b.1** finales Design, Pflichtangaben und Snapshot-/PDF-Sichtabnahme.
2. **3b.2** Versanddienst/-status, lokaler Mail-Catcher und sichere manuelle Versandaktion.
3. **3b.3** Generator mit expliziten Trigger-, Startdatum-, Status-, Zahlungs-, Kanal- und Batchregeln.
4. **3b.4** beide unabhängigen Cronjob-Typen in VikBooking integrieren; unabhängig dispatchen und Testmodus prüfen.
5. **3b.5** Archiv um Suche, Filter, Pagination, Belegbeziehungen, Status und Audit erweitern.
6. **3b.6** Storno-/Korrekturdokumente mit Verknüpfung und unveränderlichem Original umsetzen.
7. **3b.7** Anzahlungs-/Schlussbelege mit Zahlungsereignissen und Belegverknüpfungen umsetzen.
8. **3b.8** E-Mail-Vorlagen anhand des nativen VikBooking-Templates finalisieren; gesonderte Freigabe und visuelle Abnahme erforderlich.
9. Querschnittstests, Sicherheitsprüfung, Rollbackprobe, Soll-/Ist-Bericht und formelle Abnahme.

Die technische Reihenfolge lässt unabhängige Arbeiten parallel zu, aber kein produktiver Job wird aktiviert. Alle B01-B37 und fachlichen Abnahmen sind vor einer separaten Freigabe auszuführen.

Eine nachfolgende Phase sollte erst Produktionsnummernkreis, Zustellprovider, tatsächlich freizugebende Rollen, Überwachungs-/Supportprozess, Datenschutz und Aufbewahrung, steuerliche Sonderfälle sowie DATEV/E-Rechnung getrennt entscheiden. Die konkrete Freigabe von Produktivversand und Automatik darf nicht Bestandteil einer technischen Abnahme dieser Phase sein.
