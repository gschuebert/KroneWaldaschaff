# Phase 3b.7 · Testprotokoll

Die Tests liefen in LocalWP mit VikBooking 1.8.23, MariaDB 10.4 und PHP 8.4.28. WP-Cron war deaktiviert. Der bekannte PHP-Hinweis zur fehlenden Imagick-DLL beeinträchtigte die Tests nicht.

| Prüfung | Ergebnis |
| --- | --- |
| Sollfälle 1 bis 10 und 12 | Bestanden. Feste und prozentuale Raten, mehrere Belege, unbezahlte, teilweise und vollständig bezahlte Anzahlungen, Restforderung, Nullsaldo, Überzahlung, Zusatznacht und gemischte Sätze. |
| Fall 11 | Bestanden. Gesperrte Prüfung, kein Stornobeleg und kein Rückfluss. |
| Zahlungszuordnung | Bestanden. Doppelte Zahlungsreferenz und Überzuordnung abgewiesen. Spätere Zahlung wirkt nur finanziell. Kumulative Rundung 0,53 + 0,53 + 0,54 EUR. Bereits abgesetzte Anzahlungen zählen genau einmal. |
| Historie und Wiederanlauf | Bestanden. Vorschauhash, geänderte Zahlung, historischer Satzwechsel, acht parallele Ausstellungsanforderungen sowie Abbruch nach Reservierung, nach PDF und vor Festschreibung. Wiederanlauf verwendet dieselbe Nummer und bereits archivierte Datei. |
| Generator und Archiv | Bestanden. Reguläre Ausstellung bei vorhandener Schlussrechnung abgewiesen. Reservierte Schlussrechnung löst Generator-Sperrgrund aus. Archiv zählt Abschlussbetrag und Zahlung getrennt. Anzahlungszeilen und PDF-Hashes unverändert. |
| Berechtigung und Nonces | Bestanden. Sämtliche Anzahlungsaktionen antworten mit 403 bei fehlender Berechtigung oder falschem Nonce. Fehlerhafte Vorschau erhält die Formulareingaben. |
| HTTP und Mailpit | Bestanden. Archivübersicht, Detail, authentifiziertes Einzel-PDF und ZIP lieferten HTTP 200. PDF-Hashes stimmten überein. Direkter Archivzugriff lieferte HTTP 403. Expliziter lokaler Mailpit-Versand einer Schlussrechnung wurde angenommen. |
| Layout | Gemischte Anzahlung TST-ANZ-00000022 und Schlussrechnung TST-SCHLUSS-00000012 gerendert und visuell geprüft. Zahlen stehen unter den zugehörigen Tabellenüberschriften. Brutto-Einzelpreis und beide Steuergruppen sind lesbar. |
| Regressionen | Bestanden. Admin, Draft, native HTML-Vorschau, Phase 3a mit Recovery sowie Phasen 3b.1 bis 3b.6b. PHP-Syntax zusätzlich unter 8.2 und 8.4 geprüft. |

Die Integration startet aus dem Webroot mit **wp eval 'require "wp-content/plugins/krone-accounting-manager/tests/phase3b7.php";'**. KRONE_3B7_WPCLI enthält den Pfad zur WP-CLI-PHAR. Den Breakfast Manager für diesen CLI-Test überspringen, damit das Skript für die synthetischen Testpositionen einen lokalen Frühstücksadapter einsetzen kann. PHP-Datum und Aufteilungsregeln werden ausschließlich im Testprozess auf historische Testwerte gesetzt. Die synthetischen Belege verbleiben für die PDF-Abnahme im Archiv. Die temporären Buchungsdatensätze werden entfernt. Logs liegen im Sicherungsverzeichnis.

Die manuelle Abnahme durch den Betreiber und alle produktiven fachlichen Freigaben stehen aus.
