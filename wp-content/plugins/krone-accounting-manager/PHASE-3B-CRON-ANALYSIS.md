# Phase 3b - VikBooking Cron- und Rechnungsversandanalyse

**Analysebasis:** lokaler Quellcode von VikBooking 1.8.23. Diese Datei dokumentiert vorhandenes Verhalten und eine technische Empfehlung; sie implementiert oder aktiviert keinen Cronjob und sendet keine E-Mail.

## 1. Kurzbewertung

Der vorhandene VikBooking-Cronjob „Invoices - Generator“ ist kein reiner Rechnungsversandjob. Er ermittelt Buchungen ohne nativen Rechnungseintrag, erstellt zuerst eine native Rechnung und sendet sie optional danach. Seine Abfrage schließt vorhandene Rechnungen aus. Der Testmodus sendet ebenfalls keine vorhandenen Krone-PDFs. Es ist kein belegter Hook vorhanden, der die native Rechnungserstellung zuverlässig überspringt und stattdessen eine Accounting-Manager-PDF-Datei als Anhang auswählt.

**Empfehlung:** Für Phase 3b einen vom Accounting Manager bereitgestellten Cronjob-Typ und Versanddienst verwenden. Dies ist durch eine VikBooking-Erweiterungs-API ohne Core-Änderung grundsätzlich möglich: `onCreateCronJobsFactoryVikBooking` erhält die `VBOCronFactory`, deren Include-Pfade um einen Plugin-Ordner erweitert werden können. Die Ausführung muss noch mit dem installierten System und der vorgesehenen Cron-Auslösung getestet werden. Kein Job wird bei Plugin-Aktivierung automatisch veröffentlicht oder aktiviert.

## 2. Untersuchte native Pfade

| Pfad | Quellcode | Verhalten / Bedeutung für Phase 3b |
|---|---|---|
| Automatischer Cron | `admin/cronjobs/invoices_generator.php`, `execute()` | Filtert Buchungen, erzeugt native Rechnung und kann anschließend native Versandroutine aufrufen. Nicht als Send-only-Pfad geeignet. |
| Native Buchungsrechnung | `site/helpers/lib.vikbooking.php`, `VikBooking::generateBookingInvoice()` | Erzeugt/aktualisiert `#__vikbooking_invoices`, erstellt PDF und kann E-Rechnungstreiber anstoßen. Nicht für Krone-Archivversand aufrufen. |
| Native Versandroutine | `site/helpers/lib.vikbooking.php`, `VikBooking::sendBookingInvoice()` | Lädt nativen Rechnungssatz und dessen VikBooking-Medienpfad, mailt diesen und aktualisiert native `emailed`-Felder. Ergebnisbehandlung und Attachment-Aufruf sind problematisch; nicht als verlässlicher Phase-3b-Versandstatus nutzen. |
| Manuelle Rechnung | `admin/controller.php`, `generateCustomInvoice()` | Erstellt/manipuliert benutzerdefinierten Datensatz und rendert native Rechnung; kann E-Rechnungstreiber auslösen. Nicht verwenden. |
| Manuelle Rechnungserstellung aus Buchungen | `admin/controller.php`, Aufruf von `generateBookingInvoice()` | Native Ausstellung; die Adminansicht kann anschließend optional `sendBookingInvoice()` aufrufen. |
| Nativer erneuter Versand | `admin/controller.php`, `resendinvoices()` | Lädt vorhandene VikBooking-Rechnungen und ruft `sendBookingInvoice()` auf. Versendet keine Krone-Archiv-PDFs über einen auswählbaren Archivpfad. |
| E-Rechnungstreiber | `admin/helpers/einvoicing/einvoicing.php` und Treiber | Kann `generateBookingInvoice()` aufrufen und Rechnungsnummernkonfiguration ändern. Nicht im Krone-Versandjob starten. |
| PDF-Template | `site/helpers/invoices/invoice_tmpl.php` | Nativer Darstellungsweg mit Rechnung, Positionen, Steuerübersicht und Buchungsdetails. Krone-Phase-3a-PDF bleibt davon unabhängig und unveränderlich. |

## 3. „Invoices - Generator“ im Detail

### Kandidatenauswahl

`execute()` liest `checktype` (Check-in, Check-out oder Bestätigungsdatum) und selektiert Buchungen mit:

- keinem gefundenen nativen Rechnungsnummernwert (`i.number IS NULL`),
- Status `confirmed`,
- `total > 0`,
- `closure = 0`,
- gewähltem Zeitstempel bis zum aktuellen Laufzeitpunkt.

Beim ersten Cronlauf begrenzt der Code die Auswahl auf den aktuellen Monat. Die Reihenfolge erfolgt nach Buchungs-ID. Eine untere Zeitgrenze wird nur in dieser Erstlaufbedingung ergänzt.

`skipotas=ON` überspringt Buchungen mit `idorderota`; es ist optional und kein genereller Schutz. Ohne diese Einstellung können OTA-Buchungen in den Kandidaten enthalten sein.

### Nummernvergabe und Nebenwirkungen

Der Cron liest vor der Schleife `VikBooking::getNextInvoiceNumber()`, erhöht die Nummer lokal nach erfolgreicher nativer Ausstellung und schreibt am Ende den Zähler über `VBOFactory::getConfig()->set('invoiceinum', ...)` zurück. In diesem Ablauf ist keine atomare reservierende Sperre für Konkurrenz mit manuellem VikBooking-Generator, E-Rechnungstreibern oder einem zweiten Cronlauf nachgewiesen. Dies steht im Gegensatz zum separaten Phase-3a-Testnummernkreis.

Der Aufruf von `generateBookingInvoice()` kann nativen Rechnungssatz, PDF, Buchungshistorie und gegebenenfalls E-Rechnungsaktionen erzeugen. Das ist eine unerwünschte Nebenwirkung für einen Versand-only-Prozess.

### Versandkopplung

Der Cron ruft `sendBookingInvoice()` nur dann auf, wenn die native Rechnungserstellung erfolgreich war und `emailsend=ON`. Damit gilt:

- „Test Mode ON“ setzt das Ergebnis der Rechnungserstellung auf `false`; kein Versand erfolgt.
- Eine bereits vorhandene native Rechnung wird schon bei der Abfrage ausgeschlossen.
- Eine vorhandene Accounting-Manager-Rechnung ohne nativen VikBooking-Rechnungseintrag ist kein Versandkandidat mit passendem Anhang.
- Ein Fehler bei nativer PDF-Erstellung unterbindet den Versand vollständig.

Folglich gibt es in diesem Cronjob keinen konfigurierbaren „nur versenden“-Pfad für bereits ausgestellte Krone-Dokumente.

## 4. Native Versandroutine und Attachment-Befund

`VikBooking::sendBookingInvoice()`:

1. verlangt eine Invoice-ID, ein Buchungsarray und `custmail`,
2. lädt `#__vikbooking_invoices`,
3. ermittelt den PDF-Pfad mit `VBOModelMediafiles::buildInvoicePath()`,
4. bricht bei fehlender Datei ab,
5. ruft `$vbo_app->sendMail(...)` auf,
6. setzt danach `emailed=1` und `emailed_to`,
7. gibt `true` zurück.

Im Quellcode wird der Rückgabewert aus `sendMail()` nicht gespeichert oder geprüft. Eine native `emailed=1`-Markierung belegt daher nicht, dass der Mailer die Nachricht angenommen hat. Sie ist außerdem kein Zustellnachweis.

Die untersuchte Deklaration von `VikBookingApplication::sendMail()` in `libraries/wordpress/application.php` erwartet nach Nachrichtentext:

`attachments = null, is_html = true, encoding = 'base64'`

Der Aufruf aus `sendBookingInvoice()` übergibt dagegen:

- Argument 7: HTML-Boolean an `attachments`,
- Argument 8: `'base64'` an `is_html`,
- Argument 9: PDF-Pfad zusätzlich zur deklarierten Parameterliste.

Das ist eine statische Abweichung zur deklarierten Signatur; die native PDF-Anlage ist aus diesem Aufruf nicht verlässlich bewiesen. Vor jeder Implementierung ist der konkreten WordPress-/PHP-Ausführungspfad mit einem lokalen Mail-Catcher und synthetischer Rechnung zu testen. Dabei darf kein externer Mailtransport konfiguriert sein. Die Krone-Implementierung muss die Attachment-Liste explizit an der dokumentierten Parameterposition übergeben und den Transporterfolg eigenständig auswerten.

Auch bei korrekt angehängtem PDF bedeutet ein positiver `Send()`-Rückgabewert nur die Annahme/Verarbeitung durch den Transport, nicht die Zustellung an den Kunden. Phase 3b soll deshalb `accepted_by_mailer` und nicht `delivered` erfassen.

## 5. Hooks und Erweiterungspunkte

### 5.1 Beleggenerierung

`generateBookingInvoice()` triggert `onBeforeGenerateInvoiceVikBooking` mit Buchungsdaten und einem per Referenz übergebenen Wertearray (u.a. Nummer, Suffix, Datum, Firmenangaben und Übersetzung). Der Code extrahiert danach diese Werte und fährt mit der Buchungsrechnungslogik fort. Im geprüften Methodenausschnitt ist kein Rückgabe-/Abbruchvertrag erkennbar, mit dem ein Drittplugin die native Erstellung sicher durch ein Krone-PDF ersetzen oder den nativen Datenbank-/PDF-Pfad abbrechen kann.

`onGetPdfFontNameVikBooking` ist ein Font-Filter; er ändert nicht den Generator oder Anhangpfad. Das Invoice-Template ist anpassbar, aber ein Template-Hook löst weder sichere Nummernreservierung noch Archivstatus noch Versandseparation.

### 5.2 Cronjob-Factory

`VBOFactory::getCronFactory()`:

- initialisiert `VBOCronFactory`,
- setzt `VIKBOOKING/admin/cronjobs` als Standard-Include-Pfad,
- triggert danach `onCreateCronJobsFactoryVikBooking` mit dem Factoryobjekt.

Die Factory kann über `addIncludePath()`/`addIncludePaths()` weitere Ordner durchsuchen. `VBOFactoryAware` sucht PHP-Dateien in diesen Ordnern und erzeugt Klassen mit dem Präfix `VikBookingCronJob`. Der Cronjob-Modell-Dispatcher lädt anhand des gespeicherten `class_file`-Werts eine Instanz und führt `run()` aus. Dies ist eine offizielle Plugin-Erweiterungsgrenze und erlaubt grundsätzlich einen Accounting-Manager-Crontyp ohne Core-Patch.

Der Erweiterungshook belegt die Registrierungsmöglichkeit, aber nicht automatisch:

- korrekte Registrierung vor jeder Factory-Initialisierung in allen Admin-, Frontend- und WP-Cron-Kontexten,
- die Sichtbarkeit/Bedienbarkeit der Custom-Datei in der installierten Cronjob-Verwaltung,
- sichere Planung bei deaktiviertem WP-Cron,
- eine transaktionale Ausführung oder die richtige Lockingstrategie.

Diese Punkte müssen lokal mit einem nicht veröffentlichten Testjob verifiziert werden. Wo eine Betreiber- oder System-Cron-Auslösung erforderlich ist, wird sie in einer separaten Betriebsdokumentation geplant; in Phase 3b wird nichts an Produktivzeitplänen geändert.

## 6. Vorgesehene Krone-Cronjob-Typen

Die Phase-3b-Spezifikation sieht zwei eigenständige Typen vor, die beide über `onCreateCronJobsFactoryVikBooking` registriert werden. Der Hook wird einmal beim Erzeugen der Factory ausgelöst; das Plugin muss den Pfad so ergänzen, dass beide Jobdateien in den von VikBooking durchsuchten Include-Pfaden liegen. Jede Datei muss nach VikBookings Namenskonvention auf eine Klasse mit Präfix `VikBookingCronJob` abbilden und `VBOCronJob` implementieren. Der genaue Dateiname, sichtbare Typname, Felddefinition und Dispatch sind vor Merge in der lokalen VikBooking-1.8.23-Installation zu bestätigen.

### 6.1 Krone – Generate Invoices

Aufgabe: Kandidaten sicher filtern und ausschließlich den zentralen `Krone_Invoice_Issuer` aufrufen. Kein Aufruf von `VikBooking::generateBookingInvoice()`, `generateCustomInvoice()`, nativen E-Rechnungstreibern oder globalem VikBooking-Rechnungszähler.

Mindestens zu konfigurierende Regeln:

- Trigger `checkin`, `checkout` oder Buchungsbestätigung;
- verpflichtendes Startdatum mit definierter Website-Zeitzone, um Rückwärtsausstellung zu verhindern;
- explizite Buchungsstatus-Allowlist;
- explizite Zahlungsstatus-/Abrechnungsfähigkeitsregel;
- Kanalfilter Direktbuchungen/OTA, wobei OTA niemals automatisch eine bestimmte Steuer- oder Empfängerbehandlung bedeutet;
- begrenzte maximale Kandidatenzahl pro Lauf und deterministische Fortsetzung;
- Dry-run ohne Nummer, Dokument oder Queueeintrag;
- Versandregel separat, mit Default „nicht automatisch einreihen“.

Duplikat- und Konfliktregeln:

- bereits vorhandenes Krone-Dokument derselben Buchungsrevision/Periode wird nicht erneut ausgestellt;
- Revision nach bestehender Ausstellung löst einen Korrekturprüffall statt einer Ersatzrechnung aus;
- vorhandener nativer VikBooking-Rechnungssatz zur Buchung führt zu protokolliertem `native_invoice_conflict`; kein Import, Überschreiben oder automatischer Ausgleich;
- parallele Cron-/Adminausführung wird vom zentralen Issuer je Idempotenzschlüssel und Buchungs-ID abgefangen.

Nach `issued` und verifizierter Archivintegrität kann eine ausdrücklich konfigurierte Versandregel genau einen Queueauftrag erzeugen. Das erfolgt getrennt und idempotent. Der Generate-Job selbst sendet keine E-Mail; ein Queuefehler ändert den ausgestellten Beleg nicht und muss wiederanlaufbar sein.

Zahlungsstatus, Abrechnungsfähigkeit und Buchungsstatus sind eigenständige Prädikate. Ihre Produktionswerte sind nicht aus dem nativen Cronjob abzuleiten und bleiben bis zu fachlicher Freigabe auf „keine Kandidaten“ bzw. blockiert. Steuerlich ungeklärte Fälle reservieren keine Nummer.

### 6.2 Krone – Send Invoices

Aufgabe: ausschließlich die Accounting-Manager-Versandqueue verarbeiten. Zulässig sind nur unverändert `issued`-Dokumente mit erfolgreicher Hash-/Größenprüfung, freigegebenem Empfänger und eindeutiger Versandfreigabe. Der Job besitzt keine Abhängigkeit von `#__vikbooking_invoices`, `emailed`, dem VikBooking-Nummernzähler oder nativen PDF-Pfaden.

Er darf insbesondere nicht aufrufen:

- `Krone_Invoice_Issuer` oder eine Draft-/Steuerberechnung;
- `VikBooking::generateBookingInvoice()` oder `generateCustomInvoice()`;
- `VikBooking::sendBookingInvoice()` oder nativen Resend-Controller.

Idempotenz und Lease verhindern doppelte Verarbeitung; ein klarer Transportfehler wird nach festgelegter Policy wiederholbar, ein unklarer Ausgang wird `unknown` und nicht automatisch erneut gesendet. Testmodus ist durch lokale Mail-Catcher-Allowlist zu erzwingen. Beide Cronjob-Typen starten deaktiviert; Installation registriert Klassen, aber legt keinen aktiven oder veröffentlichten Job an.

## 7. Variantenvergleich

| Variante | Vorteile | Risiken / Ergebnis |
|---|---|---|
| Bestehenden „Invoices - Generator“ weiterverwenden | Bereits vorhandene VikBooking-Oberfläche und Kandidatenfilter. | Erzeugt erst native Rechnung; Testmodus sendet nicht; vorhandene Rechnungen werden ausgeschlossen; `skipotas` optional; globaler Nummernzähler; kein Krone-PDF-Anhang. **Nicht geeignet.** |
| `sendBookingInvoice()` direkt verwenden | Vorhandene Mailvorlage und native Bedienwege. | Native Tabelle/Pfad vorausgesetzt; falsche/unbewiesene Attachment-Argumentfolge; Returnwert wird ignoriert und `emailed` trotzdem gesetzt; kein Krone-Versandstatus. **Nicht geeignet.** |
| Eigener VikBooking-Cronjob-Typ im Plugin | Native Cron-Job-Factory-Erweiterung; Core bleibt unverändert; getrennte Kandidatenauswahl und Service-Logik möglich. | Registrierung, Version und tatsächliche Ausführungsumgebung müssen lokal validiert werden. **Empfohlen für geplante Stapelläufe.** |
| Nur WP-Cron-Callback im Accounting-Manager | Kein zusätzlicher VikBooking-Crontyp nötig. | Verliert VikBooking-Cronjob-Konfiguration/Logs; WP-Cron kann deaktiviert oder unzuverlässig sein; kann automatische Ausführung unerwartet aktivieren. **Nicht bevorzugt.** |
| Manueller Versand allein | Einfacher, gut kontrollierbarer Pilotbetrieb. | Keine Stapelautomatik; trotzdem Versandstatus, Locking, Wiederanlauf und sicherer Mailer nötig. **Geeignet als erste lokale UX/Teststufe, nicht als Ersatz für Versandarchitektur.** |

## 8. Empfohlener technischer Ablauf

1. Ein explizit ausgewähltes `issued`-Dokument wird in der Adminoberfläche zum Versand vorgemerkt oder vom eigenen Cronjob aus einer freigegebenen Queue gelesen.
2. Der Versanddienst beansprucht Auftrag und Idempotenzschlüssel atomar.
3. Er prüft Status, Freigaben, Empfänger, privaten Pfad, PDF-Signatur, Bytezahl und SHA-256.
4. Er baut Betreff/Text aus freigegebenem Inhalt und verwendet das unveränderliche archivierte PDF.
5. Der Mailer erhält die Attachment-Liste explizit an der korrekten API-Position.
6. Transportantwort wird als `accepted_by_mailer`, `failed` oder `unknown` mit eigenem Versuchseintrag gespeichert; sie ändert niemals den Beleg-Ausstellungsstatus.
7. Ein erneuter Versuch erfolgt ausschließlich bei eindeutigem Fehler und nach Retry-Regel. Ein unklarer Ausgang wird nicht automatisch wiederholt.
8. Jede Aktion wird mit Zeit, Actor, Dokument, Empfänger-Snapshot und relevanten Integritätswerten auditiert.

Der native VikBooking-Generator, native Rechnungsnummernzähler, native `emailed`-Felder, nativer Resend-Controller und E-Rechnungstreiber sind keine Abhängigkeiten dieses Ablaufes.

## 9. Lokale Verifikation vor Implementierung

Nur synthetische Testdaten und lokaler Mail-Catcher:

1. Version 1.8.23 und Plugin-Hash/Quellstand dokumentieren.
2. WP-Cron, Channel Manager, Zahlungs- und E-Rechnungstreiber sowie externe Mailtransporte vor dem Test sicher deaktivieren und dies anhand wirksamer Konfiguration prüfen.
3. Beide nicht veröffentlichten Test-Crontypen aus einem Plugin-Include-Pfad registrieren; Generator dry-run und Versand mit leerer Queue dispatchen, ohne Issuer/Maileraufruf.
4. `sendMail()` isoliert mit synthetischem PDF über den lokalen Mail-Catcher aufrufen; Attachmentname, Bytes/Hash, HTML-Flag, Rückgabewert und Mailerlogs prüfen.
5. Native `sendBookingInvoice()` nicht an eine externe Adresse richten. Optional in einem isolierten lokalen Mail-Catcher prüfen, ob der tatsächlich installierte Versandaufruf das PDF anhängt und ob `emailed` auch bei einem eindeutigen lokalen Fehler gesetzt wird.
6. Doppelte und parallele Queueausführung sowie Fehler, Abbruch und unbekannten Ausgang gegen den vorgeschlagenen Statusautomaten prüfen.
7. Generator mit Startdatum, allen Triggern, Status-/Zahlungs-/Kanalfiltern, Batchlimit und native/Krone-Duplikatfällen testen; Sicherstellen, dass `invoiceinum`, native Rechnungsdatensätze und bestehende VikBooking-PDFs unverändert bleiben.
8. Versandregel deaktiviert/aktiviert testen: keine Queue im ersten Fall; im zweiten genau ein Auftrag erst nach `issued` und Integritätsprüfung. Send-Job darf keine Ausstellung ausführen.

Ein erfolgreicher lokaler Test ist kein Nachweis für externe Zustellung und erteilt keine Produktionsfreigabe.

## 10. Konsequenz für Phase 3b

Die Analyse bestätigt, dass Phase 3b nicht durch bloßes Aktivieren oder Umkonfigurieren des nativen „Invoices - Generator“-Jobs umgesetzt werden sollte. Erforderlich sind die zwei getrennten Typen **Krone – Generate Invoices** und **Krone – Send Invoices**: der erste ruft nur den zentralen Issuer auf, der zweite nur den Versanddienst. Die technische Umsetzung muss Versandstatus, sicheren Maileraufruf, private Archiv-PDFs, Idempotenz, Parallelitätsschutz, Kandidatenfilter und manuellen Umgang mit unklarem Versandresultat enthalten. Beide Typen sind über den VikBooking-Factory-Hook grundsätzlich integrierbar; bei sämtlichen Tests und bei Migration bleiben sie deaktiviert.

Steuerliche Freigaben, Startdatum/Trigger, Zahlungs- und OTA-Regeln, Inhalt/Empfänger der E-Mail sowie produktive Betriebsart bleiben offene Voraussetzungen. Bis dahin bleiben automatische Rechnungsausstellung, Produktivnummern, externer Versand und DATEV ausdrücklich gesperrt.

## Nachtrag – Phase 3b.4 lokale Verifikation

Die freigegebene Phase 3b.4 ergänzt die oben beschriebene Analyse, ohne ihre Produktionsgrenzen zu ändern:

- In VikBooking 1.8.23 triggert die Factory das Ereignis `onCreateCronJobsFactoryVikBooking`. Der installierte WordPress-Dispatcher mappt es auf den WordPress-Hook `vikbooking_create_cron_jobs_factory`; nur dieser gemappte Hook macht die Plugin-Erweiterung im WordPress-Betrieb wirksam.
- Die lokale Factory listet beide Plugin-Typen. Native Parameterformulare und Parameter-Roundtrip wurden über VikBookings Renderer und Datenmodell geprüft.
- Beide Dispatcher wurden mit unveröffentlichten temporären Datensätzen getestet; acht parallele Generator-Dry-Runs sowie Versand-Dry-Run und Send-Lauf mit leerer Queue waren erfolgreich. Alle temporären Instanzen wurden entfernt.
- Eine nichtleere Queue wurde nicht durch den nativen Send-Cronjob dispatcht. Der zentrale Versanddienst wurde separat in der Phase-3b.2-Mailpit-Regression getestet. Echte Cronaktivierung bleibt aus.

Die Implementierungsdetails und nicht ausgeführten Prüfungen sind in [PHASE-3B4-REPORT.md](./PHASE-3B4-REPORT.md) und [PHASE-3B4-TESTS.md](./PHASE-3B4-TESTS.md) festgehalten. Sämtliche offenen fachlichen Regeln und produktiven Sicherheitsgrenzen bleiben bestehen.
