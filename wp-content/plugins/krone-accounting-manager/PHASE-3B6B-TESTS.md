# Phase 3b.6b · Testprotokoll

Die Integration lief in LocalWP unter PHP 8.4.28 mit VikBooking 1.8.23, MariaDB 10.4 und deaktiviertem WP-Cron. Der bekannte Hinweis zur fehlenden Imagick-DLL beeinträchtigte die Tests nicht.

| Prüfung | Ergebnis |
| --- | --- |
| Sieben Zahlenbeispiele | Bestanden. Original, negative Gegenbuchung, Ersatzsummen, Restforderung und Überzahlung entsprechen der Spezifikation. |
| Zahlungszuordnung | Bestanden. Zwei Einzelereignisse je Buchung, Sperre für doppelte Referenzen, Abstimmung gegen totpaid, Zuordnung der bestätigten Centbeträge ohne erneute Zahlungserfassung. |
| Originaldaten | Bestanden. Originalzeilen einschließlich Snapshots und Dateien einschließlich SHA-256 sind unverändert. |
| Freigabe und Parallelität | Bestanden. Falscher Hash und widersprüchliche Zahlungsstände werden blockiert. Acht parallele Bestätigungen liefern denselben Vorgang. |
| Wiederanlauf | Bestanden. Fehler nach Reservierung, nach Erstellung eines PDFs und vor dem gemeinsamen Abschluss. Beide Belege blieben bis zum Wiederanlauf unausgestellt, ihre Nummern gleich. Das bereits archivierte PDF behielt seinen Hash. |
| Generator und Archiv | Bestanden. Blockierung abgeschlossener Vollstornos und vorhandener Ersatzrechnungen. Der gemeinsame Archivsaldo entspricht dem Ersatz bzw. null. |
| Berechtigungen und Nonces | Bestanden. Zahlungsbestätigung, Vorschau, Ausstellung und Wiederanlauf verweigern fehlende Berechtigung und fehlerhafte Nonces. |
| Download und Versand | Bestanden. Einzel-PDF und ZIP über lokales authentifiziertes HTTP lieferten byteidentische PDFs. Ein direkter Archivzugriff ergab HTTP 403. Die Integration prüfte zusätzlich ein ZIP mit beiden Folgebelegen und den separat angeforderten Mailpit-Versand. |
| Regressionen | Bestanden. Admin, Draft, native HTML-Vorschau, Phase 3a samt Recovery und Phasen 3b.1 bis 3b.6a. |
| PHP-Syntax | Bestanden unter PHP 8.2 und 8.4. |

Der Integrationstest verwendet WP-CLI mit dem Pfad zur WP-CLI-PHAR in KRONE_3B6B_WPCLI. Aus dem Webroot startet er mit **wp eval 'require "wp-content/plugins/krone-accounting-manager/tests/phase3b6b.php";'**. Die neu ausgestellten synthetischen Testbelege bleiben im lokalen Archiv. Die eigens angelegten Buchungsdatensätze werden entfernt. Testlogs liegen im Sicherungsverzeichnis.

Die visuelle Abnahme des PDF-Layouts und die fachliche Abnahme der sieben lokalen Fälle stehen aus.
