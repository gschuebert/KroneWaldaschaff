# A8 · Manuelle Abnahme

In LocalWP das Rechnungsarchiv und [Mailpit](http://127.0.0.1:10000/) öffnen. Nach Empfängerpräfix **a8831696842-** filtern. Die letzte Spalte enthält die interne Mailpit-ID. Die Rechnungsnummer steht in der PDF-Anlage. Testbuchungen befanden sich ausschließlich in temporären Tabellen. Die Belege, Aufträge und Nachrichten bleiben erhalten. Ein neuer Versand kann die entfernte Testbuchung nicht mehr validieren.

| Muster | Buchung | Beleg | Auftrag | Mailpit-ID |
|---|---:|---|---:|---|
| Bezahlt | 831696843 | TST-2026-00000510 | 863 | W2L87sXQVD2cWq2Tx82nVJ |
| Offen | 831696844 | TST-2026-00000511 | 864 | JVE3nyMoEau5w7KqbtSmBZ |
| Neun Abreisen | 831696845 | TST-2026-00000512 | 865 | 9C9U5LtiZDkeRztzJKGJpD |
| Neun Abreisen | 831696846 | TST-2026-00000513 | 866 | CKLytgVC6FsDBpRZb7sUL3 |
| Neun Abreisen | 831696847 | TST-2026-00000514 | 867 | hTWhk2LbKvYrVp9NohHJb4 |
| Neun Abreisen | 831696848 | TST-2026-00000515 | 868 | LCmvrNaeyWceKiDsJA7xwy |
| Neun Abreisen | 831696849 | TST-2026-00000516 | 869 | g9Y27yhqwYvaEaPaWQ5PKz |
| Neun Abreisen | 831696850 | TST-2026-00000517 | 870 | MxUraij26F5hnAtaWKSaJJ |
| Neun Abreisen | 831696851 | TST-2026-00000518 | 871 | X59B2kCTACmNnTAwyH8P9P |
| Neun Abreisen | 831696852 | TST-2026-00000519 | 872 | 5Y3mZdyJW266j8sZKfJeXm |
| Neun Abreisen | 831696853 | TST-2026-00000520 | 873 | QqqaK89RxjhLS57DbVvHA7 |
| Später geprüft | 831696854 | TST-2026-00000521 | 874 | aCn2fGYnKwqXLCyiagjMJN |
| Nach Reservierung | 831696855 | TST-2026-00000522 | 875 | GQ3iBaonhYieRgqCv7oEDr |
| Nach PDF | 831696856 | TST-2026-00000523 | 876 | m9LzHDAXuKCyiJetYuPXvb |
| Vor Queue | 831696857 | TST-2026-00000524 | 877 | BC3Dbvqpqen6zmDd2WazGt |
| Nach Queue | 831696858 | TST-2026-00000525 | 878 | mSM88gp6qRpWrkaNnSy3Ry |
| Tageswechsel | 831696859 | TST-2026-00000526 | 879 → 882 | VrrgoHSrVZxqxTDnLspUbX |
| Cursor-Rückkehr | 831696871 | TST-2026-00000535 | 889 | QHbJ2NKMgaz57NaKRUtvcJ |
| Nächste Seite | 831696872 | TST-2026-00000534 | 888 | JX5uVyof4QFyaZUq7whcEx |
| Prozessneustart | 831696873 | TST-2026-00000536 | 890 | jk5Eo5XUT3sNr639Y9mSY9 |

## Abnahmeschritte

1. Bei 510 und 511 jeweils 90 EUR Gesamtbetrag und genau eine PDF prüfen. Der erste Fall hat keinen offenen Betrag, der zweite 90 EUR offen. Die Mails enthalten keine Zahlungsaufforderung.
2. Die neun Abreisen 512 bis 520 mit dem Archiv und der Versandhistorie vergleichen. Drei Durchgänge mit je drei Rechnungen und drei Versanddurchgänge. Die Reihenfolge von 534 und 535 zeigt das spätere Wiederaufgreifen einer übersprungenen Buchung.
3. Bei 526 den blockierten Auftrag 879 und den verknüpften Folgeauftrag 882 prüfen. Nur eine Rechnung und eine Nachricht. Bei 536 hat der zweite Prozess die reservierte Nummer übernommen.
4. Bei den folgenden Sperrfällen darf keine Mailpit-Nachricht für die angegebene Buchung vorhanden sein.

| Buchung | Belegende | Auftrag | Erwartung |
|---|---|---|---|
| 831696860 | 527 | 880 | Zahlung geändert, gesperrt |
| 831696861 | 528 | 881 | Rückfluss gemeldet, gesperrt |
| 831696862 | 529 | 883 | PDF-Integrität verletzt, gesperrt. Synthetische Datei wiederhergestellt |
| 831696863 | 530 | 884 | Empfänger geändert, gesperrt |
| 831696864 | 531 | 885 | Temporärer Fehler nach drei Versuchen |
| 831696865 | 532 | 886 | Annahme unklar, ein Versuch |
| 831696866 | 533 | 887 | Lease abgelaufen, ein Versuch |

Für 831696867 bis 831696870 entstanden keine Standardbelege. Die Fälle betreffen künftige Abreise, Storno, OTA und vorhandene native Rechnung.

Unter **Rechnungsgenerator** die Übersicht prüfen. Die Bestandszahlen enthalten ältere Testläufe. Bei unveröffentlichten Jobs wird kein nächster Termin angezeigt. Die Pausentasten steuern ausschließlich die zwei Krone-Läufe. Fortsetzen öffnet keine Produktionsfreigabe. Für die Abnahme sind keine Dispatcher-Aufrufe oder Veröffentlichungen erforderlich.

## Tägliche Checkliste für Rezeption und Buchhaltung

- [ ] Zuständigkeit festlegen. Abreisen, Altlasten und offene Korrekturen prüfen.
- [ ] VBO mit allen Zahlungsquellen und Refunds abgleichen. Nur belegte Fälle freigeben. Bei aktiven Zahlungsversuchen anhalten.
- [ ] Letzte Läufe, Überfälligkeit, Laufzeit und Abweichungen zwischen Abreisen, Archiv und Queue prüfen.
- [ ] Fehler und blockierte Aufträge einzeln klären. Bei unklarer Annahme keinen blinden Neuversand starten.
- [ ] Nach Tageswechsel erneut abgleichen. Unveränderte Nachricht bei Bedarf über die A7-Wiederaufnahme freigeben.
- [ ] Nachkontrolle der externen Quellen. Offene Fälle mit Buchungsnummer, Frist und Zuständigkeit an die nächste Schicht übergeben.

[Stopp, Wiederanlauf und Nachholung](PRODUCTION-CRON-CONFIGURATION.md) · [Testprotokoll](PHASE-3C8-TESTS.md)
