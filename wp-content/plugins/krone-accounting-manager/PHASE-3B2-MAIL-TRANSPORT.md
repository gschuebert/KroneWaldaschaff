# Phase 3b.2 – Dokumentation des lokalen Mailtransports

## Transportpfad

`Krone_Invoice_Mailer` ist vom Transport über `Krone_Invoice_Mail_Transport` getrennt. Die lokale Implementierung `Krone_Mailpit_Transport` verwendet PHPMailer direkt und verbindet sich ausschließlich mit:

- Mailpit-API: `127.0.0.1:10000`
- Mailpit-SMTP: `127.0.0.1:10001`
- Verifizierte LocalWP-Version: `v1.24.1`

Vor einem SMTP-Aufruf müssen die API `/api/v1/info` eine versionierte Mailpit-Antwort und der SMTP-Endpunkt den Mailpit-spezifischen Begrüßungstext liefern. Ist eine Prüfung nicht erfolgreich, wird kein Versand über einen Ersatztransport versucht. Es gibt keinen `wp_mail()`-Fallback, keinen konfigurierbaren Host und keine externen SMTP-Zugangsdaten.

Absender und Empfänger sind in dieser lokalen Version absichtlich fest:

- Absender: `Hotel Krone <rechnung@example.test>`
- Zulässiger Empfänger: gültige E-Mail-Adresse unter `@example.test`
- SMTP-Host: Loopback-Adresse `127.0.0.1`

Alle drei Bedingungen werden im Versandpfad serverseitig geprüft. Nicht lokale Ausführungsumgebungen, nicht ausgestellte/nicht synthetische Belege und nicht zulässige Empfänger werden blockiert. Die Adminoberfläche erlaubt keine Freitext-HTML-Eingabe; Vorlagen werden bereinigt und HTML-Ausgabe escaped.

## Belegintegrität und Nachricht

Der Transport verwendet nur den privaten Archivpfad des ausgestellten Dokuments. Die Integritätsprüfung vergleicht PDF-Kopf, gespeicherte Größe und SHA-256 vor der Dienstübergabe und erneut unmittelbar vor SMTP-Versand. Der Attachment-Pfad ist das unveränderte Original, mit MIME-Typ `application/pdf` und Dateiname aus der archivierten Rechnungsnummer.

Die Adminoberfläche zeigt vor dem Versand Empfänger, Betreff, HTML-Inhalt und PDF-Dateiname/-Hash/-Größe. Zur Auftragsanlage wird ein Hash aus Empfänger, Sprache, Betreff, Text-/HTML-Inhalt, Absender, Dateiname und PDF-Metadaten gespeichert. Unterscheidet sich die Nachricht beim Versand von der bestätigten Vorschau, wird der Auftrag als `blocked` beendet.

Für den SMTP-DATA-Abschluss werden positive Annahme, eindeutige Ablehnung und unklarer Ausgang getrennt. `accepted_by_mailer` dokumentiert ausschließlich die Mailpit-Annahme. Ein Timeout/Abbruch ohne eindeutiges Ergebnis wird `unknown`; es erfolgt kein automatischer Retry.

## Sicherheitsnachweis und Grenze

Im erfolgreichen Integrationstest wurden in Mailpit Betreff, Absender, Empfänger, HTML, PDF-Dateiname, MIME-Typ, Größe und Attachment-SHA-256 geprüft. Beide Nachrichten gingen ausschließlich an `@example.test`; beide Attachment-Hashes stimmten mit dem jeweiligen archivierten Original überein. Siehe [PHASE-3B2-REPORT.md](./PHASE-3B2-REPORT.md) und [PHASE-3B2-TESTS.md](./PHASE-3B2-TESTS.md).

Diese Beschränkungen verhindern, dass der Accounting Manager eine Adresse außerhalb der lokalen Testdomain an den SMTP-Transport übergibt. Sie sind keine allgemeine Betriebssystem-Firewall und prüfen nicht jede mögliche Mailpit-Relay-/Egress-Konfiguration des Hosts. Vor einer produktiven Transport- oder Empfängeränderung müssen Relay-Konfiguration und Netzwerkausgang separat verifiziert und freigegeben werden. In dieser Phase wurden keine externen Empfänger adressiert.
