# Krone Accounting Manager · Phase 3b.6b · Fachliche und technische Spezifikation

**Stand:** 12. Dezember 2026

**Basis:** Accounting Manager 0.3.8, Commit 35eb526a, VikBooking 1.8.23

**Status:** Vorschlag zur Freigabe. Der lokale Vollstorno für unbezahlte synthetische Rechnungen ist Teilpaket **3b.6a**. Phase 3b.6 ist noch offen.

Diese Spezifikation führt sieben Geschäftsvorfälle aus. Eine spätere Implementierung beginnt erst nach Freigabe der jeweiligen Fallregeln. Phase 3b.7, 3b.8 sowie Phase 4 und 5 bleiben gesperrt.

## 1. Gemeinsamer Prozess

Alle sieben Fälle können denselben Prüf-, Freigabe-, Nummern-, Archiv- und Wiederanlaufprozess nutzen. Sie unterscheiden sich in der fachlichen Belegentscheidung und in der Erstellung des Ersatzentwurfs.

| Variante | Fälle | Ergebnis |
| --- | --- | --- |
| Vollstorno ohne Ersatz | 1, 2 | Exakte Gegenbuchung. Die Forderung entfällt unter der Annahme eines vollständig aufgehobenen Anspruchs. Bereits vereinnahmte Beträge bleiben bis zur gesonderten Klärung im Zahlungskonto sichtbar. |
| Vollstorno mit Ersatz und unveränderten Beträgen | 3 | Gegenbuchung und betragsgleiche Ersatzrechnung für denselben Leistungsempfänger. Für reine Anschriftsfehler wird ein eindeutig referenzierter Berichtigungsbeleg als fachliche Alternative empfohlen. |
| Vollstorno mit Ersatz und geänderten Beträgen | 4–7 | Gegenbuchung und Ersatzrechnung auf Grundlage der genehmigten Änderungen. Unveränderte Leistungen behalten ihre eingefrorenen Werte. Je nach Fall werden genehmigte Positionen ergänzt, entfernt oder betragsmäßig angepasst. |

Für eine reine Anschriftsberichtigung erlaubt § 31 Abs. 5 UStDV grundsätzlich die Übermittlung der berichtigten Angaben in einem eindeutig bezogenen Dokument. Ob dieser kürzere Pfad genügt oder Storno plus Ersatz gewünscht ist, bleibt eine Freigabeentscheidung. Ein Wechsel des tatsächlichen Leistungsempfängers ist ein eigener Prüffall. [§ 31 UStDV](https://www.gesetze-im-internet.de/ustdv_1980/__31.html) · [§ 14 UStG](https://www.gesetze-im-internet.de/ustg_1980/__14.html)

### Ablauf und Freigabe

1. **Antrag anlegen.** Ausgangspunkt ist die aktive ausgestellte Rechnung einer Belegkette. Antrag speichert Fallart, Pflichtgrund, Sachverhaltsnachweis, Antragsteller, Buchung und Dokument-ID. Bei Storno ohne Ersatz muss die vollständige Aufhebung des Anspruchs bestätigt sein. Bei Ersatz werden die Änderungen je Adresse oder Position dokumentiert.
2. **Vorschau erzeugen.** Sie zeigt Original und Gegenbuchung pro Steuersatz, gegebenenfalls den Ersatzentwurf mit markierten Änderungen, die Zahlungszuordnung, eine etwaige Überzahlung sowie die verbleibende Forderung. Fehlende Nachweise und unbestätigte Regelversionen blockieren die Freigabe.
3. **Vorschau bestätigen.** Der Hash bindet Ausgangsbeleg und Snapshot, Belegkettenversion, Buchungsrevision oder genehmigte Leistungs- und Adressdaten, Zahlungsereignisse und Zuordnungsrevisionen, Fallregelversion und Entwürfe. Bestätigung und Freigabe werden mit Benutzer und Zeitpunkt protokolliert. Eine veraltete Vorschau erfordert eine neue Prüfung.
4. **Belege festschreiben.** Der zentrale Issuer legt die Gegenbuchung und gegebenenfalls den Ersatz mit eigenen Nummern an. Der Ersatz ist ein eigener ausgestellter Rechnungsbeleg. Ausstellungsdatum ist der tatsächliche lokale Ausstellungszeitpunkt nach freigegebener Regel. Leistungszeitraum, Zahlungsdatum und steuerlicher Berichtigungszeitpunkt werden separat geführt.
5. **Zahlungswirkung anwenden.** Bei Abschluss wird die gültige Zahlungszuordnung umgehängt oder freigegeben. Der Vorgang löst keinen Zahlungseinzug, keine Erstattung und keinen Versand aus. Eine spätere Zahlungsanforderung setzt einen bestätigten positiven offenen Betrag und einen separaten freigegebenen Ablauf voraus.

### Unveränderlichkeit und Referenzen

- Die Originalrechnung bleibt mit Nummer, Datenbankzeile, Snapshots, PDF und Hash unverändert. „Storniert“ bzw. „ersetzt“ ergibt sich aus der ausgestellten Belegkette. Der bisherige Dokumentstatus des Originals bleibt ausgestellt.
- Die Stornorechnung verweist gerichtet auf die stornierte Rechnung über die bestehende Beziehung reverses. Die Ersatzrechnung verweist über die vorgeschlagene Beziehung replaces auf die ersetzte Rechnung und über den gemeinsamen Korrekturvorgang auf die Stornorechnung. Alle drei Belege sind in der Detailansicht gegenseitig erreichbar. Der Ersatz trägt die ursprüngliche Nummer und Stornonummer als eingefrorene Referenzen.
- Vorgeschlagene persistente Daten sind Korrekturvorgang mit eindeutiger ID und Prüfsnapshot, gerichtete Belegrelationen, Zuordnung der Zahlungsereignisse, Änderungsnachweise und unveränderliche Freigabeereignisse. Referenzen setzen dieselbe Buchung, Währung und geprüfte Schuldneridentität voraus. Zyklen, parallele Stornos desselben Zielbelegs und mehrere aktive Ersatzbelege derselben Kette werden technisch verhindert.
- Die technische Freigabegrenze für einen ersten Ausbauschritt umfasst eine eindeutige aktive Ausgangsrechnung, eine Währung und nachvollziehbare Zahlungsdaten. Anzahlungs- oder Schlussbelege, Fremdwährung, bereits laufende Erstattungen, unaufgelöste Rückbelastungen, fehlende historische Positionen und unklare Identität bleiben in der manuellen Prüfung.

### Historische Leistungen und Berechnung

Die Gegenbuchung invertiert die eingefrorenen Netto-, Steuer- und Bruttocents jeder Position und Steuergruppe exakt. Sie übernimmt Steuersätze, Leistungsdaten, die ursprüngliche Regelversion und Rundungsreste. Für Ersatzbelege gilt:

- **Unverändert:** Eingefrorene Einzelbeträge und Leistungsdaten übernehmen. Bei einer reinen Adressänderung bleiben auch alle Steuergruppen centidentisch.
- **Entfallen:** Nur nachgewiesen nicht geschuldete Leistungen entfernen. Positionen über mehrere Nächte benötigen eine ursprüngliche Aufteilung oder eine ausdrücklich genehmigte historische Rekonstruktion. Bei fehlender eindeutiger Zuordnung blockieren.
- **Neu oder preislich geändert:** Die zentrale Abrechnungs- und Rundungslogik mit versionierter, für die Leistung freigegebener Regel verwenden. Jede betroffene Position erhält Leistungsdatum oder Zeitraum, Regelversion, Steuersatz und nachvollziehbare Herkunft. Ein Stichtagswechsel erfordert ggf. getrennte Leistungspositionen. Das neue Ausstellungsdatum ist keine Steuerschlüsselquelle.
- **Nachlass:** Den genehmigten Preisnachlass den betroffenen Positionen bzw. Steuergruppen zuordnen. Mehrsatznachlässe und Restcentverteilung brauchen eine schriftliche Allokationsregel. Kein pauschaler Abzug vom Brutto ohne nachvollziehbare Aufteilung. [§ 17 UStG](https://www.gesetze-im-internet.de/ustg_1980/__17.html) · [§ 27 UStG](https://www.gesetze-im-internet.de/ustg_1980/__27.html)

## 2. Zahlungsmodell und Forderung

Buchungsstatus, Belegstatus, Zahlungsstatus und Erstattungsstatus bleiben getrennt. Das in 0.3.8 vorhandene VikBooking-Feld totpaid bzw. paid_observed dient der Plausibilisierung. Für diesen Prozess braucht jede berücksichtigte Zahlung eine bestätigte, stabile Transaktions- oder Buchungsreferenz, Währung, Betrag, Datum und Zuordnung. Herkunft und Vertrauensstatus werden festgehalten. Bei Widerspruch zwischen aggregierter Buchungssicht und bestätigter Zahlungsquelle erfolgt eine Abstimmung vor Ausstellung oder Forderungsfreigabe. Zahlungs- und Erstattungsereignisse können technisch lokal erfasst werden. Die Auswahl der verbindlichen Quelle bleibt fachlich freizugeben.

Für die folgenden Beispiele gilt ein eindeutig geprüfter Schuldner, EUR, keine bestätigten Rückflüsse und keine konkurrierende Zuordnung. Am Abschluss:

- **Verfügbar** ist die Summe bestätigter Zahlungen der Kette abzüglich bestätigter, diesen Zahlungen zugeordneter Erstattungen und Rückbelastungen. Ausstehende Bewegungen sperren die automatische Forderungsfreigabe für den betroffenen Fall.
- **Anrechenbar** ist der kleinere Betrag aus verfügbarer Zahlung und Bruttobetrag der aktiven Ersatzrechnung. Ohne Ersatz beträgt die Anrechnung null.
- **Offen** ist Ersatzbrutto minus anrechenbare Zahlung. Ohne Ersatz beträgt die offene Forderung null.
- **Überzahlung** ist verfügbare Zahlung minus Anrechnung. Sie wird als gesonderter Klärungsbetrag ausgewiesen. Eine Rückzahlung oder andere Verrechnung braucht eine eigene Entscheidung, Freigabe und eindeutige Zahlungsreferenz.

Die Umbuchung ist eine neue, nachvollziehbare Zuordnung und kein neuer Zahlungseingang. Historische Zuordnungen bleiben lesbar. Beträge werden in Cent verwaltet. Eine Zahlung darf zu keinem Zeitpunkt über ihren verfügbaren Betrag hinaus aktiv zugeordnet sein. Die Korrektur erzeugt je Vorgang höchstens eine aktive Forderung. Bisherige Mahnungen, Zahlungslinks und sonstige Zahlungsanforderungen werden in den kontrollierten Kanälen ab Beginn der bestätigten Korrektur gesperrt. Externe Kanäle brauchen eine bestätigte manuelle Sperre, wenn das Plugin sie nicht kontrolliert. Bis zur Abstimmung darf keine neue Forderungsnachricht erfolgen. Ein späterer Zahlungslink oder eine Mahnung bezieht sich ausschließlich auf die aktive Rechnung, ihre Zuordnungsrevision und den bei Freigabe erneut geprüften offenen Betrag.

Ein Stornobeleg mit negativem Brutto beweist keine Rückzahlung. Gerade bei bereits vereinnahmtem Entgelt sind steuerlicher Berichtigungszeitpunkt und tatsächliche Rückgewähr bzw. wirksame Verrechnung gesondert einzuordnen. Das lokale Modell kennzeichnet die Zahlungswirkung als offen oder bestätigt und setzt kein Steuerdatum aus PDF-, Archiv- oder Zahlungsanforderungsdatum ab. [§ 17 UStG](https://www.gesetze-im-internet.de/ustg_1980/__17.html) · [UStAE Abschnitt 17.1 zur Rückgewähr](https://ao.bundesfinanzministerium.de/usth/2021/A-Umsatzsteuergesetz/V-Besteuerung/Paragraf-17/ae-17-1.html?nn=287894)

## 3. Zahlenbeispiele und konkrete Fallregeln

Die Sätze 7 % und 19 % dienen ausschließlich als synthetische historische Testwerte. Die Beispiele legen keine Steuersätze für konkrete Hotel- oder Zusatzleistungen fest. Je Tabellenzelle stehen **Netto / USt / Brutto in EUR**. Die Zahlungsspalte enthält Bruttobeträge. Alle Erstattungen sind zu Beginn **0,00 EUR**.

| Nr. | Geschäftsvorfall | Original | Vollstorno | Ersatz | Zahlung und Ergebnis |
| --- | --- | --- | --- | --- | --- |
| 1 | Voll bezahlt, Anspruch vollständig aufgehoben | 200,00 / 14,00 / 214,00 | −200,00 / −14,00 / −214,00 | Kein Ersatz | 214,00 vereinnahmt, 0,00 offen, 214,00 Überzahlung zur Klärung. Nach separat bestätigter Erstattung von 214,00 verbleibt 0,00. |
| 2 | Teilbezahlt, Anspruch vollständig aufgehoben | 200,00 / 14,00 / 214,00 | −200,00 / −14,00 / −214,00 | Kein Ersatz | 80,00 vereinnahmt. Die bisher offenen 134,00 entfallen. 80,00 Überzahlung zur Klärung. Nach separat bestätigter Erstattung von 80,00 verbleibt 0,00. |
| 3 | Falsche Straßenangabe, gleicher Leistungsempfänger | 200,00 / 14,00 / 214,00 | −200,00 / −14,00 / −214,00 | 200,00 / 14,00 / 214,00 | 214,00 vereinnahmt und dem Ersatz zugeordnet. 0,00 offen, 0,00 Überzahlung. |
| 4 | Verlängerung um eine Nacht | 200,00 / 14,00 / 214,00 | −200,00 / −14,00 / −214,00 | 300,00 / 21,00 / 321,00 | 214,00 vereinnahmt und dem Ersatz zugeordnet. Nur 107,00 offen. |
| 5 | Verkürzung um eine Nacht, kein Stornoentgelt | 300,00 / 21,00 / 321,00 | −300,00 / −21,00 / −321,00 | 200,00 / 14,00 / 214,00 | 321,00 vereinnahmt, davon 214,00 anrechenbar. 0,00 offen, 107,00 Überzahlung zur Klärung. |
| 6 | Nachträglicher Nachlass auf eindeutig bezeichnete Übernachtungen | 250,00 / 23,50 / 273,50 | −250,00 / −23,50 / −273,50 | 230,00 / 22,10 / 252,10 | 273,50 vereinnahmt, davon 252,10 anrechenbar. 0,00 offen, 21,40 Überzahlung zur Klärung. |
| 7 | Separat vereinbarte, erbrachte Zusatzleistung | 200,00 / 14,00 / 214,00 | −200,00 / −14,00 / −214,00 | 240,00 / 21,60 / 261,60 | 100,00 vereinnahmt und dem Ersatz zugeordnet. 161,60 offen. Die ursprüngliche Zahlungsanforderung über 114,00 wird abgelöst. |

**1 und 2 · Vollstorno ohne Ersatz.** Beispielhaft zwei eingefrorene Übernachtungen zu je 100,00 netto plus 7,00 USt. Die Gegenbuchung ist in beiden Fällen gleich. Der unterschiedliche Zahlungseingang ändert den Klärungsbetrag. Gebühren, Nichtantritt mit Vergütungsanspruch und bereits erbrachte Leistungen mit fortbestehender Forderung brauchen eine eigene Fallregel.

**3 · Falsche Rechnungsanschrift.** Die genehmigte Anschrift derselben Person oder Firma ersetzt im neuen Snapshot ausschließlich die freigegebenen Anschriftsfelder. Leistungszeitraum, Positionen, Steuergruppen und Brutto bleiben gleich. Die 214,00 werden übernommen, sobald die Identität des Leistungsempfängers und die Zuordnung bestätigt sind. Im empfohlenen Alternativpfad einer reinen Berichtigung bleiben die monetären Archivwerte ebenfalls bei 214,00 und der Berichtigungsbeleg trägt keine zweite Forderung.

**4 · Verlängerung.** Zwei ursprünglich eingefrorene Nächte vom 10. bis 12. Oktober bleiben unverändert. Der Ersatz umfasst zusätzlich die bestätigte Nacht vom 12. bis 13. Oktober mit 100,00 netto plus 7,00 Steuer im Testfall. Stornozeitraum bleibt 10. bis 12. Oktober, Ersatzzeitraum ist 10. bis 13. Oktober. Eine erst geplante Verlängerung wird separat auf ihren zulässigen Abrechnungszeitpunkt geprüft.

**5 · Verkürzung.** Ursprünglich drei Nächte vom 10. bis 13. Oktober. Die nachweislich entfallene letzte Nacht zu 100,00 netto plus 7,00 Steuer fehlt im Ersatz. Die zwei verbliebenen Nächte und ihre Beträge bleiben erhalten. Stornozeitraum bleibt 10. bis 13. Oktober, Ersatzzeitraum ist 10. bis 12. Oktober. Der Testfall setzt voraus, dass für die entfallene Nacht kein Entgelt geschuldet ist.

**6 · Nachträglicher Preisnachlass.** Original umfasst 200,00 netto plus 14,00 Steuer in der 7-%-Gruppe und 50,00 netto plus 9,50 Steuer in der 19-%-Gruppe. Der vereinbarte Nachlass mindert nur die erste Gruppe um 20,00 netto und 1,40 Steuer. Die Ersatzgruppen betragen 180,00 / 12,60 / 192,60 und 50,00 / 9,50 / 59,50. Die Leistungszeiträume bleiben gleich. Die 21,40 Überzahlung sind kein Nachweis einer Rückgewähr.

**7 · Zusatzleistung.** Die ursprünglichen Nächte und die historische Steuergruppe bleiben erhalten. Hinzu kommt eine separat dokumentierte Zusatzleistung zum tatsächlichen Leistungsdatum mit 40,00 netto und 7,60 Steuer im Testfall. Derselbe Leistungsnachweis darf nur einmal abgerechnet werden. Ist die Leistung eigenständig abrechenbar und bleibt die ursprüngliche Rechnung sachlich richtig, ist eine ergänzende Rechnung als fachliche Alternative vorzuziehen, sofern die Buchhaltung diesen Pfad freigibt. Die geforderte Variante mit Ersatz nutzt den gemeinsamen Prozess.

## 4. Parallelität, Wiederanlauf und Generator

- **Autorisierung und Sperren.** Der bestehende zentrale Issuer und sein Buchungslock bleiben maßgeblich. Manuelle Ausstellung, Wiederanlauf und Generator prüfen zusätzlich den Status des Korrekturvorgangs unter derselben Sperre. Belegkettenwurzel und Zahlungszuordnungen werden in Datenbanktransaktionen geschützt. Transaktionssperren auf Zahlungsereignissen werden in stabiler ID-Reihenfolge erworben. Berechtigung und aktionsbezogener Nonce sind serverseitig verbindlich.
- **Idempotenz.** Eine bestätigte Anfrage trägt einen persistenten Schlüssel für Vorgang, Zielrevision und Freigabehash. Eindeutige Datenbankbedingungen sichern höchstens einen wirksamen Vollstorno pro Zielrechnung, höchstens einen Ersatz pro Vorgang und eindeutige Nummern. Identische Wiederholung liefert dieselben IDs und Nummern. Konkurrierende neue Anträge oder geänderte Zahlungslagen erfordern eine neue fachliche Prüfung.
- **Zwischenzustand.** Kandidaten, Nummern, Relationen und eingefrorene Snapshots werden gemeinsam reserviert. Danach werden die PDFs im privaten Archiv erzeugt und geprüft. Bei Storno plus Ersatz werden beide erst nach erfolgreicher Integritäts- und Zustandsprüfung gemeinsam in einer Datenbanktransaktion als ausgestellt markiert und die Zahlungszuordnung wird umgestellt. Der Versand und die Forderungsfreigabe bleiben währenddessen gesperrt. Fehlerhafte oder unvollständige Kandidaten erscheinen als Wiederanlauffälle. Sie fließen weder in Belegsalden ein noch sind sie über die regulären Belegdownloadpfade abrufbar.
- **Wiederanlauf.** Derselbe Vorgang verwendet dieselben Nummern, eingefrorenen Inhalte und bereits gültigen privaten PDF-Dateien. Fehler zwischen Dateischreiben und Datenbankabschluss werden über die zugehörigen Dateimetadaten geprüft. Gültige archivierte Dateien werden nicht überschrieben. Nach Änderungen an Zahlungs- oder Buchungsdaten prüft ein Administrator den Konflikt. Weder Ersatzinhalt noch Zahlungszuordnung werden stillschweigend aktualisiert. Nicht vollendete reservierte Nummern werden nachvollziehbar behandelt und nicht wiederverwendet.
- **Generator.** Es gibt keine automatische Storno- oder Ersatzausstellung. Der Generator überspringt Buchungen mit offener Korrektur, abgeschlossenem Vollstorno ohne Ersatz oder bereits aktiver Rechnung und zeigt den jeweiligen Grund im Dry-Run. Nach einer Korrektur mit Ersatz gilt die neue Rechnung als aktiver Beleg. Die heutige Abfrage nach der jüngsten ausgestellten Rechnung reicht für diese Unterscheidung nicht aus. Generator und manuelle Standardausstellung müssen dieselbe zustandsbasierte Prüfung nutzen. Der native VikBooking-Generator bleibt außerhalb des Korrekturablaufs.

## 5. Archiv, Kennzahlen und PDF

Das Archiv zeigt die Belegkette mit Original, Storno und gegebenenfalls Ersatz, jeweils mit eigenem Datum, Typ, Status, Leistungszeitraum, Betrag und Download. Bei Fehlern ist der reservierte Vorgang mit Wiederanlaufstatus sichtbar. Zahlungsbeträge erscheinen getrennt als bestätigt, aktiv zugeordnet, offen und zur Klärung. Die Anzeige nennt Währung und Stand der Zahlungsdaten. Eine finanzielle Restforderung unterscheidet sich vom Belegsaldo.

Belegvolumen wird je Währung aus den vorzeichenrichtigen Beträgen ausgestellter Belege gebildet. Für die **vollständige Kette** ergibt Original plus Storno null, mit Ersatz genau den Ersatzbetrag. Eine **gefilterte Archivsumme** enthält diejenigen Einzelbelege, die in den Zeitraum fallen. Ein Zeitraum, der nur den Storno enthält, zeigt daher dessen Negativbetrag. Kettensaldo und Filterergebnis bleiben getrennt beschriftet. Das Archiv zeigt neu ausgestellte Belege und aktive Ketten getrennt, falls eine Anzahlkennzahl benötigt wird. Zahlungsein- und -ausgänge werden nicht als Umsatz gezählt. Steuerliche Monats- und Jahresberichte gehören zu Phase 4.

Storno und Ersatz nutzen das finale Layout **krone-native-v1.0** mit jeweils eigenem Design-Snapshot. Die Stornorechnung weist Originalnummer und Originaldatum, Grund, negativen Positions- und Steuergruppenausweis sowie Gesamtbetrag aus. Die Ersatzrechnung zeigt ihre eigene Nummer, Original- und Stornoreferenz, korrigierte Leistungen bzw. Anschrift sowie den bestätigten Zahlungsstand zur Ausstellung. Ein späterer Zahlungsstand erscheint nur im Archiv. Texte zu offenen Forderungen oder Überzahlungen werden vor Umsetzung freigegeben. Die bestehende geschützte Einzel- und ZIP-Auslieferung bleibt maßgeblich. Versandfreigabe und Empfängerprüfung bleiben separate Aktionen.

## 6. Entscheidungsmatrix

Alle Empfehlungen sind Vorschläge. Eine Implementierungsfreigabe benennt je Fall die geltende Regelversion und die dafür freigegebenen Werte.

| Fall | Konkrete Empfehlung | Steuerlich oder buchhalterisch freizugeben |
| --- | --- | --- |
| 1 · Voll bezahlt | Vollstorno ohne Ersatz erst bei nachgewiesenem Wegfall des gesamten Anspruchs. Eingang stehen lassen und Überzahlung getrennt klären. | Wann tritt die Berichtigung bei tatsächlicher Rückgewähr oder Verrechnung ein? Wer genehmigt und bestätigt den Rückfluss? Welche Storno- oder Nichtantrittsentgelte sind auszuschließen? |
| 2 · Teilbezahlt | Gleicher Vollstornopfad. Offene Restforderung schließen, nur den bestätigten Eingang als Klärungsbetrag zeigen. | Wie werden Teilzahlung und offener Rest bei Soll- bzw. Istversteuerung und über Periodengrenzen behandelt? Wer bestätigt die Beendigung externer Mahnungen? |
| 3 · Falsche Anschrift | Bei gleicher Identität reine referenzierte Berichtigung bevorzugen. Wenn fachlich verlangt, betragsgleichen Ersatz im gemeinsamen Prozess ausstellen. | Welche Felder dürfen geändert werden? Welche Nachweise bestätigen Identität und korrigierte Anschrift? Welche Belegform und welcher Übermittlungsweg gelten? |
| 4 · Verlängerung | Ersatz um nachgewiesene Nächte ergänzen. Zahlung bis zum Ersatzbrutto anrechnen und nur den Rest anfordern. | Wann darf die neue Nacht abgerechnet werden? Welche Regel greift bei Preisänderung, Steuersatzwechsel oder Trennung in Teilleistungen? |
| 5 · Verkürzung | Ersatz um eindeutig entfallene Positionen kürzen. Überschuss getrennt anzeigen. | Wann gilt die letzte Nacht als entfallen? Wie werden Restvergütung, Nichtantritt, Gebühren, Aufteilung und Rückgewähr eingeordnet? |
| 6 · Preisnachlass | Zuerst eindeutig positionsbezogene Nachlässe zulassen. Mehrsatznachlass bis zur bestätigten Verteilungsregel sperren. | Netto- oder Bruttovereinbarung, Rechtsgrund, Verteilung, Rundung und Berichtigungszeitpunkt bei Rückzahlung oder Verrechnung festlegen. Delta-Beleg oder Storno plus Ersatz bestimmen. |
| 7 · Zusatzleistung | Nachweis, Leistungsdatum, Preis und Eindeutigkeit der Position verlangen. Ergänzungsrechnung als Alternative prüfen. | Ist die Zusatzleistung eigenständig oder Teil der ursprünglichen Leistung? Welcher Satz und Zeitraum gelten? Wann ist eine ergänzende Rechnung gegenüber einem Ersatz zulässig bzw. bevorzugt? |
| Übergreifend · Zahlungsquelle | Bestätigte Einzelereignisse mit stabilen Referenzen und revisionssicherer Zuordnung als technische Voraussetzung. | Verbindliche Quelle, Abgleich mit VikBooking, Zuständigkeit für Kasse und Zahlungsanbieter sowie Umgang mit Chargebacks und Erstattungen bestätigen. |
| Übergreifend · Belege und Freigaben | Existierenden Testnummernkreis für Stornos beibehalten, separaten lokalen Ersatznummernkreis vorschlagen. Freigabe und Ausstellung auditieren. | Nummernkreise, Pflichttexte, Ausstellungszeitpunkt, Steuerdatum, Belegformat und Rollen bzw. Vier-Augen-Prinzip festlegen. |

## 7. Prüfkriterien für die spätere Abnahme

- Alle sieben Fälle entsprechen den Sollbeträgen aus Abschnitt 3 je Steuergruppe und Zahlungszustand. Ohne bestätigte Fallregel entsteht weder Beleg noch Forderung. Die Alternative zur Anschriftsberichtigung erzeugt bei Umsetzung genau einen referenzierten Berichtigungsbeleg ohne zusätzlichen Umsatz.
- Unveränderte Originalzeile, Originalsnapshots, PDF und SHA-256 werden für alle Fälle nachgewiesen. Vorzeichen, Referenzen, historischer Leistungstag, Restcent und PDF-Layout werden separat geprüft.
- Acht parallele identische Bestätigungen liefern dieselben Beleg-IDs. Konkurrierende andere Anträge, geänderte Zahlungsstände, fehlende historische Aufteilung und abweichende Empfängeridentitäten blockieren. Fehler nach Reservierung, nach einem der beiden PDFs und vor der Datenbankfestschreibung werden mit denselben Belegen und Nummern wiederaufgenommen.
- Archiv zeigt ausgeglichene Ketten bzw. den Ersatzbetrag. Filter über verschiedene Ausstellungszeiträume, unvollständige Vorgänge und getrennte Währungen verhalten sich wie spezifiziert. Geschützte Einzel- und ZIP-Downloads liefern nur ausgestellte, integritätsgeprüfte Belege.
- Keine doppelte Zahlungszuordnung, Zahlungsanforderung oder automatische Rückerstattung. Generator überspringt alle gesperrten Zustände und stellt weder stornierte noch ersetzte Rechnungen automatisch erneut aus.
- Spätere Tests erfolgen ausschließlich in LocalWP mit TST-Nummern, deaktiviertem WP-Cron und Mailpit an example.test. Keine Aufrufe externer Zahlungs-, Buchungs- oder SMS-Dienste. Phase 3b.6a und die bestehenden Archiv-, Versand- und Generatorpfade erhalten Regressionstests.
