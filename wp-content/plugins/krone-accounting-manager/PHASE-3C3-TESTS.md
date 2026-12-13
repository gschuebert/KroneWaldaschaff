# Phase 3c.3 · T04 und Regression

Stand 13.12.2026 · Lokal mit PHP 8.4.28 und installierter VBO-Version 1.8.23. Alle Beträge und Steuersätze in den Rechenfällen sind synthetisch.

## Ergebnis

45 erfolgreiche Prüfungen im letzten Lauf von tests/phase3c3.php. Keine Warnung im Abschlusslauf. Das Skript nutzt das A2-Profil krone und eine lokale CLI-Identität mit Administrator für die Freigabe. Die beiden realen Frühstücksoptionen werden zunächst nur gelesen und auf Sperre geprüft. Danach überdecken temporäre MariaDB-Tabellen die vier Tabellen optionals, orders, ordersrooms und orderhistory in der Testsitzung. Der Test verwendet den nativen VBO-Dispatcher mit synthetischen Historieneinträgen, den echten VBO-Optionsleser und die lokalen Steuerzeilen. Die Frühstückserkennung ist im CLI-Prozess durch eine definierte Testantwort ersetzt.

| Fall | Geprüftes Ergebnis |
|---|---|
| 1 · Doppelzimmer | 70,00 Übernachtung, 14,00 Speisen, 6,00 Getränke, zusammen 90,00 EUR |
| 2 · 19 % | 11,90 EUR zusätzlich, davon 10,00 netto und 1,90 Steuer. Gesamt 101,90 EUR |
| 3 · 7 % | 10,70 EUR zusätzlich, davon 10,00 netto und 0,70 Steuer. Gesamt 100,70 EUR |
| 4 · beide | Fünf Positionen, 94,70 EUR brutto zu 7 % und 17,90 EUR zu 19 %. Gesamt 112,60 EUR. Beide Zusatzleistungen je einmal in der gerenderten Admin-Vorschau |
| 5 · drei Nächte | 270,00 plus einmal 12,00 ergibt 282,00 EUR |
| T04 | 200,00 plus einmal 12,00 ergibt 212,00 EUR. Zwei Zimmerzeilen mit getrennten Leistungen ergeben 202,60 EUR |
| Vor Ausstellung | Hinzufügen verwirft Generatorvorschau und alten Draft. Entfernen verwirft früheren Draft. Änderung auf Menge zwei sperrt die Ausgabe |
| Historie und Steuer | Fehlender Preisnachweis, unbekannte Option, befüllte freie Kosten, fehlende oder unbekannte Steuer-ID, Wechsel der Steuerzuordnung und geänderter Stammpreis blockiert |
| Varianten | Doppelte ID in einer Zimmerzeile, ungültige Menge, Mengenwahl, Personen-, Nacht-, Prozent-, Höchstpreis und Preisfilter blockiert. Beide nativen Frühstücksoptionen blockiert |
| Abgleich | Centabweichung des Zimmerwerts oder der VBO-Summe blockiert. Änderung von totpaid lässt die Positionen gleich. Vermindertes total bei Refund blockiert |
| Generator und PDF | Standardrechnung erstellt. Steuer-ID und Bruttocent in den gespeicherten Zeilen, Options-ID im Snapshot, TST Garage und 101,90 im dekomprimierten PDF sowie Integrität geprüft |
| Nach Ausstellung | Ergänzung und Entfernung stoppen den Wiederaufruf und die automatische Verarbeitung. Vollständige ursprüngliche Dokumentzeile und PDF-Integrität unverändert |

## Reproduktion und Nebenwirkungen

Wie in [3c.2](PHASE-3C2-TESTS.md) die isolierte LocalWP-CLI mit KRONE_ACCOUNTING_CLI_TEST=1, Profil krone, ohne Breakfast Manager, Vik Stripe, VikChannelManager und Themes verwenden. Keine permanente Definition von KRONE_ACCOUNTING_FIXED_OPTIONS für den Test. WP-CLI eval-file --use-include mit dem absoluten Pfad zu tests/phase3c3.php aufrufen. Das Skript setzt seine Freigabeliste nur im Prozess. Jeder erfolgreiche Lauf erzeugt einen echten lokalen TST-Archivbeleg und einen Generatorprotokolleintrag. Administrative Sichtprüfung am letzten Beleg TST-2026-00000129. Die weiteren A3-Läufe erzeugten die Endnummern 116, 117 und 128. Keine nachträgliche Löschung oder Wiederverwendung dieser Nummern.

Nachkontrolle ergab zwei unveränderte native Optionen, weiterhin 45 belegte Optionszeilen und keine verbleibenden A3-Nachweisoptionen. Frühe Testfehler betrafen die gleichnamige temporäre Tabellenerstellung sowie inaktive VBO-Gästeparameter. Gelöst über SHOW CREATE TABLE und Unterscheidung der reinen Gästeart von aktiven Grenzen. Die CLI-Ausgabe wird bis nach der VBO-Sitzungsinitialisierung gepuffert.

## Regression

Alle 16 bisherigen Skripte bestanden im Lauf 13:11:09–13:12:20. Direkt admin.php, draft.php, run.php, phase3c2-policy.php. Mit WP-CLI phase3a.php, phase3a-recovery.php, phase3b1.php bis phase3b8.php einschließlich phase3b6b.php sowie phase3c2.php. Gleiche Profiltrennung und prozesslokaler Legacy-Vorlagenfilter für 3b.2 wie im A2-Protokoll. Historische ZIP-Downloads, Originalzeilen und Hashes blieben in den Bestandstests unverändert. PHP-Lint über alle 54 Dateien bestanden.

Offen bleiben die manuelle Abnahme, eine echte freigegebene Nicht-Frühstücksoption und der Test des vollständigen Buchungswegs mit dieser Option. Die synthetische Prüfung vermeidet Folgevorgänge der nativen Buchungssteuerung. Keine Freigabe für Gastbuchungen, OTA, Live-Steuerregeln oder Produktivversand.
