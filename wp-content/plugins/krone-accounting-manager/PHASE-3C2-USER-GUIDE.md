# Phase 3c.2 · Manuelle Abnahme in LocalWP

Version 0.3.12 · Nur lokaler Testbetrieb. Keine Produktionsfreigabe.

## Prüfrundgang als Administrator

1. **Krone Accounting** öffnen. Oben müssen Profil **krone**, Betriebsart **local** und **Produktion gesperrt** stehen. Die Liste benennt die lokalen Funktionen und die deaktivierten Wege. Die Anzeige bietet keinen Umschalter.
2. **Rechnungen** öffnen. Es gibt keine Eingabe für Anzahlungen oder Schlussrechnungen. Im Archiv bleiben bisherige Belege, Verknüpfungen und Beträge sichtbar. Auch ein alter Link mit dem Parameter advance_booking darf keine Buchungsmaske öffnen.
3. Je einen ausgestellten Anzahlungs- und Schlussbeleg aus dem Testarchiv öffnen und das Original herunterladen. Bei diesen Belegen dürfen keine Aktionen zum erneuten Ausstellen, Versenden oder Wiederholen erscheinen. Ein vorhandener Versandverlauf bleibt sichtbar.
4. Unter **E-Mail-Vorlagen** die Belegarten prüfen. Rechnung, Storno und Ersatz bleiben im Startprofil. Unter **Rechnungsgenerator** nur eine lokale Vorschau aufrufen. Buchungen mit Sonderbelegen oder laufender Korrektur dürfen keine weitere Standardrechnung bekommen.
5. Mit einem vorhandenen Benutzer ohne Administrationsrecht einen Archivlink prüfen. Der Zugriff muss abgewiesen werden. Keine Rollen ändern und keine Jobs veröffentlichen.

Zur Abnahme bitte Profilanzeige, sichtbare Belegarten, Download und gegebenenfalls Sperrtext mit Testbelegnummer festhalten. Keine echten Gastdaten verwenden.

## Bei einer Sperre

Die lokale Konfiguration benötigt WP_ENVIRONMENT_TYPE gleich local, DISABLE_WP_CRON und KRONE_ACCOUNTING_ISOLATED_TEST jeweils als boolesches true. Die Isolation ist in dieser LocalWP-Installation ausdrücklich in wp-config.php hinterlegt. Bei fehlender Bestätigung zuerst die Umgebung prüfen. Eine Sperre darf nicht durch Änderungen am Buchungsstatus oder durch eine zweite Rechnung umgangen werden.

Nach einem Profilwechsel eine neue Vorschau erstellen. Frühere Versandaufträge ohne aktuelle Profilbindung nicht blind wiederholen. Bereits reservierte Nummern bleiben erhalten. Bei einem blockierten Altvorgang die Buchung und den letzten Beleg zur technischen Prüfung vorlegen.

**Grenze von A2.** Die deaktivierte Teilzahlungsplanung entscheidet nicht über bereits erfolgte Teilrückerstattungen. Es gibt weiterhin keine produktive Zahlungsbestätigung, Rückerstattung oder produktive Versandfreigabe. Die Bedienoberfläche ersetzt keine spätere fachliche Freigabe.
