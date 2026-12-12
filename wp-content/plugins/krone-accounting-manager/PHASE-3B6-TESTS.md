# Phase 3b.6 – Testprotokoll

Die Tests liefen am 12. Dezember 2026 in LocalWP mit VikBooking 1.8.23, MariaDB 10.4 und PHP 8.4.28. DISABLE_WP_CRON war aktiv. Die Scripts verwendeten ausschließlich synthetische Belege. Ein bekannter PHP-Startwarnhinweis zur fehlenden Imagick-DLL beeinträchtigte die Ergebnisse nicht.

| Prüfung | Ergebnis |
| --- | --- |
| Vollstorno für 7 %, 19 % und gemischte Sätze | Bestanden. Separate Stornobelege inklusive Übernachtung, Frühstück und Zusatzleistung, exakte negative Netto-, Steuer- und Bruttocents. |
| Historische Sätze, Regelversion und Rundung | Bestanden. Pro Position bleiben die eingefrorenen Steuersätze und Centverteilungen erhalten. Leistungszeitraum und ursprüngliche Regelversion sind unverändert. |
| Wiederholung und Parallelität | Bestanden. Acht WP-CLI-Worker lieferten dieselbe Stornobeleg-ID. Eine abweichende Wiederholung und eine veraltete Vorschau wurden blockiert. |
| Zahlungszustand | Bestanden. Eine Zahlung nach der Vorschau verhinderte die Reservierung. Eine Zahlung während des Renderns verhinderte die Festschreibung. |
| Wiederanlauf | Bestanden. Ein injizierter PDF-Fehler ließ die reservierte Nummer bestehen. Der Wiederanlauf stellte denselben Stornobeleg aus. Ein archiviertes und bereits integritätsgeprüftes PDF konnte mit derselben Nummer fertiggestellt werden. |
| Original und Belegkette | Bestanden. Zeile einschließlich Snapshots und physischer SHA-256 der synthetischen Originale waren unverändert. Die Relation reverses verweist auf das Original. |
| Archiv und Kennzahlen | Bestanden. Buchungssuche liefert Original und Storno. Beim gemeinsamen Filter beträgt der Bruttosaldo null. |
| Capability und Nonces | Bestanden. Beide Stornoaktionen antworteten mit 403 bei fehlender Berechtigung und bei ungültigem Nonce. |
| HTTP-Download | Bestanden. Authentifizierte Übersicht, Detailansicht, Einzel-PDF und ZIP lieferten HTTP 200. Der PDF-Hash stimmte beim Einzel-Download und nach ZIP-Entpacken überein. Direkter Dateizugriff lieferte HTTP 403. |
| Versand über Mailpit | Bestanden. Der vorhandene Queuepfad nahm den Stornobeleg an. Der ausdrücklich gestartete Testversand an phase3b6@example.test lieferte den geprüften Stornoanhang. |

Für den Einzeltest genügt **php tests/phase3b6-preview.php** aus dem Pluginordner. Die WordPress-Integration benötigt die aktive lokale Site und den WP-CLI-PHAR-Pfad in KRONE_PHASE3B6_WPCLI. Aus dem Webroot läuft sie über **wp eval 'require "wp-content/plugins/krone-accounting-manager/tests/phase3b6.php";'**. Die neu ausgestellten synthetischen Belege verbleiben für die Abnahme im Archiv. Die eigens angelegten Buchungsdatensätze und temporären ZIP-Dateien wurden entfernt.

## Regressionen und offene Abnahme

Die Suites für Admin, Draft, native HTML-Vorschau, Phase 3a einschließlich Recovery und Phase 3b.1 bis 3b.5 liefen erfolgreich. Die Regressionsläufe verwendeten unveröffentlichte Testjobs und Mailpit. Die Protokolle liegen neben dem lokalen Backup.

Teil- und Betragskorrekturen, formelle Korrektur und Storno mit Neuausstellung sind bis zur Freigabe der jeweiligen Fallregeln gesperrt. Entsprechende Ausstellungs- und Überkorrekturtests stehen aus. Die visuelle Browserabnahme des PDF-Layouts wurde nicht durchgeführt.
