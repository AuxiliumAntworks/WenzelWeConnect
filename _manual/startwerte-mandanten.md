# Startwerte neuer Mandanten

Stand 04.11.2026. Lokal isoliert geprüft, **hochgeladen, Migration 482 eingespielt und lesend nachgeprüft** (7/7 hashgleich, keine Fehlerlogtreffer). Noch keine Übernahme für bestehende Mandanten. Konzept und Nutzerentscheidungen S1–S9: `_docs/mandantenfaehigkeit/paket-startwerte-konzept-2026-11-04.md` (Grundlage C13/C14 in `paket-c-angebote-konzept-2026-11-03.md`).

## Was das Paket kann

Ein weiterer Mandant startet mit einer einmaligen, eigenen Kopie der Grunddaten und Einstellungen des Bestandsmandanten (Wenzel) und pflegt sie danach unabhängig. Kopiert wird nur, was beim Mandanten noch fehlt; vorhandene eigene Werte bleiben unverändert.

| Bereich | Umfang |
| --- | --- |
| Angebotsvorlagen | „Standardangebot“ als eigene Vorlage; Jahres- und Tagespreisofferte werden zur gemeinsamen Nutzung freigegeben (systemweit einmalig, S9). Briefpapier bleibt je Mandant. |
| Textvorlagen | alle Textvorlagen des Bestandsmandanten als eigene Vorlagen |
| Mailvorlagen | alle Felder außer den drei internen Empfängeradressen |
| PDF-Design | 29 Angebots-PDF-Parameter (Ränder, Schriften, Fußtext, Linien, Matrixabstände usw.); keine Medien, nicht „Briefpapier verwenden“ |
| Lagerlogistik | Leistungen, Modularten, Einheiten, Lagerarten; keine Lagerstandorte |
| KV-Einleitung | Text des Bestandsmandanten; er wird dabei zuerst beim Bestandsmandanten mandantenbezogen gespeichert |

Nicht kopiert: Kunden/Kontakte, anbietendes Unternehmen, Nummernkreise, Absender/Postfächer, Signaturen, Impressum, Logos, Briefpapier, Tarifsätze (nur lesende Freigabe, C5), gemeinsame Kataloge (Leistungen, Bausteine, Zonenmodelle).

- **Neuer Mandant:** erhält die Startwerte automatisch in der Anlagetransaktion. Fehlt Migration 482 noch, wird die Anlage nicht blockiert; das Anlageprotokoll vermerkt „Startwerte übersprungen“.
- **Bestehender Mandant (Global Mind, WeCombi):** Seite „Mandantenfreigaben“ → Mandant wählen → Abschnitt „Startwerte von Wenzel Logistics GmbH“ → „Startwerte übernehmen“, Begründung, „Übernehmen bestätigen“. Nur globale Sysadmins. Protokoll auf derselben Seite (Bereich „Startwerte“).
- **Prüfliste:** „Bitte prüfen: Texte mit „Wenzel““ zeigt live alle eigenen Texte des Mandanten, die Wenzel nennen, mit Link zur Bearbeitung. Sie verschwindet, sobald kein Text mehr Wenzel nennt.
- Beim Bestandsmandanten selbst erscheint der Abschnitt nicht.

## Upload, Migration, Aktivierung

Uploadliste mit SHA-256: `startwerte-mandanten-upload.json`. Sicherung: `../WeConnect-Sicherungen/20261104-startwerte/`.

1. Hochladen in dieser Reihenfolge: `app/Tenancy/TenantStartValues.php`, dann `app/Tenancy/TenantAreaReleases.php`, `app/Http/Controller/TenantAreaReleaseController.php`, `app/Views/tenancy/area-releases.php`, `app/Tenancy/TenantCooperationIntroSettings.php`, `app/Tenancy/TenantRegistry.php`. Bis zur Migration zeigt die Seite den Abschnitt nicht; die Anlage neuer Mandanten funktioniert weiter.
2. **Migration 482** (`_database/migrations/482_tenant_start_values.sql`) einzeln einspielen. Additiv und wiederholbar.
3. Prüfabfragen (nur lesend):

```sql
SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tenant_start_value_copies';
SELECT CONSTRAINT_NAME, CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ('chk_tenant_area_audit_area','chk_tenant_area_audit_action');
```

Erwartet: Tabelle vorhanden; Bereich enthält `'startvalues'`, Aktion enthält `'start'`.

4. Die Übernahme für Global Mind oder WeCombi ist eine Schreibaktion in Produktivdaten und erfolgt nur nach gesonderter Freigabe. Vorher sichert der Agent die betroffenen Zeilen lesend.

## Prüfungen (lokal, isoliert)

- `tests/tenant_start_values_browser_test.js` (synthetische Webinstanz, live-ähnliche Daten), zweimal hintereinander grün: kein Abschnitt beim Bestandsmandanten; Pflichtbegründung; Kopien im Eigentum des Mandanten bzw. Freigabe der Jahres-/Tagespreisofferte; eigene Designwerte unverändert; kein „Briefpapier verwenden“, keine Lagerstandorte, keine internen Empfänger; KV-Einleitung beim Bestandsmandanten und beim Mandanten; Protokoll; Prüfliste; Mobil ohne seitliches Scrollen; keine JavaScript-Fehler.
- `tests/tenant_start_values_registry_web_test.php`: neuer Mandant über `TenantRegistry` mit vollständigen Startwerten, Anlage- und Freigabeprotokoll.
- Sichtprüfung Desktop/Mobil (vorher, Bestätigung, nachher mit Prüfliste): `nachweise/startwerte-mandanten-20261104/`.
- Regressionsvergleich: 861 betroffene Tests verhalten sich gleich wie im Ausgangsstand (`nachweise/startwerte-mandanten-20261104/regression-vergleich.txt`).

## Produktivstand 05.11.2026

- 10:29 Übernahme für **Global Mind** durch den Nutzer; lesende Nachprüfung (`prod-probe24`): 14 PDF-Designwerte ergänzt (ohne „Briefpapier verwenden“), 75 Mailwerte (ohne interne Empfänger), Lagerkatalog ohne Standorte, KV-Einleitung bei Wenzel und Global Mind gleich, Freigabe Jahres-/Tagespreisofferte, Protokoll vorhanden, keine Fehlerlogtreffer. WeCombi unverändert (hashgleich mit Sicherung), Übernahme dort offen.
- **Fehler festgestellt:** Wenzels bisheriger Angebotsweg liest Angebots- und Textvorlagen ohne Mandantenfilter (`OfferTextTemplateService::settingsData`/`forBlock`, `OfferFormDataService`). Die Kopien von Global Mind erschienen bei Wenzel doppelt (Mustertexte, Textauswahl, Vorlagenauswahl) und wären dort bearbeitbar gewesen.
- 10:37 nach Nutzerfreigabe Kopien entfernt (Vorlage 4, Textvorlagen 7–12; ungenutzt, unverändert). Sicherung und gelöschte Zeilen: `../WeConnect-Sicherungen/20261104-startwerte/`. Übrige Startwerte bleiben bei Global Mind.
- **Bis zur Korrektur des Wenzel-Wegs „Startwerte übernehmen“ nicht ausführen** (weder Global Mind noch WeCombi).

## Korrektur (05.11.2026, hochgeladen, hashgleich, produktiv abgenommen)

- **Nutzerentscheidung 05.11.2026:** Eigene Kopien von „Standardangebot“ und Textvorlagen folgen mit C-II zusammen mit ihrer mandantenbezogenen Pflege. Bis dahin legen „Startwerte übernehmen“ und die Mandantenanlage keine Vorlagenkopien an; Jahres- und Tagespreisofferte werden weiter freigegeben. Die Seite zeigt „Jahres- und Tagespreisofferte“ und „Angebots- und Textvorlagen – Folgt mit Angeboten“.
- Wenzels bisheriger Weg blendet Angebots- und Textvorlagen eines anderen Mandanten aus (`App\Tenancy\LegacyOfferResourceFilter`): Mustertexte (Liste, Bearbeiten, Speichern, Deaktivieren), Textauswahl im Baustein, automatische Einleitung, Vorlagenauswahl im Angebotsformular. Nicht registrierte Bestandszeilen bleiben sichtbar; der Mandantenmodus filtert weiter über `TenantOfferResources`. Leistung: je Aufruf eine kleine Abfrage des Bestandsmandanten plus `NOT EXISTS` über den Primärschlüssel von `tenant_offer_resources`.
- Uploadliste: `startwerte-korrektur-upload.json`; Sicherung `../WeConnect-Sicherungen/20261105-startwerte-korrektur/`; Nachweise `nachweise/startwerte-mandanten-20261105/`.
- Tests: `tests/legacy_offer_resource_filter_web_test.php` (vorher rot, nachher grün), Ablauf- und Anlagetest angepasst und grün, 120 betroffene Tests gleich wie der hochgeladene Stand.
- Nach dem Upload: lesende Nachprüfung (`prod-probe27`) und Sichtprüfung bestanden.
- 11:47 Übernahme für **WeCombi** nach neuer lesender Sicherung; Nachprüfung (`prod-probe28`): 14 PDF-Designwerte ergänzt (22 → 36), 75 Mailwerte ohne interne Empfänger, Lagerkatalog ohne Standorte, KV-Einleitung, Freigabe Jahres-/Tagespreisofferte, keine Vorlagenkopien, Mustertexte weiter 6, Fehlerlog ohne Treffer. Beide bestehenden Mandanten sind damit vollständig; Vorlagenkopien folgen mit C-II.

## Bekannte Grenzen

- Jahres- und Tagespreisofferte sind gemeinsam genutzt (S9); Änderungen durch Wenzel wirken bei weiteren Mandanten mit. Eine eigene Kopie je Mandant wäre ein eigenes Paket.
- Mailvorlagen und PDF-Design der Mandanten wirken nur, wo der jeweilige Mandantenweg diese Werte liest (Mailvorlagen-Bindung live aktiv; `TENANT_DESIGN_PARAMETERS` live nicht gesetzt).

## Ergänzung 06.11.2026 – Vorlagenkopien (T3)

Mit dem Schalter `OWN_TEMPLATE_COPIES = true` (Uploadliste `startwerte-vorlagenkopien-t3-upload.json`) erscheinen bei bestehenden Mandanten unter „Startwerte“ wieder offene Punkte „Angebotsvorlagen“ und „Textvorlagen“. „Startwerte übernehmen“ legt die Kopien an (Standardangebot, Jahres-/Tagespreisofferte samt Briefpapier, Mustertexte); Pflege danach im Mandanten-Arbeitsbereich (Mustertexte, PDF-Vorlagen, Bausteine → PDF-Vorlagen). Rückweg-SQL: `WeConnect-Sicherungen/20261106-startwerte-vorlagenkopien-t3/LIESMICH.md`.
