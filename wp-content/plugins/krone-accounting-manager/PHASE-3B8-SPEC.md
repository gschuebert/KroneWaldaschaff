# Phase 3b.8 · Spezifikation der E-Mail-Vorlagen

Accounting Manager 0.3.11 · lokale Testfreigabe. Die zentrale Vorlagenverwaltung verwaltet Deutsch und Englisch für Rechnung, Stornorechnung, Ersatzrechnung, Anzahlungsrechnung und Schlussrechnung.

## Native Herkunft und Wiederverwendung

Die lokale VikBooking-Instanz 1 verwendet den Cronjob-Typ invoices_generator. Sie ist unveröffentlicht. Betreff und HTML liegen unter subject und tpl_text im JSON-Feld params der Tabelle vikbooking_cronjobs. Der lokale Betreff ist „Rechnung für deine Reservierung“. Das gespeicherte HTML zeigt das zentrierte Logo 16.png mit dem Titel „Hotel zur Krone“, Verdana, Trennlinien, „Sehr {anrede} {customer_name}“, Danksagung, Gruß und Kontaktblock. Die Datei liegt unter vikbooking/admin/resources/16.png und ist zugleich als sitelogo konfiguriert. Damit stand das lokale Original als Designreferenz zur Verfügung. Ein Export ist für diesen Stand entbehrlich.

VikBooking definiert visual_html mit Visual-, Modal- und Textmodus sowie Platzhalterbuttons in admin/cronjobs/invoices_generator.php. Seine Verarbeitung stellt live Buchungswerte zusammen und lädt bei vorhandener Buchungssprache Übersetzungen der Cronjob-Parameter. Der native Betreff wird separat durchgereicht. Das Salutation-Plugin verarbeitet den zusätzlichen Platzhalter anrede am Hook vikbooking_before_send_mail. Es sucht einen nativen PDF-Anhang in vikbooking_invoices und liest das konfigurierte Kundenfeld 15. Accounting Manager erzeugt eigene Archivbelege und nutzt für bestehende Belege ihre eingefrorenen Daten. Bei einer neuen Ausstellung kann er den bestehenden Anredeparser lesen und das Ergebnis zusammen mit Vorname, Nachname und VikBooking-Sprache einfrieren. Native Hooks, Cronjob-Parameter und externe Plugins werden dabei nicht verändert.

Krone übernimmt das lokale Logo, die Kopfgestaltung, Verdana mit Fallback, Trennlinie, Gruß und Kontaktinformationen. Die englische Vorlage übersetzt denselben Aufbau. Das Tabellenlayout verwendet Inline-CSS und CID für das eingebettete PNG. Der Editor basiert auf WordPress wp_editor mit visuellem Modus und HTML-Textmodus. Das Angebot eigener Vorlagen ist vom nativen Cronjob getrennt.

## Platzhalterreferenz

Platzhalter stehen in geschweiften Klammern. Im HTML sind sie nur im Text zulässig. Alle aufgeführten Texttokens dürfen in den Betreff, hotel_logo ausschließlich in den Text. HTML-Attribute, eigene Bilder und externe Ressourcen werden aus bearbeitbaren Nachrichtentexten entfernt. Der systemeigene Footer und das eingebettete Logo kommen aus dem gemeinsamen Layout. Bei einem fehlenden erforderlichen Wert meldet die Vorschau den konkreten Platzhalter. Bei leeren Kundennamen verwendet customer_name einen Firmennamen oder die neutrale Anrede Gast / Guest.

| Platzhalter | Bedeutung |
| --- | --- |
| {salutation} | Vollständige Anrede. Bei bestätigtem Herr oder Frau persönlich, sonst „Guten Tag …“ oder „Hello …“. |
| {anrede} | Kompatibler Anredefragmentwert, z. B. „geehrter Herr“. Für neue zweisprachige Vorlagen {salutation} bevorzugen. |
| {first_name}, {last_name} | Eingefrorener Vor- und Nachname. Historische Belege können diese getrennten Felder vermissen. |
| {customer_name}, {company_name} | Empfängername bzw. Firmenname aus dem Kundensnapshot. |
| {booking_id}, {invoice_number}, {issue_date} | Buchungs-ID, Rechnungsnummer und gespeichertes Rechnungsdatum. |
| {document_type} | Lokalisierte Belegbezeichnung. Ersatz wird über den Originalbezug unterschieden. |
| {checkin_date}, {checkout_date}, {rooms_booked}, {num_nights} | Eingefrorener Leistungsbeginn und -schluss, Zimmerbezeichnungen, Nächte. |
| {total} | Belegbrutto in der Belegwährung, lokalisiert formatiert. |
| {total_paid}, {remaining_balance} | Verfügbare eingefrorene Zahlungsangaben. Bei aktuellen Ersatz- und Schlussrechnungen aus dem Ausstellungsstand, bei Standardrechnungen soweit im ursprünglichen Entwurf beobachtet. |
| {hotel_name}, {hotel_address}, {hotel_phone}, {hotel_email} | Hotelname, Anschrift, Telefon und E-Mail der Krone. |
| {hotel_logo} | Eingebettetes Krone-Logo. Ohne diesen Platzhalter erscheint es im Kopf. |

Native booking_link, customer_pin, tot_adults, tot_children, tot_guests und bedingte Textregeln werden bewusst nicht übernommen. Sie erfordern Live-Daten, Zugangsinformationen oder eine separate Vorlagensprache. Die kompatiblen Namen total, total_paid und remaining_balance beziehen sich im Accounting-Kontext ausdrücklich auf den Beleg und seinen eingefrorenen Zahlungsstand. Unbekannte Tokens werden mit Fehler abgewiesen.

## Auswahllogik und Versand

Manuelle DE/EN-Auswahl hat Vorrang. Automatik liest die gespeicherte Kundensprache, danach die konfigurierbare Standardsprache. Ein gespeicherter Name beeinflusst die Sprachwahl nicht. Der Generator kann Automatik wählen und bleibt Queue-only. Legacy-Textoptionen dienen als Übergang für Standardrechnungen ohne zentrale Vorlage. „Standardvorlage wiederherstellen“ setzt das neue Krone-Layout für die gewählte Kombination wirksam zurück.

Vorschau und Einreihung teilen den Renderer. Der Versandauftrag friert Sprache, Empfänger, Absender, Betreff, HTML, Textvariante, Vorlagenversion, Logo und Anhangidentität mit Inhaltshash ein. Retry verwendet diesen Inhalt, sofern Hash und PDF übereinstimmen. Der bewusst bestätigte Neuversand rendert die aktuelle Vorlage. Vor 3b.8 eingereihte Jobs ohne Snapshot behalten die alte hashgebundene Inhaltsprüfung. An Mailpit gehen nur lokale TST-Sendungen an example.test.

Die Enthaltung von Zahlungsaufforderungen bei Storno, Nullsaldo oder Überzahlung ist Teil der Standardtexte. Ein zusätzlicher Wortlautfilter weist gängige direkte Aufforderungen und Erstattungsnennungen im relevanten Kontext ab. Freie redaktionelle Texte bleiben in der manuellen Vorschau zu prüfen.
