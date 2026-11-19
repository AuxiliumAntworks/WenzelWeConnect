# Global Mind: vollständiger Live-Test als Sysadmin

## Auftrag vom 06.10.2026

Der Nutzer möchte Global Mind im laufenden WeConnect als globaler Sysadmin grundsätzlich mit allen Funktionen testen. Die Rückfrage nach dem Betriebsumfang ist beantwortet; keine erneute Beschränkung auf Designvorschau, Mail oder einzelne Module verlangen. Als Testfirma ist ausdrücklich **Muster GmbH** festgelegt.

Produktiv lesend bestätigt: genau ein gleichnamiger Kunde, **ID 1 / K000001**. Der gemeinsame Kundenstamm bleibt erhalten. Zwei bestehende Ausschreibungen dieses Kunden gehören zu Wenzel (Mandant 1); sie werden durch diesen Auftrag nicht Global Mind zugeordnet. Neue Testvorgänge müssen dem tatsächlich gewählten Global-Mind-Kontext gehören. Keine Nachricht wurde versendet. Konkrete externe Testempfänger sind noch nicht festgelegt; die Firmenwahl allein ist keine Empfängerfreigabe.

## Tatsächlicher Serverstand am 06.10.2026

Die folgenden Befunde stammen aus aktuellen lesenden SQL-Abfragen über phpMyAdmin, Browseraufrufen und acht per SSH gelesenen Serverdateien. SSH-Hostschlüsselprüfung blieb aktiv. Sämtliche acht Dateien waren identisch mit dem jeweiligen Projektstand. Alte Dokumentation wurde nicht als alleiniger Produktivnachweis verwendet.

| Bereich | Aktuell bestätigt | Bedeutung für den Live-Test |
| --- | --- | --- |
| Global Mind | Mandant 2, `access_enabled=0`, Revision 0; kein Datensatz in `tenant_workspace_releases` | Kein operativer Arbeitsmandantenwechsel möglich |
| Domain | `weconnect.global-mind.at`; Browser zeigt Einrichtungssperre; entsprechende Sperren in ausgeliefertem `TenantDomain` und `.htaccess` | Entfernen der Domainsperre allein aktiviert keine funktionierende Mandantentrennung. **16.11.2026:** feste Sperre im Projektstand entfernt, datengesteuerte Arbeitsbereichssperre bleibt ([globalmind-domain-freigabe.md](globalmind-domain-freigabe.md)) |
| Bereichsfreigaben | Für Mandant 2 ausschließlich `offers.delivery.reconcile=1` vorhanden | Keine allgemeine Angebots- oder Ausschreibungsfreigabe |
| Angebotsmodus | `OfferReadMode::enabled()` verlangt `APP_ENV=local` und `TENANT_OFFER_READS=1`; tatsächlich `APP_ENV=production` | Der vorhandene Angebots-Mandantenpfad kann nicht über einen reinen Mandanten-Datenbankschalter produktiv gestartet werden |
| Laufender Wenzel-Betrieb | `TENANT_WORKSPACE_UI=1`, `TENANT_TENDER_WORKFLOWS=1`; Arbeitsbereich von Mandant 1 aktiv | Einführungsweg muss diesen laufenden Bestand erhalten |
| Kundenbeziehungen | Keine Tabellen mit Präfix `customer_tenant` in der Produktionsdatenbank; ausgelieferter `TenantCustomerRelation` verwendet diese Tabellen bei aktivem Angebotsmodus | Additive, kompatible Schema-/Bestandsvorbereitung erforderlich; Umschalten würde derzeit auf fehlende Tabellen zugreifen |
| Angebotsversand | Ausgelieferter `TenantOfferOperationController` nutzt im aktivierten Mandantenpfad für PDF-Versand weiterhin `tenancy/offer-operation` | Vollständiges Bestandsformular muss vor Umschaltung angeschlossen werden; OP-008/OP-009 bleiben relevant |
| Mailfreigabe | `tenant_mail_releases`: Mandant 2 aktiv, Revision 1, Verwaltungsmandant 1, Callback auf Wenzel-Domain | Mailfreigabe besteht bereits; diese nicht erneut anlegen. Sie ersetzt keine Arbeitsbereichsfreigabe und beweist keinen Mail-Empfangstest |
| Nummernkreise | `offers`: `GM-AN`, `{prefix}{yy}-{number:5}`, nächster Wert 1; `cooperations`: `GM-KV`, nächster Wert 1 | Bereits eingerichtete Werte erhalten; keine Nummer reserviert. Kein `customers`-Eintrag für Mandant 2 vorhanden; gemeinsamen Kundenstamm nicht duplizieren |
| Mitgliedschaft | Eine aktive Global-Mind-Mitgliedschaft vorhanden | Keine neue Mitgliedschaft/Hilfsberechtigung für den globalen Sysadmin erforderlich; dessen Vollzugriff folgt der gemeinsamen Live-Prüfung |

Die nicht geheimen Betriebsflags wurden **auf dem Server** nach fest erlaubten Schlüsseln und Werten gefiltert. Ein zuvor vorgeschlagener vollständiger `.env`-Abruf wurde von der automatischen Freigabeprüfung abgelehnt und nicht ausgeführt. Die sicherere gefilterte Abfrage war erfolgreich; es bleibt dadurch kein Berechtigungsblocker.

Quellnachweise dieses Prüflaufs liegen unter `/private/tmp/weconnect-globalmind-live-readonly/server/`, Dateihashes und Gleichheitsvergleich in `source-evidence.json`. Keine vollständige `.env`, Kennwörter oder Tokens sind Bestandteil dieser Nachweise. Kein Serverupload und keine produktive Daten-, Konfigurations- oder Freigabeänderung.

## Noch notwendige Arbeit bis zum Testzugang

1. Einen produktiven, mandantenbezogenen Aktivierungsweg vorbereiten, der Wenzels vorhandene Angebotswege unverändert lässt. `APP_ENV` nicht auf `local` stellen; keine Sysadmin-Ausnahme zum Überspringen technischer Freigaben hinzufügen. Der vorhandene `TenantTenderActivation` ist auf die Wenzel-Erstaktivierung ausgelegt und kein Global-Mind-Aktivierungswerkzeug.
2. Benötigte Kunden-/Workflowtabellen additiv vorbereiten und die Bestandskompatibilität nachweisen. Muster GmbH bleibt gemeinsamer Kunde; Global-Mind-Beziehungsdaten und neue Vorgänge werden separat geführt. Bestehende Wenzel-Testausschreibungen nicht übernehmen.
3. Vorhandene Angebotsoberflächen und Fachabläufe vollständig anbinden, insbesondere Versandformular, Vorlagen/Kundenportal und Rückmeldungen gemäß OP-002/OP-008/OP-009. Historische Übergänge OP-005 nicht durch eine globale Umschaltung erzwingen.
4. Global-Mind-Arbeitsbereich, Bereichsfreigaben und Domainzugang als zusammengehörigen, protokollierten Stand mit datenverträglichem Rückweg aktivieren. Sysadmin ohne Einzelgrant, normale Benutzer, Rollenentzug und Kontosperre prüfen. Aktive Mitgliedschaft allein darf keine pauschalen neuen Benutzerrechte erzeugen.
5. Im Zielsystem den vollständigen Funktionsumfang mit Muster GmbH abnehmen: Kunden/Kontakte, Leads, Angebote/Kalkulation/PDF/Freigabe/Archiv, Ausschreibungen, Mail/Kundenportal, Einstellungen und übrige vorhandene Module. Gemeinsame globale Funktionen nach ihrer bestehenden Reichweite prüfen; keine allgemeinen Einstellungen beiläufig verändern. Desktop/Mobil, bestehende Abläufe und normale Asset-Neuladung nachweisen. Nachrichten und andere Außenwirkungen erst mit konkretem Testfall und Empfänger ausführen.

**Status:** Auftrag und Testfirma eindeutig; technischer Live-Testzugang noch nicht hergestellt. Die Bestandsprüfung ist abgeschlossen, die Umsetzung/Aktivierung und produktive Funktionsabnahme sind offen. Der Nutzer muss keine weitere pauschale Entscheidung über den gewünschten Funktionsumfang treffen. Das vorliegende Dokument ist kein aktivierbares Runtime- oder SQL-Paket.
