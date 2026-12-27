# Phase 4a – Testmatrix für Zahlungen und Erstattungen

Stand 20.12.2026 · Phase 4a mit Krone Finance 0.3.12, ergänzt um Phase 4b mit 0.4.0 · Lokale Prüfung mit synthetischen Daten

## Prüfumfang und Leseschlüssel

Die 63 Zeilen folgen Abschnitt 5 des Entwicklungsauftrags. Jede Zeile benennt den Auslöser, die Ausgangsdaten, das erwartete Ergebnis und den tatsächlich geprüften Teil. Die Profile ergänzen jede Zeile um die Erwartungen an Steuern, Belege, Archiv, Kommunikation, Reporting und Fehlerbehandlung. Sie beschreiben den Sollzustand. Es wurde keine Nachricht verschickt und kein Zahlungsanbieter aufgerufen.

- Geldbeträge in EUR. Intern wird in Cent geprüft. Ein Wertepaar **W / N** bezeichnet zahlbaren Wert und Nettozahlungsstand. N umfasst bestätigte Eingänge abzüglich erfolgreicher Erstattungen und wirksamer Rückbuchungen. Saldo = N − W. Positive Werte sind Überzahlungen, negative Werte offene Forderungen. Bei Storno tritt das vereinbarte Entgelt an die Stelle des zahlbaren Werts. Der ursprüngliche Buchungswert bleibt separat erhalten.
- **F** verweist auf FinanceTest.php, **J** auf JournalTest.php. „Bestanden“ bezieht sich nur auf die angegebene Prüfung. **Offen** bedeutet in diesem Durchlauf nicht ausgeführt. Eine simulierte Historie belegt weder einen Zahlungserfolg beim Anbieter noch die Berechtigung, eine Zahlung auszulösen.
- Bei einem reinen Preiswechsel bleibt N bis zur bestätigten Zahlung unverändert. Bei einem reinen Zahlungsvorgang bleibt W unverändert. Eine Rechnungskorrektur allein ändert N nicht. Aus einer Überzahlung folgt keine automatische Erstattung.
- Kundennachrichten und interne Hinweise richten sich nach den später freigegebenen Vorlagen und Zuständigkeiten. Bei fehlender Zuordnung, widersprüchlichen Werten oder unklarem Status gibt es keine Erfolgsmeldung. Der Vorgang geht zur manuellen Prüfung. Keine blinde Wiederholung.

## Erwartete Folgewirkungen je Profil

| Profil | Steuer und Dokumente | Archiv und Reporting | Kunde | Administration und Fehler |
|---|---|---|---|---|
| Neu | Leistungen nach vorhandener Steuerzuordnung. Buchungsbestätigung, ggf. Anzahlung und Schlussrechnung gemäß Belegstand | Buchung und Zahlung getrennt erfassen. Ausgestellte Belege unverändert archivieren | Buchungsstatus und bestätigte Zahlung oder Restbetrag | Offenen Betrag zeigen. Fehlenden Zahlungsnachweis prüfen |
| Änderung | Geänderte Positionen mit ursprünglichen Steuern und Rundungen vergleichen. Bei vorhandenem Beleg Korrektur oder Storno mit Ersatz prüfen | Vorher und nachher, Leistungsdifferenz und Belegkette dokumentieren. Forderung und Überzahlung getrennt ausweisen | Geänderte Buchung, ggf. nativer Zahlungslink oder Erstattungshinweis | Differenz und Zuständigkeit prüfen. Unklare Positionszuordnung vor Ausstellung klären |
| Stammdaten | Kein Betragswechsel. Bei ausgestelltem Beleg Korrekturbedarf prüfen | Änderungen nachvollziehbar halten, Original erhalten, kein neuer Umsatz | Geänderte Angaben nach Prüfung bestätigen | Empfänger prüfen, keine automatische Neuausstellung |
| Storno | Entgelt und steuerliche Einordnung fachlich prüfen. Stornobestätigung, je nach Belegstand Korrektur oder Stornobeleg | Ursprungswert, Entgelt, Belegkette und tatsächliche Erstattung getrennt erfassen | Storno und ggf. bestätigte Erstattung getrennt mitteilen | Entgelt und Zuständigkeit klären, Erstattung manuell freigeben |
| Eingang | Zahlungsbestätigung nach Erfolg, ggf. Anzahlungs- oder Schlussbeleg. Kein eigenständiger Leistungswechsel | Referenz, Betrag und Restforderung im Journal. Belege archivieren, Gebühren und Auszahlung separat | Zahlung oder offenen Rest bestätigen | Doppelte und fehlgeschlagene Eingänge abgleichen |
| Erstattung | Erstattungsnachweis nach Erfolg. Belegkorrektur anhand der Leistungsänderung prüfen | Ursprungszahlung, Grund, Freigabe und eindeutige Erstattung verknüpfen. Nur erfolgreiche Beträge saldieren | Statusabhängige Mitteilung, Erfolg erst nach Bestätigung | Verfügbaren Rest je Zahlung prüfen. Bei Timeout Anbieterstatus vor Wiederholung klären |
| Kanal | Leistungsbeleg und Zahlungszuständigkeit getrennt prüfen | Kanal, Hotelzahlung und OTA-Auszahlung getrennt dokumentieren | Nur über den zuständigen Weg informieren | Hotel- oder Plattformzahlung klären, keine Doppelanforderung |
| Prüfung | Ohne Nachweis keine zahlungsbedingte Belegänderung. Leistungsänderungen separat beurteilen | Versuch und Status protokollieren, Original erhalten. Keine ungeklärte Bewegung als Erfolg ausweisen | Keine doppelte Bestätigung, ggf. Klärung anfordern | Zuordnung, Status und Belege abgleichen. Streitfall bis zur Entscheidung offenhalten |

## Verbindliche Referenzfälle aus Abschnitt 19

| Fall | Ausgang W / N | Erwarteter Verlauf | Tatsächliches Ergebnis |
|---|---|---|---|
| A · Reduzierung | 330 / 330 | 160 / 330, dann 170 erstatten → 160 / 160 | F A bestanden, Saldo 0. F Double reduction erkennt −10 als ungeklärt |
| B · Erhöhung | 160 / 160 | 240 / 160, dann 80 nachzahlen → 240 / 240 | F B und J B journal bestanden. Zweite Zustellung desselben Ereignisses erzeugt keinen weiteren Eintrag |
| C · Zwei Teilerstattungen | 330 / 330 | 280 / 330 → 280 / 280 → 160 / 280 → 160 / 160 | F C bestanden. J C speichert 50 und 120 genau einmal je Historien-ID. Zuordnung zum Zahlungsursprung offen |
| D · Kostenfreies Storno | 330 / 330 | 0 / 330, dann 330 erstatten → 0 / 0 | F D bestanden. Keine echte Erstattung |
| E · Storno mit Entgelt | 330 / 330 | 80 / 330, dann 250 erstatten → 80 / 80 | F E bestanden. Steuerliche Einordnung des Entgelts offen |

## Geschäftsvorfälle aus Abschnitt 5

### 5.1 Neue Buchungen

| ID | Geschäftsvorfall | Ausgang und Auslöser | Erwartetes Ergebnis | Profil | Tatsächlich geprüft |
|---|---|---|---|---|---|
| N01 | Buchung ohne Zahlung | Keine Buchung → 330 / 0 | −330 offen | Neu | F N01 bestanden |
| N02 | Vollständig bezahlte Buchung | Keine Buchung → 330 / 330 | Saldo 0 | Neu | F Paid bestanden |
| N03 | Buchung mit Anzahlung | 330 / 0, Eingang 100,05 | 330 / 100,05, offen 229,95 | Neu | F Deposit bestanden |
| N04 | Buchung mit mehreren Teilzahlungen | 330 / 0, Eingänge 100,05 + 129,95 + 100 | Rest 229,95 → 100 → 0 | Eingang | F N04 bestanden |
| N05 | Buchung mit Zahlung vor Ort | 330 / 0, Zahlung vor Ort vereinbart | Bis zum bestätigten Eingang 330 offen | Neu | F N01 prüft Saldo, Vor-Ort-Ablauf offen |
| N06 | Buchung mit Banküberweisung | 330 / 0, Überweisung angekündigt | Erst nach Abgleich 330 / 330 | Eingang | Offen |
| N07 | Buchung mit Barzahlung | 330 / 0, Barbeleg über 330 | Einmal zuordnen, 330 / 330 | Eingang | Offen |
| N08 | Buchung mit Kartenzahlung | 330 / 0, Karte autorisiert | N bleibt 0 bis zum Einzug, danach 330 | Eingang | F Setup prüft nur gespeicherte Zahlungsart, Karteneinzug offen |
| N09 | Buchung über Stripe | 330 / 0, Eingang mit eindeutiger Referenz | 330 / 330, kein weiterer Eingang bei Wiederholung | Eingang | F Paid und Duplicate, J Replay bestanden. Stripe-Aufruf offen |
| N10 | Buchung über weitere vorhandene Zahlungsanbieter | 330 / 0, weiterer Anbieter meldet 330 | Status und Referenz prüfen, bei Erfolg 330 / 330 | Eingang | Offen je installiertem Anbieter |
| N11 | Buchung über Booking.com | Buchung 330, Plattform oder Hotel kassiert | Getrennte Zuständigkeit prüfen, keine automatische Forderung | Kanal | F OTA und J PO bestanden, beide Abrechnungswege offen |
| N12 | Manuell im Backend angelegte Buchung | Backend legt 330 ohne Eingang an | 330 / 0, offen 330 | Neu | F N12 bestanden |

### 5.2 Änderungen bestehender Buchungen

Die F-Prüfungen simulieren den vorgegebenen neuen Wert. Die konkrete Änderung in VikBooking, die Preisfindung und die Steueraufteilung bleiben offen.

| ID | Geschäftsvorfall | Ausgang und Auslöser | Erwartetes Ergebnis | Profil | Tatsächlich geprüft |
|---|---|---|---|---|---|
| M01 | Änderung ohne Preisänderung | 330 / 330, Änderung ohne Betragswechsel | 330 / 330, Saldo 0 | Änderung | F M01 bestanden |
| M02 | Änderung mit Preisreduzierung | 330 / 330, Reduzierung auf 160 | +170 bis zur Erstattung | Änderung | F A bestanden |
| M03 | Änderung mit Preiserhöhung | 160 / 160, Erhöhung auf 240 | −80 bis zur Nachzahlung | Änderung | F B bestanden |
| M04 | Verlängerung des Aufenthalts | 330 / 330, weitere Nacht für 80 | 410 / 330, −80 | Änderung | F M04 bestanden |
| M05 | Verkürzung des Aufenthalts | 330 / 330, Nacht für 80 entfällt | 250 / 330, +80 | Änderung | F M05 bestanden |
| M06 | Änderung des Aufenthaltszeitraums | 330 / 330, neue Daten bei gleichem Preis | 330 / 330, Zeitraum prüfen | Änderung | F M06 bestanden |
| M07 | Zimmerwechsel | 330 / 330, Zimmer kostet 40 mehr | 370 / 330, −40 | Änderung | F M07 bestanden |
| M08 | Änderung der Personenzahl | 330 / 330, weitere Person für 30 | 360 / 330, −30 | Änderung | F M08 bestanden |
| M09 | Hinzufügen von Zimmern | 330 / 330, Zimmer für 165 dazu | 495 / 330, −165 | Änderung | F M09 bestanden |
| M10 | Entfernen von Zimmern | 330 / 330, Zimmer für 165 entfällt | 165 / 330, +165 | Änderung | F M10 bestanden |
| M11 | Hinzufügen von Zusatzleistungen | 330 / 330, Leistung für 25 dazu | 355 / 330, −25 | Änderung | F M11 bestanden |
| M12 | Entfernen von Zusatzleistungen | 330 / 330, Leistung für 25 entfällt | 305 / 330, +25 | Änderung | F M12 bestanden |
| M13 | Nachträgliche Frühstücksbuchung | 330 / 330, Frühstück für 20 dazu | 350 / 330, −20, Steueraufteilung prüfen | Änderung | F M13 bestanden |
| M14 | Änderung von Rabatten | 330 / 330, Rabatt 33 | 297 / 330, +33 | Änderung | F M14 bestanden |
| M15 | Änderung der Rechnungsadresse | 330 / 330, neue Anschrift | 330 / 330, Saldo 0 | Stammdaten | F M15 bestanden |
| M16 | Änderung des Rechnungsempfängers | 330 / 330, anderer Empfänger | 330 / 330, Saldo 0 | Stammdaten | F M16 bestanden |
| M17 | Mehrfache Änderungen derselben Buchung | 330 / 330, zweimal reduziert | Siehe C, Rest jeweils neu bestimmen | Änderung | F C bestanden |
| M18 | Änderungen durch Kunden | 330 / 330, Kunde reduziert auf 160 | 160 / 330, +170 | Änderung | F A mit MW bestanden |
| M19 | Änderungen durch Administratoren | 160 / 160, Admin erhöht auf 240 | 240 / 160, −80 | Änderung | F B mit MB bestanden |
| M20 | Änderungen durch externe Buchungskanäle | 330 / 330, OTA meldet Wert 160 | Zuständigkeit vor Erstattung klären | Kanal | F M20 bestanden |

### 5.3 Stornierungen

| ID | Geschäftsvorfall | Ausgang und Auslöser | Erwartetes Ergebnis | Profil | Tatsächlich geprüft |
|---|---|---|---|---|---|
| S01 | Vollständige kostenfreie Stornierung | 330 / 330, Entgelt 0 | 0 / 330 → 0 / 0 | Storno | F D bestanden |
| S02 | Vollständige kostenpflichtige Stornierung | 330 / 330, Entgelt 80 | 80 / 330 → 80 / 80 | Storno | F E bestanden |
| S03 | Teilstornierung | 330 / 330, Leistung für 110 entfällt | 220 / 330, +110 | Änderung | F S03 Saldo bestanden, Teilstorno offen |
| S04 | Stornierung mit bereits geleisteter Zahlung | 330 / 330, Entgelt unbekannt | Kein verlässlicher Saldo | Storno | F S04 und Unknown fee bestanden |
| S05 | Stornierung ohne bisherige Zahlung | 330 / 0, Entgelt 0 | 0 / 0, keine Erstattung | Storno | F S05 bestanden |
| S06 | Stornierung mit vollständiger Rückerstattung | 330 / 330, 330 erstattet | 0 / 0, keine weitere Erstattung | Storno | F D bestanden |
| S07 | Stornierung mit teilweiser Rückerstattung | 330 / 330, 250 erstattet | 80 / 80, ausgeglichen | Storno | F E bestanden |
| S08 | Stornierung ohne Rückerstattung | 330 / 330, Entgelt 330 | 330 / 330, keine Erstattung | Storno | F S08 bestanden |
| S09 | Stornierung durch den Kunden | 330 / 330, Kundenstorno bei Entgelt 0 | +330, Storno allein bewegt kein Geld | Storno | F D und J CW separat bestanden |
| S10 | Stornierung durch den Administrator | 330 / 330, Backend-Storno bei Entgelt 80 | +250, Storno allein bewegt kein Geld | Storno | F E und J CB separat bestanden |
| S11 | Stornierung über Booking.com | 330 / 330, OTA storniert kostenfrei | Zahlungsweg klären, kein automatischer Abfluss | Kanal | F S11 und J CC bestanden |
| S12 | Stornierung vor Rechnungserstellung | 330 / 330, kein Beleg, Entgelt 0 | 0 / 330, keine bestehende Rechnung zu korrigieren | Storno | F D prüft Saldo, Dokumentenablauf offen |
| S13 | Stornierung nach Rechnungserstellung | 330 / 330, Rechnung vorhanden, Entgelt 0 | 0 / 330, Original erhalten und Stornobeleg prüfen | Storno | F D prüft Saldo, Dokumentenablauf offen |
| S14 | Nichtanreise / No-Show | 330 / 330, Nichtanreise gemeldet | Keine Geldbewegung aus Meldung ableiten, Entgelt prüfen | Prüfung | J RZ bestanden, Entgelt offen |
| S15 | Vorzeitige Abreise | 330 / 330, neuer Wert 250 bestätigt | 250 / 330, +80 | Änderung | F S15 Saldo bestanden, Aufenthaltsprüfung offen |

### 5.4 Zahlungsbezogene Sonderfälle

| ID | Geschäftsvorfall | Ausgang und Auslöser | Erwartetes Ergebnis | Profil | Tatsächlich geprüft |
|---|---|---|---|---|---|
| Z01 | Überzahlung | 330 / 330, Soll sinkt auf 160 | 160 / 330, +170 | Erstattung | F A bestanden |
| Z02 | Unterzahlung | 160 / 160, Soll steigt auf 240 | 240 / 160, −80 | Eingang | F B bestanden |
| Z03 | Offener Restbetrag | 330 / 100,05 nach Anzahlung | 229,95 offen | Eingang | F Deposit bestanden |
| Z04 | Mehrfache Teilzahlungen | 330 / 0, drei Zahlungseingänge | 330 / 330, drei Referenzen | Eingang | F N04 bestanden |
| Z05 | Mehrfache Teilrückerstattungen | 330 / 330, 50 und 120 erstattet | 160 / 160, insgesamt 170 | Erstattung | F C und J C bestanden, Ausführung über dieselbe Zahlung offen |
| Z06 | Vollständige Rückerstattung | 330 / 330, kostenfreies Storno | 0 / 0 nach Rückzahlung von 330 | Erstattung | F D bestanden |
| Z07 | Fehlgeschlagene Zahlung | 330 / 0, Erstzahlung 50 fehlgeschlagen | N bleibt 0, Status prüfen | Prüfung | F P0 failed und J Failed payment bestanden |
| Z08 | Fehlgeschlagene Rückerstattung | 330 / 330, Erstattungsversuch 50 fehlgeschlagen | N bleibt 330, keine erfolgreiche Erstattung | Prüfung | F RF failed bestanden, J RF failed mit 80 bestanden |
| Z09 | Ausstehende Rückerstattung | 330 / 330, Erstattung 50 ausstehend | N bleibt 330, Status vor Wiederholung klären | Prüfung | F RF pending bestanden, J RF pending mit 80 bestanden |
| Z10 | Extern durchgeführte Rückerstattung | 330 / 330, extern 50 gemeldet, Historie fehlt | Gespeicherte 280 abgleichen, keine automatische Wiederholung | Prüfung | F External refund mismatch bestanden, Anbieterabgleich offen |
| Z11 | Manuell erfasste Zahlung | 330 / 0, Zahlbetrag auf 330 gesetzt | Ohne Nachweis keine bestätigte Transaktion | Prüfung | F Z11 bestanden |
| Z12 | Doppelt gemeldete Zahlung | 330 / 100,05, identische Referenz erneut | Nur 100,05 zählen, erneute Meldung erkennbar | Eingang | F Duplicate und J Repeated payment reference bestanden |
| Z13 | Doppelt gemeldetes Buchungsereignis | Nachzahlung 80, identische Historien-ID erneut | Genau ein Journaleintrag | Eingang | J PN replay bestanden |
| Z14 | Chargeback beziehungsweise Zahlungsrückbuchung | 330 / 330, bestätigte Rückbuchung 50 | 330 / 280, −50, Rückbuchung separat ausweisen | Prüfung | Offen, kein eigener Rückbuchungstest |
| Z15 | Zahlungsstreitfall | 330 / 330, Streit über 50 ohne bestätigte Rückbuchung | N bleibt 330, Streitfall offen ausweisen | Prüfung | Offen |
| Z16 | Zahlungsereignisse ohne eindeutige Buchungszuordnung | Eingang 330 ohne eindeutige Zuordnung | Manuelle Prüfung, kein willkürlicher Buchungsbezug | Prüfung | F Z16 prüft fehlende Referenz, fehlende Buchungs-ID offen |

## Weitere Pflichtprüfungen aus Abschnitt 19

Die Angaben unter „Stand“ beziehen sich ausschließlich auf Phase 4a. Vorherige Archivtests werden nicht als erneute Ausführung gewertet.

| Fall | Ausgangsdaten und Auslöser | Erwartung | Stand |
|---|---|---|---|
| P01 Mehrere Steuersätze | Beleg mit zwei Steuergruppen | Summen je Gruppe ergeben den Belegbetrag | Offen |
| P02 Einzelposition | Nur eine von drei Positionen entfällt | Eine Korrektur mit Bezug zur betroffenen Zeile | Offen |
| P03 Rundung | 100,05 + 129,95 + 100 auf 330, zusätzlich ungültige Präzision 330,001 | Centgenau 0 offen, unklare Präzision zur Prüfung | F N04 und Excess precision bestanden, Steuer-Rundung offen |
| P04 Historische Steuern | Satz seit Belegausstellung geändert | Historische Zuordnung beibehalten | Offen |
| P05 Anzahlung und Schlussrechnung | 100,05 auf 330, Rest 229,95 | Keine doppelte Anrechnung | F Deposit prüft Rest, Belege offen |
| P06 Folgemonat | Januarbeleg, Korrektur im Februar | Belegdatum und Originalbezug erhalten | Offen |
| P07 Folgejahr | Dezemberbeleg, Korrektur im Januar | Neuer Jahreskreis und Originalbezug | Offen |
| P08 Originalschutz | Vorhandene Rechnung wird korrigiert | Archivdatei und Prüfsumme des Originals unverändert | Offen |
| P09 Ereignis doppelt | Gleiche Historien-ID zweimal | Eine Speicherung | J Replay und PN replay bestanden |
| P10 Zahlungsrückmeldung doppelt | Gleiche Zahlungsreferenz, auch mit abweichendem Betrag | Ein Eingang, Konflikt zur Prüfung | F Duplicate, Conflicting reference und J Repeated payment reference bestanden |
| P11 Erstattung gescheitert | Anbieter meldet failed | Kein Abfluss | F und J RF failed bestanden |
| P12 API-Ergebnis unklar | Rückmeldung unknown für Nachzahlung oder Erstattung | Keine Erfolgserfassung, Anbieterstatus vor erneutem Versuch klären | F und J PN/RF unknown bestanden, Statusabfrage offen |
| P13 Gleichzeitige Rechnungserstellung | Zwei parallele Bestätigungen | Kein doppelter Beleg | Offen |
| P14 PDF-Fehler | Erstellung nach Reservierung bricht ab | Keine falsche Erfolgsmeldung, gleiche Nummer bei Fortsetzung | Offen |
| P15 Archivfehler | Schreibvorgang unterbrochen | Vorgang prüfbar, Original unverändert | Offen |
| P16 Versandfehler | Zustellung scheitert nach Zahlung | Zahlung erhalten, keine zweite Belastung | Offen |
| P17 Reporting | Zahlung, Korrektur und Erstattung im selben Zeitraum | Bericht gegen Journal und Belege abstimmen, Gebühren separat | Offen |
| P18 VikBooking | Direktbuchung mit Mehrfachzahlung an und aus | Native Einstellungen und Fälligkeit beachten | Phase 4b prüft die Anzeige und den Link. Checkout und Rückmeldung offen |
| P19 Steuer2027 | Buchung mit Frühstück und gemischten Steuersätzen | Unveränderte Aufteilung und Summen | Offen |
| P20 Plugin deaktiviert | Native Buchung und Zahlung ohne Krone Finance | Keine Abhängigkeit von Krone Finance | Offen |

## Ausführung und Grenzen

- FinanceTest.php mit PHP CLI im Pluginverzeichnis. Die Eingaben bestehen aus simulierten Buchungsständen und Historien. 65 Prüfungen bestanden.
- JournalTest.php mit lokalem CLI-Testaufbau, WordPress-Datenbankadapter, isoliertem Tabellenpräfix und temporärer Journaltabelle. 27 Prüfungen bestanden. Das Journal speichert Beobachtungen. Ein erfasster RF-Betrag mit Prüfstatus ist keine Freigabe zur Erstattung.
- Die Messung endet an der Grenze zu VikBooking und zum Zahlungsanbieter. Keine Checkout-Aufrufe, Kundenkontakte, Anbieterzugriffe oder echten Geldbewegungen. Die manuelle Freigabe und das Verhalten bei Netzabbrüchen bleiben Integrationstests.
- Konflikt A muss vor Erstattungen geklärt sein. Beim nativen Abzug von 170 vom bereits reduzierten Wert 160 entstünde −10. Der Rechentest erkennt den Widerspruch, verhindert den nativen Schreibvorgang aber nicht.
- Konflikt C bleibt offen. Vik Stripe 2.2.7 überspringt Zahlungen mit vorhandener Erstattung. Die zwei simulierten Historienereignisse belegen keine zweite erfolgreiche Anbietertransaktion. Eine Historien-ID schützt nur gegen erneute Verarbeitung genau dieses Ereignisses.

## Phase 4b · Nachzahlungen in der Buchungsansicht

PaymentBalanceTest.php läuft per PHP CLI mit lokal geladenem WordPress und VikBooking. Die Testbuchung existiert nur im Arbeitsspeicher. Die Zahlungsart wird über die ID einer veröffentlichten Methode gelesen. Für die zwei abweichenden Einstellungen wurden die Abfrageergebnisse nur im jeweiligen CLI-Prozess simuliert.

| Fall | Eingabe | Erwartung | Ergebnis |
|---|---|---|---|
| B, M03, Z02 | 240 / 160, Mehrfachzahlung aktiv, keine Frist | 80 offen, persönlicher Link aus der VikBooking-Buchung | Bestanden mit nativer Registry |
| B nach Zahlung | Zusätzlich simuliertes PN-Ereignis über 80, bezahlt 240 | Saldo 0, kein Nachzahlungslink | Bestanden |
| N03 | 330 / 100,05 | Rest 229,95 und Buchungslink | Bestanden |
| P03 | 160,01 / 160 sowie Finanzsaldo −80 bei nativem Rest 80,01 | Einen Cent erkennen, echte Abweichung zur Prüfung melden | Bestanden |
| P18 | Mehrfachzahlungen deaktiviert | Betrag und Hinweis, kein Link | Bestanden |
| P18 | Anreise in zehn Tagen, Zahlung ab fünf Tagen vorher | Fälligkeit zeigen, noch kein Link | Bestanden |
| Fehlende Angaben | Zahlungsart, Zahlungszähler, Buchungskennung oder Zeitstempel fehlt | Hinweis ohne Link | Bestanden |
| Abgrenzung | OTA, Storno, Kaution, Sonderbetrag, Überzahlung oder ungeklärte Historie | Keine Aufforderung zur Nachzahlung | Bestanden |
| Buchungsansicht | Simulierte Abfrageergebnisse vor und nach PN, mit und ohne Berechtigung | Link nur berechtigt bei offener Forderung | Bestanden im lokalen PHP-Aufruf |
| Kopieren | Zugriff auf die Zwischenablage erlaubt oder abgewiesen | Vollständiger Link oder Hinweis zum manuellen Kopieren | Bestanden mit simuliertem Browser-DOM in Node.js |
| Vollständiger Ablauf | Lokale Buchung, native Buchungsseite, Stripe-Sandbox und Mailpit | 80 einmal bezahlt, Rückmeldung und Journal stimmen, keine zweite Zahlungsaufforderung | Offen. Kein Anbieteraufruf und kein Mailversand in Phase 4b |

Die drei Läufe des PHP-Tests ergaben 17, 11 und 11 bestandene Prüfungen. Wiederholte Prüfungen sind darin enthalten. Der Test mit einem Cent prüft ausschließlich den Betragsvergleich.

## Phase 4b.2 · Leistungszeiträume ab 0.4.1

Lokaler Praxistest vor der Änderung, geprüft am 20.12.2026. Zwei Nächte vom 25. bis 27. Dezember für 160 EUR wurden bis 28. Dezember verlängert. Erstzahlung 160 EUR und Nachzahlung 80 EUR stehen im lokalen Journal. Saldo 0 EUR. Mailpit enthält die Originalrechnung. Für den Korrekturbeleg erfolgte kein Versand. Der alte Korrekturbeleg zeigt nur die ursprünglichen Aufenthaltsdaten und bleibt unverändert.

| Fall | Eingabe | Erwartung | Ergebnis |
|---|---|---|---|
| M04 Verlängerung | 25.–27.12. auf 25.–28.12.2026 | Zusätzlich 27.–28.12., Differenz +80 EUR | Lesender Vergleich des Originals mit der Buchung bestanden. Nach vorhandener Korrektur keine weitere Differenz |
| M04 Frühere Anreise | 25.–27.12. auf 24.–27.12. | Zusätzlich 24.–25.12. | Vorschautest bestanden |
| M05 Verkürzung | Abreise einen Tag früher bzw. Anreise einen Tag später | Nur entfallene Nacht kennzeichnen | Beide Vorschautests bestanden |
| M06 Verschiebung | 25.–27.12. auf 26.–28.12. | Beide Zeiträume ohne angenommene Einzelzuordnung | Datumsvergleich bestanden, keine automatische Belegerstellung |
| M01 Unveränderte Daten | Nur der Preis ändert sich | Keine zusätzliche oder entfallene Nacht | Vorschautest bestanden |
| M17 Mehrfachänderung | Ersatzrechnung, danach zwei Verlängerungen | Jede Differenz zum letzten dokumentierten Stand, Storno mit zuletzt belegtem Aufenthalt | Temporäre Belegkette, PDF-Text und Archivansicht geprüft |
| Altbestand | Korrektur ohne früher gespeicherten neuen Aufenthalt | Keine zusätzliche Nacht aus dem Original ableiten | Vorschautest bestanden |

Die Zeiträume beschreiben die Änderung der Buchung. Für einzelne Leistungspositionen ohne eigene Datumsangaben werden keine Tageswerte abgeleitet. Ein erneuter vollständiger Buchungs- und Zahlungslauf mit 0.4.1 steht aus.

## Phase 4c.1 · Lokale Rückerstattungsübersicht, Version 0.4.2

Stand 21.12.2026. RefundsTest.php prüft die lokale Auswertung mit synthetischen Historien und Journaleinträgen. Der Bedarf folgt dem bestehenden Saldo. Die Zuordnung setzt eine passende Zahlungsreferenz oder einen eindeutigen Journaleintrag voraus. Ein Prüfhinweis bleibt bei ungeklärtem Status bestehen. Über die beim Anbieter verfügbare Summe wird keine Aussage getroffen.

| Fall | Eingabe in EUR | Erwartung | Ergebnis |
|---|---|---|---|
| A, Z01 | 330 bezahlt, Wert auf 160 gesenkt | Rechnerischer Bedarf 170 | Bestanden |
| D, E | 330 bezahlt, Stornoentgelt 0 oder 80 | Bedarf 330 bzw. 250 | Bestanden |
| Z04 | 160 + 80 + 80 bezahlt, Wert 320, danach 160 | Drei Zahlungen, Bedarf 0 bzw. 160, keine automatische Verteilung | Bestanden |
| C, Z05 | Zwei lokal referenzierte Erstattungen 50 + 120 bei 330 Eingang | 170 zugeordnet, Saldo 0, Prüfstatus bleibt | Bestanden mit synthetischen Referenzen |
| Z08, Z09, P12 | Fehlgeschlagene, ausstehende oder unklare Erstattung | Keine Erfolgssumme, Bedarf ungeklärt | Bestanden |
| Z12 | Gleiche Zahlungsreferenz zweimal, einmal mit Betragskonflikt | Einfach zählen, Konflikt anzeigen | Bestanden |
| Z16 | Kein Bezug, widersprüchlicher Bezug, anderer Anbieter oder Betrag über Einzelzahlung | Keine willkürliche Zuordnung | Bestanden |
| N11, S11 | OTA oder unvollständiges Journal | Manuelle Prüfung | Bestanden für lokale Auswertung |

Die lokale WordPress-Ansicht wurde mit Leserechten auf die Datenbank geprüft. Drei getrennte Eingänge über 320 EUR ergaben keinen Bedarf. Eine weitere Buchung zeigte 10 EUR Überzahlung. Bei einer Erstattung von 210 EUR ohne Referenz blieb die Zuordnung offen. Die Ansicht zeigt keine vollständigen Zahlungsreferenzen. Anbieterabgleich, Freigabe und tatsächliche Ausführung sind offen.

## Phase 4c.2 · Manueller Stripe-Sandbox-Abgleich, Version 0.4.3

Über die Buchungsansicht wird nach Berechtigungs- und Nonce-Prüfung die Liste der Stripe-Zahlungen je PaymentIntent gelesen. Der rechnerische Rest entspricht dem eingezogenen Betrag abzüglich der von Stripe gemeldeten Erstattungen. Er ist keine Zusage über die Erstattbarkeit. Lokale Zuordnungen bleiben unverändert.

| Prüfung | Ergebnis |
|---|---|
| Synthetische Teilrückzahlung von 50 bei 160 EUR | 110 EUR Rest, fehlende lokale Zuordnung als Abweichung erkannt |
| Live-Daten, falsche Währung oder Referenz, unklare, unvollständige oder mehrfache Ergebnisse in Testobjekten | Kein eindeutiges Ergebnis |
| Ungültige Nonce in sieben lokalen Buchungsansichten | Keine Abgleichsergebnisse |
| WordPress per CLI mit gültiger Nonce und Sandbox | Eine Zahlung sowie drei getrennte Zahlungen stimmen jeweils mit dem Journal überein |
| Vollständig erstattete Sandbox-Zahlung über 210 EUR | 0 EUR Rest, Abweichung zur lokalen Einzelzuordnung erkannt |

Die Browserbedienung wurde nicht getestet. Keine Ausführung von Erstattungen.

## Phase 4c.3 · Rückerstattungsvorschau, Version 0.4.4

Nach dem manuellen Abgleich begrenzt die Vorschau den Vorschlag auf die Überzahlung und den rechnerischen Rest der ausgewählten Zahlung. Bei mehreren Zahlungen erfolgt keine automatische Verteilung. Jeder Prüfklick liest die Sandbox erneut. Die Vorschau löst keine Erstattung aus.

| Fall | Geprüftes Ergebnis |
|---|---|
| 330 EUR bezahlt, 320 EUR fällig | 10 EUR vorgeschlagen, danach 320 EUR Zahlungsstand |
| Teilbetrag 4,25 EUR | 325,75 EUR Zahlungsstand und 5,75 EUR Überzahlung |
| Drei Zahlungen, ausgeglichen | Kein Vorschlag |
| Fehlende lokale Zuordnung trotz vollständiger Stripe-Erstattung | Prüfhinweis ohne Vorschlag |
| Mehrere Zahlungen, davon eine mit 160 EUR Eingang und 50 EUR Erstattung | Manuelle Auswahl, höchstens 110 EUR aus dieser Zahlung bei 160 EUR Bedarf |

Die ersten vier Fälle wurden über den VikBooking-Hook in WordPress per CLI mit lesenden Sandbox-Abfragen geprüft. Der letzte Fall sowie ungültige Beträge, unbekannte Zahlungen und unvollständige Ergebnisse wurden mit synthetischen Daten geprüft. Die Bedienung im Browser steht aus.

## Phase 4d.1 · Lokale Erstattungsverbuchung, Version 0.4.5

Database::install_refund_operations() wurde einmalig lokal aufgerufen. Die Installation erfolgt ausschließlich explizit. Die neue Tabelle enthält keine Testvorgänge.

RefundOperationsTest.php läuft per CLI im lokalen WordPress-Admin-Kontext mit Benutzer-ID, VikBooking und Krone Finance. Der Test leitet die betroffenen Tabellen auf zufällig benannte temporäre Tabellen derselben Verbindung um. Verwendet wurden der native Datenbankadapter, die RF-Historie, der Journal-Hook und synthetische Stripe-Antworten.

| Prüfung | Ergebnis |
|---|---|
| 330 EUR bezahlt, Buchungswert auf 320 EUR gesenkt | 4,25 EUR und 5,75 EUR derselben Zahlung zugeordnet, zwei RF-Ereignisse, Zahlungsstand und Buchungswert jeweils 320 EUR |
| Ungültige Beträge, offene Reservierung, doppelte Vorgangs- oder Erstattungs-ID | Abgewiesen |
| Falscher Zahlungsbezug, Währung, Live-Modus, fehlender Erfolg oder geänderter Buchungsstand | Keine Verbuchung |
| Journal-Hook fehlt | Zahlungsstand und Historie zurückgerollt, danach einmalige lokale Verbuchung möglich |

Die Reservierung bleibt bei ungeklärtem Ergebnis bestehen. Die Bestätigung erwartet eine serverseitig abgerufene Sandbox-Antwort mit passender Vorgangs-ID in metadata.kf_request. Anbieteraufruf, Wiederabgleich nach Netzabbruch und Bedienoberfläche sind noch offen. Die Prüfung der offenen Reservierung erfolgte nacheinander, ohne parallele HTTP-Anfragen.

## Phase 4d.2 · Stripe-Sandbox, Version 0.4.6

Nach „Rückerstattung prüfen“ die Bestätigung öffnen und Buchung, Journalzahlung und Betrag kontrollieren. Bei einer Betragsänderung die Vorschau erneut prüfen. Erst „Rückerstattung verbindlich ausführen – Sandbox“ sendet die Anforderung. Die Vorgangs-ID dient als Idempotenzschlüssel und als Zuordnung in den Stripe-Metadaten.

Bei offenem Vorgang ausschließlich „Erstattungsstatus erneut prüfen“ verwenden. Der Abgleich sucht die vorhandene Erstattung und verbucht einen eindeutig bestätigten Erfolg. Bei fehlender, mehrdeutiger oder ausstehender Antwort bleibt der Vorgang offen. Auch bei endgültiger Ablehnung gibt es keine automatische Freigabe zur Wiederholung.

| Simulierter Fall | Ergebnis |
|---|---|
| Manipulierter Betrag, falsche Aktion, fehlende Berechtigung | Abgewiesen |
| Veraltete Vorschau oder geänderter Stripe-Stand | Keine Anforderung |
| Doppelte Bestätigung nacheinander | Nur eine Anforderung |
| Antwortverlust nach Annahme | Reservierung bleibt erhalten, Wiederabgleich über Vorgangs-ID |
| Fehlender, mehrdeutiger oder ausstehender Treffer | Keine Verbuchung |
| Journalausfall nach Stripe-Bestätigung | Wiederabgleich über Erstattungs-ID, einmalige Verbuchung |
| VikBooking-Seitenleiste per CLI mit simuliertem Stripe-Transport | Vorschau ohne Ausführung, danach Bestätigungsformular über 4,25 EUR mit passender Nonce |

Die SDK-Tests ersetzen den Transport und verwenden temporäre Tabellen. Ein echter Sandbox-Aufruf zur Erstattung, gleichzeitige HTTP-Anfragen und die Browserbedienung wurden nicht getestet.

## Phase 5a.1 · Finanzstatus, Version 0.5.0

Die Rechnungsdifferenz ist der zahlbare Betrag abzüglich des geprüften Rechnungswerts. Bei Storno gilt das bereits ermittelte Stornoentgelt. Die Zahlungsdifferenz entspricht dem bisherigen Saldo. Ungeklärte Beträge erscheinen als Strich.

| Fall im lokalen Bestand | Ergebnis über den VikBooking-Hook |
|---|---|
| 160 EUR Original und zwei Erhöhungen um je 80 EUR | 320 EUR Rechnungswert, ausgeglichen |
| 220 EUR Original vollständig korrigiert, 220 EUR bezahlt | 220 EUR Rechnungsdifferenz, Zahlungsdifferenz 0 EUR |
| Zwei Originale über je 350 EUR | Manuelle Prüfung, kein gemeinsamer Rechnungswert |
| 330 EUR eingegangen, 10 EUR erstattet | Zahlungsstand und Rechnungswert je 320 EUR, ausgeglichen |
| Kein zugeordnetes Dokument und unklarer zahlbarer Betrag | Handlungsbedarf, keine Rechnungsdifferenz berechnet |
| Zwei weitere Buchungen ohne Differenzen | Ausgeglichen |

FinancialStatusTest.php umfasst 14 isolierte Prüfungen. Die frühere Vorschauprüfung setzte eine noch offene Überzahlung voraus und schlug nach der Erstattung zunächst fehl. Der aktuelle ausgeglichene Stand und die separat simulierte frühere Überzahlung wurden anschließend mit simuliertem Stripe-Transport geprüft. Die visuelle Browserprüfung steht aus.

## Phase 5a.2 · Aktionen in der Finanzübersicht, Version 0.5.1

Die Schaltflächen öffnen vorhandene Ansichten. Die Ausstellung von Dokumenten und die Freigabe von Zahlungen bleiben separate Schritte.

| Fall | Geprüftes Ziel |
|---|---|
| Vollständig korrigierte Originalrechnung | Archivdetail mit Dokumentenkette |
| Mehrere Originalrechnungen | Nach Buchungs-ID gefiltertes Archiv mit genau zwei Treffern im Testfall |
| Rechnungsdifferenz mit verfügbarer Vorschau | Archivdetail mit Korrekturformular |
| Nachzahlung oder Rückerstattung | Sprung zum vorhandenen Bereich bei verfügbarem Zahlungslink bzw. Stripe-Zahlung |
| Fehlende Rechnung | Hinweis zur nativen Rechnungserstellung ohne automatischen Aufruf |
| Ausgeglichen | Keine zusätzliche Aktion |

Die Zuordnung wird in FinancialStatusTest.php geprüft. Die sieben lokalen Buchungsansichten und beide Archivziele wurden per CLI über WordPress geprüft. Für die Korrekturvorschau und die Zahlungslinks wurden die Aktionen separat simuliert. Die visuelle Browserprüfung steht aus.

## Phase 5b.1 · Interne Rechnungszuordnung, Version 0.5.2

Im Archiv mit Buchungsfilter zeigt der Vergleich alle Originalfassungen der Buchung. Markiert werden Abweichungen in den angezeigten Daten und Positionen in archivierter Reihenfolge. Die aktuelle VikBooking-Nummer ist ein Hinweis. Sie löst keine Auswahl aus.

Die Auswahl bezieht sich auf Fassungen derselben VikBooking-Rechnungs-ID. Eigenständige Rechnungen werden nicht zusammengefasst. Eine Korrektur zu einem anderen Original darf durch die Auswahl nicht ausgeblendet werden. Die Finanzübersicht prüft den Dokumentenbestand bei jedem Abruf. Bei neuen Originalen oder geänderter nativer Zuordnung ist eine erneute Prüfung nötig. Der Archivstatus der unveränderten PDFs bleibt separat bestehen.

InvoiceSelectionTest.php verwendet eine temporäre Tabelle im lokalen WordPress-CLI-Kontext. Geprüft wurden identische und abweichende Fassungen, unterschiedliche IDs, fehlende Begründung, veraltete Bestätigung, Folgeentscheidungen und Erhalt der Historie. FinancialStatusTest.php prüft die interne Auswahl und zugehörige Dokumentenkette.

Der Vergleich der beiden lokalen Fassungen zeigte abweichende Rechnungsnummern bei gleichen Positionsbeträgen. Beide möglichen Entscheidungen wurden getrennt über simulierte Leseergebnisse geprüft. Jeweils 350 EUR Rechnungswert, beide Archivkopien sichtbar. Die dauerhafte Tabelle blieb leer. Browserbedienung und erste dauerhafte Entscheidung stehen aus.

## Phase 5b.2 · Ersatzrechnung nach vollständiger Korrektur, Version 0.5.3

Nach vollständiger Rücknahme der Positionen durch eine Rechnungskorrektur kann eine bestätigte Buchung mit passenden aktuellen Leistungen eine einzelne Ersatzrechnung erhalten. Die Vorschau verweist auf Original und letzte Korrektur. Das bisherige Verfahren mit Stornorechnung bleibt erhalten.

Isoliert geprüft wurden zwei Steuersätze, 220 EUR Brutto und 14,96 EUR Steuer, ein einzelner E-Entwurf, PDF-Ausgabe mit temporärer Nummerntabelle, Wiederholung desselben Vorgangs ohne weitere Nummer und Zurückweisung einer zweiten Ersatzrechnung in der Kette. Die Tests für den bisherigen Stornoablauf bestanden ebenfalls.

Für Archiv #59 wurde über den VikBooking-Hook die Vorschau als PDF im Speicher geprüft. Keine dauerhafte Ausstellung oder Nummernvergabe. Die vollständige Bestätigung im Browser und die Archivierung dieses Belegs stehen aus.

## Phase 7b · Referenzfälle C bis E · 22.12.2026

Ausgangslage je Fall war eine bestätigte, vollständig bezahlte Buchung über 330 EUR. RefundOperationsTest.php nutzte verbindungslokale temporäre Tabellen, den VikBooking-Historienhook und den Stripe-SDK-Testclient mit simulierten Antworten. CorrectionsTest.php prüfte die Belegvorschauen separat.

| Fall | Änderung und erwartete Erstattung | Ergebnis Zahlung und Journal | Ergebnis Beleg |
|---|---|---|---|
| C | Reduzierung auf 280 EUR, dann 160 EUR. Erwartet 50 und 120 EUR zurück | Zwei zugeordnete Erstattungen. Zahlungsstand zuerst 280, dann 160 EUR. Saldo jeweils 0 EUR | Korrekturen von −50 und −120 EUR. Verbleibend 160 EUR |
| D | Kostenfreie Stornierung. Erwartet 330 EUR zurück | Eine Erstattung über 330 EUR. Zahlungsstand und Saldo 0 EUR | Vollständige Umkehr des Originals einschließlich Steuer. Restwert 0 EUR |
| E | Stornierung mit 80 EUR Entgelt. Erwartet 250 EUR zurück | Eine Erstattung über 250 EUR. Zahlungsstand 80 EUR, Saldo 0 EUR | **Offen.** Der Vergleich erkennt −250 EUR. Das Vollstorno nimmt 330 EUR zurück. Für die verbleibenden 80 EUR fehlt ein Beleg. |

Die Wiederholung jeder bestätigten Anforderung wurde abgewiesen. Es wurde kein zusätzlicher Erstattungsauftrag ausgelöst. Im ersten Lauf von C führten unterschiedliche Zeitbasen zur falschen Reihenfolge im Testjournal. Die Testdaten verwenden nun dieselbe Datumsfunktion wie VikBooking in site/helpers/history.php.

Keine echten Anbieteraufrufe, keine dauerhafte Belegerstellung und kein Mailversand in diesen Tests. Die steuerliche Behandlung des Entgelts in E bleibt fachlich zu klären. Der vollständige Ablauf mit Browser und Sandbox ist separat nachzuweisen.

## Phase 8 · No-Show, Go-Live-Konfiguration und Gaststorno-Layout · 27.12.2026

NoShowTest.php prüft die No-Show-Zustände isoliert in der PHP-CLI: Erkennung (`checked=-1` bei `status=confirmed`), Abgrenzung zu Storno und Check-in, Gebühr aus dem `RZ`-Eintrag (80 % der ersten Nacht ohne Frühstück), Erstattung ohne Beanstandung, Gebührenbeleg ohne Rechnung, Korrektur bei bestehender Rechnung, Kanalgebühr, Automatik nur mit Freigabe sowie Wartezeit und Validierung der neuen Einstellungen. 21 Prüfungen bestanden.

GuestCancellationTest.php prüft zusätzlich den Hinweis nach dem Redirect (`kf_cancelled=ok|error`) im normalen Seitenlayout; die Storno-Prüfungen selbst bleiben unverändert und rufen nun `GuestCancellation::cancel()` auf.

| Fall | Ausgangslage | Ergebnis |
|---|---|---|
| 760051900 | Website, 330 EUR bezahlt, keine Rechnung, Check-out offen | `checked=-1`, `RZ`, Gebühr 72 EUR, Gebührenbeleg `G-2026-0001` archiviert |
| 760051901 | OTA, Kanalgebühr 72 EUR | `checked=-1`, `RZ`, Gebühr 72 EUR übernommen, Gebührenbeleg `G-2026-0002`, keine Automatik |
| 760051348 | Website, 110 EUR Stripe-Sandbox, native Rechnung 63/WEB | `checked=-1`, `RZ`, Gebühr 72 EUR, 38 EUR erstattet und verbucht (`RF`, Saldo 0), Korrektur „Storno −110 EUR, Rest 0“ |

Die VikBooking-Konfiguration wurde auf `multipay=0` und `payaccpercent=100` gesetzt; `resmodcanc`, `resmodcancmin` und die Tarifregeln blieben unverändert. Die native Rechnung bei Check-out erzeugt weiterhin der VikBooking-Cronjob; Krone Finance blockiert ihn nicht und meldet Handlungsbedarf, wenn zu einer Buchung mit Gebührenbeleg später eine native Rechnung entsteht.
