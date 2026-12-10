# Phase 3b.1 – Integrationstestbericht

## 1. Umgebung und Schutz

Alle Datenbank-/PDF-Integrationstests liefen auf der lokalen WordPress-Installation mit `WP_ENVIRONMENT_TYPE=local`, deaktiviertem WP-Cron und dem lokalen MariaDB-Dienst. Die Datenbanksicherung wurde vor den Integrationstests erstellt. Die Tests verwendeten keine produktiven Rechnungsnummern; die neue Rechnungsgruppe nutzt ausschließlich `TST-3B1F`.

Die Testprozesse riefen weder E-Mail-/SMS-Funktionen noch Zahlungs-, Channel-Manager-, Cron- oder Versandpfade auf. Es wurden keine externen Verbindungen initiiert. Der private Archivpfad antwortete auf den lokalen HTTP-HEAD-Test mit 403.

## 2. Regressionstests

| Test | Soll | Ist | Ergebnis |
|---|---|---|---|
| `tests/run.php` | Parser-/Runtime-Fixtures, Blocker und synthetische Szenarien | 12 Szenarien bestanden; nativer Parser separat ausgeführt | Bestanden |
| `tests/draft.php` | Zentrale Rundungs-, Summen- und Blockerregeln | Referenzfälle, OTA-Parität und 199 Cent-Rundungsfälle bestanden | Bestanden |
| `tests/admin.php` | Admin-Entwürfe, Regelhistorie und nur lesende Vorschau | Einstellungen, native Erkennung und Vorschaupfade bestanden | Bestanden |
| `tests/phase3a.php` | Wiederholung, Summen, Integrität und Blocker | 7 Fälle bestanden; bereits vorhandene Testbelege wurden idempotent zurückgegeben | Bestanden |
| `tests/phase3b1.php` | Neue Layout-PDFs, Beträge, Snapshots, Integrität, Mehrseitigkeit und Wiederholung | 10 neue PDFs; alle Assertions bestanden | Bestanden |

Die Recovery- und Parallel-Worker-Skripte aus Phase 3a wurden nicht erneut ausgeführt: Sie verwenden die Buchungs-IDs 900098 und 900099, für die bereits ausgestellte Belege vorhanden sind. Die Recovery-Datei setzt einen ausgestellten Beleg absichtlich auf `failed` und rendert ihn erneut. Das hätte die Vorgabe verletzt, bereits ausgestellte Belege nicht zu verändern. Die früheren Originaldateien und ihre Hashes blieben unangetastet.

## 3. Soll-/Istwerte der gerenderten Rechnungen

Netto, Steuer und Brutto wurden sowohl gegen `Krone_Accounting_Draft` als auch gegen die aus den komprimierten PDF-Textstreams gelesenen Beträge geprüft. Werte in EUR.

| Fall | Testnummer | Soll netto | Ist PDF netto | Soll Steuer | Ist PDF Steuer | Soll brutto | Ist PDF brutto | Seiten | SHA-256 |
|---|---|---:|---:|---:|---:|---:|---:|---:|---|
| Einzelzimmer inkl. Frühstück | `TST-3B1F-00000001` | 65,14 | 65,14 | 4,86 | 4,86 | 70,00 | 70,00 | 1 | `5bbf490a39c394b71e7718f7db65d3dfef3f503ec9f06252065eb481bbce6e40` |
| Premium-Einzelzimmer inkl. Frühstück | `TST-3B1F-00000002` | 130,56 | 130,56 | 9,44 | 9,44 | 140,00 | 140,00 | 1 | `24795e2295f467c230816f3ba64f9d903fead533ade49703a4332cf68433e7a5` |
| Doppelzimmer, zwei Personen | `TST-3B1F-00000003` | 102,24 | 102,24 | 7,76 | 7,76 | 110,00 | 110,00 | 1 | `1967e41859ca01b485c3f84914fc53a361dc56b7111b563d2b15000d7ed60199` |
| Zwei Übernachtungen | `TST-3B1F-00000004` | 204,47 | 204,47 | 15,53 | 15,53 | 220,00 | 220,00 | 1 | `5511a6ca4e3c87391350956f37232af856bc4d109171edc9646ba34ea2cf276e` |
| Mehrzimmerbuchung | `TST-3B1F-00000005` | 149,25 | 149,25 | 10,75 | 10,75 | 160,00 | 160,00 | 1 | `0120974e985bc746924f5468d525ae9fff02e88313c0c0a96af8db04044ea46d` |
| Privatkunde | `TST-3B1F-00000006` | 65,14 | 65,14 | 4,86 | 4,86 | 70,00 | 70,00 | 1 | `b59b6194e0d062515a9d6bfaa4086840e866a8131522eed96cd7094c2fb046e0` |
| Firmenkunde | `TST-3B1F-00000007` | 130,56 | 130,56 | 9,44 | 9,44 | 140,00 | 140,00 | 1 | `fb5fac632acd73b7129455314373cc26deb546a7e5c91f70e23e3e93a7631e23` |
| Kostenpflichtige Zusatzleistung | `TST-3B1F-00000008` | 75,23 | 75,23 | 6,77 | 6,77 | 82,00 | 82,00 | 1 | `ca6b05aa0cfdf20e695b52496b95b1352d0402c40c36684d71f65076732959c2` |
| Mehrseitige Rechnung (16 Zimmer) | `TST-3B1F-00000009` | 1.042,21 | 1.042,21 | 77,79 | 77,79 | 1.120,00 | 1.120,00 | 3 | `b188d7e5bdb6aa5ebf48244e3cd6a9508e0e3cb901306b9230f8636aadf4e443` |
| Ohne inkludiertes Frühstück | `TST-3B1F-00000010` | 65,42 | 65,42 | 4,58 | 4,58 | 70,00 | 70,00 | 1 | `715b63c5fc117794725688ed84ff36b50dad22f1d6578949697e7be2385d7a04` |

Alle Belege enthalten das eingebettete Original-Logo, deutsche Datums-/EUR-Formatierung, Positionsteuer und Steuerzusammenfassung. Der Mehrseitentest ergab drei Seiten; der Positionskopf ist auf Folgeseiten wiederholt. Die PDF-Textstreams enthalten weder `TEST-2026-1` noch `Regelversion`.

## 4. PDF-Testdateien

Die Dateien liegen im geschützten Verzeichnis `wp-content/krone-private-invoices/test/`:

1. [Einzelzimmer](../../krone-private-invoices/test/TST-3B1F-00000001-5bbf490a39c3.pdf)
2. [Premium-Einzelzimmer](../../krone-private-invoices/test/TST-3B1F-00000002-24795e2295f4.pdf)
3. [Doppelzimmer, zwei Personen](../../krone-private-invoices/test/TST-3B1F-00000003-1967e41859ca.pdf)
4. [Zwei Übernachtungen](../../krone-private-invoices/test/TST-3B1F-00000004-5511a6ca4e3c.pdf)
5. [Mehrzimmerbuchung](../../krone-private-invoices/test/TST-3B1F-00000005-0120974e985b.pdf)
6. [Privatkunde](../../krone-private-invoices/test/TST-3B1F-00000006-b59b6194e0d0.pdf)
7. [Firmenkunde](../../krone-private-invoices/test/TST-3B1F-00000007-fb5fac632acd.pdf)
8. [Kostenpflichtige Zusatzleistung](../../krone-private-invoices/test/TST-3B1F-00000008-ca6b05aa0cfd.pdf)
9. [Mehrseitige Rechnung](../../krone-private-invoices/test/TST-3B1F-00000009-b188d7e5bdb6.pdf)
10. [Ohne inkludiertes Frühstück](../../krone-private-invoices/test/TST-3B1F-00000010-715b63c5fc11.pdf)

## 5. Integrität und Unveränderlichkeit

- Vor Designänderung wurden 10 vorhandene Accounting-Manager-Belege und ihre gespeicherten SHA-256-Werte inventarisiert.
- Nach allen Tests stimmten Datenbankhash und Datei-SHA-256 bei allen 10 Dokumenten unverändert überein: **10/10 unverändert**.
- Jeder neue Testbeleg bestand die Archiv-/Hash-/Größen-/PDF-Headerprüfung.
- Wiederholte Ausstellung derselben Testbuchung lieferte dasselbe Dokument und denselben PDF-Hash.
- Es gab keine neue Spaltenmigration. Die Designversion und Renderingparameter liegen im vorhandenen `draft_snapshot`.
- Eine frühere Entwicklungs-Probelaufgruppe mit dem Prefix `TST-3B1` wurde ebenfalls nie überschrieben und bleibt als separate lokale Testbeleggruppe im privaten Archiv erhalten. Die freizugebende Testgruppe ist `TST-3B1F`.

## 6. Steuerlicher Parservergleich und Einschränkungen

Die bestehenden Parser-Fixtures zeigen weiterhin eine Differenz beim nativen VikBooking-Parser: Bei 70,00 EUR ergeben zentrale Berechnung und PDF-Modell **65,14 EUR netto / 4,86 EUR Steuer**, der native Parser dagegen **65,13 EUR netto / 4,87 EUR Steuer**. Diese Abweichung ist nicht Bestandteil des Layouts und wurde nicht in die zentrale Berechnung übernommen. Bei nicht bestätigten Steuerfällen bleibt die Ausstellung blockiert.

Die Firmen-/Privatkunden-PDFs sind synthetisch. Zahlungsbedingungen, Bankdaten, vollständige Rechtspflichtangaben, tatsächliche Kundendaten und rechtliche Steuerbehandlung wurden nicht festgelegt. Diese Punkte benötigen fachliche Bestätigung vor einer produktiven Nutzung.
