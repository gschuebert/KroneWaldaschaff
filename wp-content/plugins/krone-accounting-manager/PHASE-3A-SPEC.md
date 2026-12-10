# Krone Accounting Manager · Phase 3a – technische Spezifikation

## 1. Zweck, Freigabegrenze und Abnahmekriterium

Diese Spezifikation beschreibt die technische Implementierung von Phase 3a. Sie ersetzt keine steuerliche Prüfung. Nicht bestätigte Steuerfälle bleiben blockiert. Produktive Bereitstellung ist nicht Teil dieser Spezifikation.

Phase 3a erfüllt:

- PDF-Ausgabe ausschließlich aus dem zentralen, centgenauen `Krone_Accounting_Draft`-Ergebnis.
- Beibehaltung des bestehenden Krone-Rechnungsdesigns.
- parallelitätsfeste, einmalige Rechnungsnummernvergabe;
- doppelsichere Belegfestschreibung;
- unveränderliche Original-PDFs und Integritätsprüfung;
- Administration zur Anzeige, Prüfung und Freigabe des Downloads;
- eindeutige Zuordnung zur VikBooking-Reservierung;
- keine gleichzeitige Nutzung eines nativen VikBooking-Rechnungsausstellungswegs;
- kontrollierter Wiederanlauf nach PDF-, Datenbank- oder Archivfehlern;
- Datenmodell für spätere Korrekturbelege und DATEV-Exporte.

## 2. Quellcode-Nachweis der VikBooking-Schnittstellen

Die nachstehenden Aussagen sind aus dem lokalen VikBooking 1.8.23 geprüft:

- Der native Buchungsrechnungsweg beginnt in `VikBooking::generateBookingInvoice()` in `site/helpers/lib.vikbooking.php:10923`.
- Diese Methode vergibt bei fehlender Nummer zunächst `getNextInvoiceNumber()` und schreibt vor dem PDF-Lauf einen Datensatz in `#__vikbooking_invoices`.
- Der aktuelle PDF-Dateiname ist bei Buchungsrechnungen `<Buchungs-ID>_<OTA-ID oder SID>.pdf`.
- Der native Generator löst anschließend E-Rechnungstreiber und PDF-Ausgabe aus. Der Beleg kann daher Datenbankeinträge erzeugen, bevor der PDF- oder Treiberpfad vollständig erfolgreich ist.
- `generateCustomInvoice()` in `site/helpers/lib.vikbooking.php:11276` akzeptiert ausschließlich einen manuellen Rechnungsdatensatz mit `idorder < 0`, lädt `rawcont.rows` und nutzt anschließend TCPDF. Dieser Pfad darf nicht für Originalbelege von Krone-Phase-3a benutzt werden.
- Die VikBooking-Basisversion 1.8.23 bietet keinen nachgewiesenen Slot, der ein bereits festgeschriebenes Krone-Zentralmodell unverändert in den Buchungsrechnungs-PDF übernimmt. Der bestehende Parser berechnet in Phase-1b-Fällen teilweise andere Netto-/Steuerwerte.
- Der Buchungsrechnungs-PDF-Weg darf deshalb in Phase 3a nicht parallel aufgerufen werden. Die Krone-Ausgabe erhält einen eigenen, extern nicht adressierbaren Ausstellungsdienst.
- Die PDF-Bibliothek TCPDF liegt in `site/helpers/tcpdf/tcpdf.php`; ihre native Nutzung für einen selbst kontrollierten Adapter ist verifiziert.
- Die operative VikBooking-Inventartabelle ist `#__vikbooking_invoices` mit Primärschlüssel `id`. Die lokale Tabelle ist `ntwc_vikbooking_invoices` und hat das bestehende Schema `id, number, file_name, idorder, idcustomer, created_on, for_date, emailed, emailed_to, rawcont`.
- VikBooking-Zimmer stehen in `#__vikbooking_ordersrooms`; die Reservierung in `#__vikbooking_orders`. Eine Änderung dieser Tabellen und des VikBooking-Cores ist nicht vorgesehen.

## 3. Datenbankdesign

### 3.1 Tabelle `{$wpdb->prefix}krone_invoice_documents`

Hält genau einen aktuellen Originalbeleg je Ausstellungsvorgang und spätere Belegtypen.

| Feld | Typ | Pflicht | Bedeutung |
|---|---|---:|---|
| id | bigint unsigned, AUTO_INCREMENT | ja | Interner Dokumentdatensatz |
| booking_id | bigint unsigned | ja | VikBooking-Reservierung `orders.id` |
| booking_revision | varchar(64) | ja | Fingerabdruck der operativen Buchungsrevision |
| document_type | varchar(16) | ja | `invoice` oder später `credit` |
| status | varchar(16) | ja | siehe Statusmodell |
| invoice_number | varchar(64) | ja, einmalig | Vollständige Test-/Produktivnummer |
| invoice_number_prefix | varchar(32) | ja | z. B. lokaler Testnummernkreis |
| invoice_number_value | bigint unsigned | ja | numerischer Anteil |
| issue_date | date | ja | Ausstellungsdatum |
| service_from | date | ja | erster Leistungs-/Leistungsbeginn |
| service_to | date | ja | letzter Leistungs-/Leistungsende |
| currency | char(3) | ja | Rechnungswährung |
| rule_version | varchar(40) | ja | freigegebene Aufteilungsregel |
| rule_valid_from | date | ja | Wirksamkeit der Regel |
| original_gross_cents | bigint unsigned | ja | Gesamtbrutto Eingang |
| net_cents | bigint unsigned | ja | Gesamt netto |
| tax_cents | bigint unsigned | ja | Gesamtsteuer |
| booking_gross_cents | bigint unsigned | ja | Gegenprüfung gegen VikBooking |
| customer_snapshot | longtext | ja | JSON, unverändert festgeschrieben |
| draft_snapshot | longtext | ja | vollständiger bestätigter Entwurf |
| positions_snapshot | longtext | ja | unveränderte JSON-Positionsliste |
| tax_snapshot | longtext | ja | unveränderte Steuergruppenliste |
| pdf_relative_path | varchar(255) | nein | Pfad unterhalb des privaten Archivwurzelverzeichnisses |
| pdf_sha256 | char(64) | nein | SHA-256 des finalen PDFs |
| pdf_bytes | bigint unsigned | nein | endgültige Dateigröße |
| pdf_generated_at | datetime | nein | UTC-Zeitpunkt der finalen Datei |
| original_document_id | bigint unsigned | nein | Korrekturbezug auf Original |
| failure_code | varchar(64) | nein | letzter kontrollierter Fehler |
| failure_message | text | nein | diagnostischer Fehlertext |
| attempt_count | unsigned int | ja, default 0 | Wiederanläufe |
| created_by | bigint unsigned | ja | WordPress-Admin-ID |
| created_at | datetime | ja | UTC |
| finalized_at | datetime | nein | UTC |
| updated_at | datetime | ja | UTC |

Indizes:

- UNIQUE `(booking_id, document_type, status?)` wird nicht verwendet, da Status und Korrekturbezug Variationen erlauben.
- UNIQUE `(booking_id, document_type, original_document_id)` für exakt einen Originalbeleg je Reservierung; für Korrekturen wird das Original-ID-Feld gesetzt.
- UNIQUE `invoice_number`.
- UNIQUE `(invoice_number_prefix, invoice_number_value)`.
- INDEX `(booking_id, status)`.
- INDEX `(status, created_at)`.
- INDEX `(original_document_id)`.
- FOREIGN KEY-artige Prüfungen nur auf Anwendungsebene, da WordPress-Optionen/WPDB kein zuverlässiges FK-Verhalten über VikBooking-Tabellen garantieren.

Constraint: `document_type='invoice'` erfordert `original_document_id IS NULL`; `credit` erfordert eine vorhandene Original-ID. Vor dem Einfügen prüft die Anwendung, ob der Originalbeleg status `issued` hat.

### 3.2 Tabelle `{$wpdb->prefix}krone_invoice_positions`

Normalisierte, unveränderliche Ausgabezeilen.

Felder: `id`, `document_id`, `position_index`, `room_id`, `kind`, `name`, `gross_cents`, `net_cents`, `tax_cents`, `tax_rate_basis_points`, `tax_id` optional.

Eindeutig: `(document_id, position_index)`. Fremdschlüssel nur transaktional anwendungsseitig. Keine UPDATE-Funktion für `issued` oder `archived`.

### 3.3 Tabelle `{$wpdb->prefix}krone_invoice_tax_groups`

Felder: `id`, `document_id`, `tax_rate_basis_points`, `net_cents`, `tax_cents`, `gross_cents`.

Eindeutig: `(document_id, tax_rate_basis_points)`. SUMME muss Nettosumme, Steuersumme und Bruttosumme des Dokuments ergeben.

### 3.4 Tabelle `{$wpdb->prefix}krone_invoice_integrity_events`

Felder: `id`, `document_id`, `event_type`, `checked_at`, `stored_sha256`, `calculated_sha256`, `stored_bytes`, `calculated_bytes`, `result`, `details`, `checked_by`.

Einträge sind nur append-only. Es gibt keine Methode zum Löschen oder Ändern vorhandener Integritätsereignisse.

### 3.5 Tabelle `{$wpdb->prefix}krone_invoice_number_counter`

Felder: `prefix` PRIMARY KEY, `last_value` unsigned bigint, `updated_at`.

Der Produktivnummernkreis darf nicht mit dem lokalen Testprefix gemischt werden. Der lokale Prefix wird ausschließlich per Konstante oder separater Option gesetzt und muss bei jedem Request sowohl Prefix als auch Umgebung prüfen.

### 3.6 Tabelle `{$wpdb->prefix}krone_invoice_audit`

Append-only Ereignisse für `created`, `number_assigned`, `render_started`, `rendered`, `archive_commit_started`, `issued`, `integrity_ok`, `integrity_failed`, `download`, `failed`, `retry`, `lock_timeout`, `blocked`.

## 4. Klassen und Verantwortlichkeiten

### Neue oder zu erweiternde Klassen

- `Krone_Accounting_Draft`: unverändert als einzige Centberechnung. Keine PDF-, Datei- oder Nummernlogik.
- `Krone_Accounting_Booking_Draft`: erweitert um einen festschreibbaren Revisionsfingerabdruck und `booking_gross_cents`.
- `Krone_Accounting_Booking_Revision`: liest Reservierung und Zimmer erneut unmittelbar vor jeder Ausstellung und vergleicht sie mit dem Entwurf.
- `Krone_Accounting_Issue_Spec`: prüft Blocker, Steuerstatus, Revisionsänderungen, Betrag, Währung und Regelstand.
- `Krone_Invoice_Number_Service`: atomar reserviert genau eine Nummer für einen konfigurierten Prefix.
- `Krone_Invoice_Document_Repository`: DB-Zugriff und Zustandsübergänge.
- `Krone_Invoice_Pdf_Renderer`: erzeugt ausschließlich aus unveränderlichem Dokument-Snapshot; verwendet VikBooking-TCPDF und Unicode-font only als Bibliotheksabhängigkeit.
- `Krone_Invoice_Archive`: schreibt temporär und final, schützt Dateiname und Verzeichnis, prüft SHA-256 und Größe.
- `Krone_Invoice_Issuer`: Orchestrator für Snapshot, Nummer, PDF, Commit und Audit.
- `Krone_Invoice_Integrity_Service`: prüft Datei, Größe, SHA-256 und DB-Snapshot.
- `Krone_Invoice_Admin`: Ansicht, Statusfilter, Integritätsprüfung, sicherer Download, Blockeranzeige.
- `Krone_Invoice_Restoration_Service`: Wiederanlauf für status `failed` oder `rendered_pending_archive`, ohne neue Nummer oder PDF-Ersetzung.

Keine Klasse darf direkt VikBooking-Zahlungsdaten ändern oder den Channel Manager aufrufen.

## 5. Statusmodell

Zugelassene Zustände:

1. `draft_validated`: Entwurf fachlich bestätigt, noch keine Nummer oder Datei.
2. `number_reserved`: Nummer reserviert, Transaktion nicht abgeschlossen.
3. `rendered_pending_archive`: PDF vollständig temporär erzeugt.
4. `failed`: kontrollierter Fehler; Wiederanlauf möglich.
5. `issued`: Datenbank, PDF und Integritätsprüfung vollständig abgeschlossen.
6. `void_pending` und `voided`: ausschließlich für spätere, steuerlich freigegebene Stornofälle. Original-PDF bleibt erhalten.

Zulässige Übergänge:

- `draft_validated -> number_reserved -> rendered_pending_archive -> issued`
- `draft_validated -> failed`
- `number_reserved -> failed`
- `rendered_pending_archive -> failed`
- `failed -> number_reserved` nur für eine nicht reservierte Nummer und nur über `retry`; sonst `failed -> rendered_pending_archive` für denselben Snapshot ohne neue Nummer.
- `issued -> void_pending -> voided` nur über freigegebenen Korrekturpfad.

Ein `issued`-Datensatz ist schreibgeschützt. Keine Methode darf seine Positionen, Steuergruppen, Nummer, Dateipfad oder PDF-Datei ändern. Nachträgliche Buchungsänderungen erzeugen ein neues Dokument, nie eine Ersetzung.

## 6. Transaktionen und Parallelität

### 6.1 Datenbanktransaktion

Der Ausstellungsvorgang verwendet eine WordPress-DB-Transaktion:

1. `SELECT ... FOR UPDATE` auf der Reservierungssperre in der Krone-Dokumenttabelle bzw. eine dedizierte Sperrtabelle.
2. Prüfung auf bestehenden Originalbeleg.
3. Rebuild und vollständige Sperrprüfung des Entwurfs.
4. Nummerncounter mit `SELECT ... FOR UPDATE` und Inkrement.
5. Insert des Dokuments und aller Positionen/Steuergruppen.
6. `COMMIT`.

Die Reservierungssperre verhindert parallele Ausstellungen derselben Buchung unabhängig davon, ob der zweite Request vor oder nach der Nummernreservierung kommt.

Der Nummerncounter wird in einer eigenen kurzen Transaktion aktualisiert. Das Ergebnis ist eine reservierte Nummer, nicht ein nachträgliches PDF-Attribut. Bei PDF- oder Archivfehler bleibt ein klarer `failed`-Datensatz mit derselben reservierten Nummer bestehen. Ein Wiederanlauf darf diese Nummer nicht neu belegen.

Für MariaDB/InnoDB gilt: keine unsicheren `MAX(number)+1`-Berechnungen und keine eindeutige Nummernlogik außerhalb des Counters.

### 6.2 Paralleltests

Der Test erzeugt mindestens 20 gleichzeitige Requests für dieselbe Buchung. Akzeptanz: genau ein `issued`-Dokument, keine Nummernduplikate, keine verwaiste Datei.

## 7. Rechnungsnummernvergabe

- Vorschlag: `<TESTPREFIX>-<8-stelliger laufender Wert>` lokal, `KRONE-<laufend>` produktiv erst nach separater steuerlicher Freigabe.
- Prefix und Laufwert werden konfigurierbar und unter einer separaten lokalen Testoption verwaltet.
- Keine VikBooking-Native Nummernroutine darf ausgeführt werden.
- Kein Prefix darf unbeabsichtigt in einen Produktivnummernkreis wechseln.
- Die lokale Konfiguration setzt eine Pflichtkonstante `KRONE_ACCOUNTING_TEST_NUMBER_PREFIX` mit synthetischem Präfix, z. B. `TST-2026`.
- Produktive Ausstellung ist technisch gesperrt, solange `wp_get_environment_type() !== 'production'` nicht freigegeben ist. Für Phase 3a ist ausdrücklich nur `local` erlaubt.
- Nummernformat und Länge werden vor Reservierung regex-geprüft und gegen `invoice_number` validiert.

## 8. PDF-Erstellung

### 8.1 Eingabekontrolle

PDF-Daten werden nur aus:

- einem status `draft_validated` oder einem wiederanlaufbaren `failed`-Snapshot,
- unveränderten Centfeldern,
- einem bestätigten Regelstand,
- der VikBooking-Kunden-/Reservierungsübersicht,
- einem kontrollierten lokalen Logo und kontrollierten Design-Ressourcen

übergeben. Kein PDF erhält Rohdaten, die direkt nachträglich neu kalkulieren.

### 8.2 Rendering

- Datei: eigenes HTML-Template und eigenständiger TCPDF-Adapter.
- Keine VikBooking-`elaborateBookingDetails()`-Methode.
- Kein Aufruf von `generateBookingInvoice()` oder `generateCustomInvoice()`.
- Keine E-Rechnungstreiber.
- Keine Überschreibung durch `onBeforeGenerateInvoiceVikBooking`.
- Keine PDF-Neuerzeugung bei Wiederholung. Die bestehende `issued`-PDF wird unverändert zurückgeliefert.
- Währungssymbol, Datum, Sprache und Steuerübersicht kommen aus dem Snapshot, nicht aus der aktuellen Buchungsansicht.

### 8.3 Archivierung

Privater Archivwurzel: `wp-content/uploads/krone-invoices/` oder außerhalb des öffentlichen Webroots, falls verfügbar. Für Phase 3a muss der Pfad nicht web-public sein.

Dateiname: `<prefix>-<number>-<SHA256Prefix>.pdf` oder UUID-basierter Name. Der dokumentierte Dateiname darf keine Buchungs-ID oder Kundendaten preisgeben.

- Erzeugen in temporärem Verzeichnis auf demselben Dateisystem.
- Datei mit exklusivem `fopen(..., 'xb')` oder äquivalentem sicheren Dateiprimitiv.
- `fflush`, `fsync` falls verfügbar, `fclose`.
- Prüfen der eigenen Datei auf Bytes, PDF-Header und SHA-256.
- Atomar nach finalem Pfad verschieben/umbenennen.
- Danach DB-Status erst auf `issued` setzen.
- Bei Fehler temporäre Datei löschen und Datensatz in `failed` belassen.

Das PDF darf nur über die Admin-Funktion mit Capability und Nonce ausgeliefert werden. Keine URL im Upload-Verzeichnis.

## 9. Integrität

Vor jedem Download:

1. Dokument status `issued` prüfen.
2. Pfad innerhalb des definierten Archivwurzelverzeichnisses prüfen.
3. Datei existieren und regulär sein.
4. Größe exakt und SHA-256 exakt vergleichen.
5. PDF-Struktur mindestens über `%PDF-` und EOF-Marker prüfen.
6. Integritätssnapshot append-only protokollieren.

Bei Abweichung: Download wird verweigert, Status bleibt `issued`, Fehler wird auditierbar protokolliert und in der Administration rot hervorgehoben.

## 10. Administration

Unter `Krone Accounting` werden mindestens bereitgestellt:

- filterbare Belegliste nach Reservierungs-ID, Nummer, Status, Datum und PDF-Integrität;
- Detailansicht mit Buchungs-ID, Revision, Regelversion, Positionen, Steuergruppen, Nummer, Status und Hash;
- kontrollierte „Ausstellen“-Aktion;
- „Wiederholen“-Aktion nur bei `failed` und nur für denselben Snapshot;
- „Integrität prüfen“-Aktion;
- „PDF herunterladen“-Aktion mit Nonce, Capability und Integritätsprüfung;
- keine Editierfelder für ausgestellte Positionen oder Nummern;
- Bestätigung vor erster Ausstellung und keine Ausstellungsaktion für nicht freigegebenen Regel-/Steuerstand;
- lokaler Testnummern-Prefix deutlich im UI sichtbar.

## 11. Sicherheitskonzept

- Capability `manage_options` für Verwaltung und Ausstellung.
- Admin-Aktionsnonce und Server-Capabilityprüfung.
- Keine öffentliche POST-/GET-Ausstellungsroute.
- WP-Cron für Ausstellung standardmäßig deaktiviert.
- `DISABLE_WP_CRON=true` in der lokalen Umgebung; Channel-/Payment-Cronjobs dürfen nicht laufen.
- Keine Änderung des VikBooking-Cores, Channel Managers oder Breakfast Managers.
- Channel Manager und Stripe bleiben lokal deaktiviert.
- Keine Buchungs-, Kunden- oder Rechnungs-PDF-Ausgabe an externe Systeme.
- Kein E-Mail-, SMS- oder Zahlungsaufruf in der Issuer-Klasse.
- Archivpfad außerhalb des direkten Webzugangs.
- Dateinamen nur aus sicheren Zeichen und Hash; keine Kundendaten im Pfad.
- JSON-Snapshot mit Deep-Validation vor JSON-Einfügen.
- SQL nur über `$wpdb->prepare()` oder vorbereitete Parameter.
- `WP_DEBUG` darf in Produktion nicht Bild-/PDF-Rohdaten ausgeben.
- Kein `unlink()` eines bestehenden `issued`-PDFs.

## 12. VikBooking-Integration

Erlaubt:

- lesende Abfrage von Buchungs-ID, Kunden-ID, Zimmer, Tarif, Zeitraum und Gesamtbruttowert;
- bestehende gemeinsame Frühstückserkennung über `Krone_Breakfast_Recognition`;
- TCPDF-Bibliothek als lokaler Rendering-Treiber;
- neue Krone-Tabelle für Dokumente, die nicht in VikBooking-`orders` oder VikBooking-`invoices` geschrieben wird.

Nicht erlaubt:

- Änderungen an `vikbooking_invoices` für den Originalbeleg;
- Aufruf von `generateBookingInvoice()` oder `generateCustomInvoice()`;
- Registrierung eines neuen VikBooking-E-Rechnungs-Treibers;
- Änderung des VikBooking-Einvoicing-Cores;
- Änderung von Channel-/Payment-/Breakfast-Code;
- Schreiben von Zahlungs-, Buchungs-, Zimmer- oder OTA-Feldern;
- Verwendung des nativen Rechnungsgenerators als automatisierte Alternative.

## 13. Fehlerbehandlung und Wiederanlauf

Fehlerklassen:

- `blocked_unconfirmed_tax`: nicht bestätigte Regel oder Steuerfall.
- `booking_revision_changed`: Reservierung änderte sich nach Vorschau.
- `gross_mismatch`: operativer Gesamtwert entspricht nicht dem Entwurf.
- `duplicate_document`: eine Originalausgabe existiert bereits.
- `number_counter_locked`: Timeout der Nummernsperre.
- `pdf_render_failed`: TCPDF oder Templatefehler.
- `archive_write_failed`: keine Schreibrechte/Media-/Filesystemfehler.
- `integrity_failed`: Hash oder Größe stimmen nicht.
- `database_commit_failed`: kein issued Status.
- `pdf_template_missing` oder `logo_missing`.

Jeder Fehler protokolliert Audit-ID, Buchungs-ID, Revision, Nummer falls reserviert, Code und UTC-Zeit. Kundendaten werden nicht als Fehlertext gespeichert.

Wiederanlauf:

- bestehendes `failed`-Dokument wird geladen;
- Nummer wird nur übernommen, wenn bereits reserviert;
- Snapshots dürfen nicht neu berechnet werden;
- gleiche Positionen und Steuerbeträge müssen erneut geprüft werden;
- temporäre PDFs werden geleert;
- eine erfolgreiche Datei wird exakt einmal finalisiert;
- bei vorhandenem finalen Dokument wird kein neues Rendering erzeugt, sondern Integrität geprüft.

## 14. Testmatrix

Automatisiert in separater lokaler Datenbank und mit lokaler Testnummernkonfiguration:

| Nr. | Fall | Soll |
|---|---|---|
| T01 | Einzelzimmer, 1 Person, Frühstück inkludiert | 70,00 EUR, 65,14 net, 4,86 tax, 7 %/19 % laut zentralem Modell |
| T02 | Doppelzimmer, 2 Personen | zentrale Aufteilung, keine Leerstelle, beide Personen Frühstück |
| T03 | Mehrere Nächte | Komponenten proportional je Nächten, Gesamtbrutto unverändert |
| T04 | Mehrzimmerbuchung | Räume eindeutig zugeordnet, Summen stimmen je Satz und Position |
| T05 | Buchung ohne Frühstück | keine Frühstückskomponente, kein zusätzlicher Blocker |
| T06 | zusätzliche Leistung Parkplatz | separate Position 19 %, keine Frühstücksdubletten |
| T07 | Wiederholung | dieselbe Nummer und dieselbe PDF-Datei, kein neuer Datensatz |
| T08 | parallele Ausstellung | exakt ein issued Dokument und eine Nummer |
| T09 | nachträgliche Buchungsänderung | neuer Revisionsfingerabdruck, Blocker oder separate Neu-Ausgabe je Freigabe |
| T10 | OTA/Booking.com simuliert | Kanal identisch verarbeitet, keine externe Synchronisation |
| T11 | fehlgeschlagenes PDF | status failed, Nummer reserviert, kein issued, Wiederanlauf möglich |
| T12 | fehlendes Archivverzeichnis | failed + kontrollierte Meldung, kein Fremdpfad |
| T13 | Integritätsänderung | Download blockiert, Integrity-Event failure |
| T14 | Gutscheine/Rabatte/Erstattungen | unbestätigte Steuerfälle blockiert |
| T15 | Paket/Split Stay/Fremdwährung/Kinderniedrigkeit | blockiert, kein failed-oder-issued-Status |
| T16 | unbegründeter Steuerdeckel | blockiert |
| T17 | unbekannte Frühstückserkennung | blockiert |
| T18 | Regelwechsel zwischen Vorschau und Ausgabe | blockiert oder Rebuild nach expliziter neuer Freigabe |
| T19 | Korrekturbezug | credit erfordert issued Original und eigene Nummer |
| T20 | PDF-Textvergleich | PDF enthält exakt zentrale Netto-/Steuer-/Bruttowerte |

Zusätzlich:

- PDF-Hash nach zweimaliger Ausgabe ist bei unveränderter Wiederholung identisch.
- PDF enthält keine operativen Änderungen nach einer späteren Buchungsänderung.
- Keine native VikBooking-Rechnungstabelle wird von Phase 3a verändert.
- Keine Channel-/Payment-/Mail-/SMS-Cronjobs laufen.

## 15. Abnahmekriterien

Abnahme ist nur gegeben, wenn:

- alle produktiven Codepfade ausschließlich auf lokalem Environment ausführbar sind;
- alle nicht bestätigten Steuerfälle status `blocked` haben;
- PDF-Positionen und Steuergruppen Zentbeträge 1:1 aus dem zentralen Modell übernehmen;
- Einzel- und Mehrzimmerfälle in integritätsgeprüften PDFs funktionieren;
- Wiederholungen keine Datei und keine Nummer duplizieren;
- Parallelität keine Nummernduplikate erzeugt;
- Datei-Hashes reproduzierbar und unverändert sind;
- Änderungen an der Buchung kein Original ändern;
- Archiv-, Integritäts- und Auditdaten vorhanden sind;
- Native Rechnungsgeneratoren nicht aufgerufen werden;
- keine externen Systeme kontaktiert werden;
- mehrere tatsächlich erzeugte PDFs mit Testnummern vorliegen;
- Soll-/Ist-Integrationsbericht vollständig ist;
- keine offenen sicherheitskritischen Punkte verbleiben;
- Phase 3b erst nach schriftlicher Steuerfreigabe vorgeschlagen wird.

## 16. Implementierungsreihenfolge für die Freigabe

Die Implementierung darf erst nach gesonderter Freigabe starten und soll in dieser Reihenfolge erfolgen:

1. Migrationstabellen und Constraints.
2. Repository-, Audit- und Sperrschichten.
3. Nummernservice.
4. Issue-Spezifikationsprüfung.
5. PDF-Renderer und Template.
6. Archivierung und Integritätsprüfung.
7. Orchestrator und Wiederanlauf.
8. Admin-Anzeige und sicheren Download.
9. Integrationstests und PDF-Erzeugung.
10. Implementierungs- und Abnahmedokumentation.

## 17. Noch offene Punkte vor Implementierung

- Endgültiges offizielles Rechnungslogo und Bild-/Layout-Ressourcen.
- Rechnungs- und Absenderanschrift des Hotels.
- Steuerliche Festlegung zu Gutschein, Rabatt, Erstattung und Anzahlung.
- Steuerliche Behandlung von Kindern, Kurtaxe, Pfand und sonstigen Leistungen.
- Freigegebener lokaler Prefix; vorgeschlagener Wert `TST-2026`.
- Freigegebener Name des PDF-Designvorlagentyps.
- Gesetzliche Aufbewahrungs- und Löschregeln.
- Aussage, ob Korrekturbeleg in dieser Phase nur vorbereitet oder testweise erzeugt wird.
- Verbindung zu zukünftigen DATEV-Feldern bleibt offen und darf keine Ausstellung blockieren.
