# Variable `{mandant.name}` (25.11.2026)

## Auftrag und Entscheidungen

Nutzerauftrag 25.11.2026: Variable mit dem aktuellen Mandantennamen für Bausteine, Leads und Angebote; Anlass ist der Baustein „Offert- & Übernahmebedingungen für Tagespreise“.

- Neue Variable `{mandant.name}` (auch `{{mandant.name}}`, `{mandant_name}`, alte Form `{wenzel.name}`).
- Wert: Firmenname aus den Firmendaten der Mandantenzentrale (Einstellungen → Firmendaten des Mandanten). Nicht der Kurzname aus der Mandantenverwaltung, nicht das anbietende Unternehmen.
- Bezug: Mandant des Angebots bzw. Leads, nicht der gewählte Arbeitsbereich.
- `{company.name}` bleibt unverändert (in Angebots-Mails = anbietendes Unternehmen).
- Gilt für alle Mandanten.

## Ausgangslage

In Angebotsbausteinen wurde bisher keine Firmen- oder Mandantenvariable ersetzt. Im Wenzel-PDF blieb `{company.name}` als Text stehen, im Mandanten-PDF brach ein unbekannter Platzhalter die Erzeugung mit „PDF-Platzhalter noch nicht angeschlossen“ ab.

## Umsetzung

| Bereich | Stelle | Quelle |
| --- | --- | --- |
| Bausteine, Wenzel-PDF-Weg | `OfferTextVariableService::replace()`/`tenantNameMap()` | `MailCompanyVariableService` mit `tenant_id`/`offer_id` des Angebots; nur ausgewertet, wenn der Text die Variable enthält. Ohne Angebotsbezug leer. Hat Vorrang vor einer gleichnamigen globalen Textvariable. |
| Bausteine, Mandanten-PDF-Weg | `TenantOfferPdfTenantName` | Beim Vorbereiten im Snapshot erfasst (`tenant_name`), beim Rendern ohne Live-Abfrage. Ältere Stände ohne Erfassung verhalten sich wie bisher. |
| Angebots-Mails, Lead-Mails | `MailCompanyVariableService::fromCentral()` | Firmenname der Zentrale des Nachrichtenmandanten. |
| Variablenauswahl | `systemVariableCatalog()` (Gruppe „Mandant“), Kataloge `offer-text`, `offer-mail`, `lead` | Andere Mailarten bieten die Variable nicht an (Umfang des Auftrags). |

Fehlende Firmendaten eines Mandanten ergeben einen leeren Wert, kein Rückgriff auf einen anderen Mandanten. Beschädigte Firmendaten blockieren keine PDFs.

Performance: eine zusätzliche Abfrage je PDF-Vorbereitung im Mandantenpfad; im Wenzel-Pfad nur bei Texten mit der Variable, innerhalb des PDF-Renderlaufs gecacht.

## Erweiterung weitere Mailarten (25.11.2026, Paket `mandant-name-variable-mails`)

Nutzerentscheidung „Ja“: `{mandant.name}` auch in weiteren Mailarten anbieten.

- Auswahl überall, wo Unternehmensvariablen angeboten werden (`EditorVariableCatalogService::withCompany()`): Einladung, Preisanfrage, Ausschreibungsdokumente, Ausschreibungspaket, Ausschreibungsabgabe, externe Anfrage. Aufgelöst über `MailCompanyVariableService` mit dem bisherigen Mandantenbezug der jeweiligen Mail. Bei Einladung und externer Anfrage ist das wie bei `{company.*}` der Mandant des Versandkontexts, da kein eigener Datensatzmandant übergeben wird.
- Kooperationsmail: neu aufgelöst, Mandant der Kooperation (= Angebotsmandant).
- Preisabfrage zur Ausschreibung (`TenderMailService::priceRequestMailTextHtml`, Wenzel-Altweg): neu aufgelöst über `tenant_id` der Ausschreibung, sonst Wenzel. Kein Umweg über den Kunden, nur gelesen, wenn der Text die Variable enthält.

## Nicht enthalten (Rückfrage offen)

- Newsletter: Nutzerentscheidung 25.11.2026 „nicht anbieten“.
- Lead-Vorstellungsmail: Nutzerentscheidung „Arbeitsbereich des Absenders“. Befund: Die Vorstellung (`/system/customer-contact/introduction`, `CustomerContactIntroductionService`) leitet in den Newsletter-Kampagneneditor weiter (Vorlagentyp „presentation“, Voreinstellung `company_presentation`). Katalog `introduction` und `CustomerIntroductionTemplateService` werden nicht mehr aufgerufen. Umsetzung würde den Newsletter betreffen und widerspricht der Newsletter-Entscheidung; Rückfrage offen, nichts umgesetzt.

## Upload

- Paket 1: Manifest `mandant-name-variable-upload.json`, hochgeladen 25.11.2026 (hashgleich geprüft). Sicherung `../WeConnect-Sicherungen/20261125-mandant-name-variable/`.
- Paket 2: Manifest `mandant-name-variable-mails-upload.json`, bereitgestellt. Sicherung `../WeConnect-Sicherungen/20261125-mandant-name-variable-mails/`.
- Keine Migration.
