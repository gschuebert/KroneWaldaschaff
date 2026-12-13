# A5 · Testprotokoll vom 13.12.2026

Lokale WP-CLI mit PHP 8.4, Profil krone, KRONE_ACCOUNTING_CLI_TEST=1 und KRONE_3B7_WPCLI als lokalem WP-CLI-PHAR. tests/phase3c5.php über eval-file --use-include. Lokale CLI-Konfiguration auch für Kindprozesse ohne Themes, Breakfast Manager, Stripe und Channel Manager. Temporäre VBO-Tabellen, persistente synthetische Belege und Registereinträge. Kein globaler Cronlauf. Der Testtransport bricht bei unzulässigem Versand ab.

| Abnahme | Ergebnis |
|---|---|
| T08 | Ohne Original keine Inversion. Unbezahlt 90 € mit Original genau einmal invertiert. 200 € vor Rechnung bis zum bestätigten Gast-Refund als Guthaben. Generator sperrt stornierte Buchung. |
| T09 | 200 € mit RF und bereits reduzierten VBO-Summen ergeben −200 € Storno. Umgekehrte Reihenfolge mit je zwei parallelen Prozessen für Korrektur und Refund. Eine Kette, ein Rückfluss. Dashboard unabhängig von VBO. |
| T10 | 50 € von 200 € bestätigt, 30 € ausstehend und danach fehlgeschlagen. Saldo bleibt 150 €. Beim rein rechnerisch vorgegebenen Restanspruch 40 € ergeben sich 80 € bzw. 110 € ohne Vormerkung. Die tatsächliche Gebührenfreigabe bleibt gesperrt. |
| T11 | Abbruch nach Reservierung, Wiederanlauf derselben Kette. 140 € auf Ersatz angerechnet, 10 € Guthaben. Bankauftrag und Terminalabbruch ohne bestätigten Abfluss. |

## Zwölf Fachfälle aus 3c.1

1. Unbezahlt mit und ohne Beleg, wiederholte Buchungsstornierung und identische Korrektur bestanden.
2. Bezahlt vor Rechnung mit separatem Rückfluss bestanden.
3. Bezahlt nach Rechnung, parallele Korrektur und vertauschte Reihenfolge bestanden.
4. Gebühr und Nichtantritt wie gefordert gesperrt. Keine Steuergenehmigung simuliert.
5. Vollständiger Stripe-Rückfluss und doppelte Meldung aus Dashboard und VBO bestanden.
6. Teilrückfluss 50 € bei 90 € lässt 40 € offen. Kein automatischer Einbehalt.
7. Fehlversuch 90 € und endgültiger Fehlschlag nach Vormerkung ändern den bestätigten Saldo nicht.
8. Ausstehende Beträge bleiben sichtbar. Ein Timeout wird ebenfalls als ausstehend behandelt.
9. Parallele Übernahme ergibt eine Zeile. Abweichende Buchung, Betrag, Währung, fehlende ID, fehlender Eingang und Überschreitung gesperrt.
10. Aktive Buchung nach Dashboard-Rückfluss bleibt bestätigt und ohne automatische Belegkorrektur.
11. Bankauftrag vor und nach bestätigter Belastung geprüft. RU ohne Doppelabzug.
12. Kasse und Terminal mit eigenen Referenzen geprüft. Terminalabbruch und offene Vorgänge ohne Saldoänderung.

Zusätzlich bestanden die Sperren bei fehlendem Recht, verändertem Zahlungsstand, veralteter Korrekturvorschau und veraltetem Storno-Versandauftrag. Die Tests prüfen ausgewählte Reihenfolgen und Parallelfälle, keine vollständige Permutation aller Statuswechsel.

## Regression und Sichtprüfung

Admin, Draft, Profilrichtlinie, 3a mit Recovery, 3b1 bis 3b8 einschließlich 3b6b, T02 bis T07 und PHP-Syntax bestanden. 3b4 und 3b8 nutzten leere temporäre Versandtabellen zum Schutz der vorhandenen Queue. Keine externen E-Mails.

Alle 589 vor A5 erfassten PDF-Dateien behielten ihren SHA-256-Hash. Originalzeilen wurden in den Korrekturfällen verglichen. Die Sichtprüfung zeigte zunächst im Ersatzbeleg zusätzlich den alten A4-Saldo. Die Korrekturkette entfernt diesen aus dem neuen Entwurf. Die Wiederholungsprüfung prüft den Snapshot und den Nettogeldfluss. Gerenderte Belege TST-STORNO-00000168 und TST-ERSATZ-00000074 visuell kontrolliert. [Belegliste](PHASE-3C5-USER-GUIDE.md).
