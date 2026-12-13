# A6 · Lokale Vorbereitung der Rechnungsausstellung

13.12.2026 · 0.3.17 auf Basis 5c313d2e, VBO 1.8.23. A5 manuell abgenommen. Vor Änderungen wurden Plugin und Datenbank unter %TEMP%/krone-a6-20261213154629 gesichert. SQL-Dump mit Abschlussmarke und SHA-256 181773FF8C804F3CA72B7168768C96F356AC335B6754BB582132452E583E5317.

## Stand

- Die zentrale Profilprüfung unterscheidet lokal, isolierte CLI-Regression und production. Drei unabhängige technische Sperren schützen Ausstellung, Versand und Jobs. Der lokale Entwurf kann keine öffnen. Eine Änderung von Umgebung oder Profil genügt nicht. Die Übersicht zeigt offene Voraussetzungen. Es gibt keinen aktivierbaren Echtbetrieb in dieser Version.
- Der VBO-Firmenblock invcompanyinfo und sitelogo bleiben Quellen. adminemail kann als Vorschlag dienen. Die lokale Fußzeile enthält weiterhin Testwerte. Der vorbereitete Unternehmensblock verlangt juristische Identität, Anschrift, Steuerkennung, Hotel, Telefon, Mail, Zahlungsbedingungen und bei Überweisung Bankdaten. Beim Test werden keine Entwurfsdaten als echte Identität gedruckt.
- Neue Snapshots speichern auch das Logo selbst. Alte Snapshots behalten die vorhandene Pfad- und Hashprüfung. Ein zusätzliches Audit speichert für neue lokale Standard- und Korrekturbelege den SHA-256 über Nummer, Typ, Buchung, Zeitraum, Beträge, Empfänger, Entwurf, Positionen, Steuer und Originalbezug. Es gibt keine nachträgliche Ergänzung alter Datensätze.
- Die Standardreservierung übergibt Zähler, Dokument, Zuordnung, Positionen, Steuer und Audit gemeinsam an eine Transaktion. Vor Commit existiert keine vergebene Nummer. Danach bleibt die Reservierung beim Beleg. Korrekturen nutzen die vorhandene gemeinsame Transaktion. Für Jahreskreise kommen Startwert, Journalabgleich, Obergrenze und Altbestandskontrolle hinzu. Das Testarchiv bleibt bei TST. Die seriennahen Tests verwenden eigene Tabellen und keinen echten Produktivzähler.
- Generator und Issuer prüfen den nativen Bestand. Bei neuen Belegen wird die Prüfung unter Krone-Sperre und vor Abschluss wiederholt. VBO admin/controller.php kann manuelle Rechnungen speichern und über geninvoices erzeugen. admin/cronjobs/invoices_generator.php und E-Invoicing-Helfer rufen ebenfalls generateBookingInvoice auf. Diese Wege besitzen keine gemeinsame atomare Sperre mit Krone. Eine neue VBO-Rechnung nach der letzten Prüfung ist technisch möglich. Der kontrollierte Ausschluss ist zwingender Produktionsblocker. [Betriebsprozess](PRODUCTION-CONFIGURATION.md).
- Die lokale Produktionsplanung wertet Buchungs-, Aufenthalts- und Zahlungsdatum getrennt aus. Fehlende Bestätigungshistorie, Vorjahreszahlungen vor Leistungsbeginn, ungeklärte Kanäle, frühere Buchungen und Altbelegkorrekturen bleiben gesperrt. Der bestehende Testgenerator darf weiterhin synthetische frühere Zeiträume verwenden. Die 7/3-Aufteilung und der Zeitpunkt Check-out bleiben unbestätigt.

## Ablage und Prüffrist

LocalWP verwendet einen Apache-geschützten Archivbereich. Die Standard- und Wiederanlauf-PDFs entstehen nun ebenfalls unter pending. Produktiv ist ein separates Verzeichnis außerhalb des Webroots vorgesehen. In A9 müssen Serverkonfiguration, Rechte, Aliase, Wiederherstellung und direkte Zugriffe erneut getestet werden. Keine Migration.

Die 15 Minuten gelten unverändert. Eine manuelle Vorschau kann vor Ausstellung ablaufen. Bei automatischer Verarbeitung kann bereits die Wartezeit bis zum nächsten Lauf zu lang sein. Vor Wiederanlauf ist derselbe Leistungs- und Zahlungsstand erneut zu bestätigen. Eine neue Prüfung kann die alte Warteschlangen-ID nicht ersetzen. Vor Transport muss die konkrete Freigabe weiterhin gültig sein. A7 und A8 müssen Laufzeiten und erneute Prüfung festlegen.

## Aufwand und Grenzen

Rund 15 Minuten Sitzungszeit ab Sicherung einschließlich Implementierung, zweier Regressionsdurchläufe, gezielter Tests, PDF-Prüfung und Dokumentation. Etwa acht Minuten entfielen auf Tests und begleitende Korrekturen mit zeitlicher Überschneidung. Kein Hostingtest, keine fachliche Abnahme und kein realer Zahlungs- oder Versandweg. [Tests](PHASE-3C6-TESTS.md) · [Manuelle Abnahme](PHASE-3C6-USER-GUIDE.md).
