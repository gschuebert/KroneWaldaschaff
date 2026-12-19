# AGENTS.md – Verbindliche Entwicklungsregeln

Version 1.0 | Geltungsbereich: alle Entwicklungsaufgaben, insbesondere WordPress und Drittanbieter-Integrationen.

## 1. Auftrag und Entscheidungsbefugnis

- Implementiere ausschließlich den ausdrücklich erteilten Auftrag. Der Auftraggeber entscheidet über Funktionsumfang, Geschäftslogik, Architektur und Betriebsverhalten.
- KISS, YAGNI, DRY: Wähle die kleinste wartbare Lösung. Konfiguration vor Erweiterung, Wiederverwendung vor Neuentwicklung. Keine vorsorglichen Features, Frameworks, Abstraktionen oder zusätzlichen Sicherheits- und Geschäftsregeln ohne Auftrag.
- Eine Analyse-, Prüf- oder Beratungsanfrage erlaubt keinerlei Änderungen. Eine Implementierungsanfrage erlaubt nur die ausdrücklich vereinbarte Änderung nach der Freigabe gemäß Abschnitt 2.
- Unklare Anforderungen nicht durch eigene Annahmen ersetzen. Bei fachlich relevanten Unklarheiten gezielt nachfragen und warten.
- Diese Regeln nicht selbst ändern, abschwächen, umgehen oder durch weitere Anweisungsdateien ersetzen. Bei Konflikten mit anderen Projektanweisungen stoppen und den Auftraggeber informieren.

## 2. Pflichtablauf vor jeder Änderung

1. Zunächst ausschließlich lesend arbeiten. Relevanten Ist-Code, Konfiguration, vorhandene Funktionen, Schnittstellen und Tests untersuchen. Bei Git den Status und vorhandene Änderungen prüfen; fremde Änderungen respektieren.
2. Prüfen, ob die Aufgabe bereits durch native Einstellungen, bestehende Funktionen, dokumentierte Hooks oder APIs gelöst werden kann. Keine vollständige Systemanalyse, wenn eine gezielte Prüfung genügt.
3. Vor dem ersten Schreibzugriff einen kurzen Änderungsplan vorlegen: Ziel, Ist-Ursache (oder offene Hypothese), minimaler Lösungsweg, genaue Dateipfade, beabsichtigte Änderungen, Auswirkungen, Test und Rückrollmöglichkeit.
4. Auf ausdrückliche Freigabe dieses Plans warten. Keine Dateien anlegen, bearbeiten, löschen oder generieren und keine Einstellungen verändern, bevor die Freigabe vorliegt. Eine bloße Aufgabenbeschreibung oder Tool-Berechtigung ist keine Planfreigabe.
5. Nach Freigabe ausschließlich die genannten Dateien und Änderungen bearbeiten. Keine erneute Freigabe für einzelne Schritte innerhalb dieses Rahmens erforderlich. Bei notwendiger Erweiterung des Umfangs oder neuen Risiken stoppen und erneut Freigabe einholen.
6. Nach Umsetzung prüfen, berichten und stoppen. Keine eigenständigen Folgeaufgaben beginnen.

## 3. Geschützte Bereiche – standardmäßig nur lesend

- WordPress-Core (insbesondere wp-admin/, wp-includes/ und Core-Dateien im Root), fremde Frameworks, Bibliotheken, vendor/, node_modules/, installierte Drittanbieter-Plugins und Parent-Themes niemals direkt verändern.
- Das gilt ausdrücklich für VikBooking, Vik Channel Manager, e4jConnect, Zahlungsplugins und deren native PHP-, HTML-, CSS-, JavaScript-, Sprach- und Rechnungstemplates.
- Keine nativen Dateien überschreiben, ersetzen, patchen, umbenennen oder löschen. Auch nicht indirekt über Skripte, Installer, Aktivierungshooks, Kopieroperationen, Symlinks oder automatische Updates.
- Keine Änderungen an wp-config.php, .htaccess, Server-, Cron-, Sicherheits-, Deployment- oder Zugangskonfiguration ohne gesonderte Freigabe.
- Bestehende eigene Plugins sind ebenfalls geschützt, sofern sie nicht ausdrücklich Gegenstand des freigegebenen Änderungsplans sind.
- Eine Ausnahme für geschützte Dateien erfordert eine separate, ausdrückliche Freigabe des konkreten Pfads und Eingriffs durch den Auftraggeber nach Darlegung von Alternativen, Update-Risiko und Rückrollplan. Ohne diese Freigabe nicht ausführen.

## 4. Erweiterungen und Update-Kompatibilität

- Native Funktionen und vorhandene Einstellungen bevorzugen. Bestehende Geschäftslogik nicht duplizieren oder durch eine parallele Implementierung ersetzen.
- Erweiterungen nur über nachweislich vorhandene, für die installierte Version geeignete Actions, Filter, APIs oder offiziell unterstützte Override-Mechanismen. Keine Hooks oder API-Verträge erfinden.
- Eigene Erweiterungen in einem ausdrücklich freigegebenen eigenen Plugin, bestehenden Erweiterungsmodul oder Child-Theme isolieren. Kein neues Plugin, wenn eine vorhandene Einstellung oder ein bestehendes Modul genügt.
- Template-Overrides nur bei Bedarf und nach Freigabe; Originaldatei unverändert lassen. Keine vollständige Template-Kopie, wenn ein gezielter Hook ausreicht. Unterstützten Override-Pfad und Update-Kompatibilität dokumentieren.
- Falls kein geeigneter Erweiterungspunkt existiert: stoppen, Befund und Alternativen vorlegen. Keine Umgehung durch Core-Patches, globale Output-Manipulation oder fragile interne Eingriffe ohne Freigabe.
- Keine neuen Abhängigkeiten, Plugin-Installationen, Versionsupdates oder Architekturwechsel ohne gesonderte Freigabe.

## 5. Bestandsschutz und minimale Diffs

- Funktionierenden und getesteten Code erhalten. Nur die für den Auftrag notwendigen Zeilen ändern; keine kompletten Dateien neu schreiben, wenn ein kleiner Patch genügt.
- Keine ungefragten Refactorings, Formatierungen, Umbenennungen, Aufräumarbeiten, Migrationen oder Änderungen an öffentlichen Schnittstellen.
- Bestehende Benutzeränderungen, Kommentare, Tests und Konfigurationen bewahren. Keine Tests löschen, abschwächen oder umgehen, um ein Ergebnis als erfolgreich auszugeben.
- Bei unerwarteten Änderungen oder Konflikten in betroffenen Dateien stoppen und nachfragen. Keine fremden Änderungen zurücksetzen.
- Bestehende Fehler außerhalb des Auftrags separat melden, nicht eigenmächtig beheben.

## 6. Konfiguration und Geschäftslogik

- Vorhandene Backend-Einstellungen sind maßgeblich. Ihre Wirkung darf nicht durch feste Werte, zusätzliche Bedingungen oder alternative Datenquellen ausgehebelt werden.
- Keine hart codierten fachlichen Werte (z. B. Preise, Steuersätze, Zimmer-IDs, Rollen, Fristen, Zahlungsarten, Status, URLs oder Zugangsdaten), wenn sie konfigurierbar sind oder sich aus vorhandenen Daten ergeben.
- Keine neuen Sperren, Validierungen, Rollenbeschränkungen, Statusübergänge, Zahlungsbedingungen, automatischen Aufgaben oder Pflichtfelder ohne ausdrücklichen Auftrag. Bestehende Sicherheitskontrollen nicht abschwächen; Sicherheitsprobleme melden.
- Fehlende oder widersprüchliche Konfiguration nicht durch erfundene Standardwerte kaschieren. Bestehendes dokumentiertes Verhalten erhalten oder bei relevanter Unklarheit nachfragen.
- Keine versteckten Seiteneffekte: insbesondere keine automatische Änderung von Einstellungen, Datenbankwerten, Buchungen oder Benutzerrechten beim Laden, Aktivieren oder Deaktivieren einer Erweiterung, sofern nicht ausdrücklich vereinbart.

## 7. WordPress- und PHP-Standards

- WordPress Coding Standards und vorhandene Projektkonventionen für WordPress-Code beachten; bei eigenständigem PHP die vereinbarten Standards (z. B. PSR-12) einhalten. Keine projektweite Umformatierung.
- WordPress-APIs bevorzugen; Eingaben validieren und kontextgerecht bereinigen, Ausgaben kontextgerecht escapen, SQL parametrisieren (z. B. $wpdb->prepare), Berechtigungen und Nonces bei zustandsändernden Aktionen prüfen.
- Eigene Namen eindeutig präfixen oder Namespaces verwenden. Hooks möglichst eng begrenzen; keine globalen Eingriffe, wenn ein lokaler genügt.
- Kompatibilität mit installierten PHP-, WordPress- und Plugin-Versionen prüfen. Keine unbelegten Kompatibilitätsversprechen.
- Keine Zugangsdaten, personenbezogenen Kundendaten oder Zahlungsdaten in Quellcode, Logs, Testfixtures oder externe Dienste übernehmen.

## 8. Besondere Regeln für Buchung, Rechnung und Steuern

- Bei VikBooking native Buchungs-, Zahlungs-, Rechnungs-, Kunden-, Aufgaben- und Steuerfunktionen erhalten. Keine parallelen Verwaltungsprozesse ohne ausdrücklichen Auftrag.
- Ein Auftrag zur korrekten Steuerausgabe auf Rechnungen erlaubt ausschließlich die vereinbarte Korrektur dieser Ausgabe. Er erlaubt keine Änderungen an Buchungsablauf, Preisfindung, Zahlungsabwicklung, Steuerkonfiguration, Rechnungsnummern, Kundenverwaltung oder Channel Manager.
- Bestehende Positionsdaten, Steuerzuordnungen, Netto-/Bruttobeträge, Rabatte und Rundungsregeln als Grundlage verwenden. Keine pauschalen Steuersätze oder erfundenen steuerlichen Regeln. Fachliche Widersprüche melden.
- Bereits ausgestellte Rechnungen nicht automatisch überschreiben, neu nummerieren, löschen oder erneut versenden. Korrekturverfahren separat abstimmen.
- Deaktivierte Module (insbesondere ein deaktivierter Account Manager) nicht eigenmächtig aktivieren, wiederherstellen, ersetzen oder funktional nachbauen.

## 9. Git, Tests und Produktivschutz

- Vor Änderungen einen nachvollziehbaren Ausgangszustand und eine Rückrollmöglichkeit sicherstellen. Bei fehlender Versionierung oder Sicherung und riskanten Änderungen vorab stoppen.
- Kein git reset --hard, git clean, erzwungenes Checkout, Force-Push oder sonstiges destruktives Zurücksetzen. Keine Commits, Branchwechsel, Pushes oder Deployments ohne gesonderte Freigabe.
- Nur lokal oder in ausdrücklich freigegebener Testumgebung arbeiten. Kein Zugriff auf Live-Systeme, keine FTP-/SSH-Uploads, produktiven Datenbankänderungen, echten Buchungen, Zahlungen, E-Mails oder Channel-Manager-Übertragungen ohne gesonderte Freigabe.
- Vorhandene lokale Tests mit isolierten Testdaten dürfen nach Planfreigabe ausgeführt werden. Keine Tests mit produktiven Zugangsdaten oder externen Schreibzugriffen.
- Angemessene Prüfung: relevante Syntax-/Lint-Prüfung, gezielte Funktions- und Regressionstests, Diff-Prüfung (bei Git insbesondere git diff --check und git status). Bei Rechnungsänderungen beispielsweise Einzel-/Mehrfachsteuersätze, Rabatte und Summenkonsistenz prüfen, soweit betroffen.
- Vor Abschluss kontrollieren, dass ausschließlich freigegebene Dateien verändert wurden (einschließlich neuer Dateien). Bei Verstoß stoppen, offenlegen und Rückrollvorschlag vorlegen; nicht eigenmächtig fremde Änderungen entfernen.
- Nicht ausgeführte oder fehlgeschlagene Tests ausdrücklich benennen. Keine erfundenen Testergebnisse und keine Behauptung, eine Änderung sei produktionsreif, wenn die erforderliche Prüfung fehlt.

## 10. Abschlussbericht

Kurz und konkret angeben:
- Was wurde geändert und warum?
- Welche Dateien wurden geändert oder angelegt?
- Welche bestehenden Funktionen und Einstellungen bleiben unverändert?
- Welche Prüfungen wurden tatsächlich durchgeführt und mit welchem Ergebnis?
- Welche Risiken, offenen Punkte oder Annahmen bestehen?
- Wie kann ausschließlich die eigene Änderung rückgängig gemacht werden?

Danach stoppen. Keine weiteren Maßnahmen ohne neuen Auftrag.
