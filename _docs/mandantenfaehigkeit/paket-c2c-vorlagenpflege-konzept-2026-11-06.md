# Paket C-II-c „Mandantenpflege Mustertexte und Angebotsvorlagen“ – Bestandsaufnahme und Konzept (06.11.2026)

Grundlage: Aufteilung C-II (Nutzerentscheidung 05.11.2026), S9/S10 (`paket-startwerte-konzept-2026-11-04.md`), C5/C13/C14 (`paket-c-angebote-konzept-2026-11-03.md`). Lesend erhoben am Projektordner nach C-II-b2; Kernstellen selbst nachgeprüft (✔).

## Bestand

- ✔ Pflegeseiten `/system/settings/text-templates` (Mustertexte, `offers.templates`), `/system/settings/blocks` mit PDF-Layout-Panel (`offers.blocks`) und `/system/settings/pdf-templates` (Briefkopf je Mandant und Vorlage) sind nicht `tenantReady`; `TenantAreaBoundary` sperrt `/system/settings/*` für weitere Mandanten (403).
- Für `offer_templates` gibt es keine allgemeine Pflegeseite; das Panel ändert nur PDF-Layoutfelder von Vorlagen mit `pdf_layout_key` (Jahres-/Tagespreisofferte) und nur eigene (`OfferPdfTemplateSettings::save`). Die „Standardangebot“-Vorlage ist nirgends bearbeitbar.
- ✔ Neue Mustertexte werden ohne Eigentümer gespeichert (`OfferTextTemplateService::save`, INSERT ohne `tenant_offer_resources`).
- Angebotsanlage im Mandantenweg: nur eigene/freigegebene Vorlagen (`TenantOfferResources::filter`), Mustertextauswahl im Baustein ebenso – ohne Kopien praktisch leer. Die automatische Einleitung im Mandantenweg (`TenantOfferAutomaticIntro`) liest keine Mustertexte.
- `TenantStartValues` (`OWN_TEMPLATE_COPIES=false`, S10): Kopien von „Standardangebot“ und Mustertexten vorbereitet, Jahres-/Tagespreisofferte nur als Freigabe (S9), Prüfliste „Texte mit Wenzel“ verlinkt auf die gesperrten Pflegeseiten.

## Entscheidungen (Nutzer, 06.11.2026)

- **T1 – Pflegeort:** Die bestehenden Einstellungsseiten werden mandantenfähig. Ein Mandant sieht und ändert nur eigene Einträge; Neuanlagen gehören ihm. Gestaltung und Navigation wie bei Wenzel.
- **T2 – Jahres-/Tagespreisofferte:** Jeder Mandant erhält eine eigene Kopie beider PDF-Vorlagen, deren Layout er selbst pflegt (ersetzt für diese beiden Vorlagen die Freigabe nach S9).
- **T3 – Nachholen der Kopien:** Nach Liveschaltung der Pflege Schalter einschalten und je Mandant über „Startwerte übernehmen“ durch einen Sysadmin (mit Sicherung und Prüfliste „Texte mit Wenzel“); vorhandene eigene Einträge bleiben (C14).
- **T4 – Eigentum bei Neuanlage:** Neu angelegte Mustertexte und Vorlagen werden automatisch dem anlegenden Mandanten zugeordnet, auf Wenzels Weg Wenzel.

- **T5 – Zugang (Nutzerentscheidung 06.11.2026):** Bei freigegebenem Angebotsbereich werden genau die Angebots-Einstellungsseiten Mustertexte, PDF-Layout und Briefkopf im Arbeitsbereich des Mandanten erreichbar (ausdrücklich freigegebene Routen, Rechte des Mandanten); Übersicht und Menüs zeigen sie dort. Andere Einstellungsseiten bleiben für weitere Mandanten gesperrt.
- **T6 – PDF-Layout (Nutzerentscheidung 06.11.2026):** Im Mandanten-Arbeitsbereich zeigt die Seite „Bausteine“ nur den Bereich „PDF-Vorlagen“ mit den eigenen Vorlagen; die globale Bausteinbibliothek ist dort weder sichtbar noch änderbar. Wenzels Seite bleibt unverändert.

- **T7 – Pflegerecht (Nutzerentscheidung 06.11.2026):** Im Mandanten-Arbeitsbereich ändern Benutzer mit Verwaltungsbefugnis für Angebote im Mandanten (`TenantAdministrationAuthority`, Bereich `offers`) sowie aktive globale Sysadmins; das bisherige globale Seitenrecht gilt zusätzlich.
- **Abgeleitet:** Übersicht und Menüs zeigen im Mandanten-Arbeitsbereich nur erreichbare Einstellungen (gemeinsamer Katalog, Filter über `TenantAreaBoundary::opens`); für Wenzel unverändert.

## Befund zu T2

- ✔ `offer_templates.pdf_layout_key` ist systemweit eindeutig (`uq_offer_pdf_layout_key`, Migration 414). Global per Schlüssel gesucht wird in `OfferCreationTemplateCatalog` (Bereitschaft „genau 2 Vorlagen“, Auswahl, Prüfung), `OfferTemplateLetterheadService` (Jahresofferte), `UserViewPreferenceService`, `TenantStartValues` (S9). Übrige Stellen lesen den Schlüssel nur je Vorlage-ID (unkritisch).
- Kopien je Mandant erfordern: Eindeutigkeit je Eigentümer statt global (Migration: eindeutigen Index durch normalen Index ersetzen, Eindeutigkeit je Mandant im Code), Mandantenfilter an den genannten Stellen (Wenzels Weg nur eigene/nicht registrierte, Mandantenweg nur eigene), Kopie inklusive Layoutfelder, Freigabe nach S9 durch eigene Kopie ersetzen, bestehende Angebote der Mandanten mit Wenzel-Vorlage unverändert lassen.

## Umsetzungsreihenfolge

1. **C-II-c1:** Mustertexte und Briefkopf mandantenfähig (T1, T5, T7), Eigentum bei Neuanlage (T4), Übersicht/Menüs im Mandanten-Arbeitsbereich.
2. **C-II-c2:** Eigene Jahres-/Tagespreisofferte je Mandant (T2) mit Migration und Mandantenfiltern, dazu die PDF-Layout-Pflege im Mandanten-Arbeitsbereich (T6). Verschoben aus c1: Der PDF-Bereich hängt im Baustein-Editor an Deckblatt-, Einleitungs- und Kontaktbausteinen und zeigt nur eigene Vorlagen – ein Mandant besitzt solche erst mit c2.
3. **Danach (T3):** `OWN_TEMPLATE_COPIES` einschalten, Übernahme je Mandant über „Startwerte übernehmen“.

## Befund automatische Einleitung (06.11.2026)

✔ Auch auf Wenzels Weg setzt die automatische Einleitung keine Mustertexte mehr ein: `OfferTextTemplateService::automaticIntro()` hat keine Aufrufer, `applyAutomaticIntro()` pflegt nur den Tagespreis-Status („Never replace that snapshot“); der Mandantenweg (`TenantOfferAutomaticIntro`) verhält sich gleich. Eine Einleitung „aus eigenen Mustertexten“ wäre eine neue Funktion ohne Gegenstück bei Wenzel (fachliche Änderung) und wird nicht umgesetzt. Der offene Punkt aus dem Startwerte-Konzept ist damit durch den Bestand erledigt.

## Umsetzung C-II-c1 (06.11.2026, Arbeitskopie `wc-c2c`)

- `TenantOfferTemplateMaintenance`: im Mandanten-Arbeitsbereich nur eigene Einträge (Bestandsmandant: auch nicht registrierte), Angebots-Administration oder Sysadmin (T7); Neuanlagen werden dem anlegenden Mandanten bzw. auf Wenzels Weg Wenzel zugeordnet (T4). Ohne gewählten Arbeitsbereich (nur lokal möglich) bleibt das bisherige Verhalten.
- Mustertexte (`/system/settings/text-templates`): Liste, Bearbeiten, Deaktivieren nur eigene; „Bestand auf Blocksatz“ (gemeinsame Bausteine und alle Angebote) nur auf Wenzels Weg, im Mandantenweg 403; Link „Variablen“ nur bei erreichbarer Seite.
- Briefkopf (`/system/settings/pdf-templates`): bestehende Mandantenlogik, zusätzlich Angebots-Administration (T7).
- Bereichsgrenze: `/system/settings/offers`, `/system/settings/text-templates`, `/system/settings/pdf-templates` gehören zum Angebotsbereich; nur diese Routen `tenantReady`. Übersicht und beide Menüs listen im Mandanten-Arbeitsbereich nur erreichbare Einstellungen (gemeinsamer Katalog); Wenzel unverändert.
- Kennzeichnung: Mustertexte jetzt „M“ (mandantenfähig) in Übersicht und Menüs – sichtbare Änderung auch bei Wenzel (einzige).

### Prüfstand C-II-c1

- `tests/tenant_offer_template_maintenance_browser_test.js` (neu, vorher rot, nachher grün): Übersicht im Mandanten-Arbeitsbereich nur mit Mustertexten und PDF-Vorlagen, Bausteine 403; Neuanlage gehört dem Mandanten, fremder Mustertext unverändert, Blocksatz-Aktion 403; Briefkopfseite erreichbar; Mobil ohne Querscrollen; in Wenzels Arbeitsbereich vollständiger Katalog, Mandantentext unsichtbar, Neuanlage gehört Wenzel.
- PHP-Vergleich 118 betroffene Tests: gleich (zwei an die geöffneten Routen bzw. M-Kennzeichnung angepasst: `offer_settings_new_structure_test.php`, `settings_tenant_navigation_test.php`).
- Browsertests grün: Einstellungsnavigation, Navigationsbereiche, Startwerte; `offer_template_letterhead_browser_test.js` und `submenu_navigation_browser_test.js` bereits im Ausgangsstand rot.
- Testgrenze: Ablehnung für Mandantenbenutzer ohne Angebots-Administration nicht im Browser geprüft (lokal nur Sysadmin-Anmeldung); Regel über die bestehende `TenantAdministrationAuthority`.

## Umsetzung C-II-c2a (06.11.2026, Arbeitskopie `wc-c2d`)

- Aufteilung von c2: **c2a** Technik der eigenen Jahres-/Tagespreisofferte (ohne sichtbare Wirkung bis T3), **c2b** PDF-Layout-Pflege im Mandanten-Arbeitsbereich (T6).
- Migration 488: eindeutigen Index `uq_offer_pdf_layout_key` durch normalen Index ersetzen (keine Zeilen).
- `TenantPdfTemplates`: eine Vorlage je Schlüssel und Kontext – Mandantenweg eigene Kopie vor Freigabe, Wenzels Weg ohne Vorlagen anderer Mandanten. Verwendet in Vorlagenauswahl (`OfferCreationTemplateCatalog::choices`, Bereitschaft zählt Schlüssel statt Zeilen, Auswahl auf Wenzels Weg ohne fremde Kopien) und Briefpapier (`OfferTemplateLetterheadService::annual`). Der PDF-Bereich im Baustein-Editor zeigt Sysadmins im Kontext Wenzel keine Mandantenkopien, im Mandantenkontext nur dessen Vorlagen.
- `TenantStartValues`: bei eingeschaltetem `OWN_TEMPLATE_COPIES` auch Jahres-/Tagespreisofferte kopieren (Freigabe bleibt für Bestandsangebote), vorhandenes Briefpapier übernehmen; Fortschritt zählt Kopien. Schalter bleibt aus.

### Prüfstand C-II-c2a

- `tests/tenant_pdf_templates_web_test.php` (neu, synthetische Instanz, Testdaten werden entfernt): simulierte Mandantenkopie der Jahresofferte – Wenzel-Auswahl/-Briefpapier/-PDF-Bereich unverändert, Mandantenweg bevorzugt Kopie, Bestandsvorlage eines Angebots bleibt wählbar, Wenzel kann Kopie nicht auswählen, Briefpapier wird übernommen.
- PHP-Vergleich 129 Tests: gleich bis auf den neuen Test. Browser: Startwerte, Paket-C-Angebotsablauf, Vorlagenpflege grün; `offer_template_assignment_browser_test.js` bereits im Ausgangsstand fehlerhaft.
- Produktiv lesend (06.11.2026): Vorlagen 1–3 im Eigentum Wenzel, 2/3 für Mandanten 2 und 3 freigegeben; eindeutiger Index vorhanden.
- Testgrenze: Der Kopierzweig von `copyTemplates` mit eingeschaltetem Schalter wird mit T3 geprüft (Konstante).

## Umsetzung C-II-c2b (06.11.2026, Arbeitskopie `wc-c2e`)

- Seite „Bausteine“ (`/system/settings/blocks`, `/system/offers/blocks`) und Speichern des PDF-Bereichs (`/system/settings/blocks/pdf-layout`) sind `tenantReady`; `/system/settings/blocks` gehört zum Angebotsbereich. Nur im Arbeitsbereich eines weiteren Mandanten (`TenantOfferTemplateMaintenance::furtherTenant`) rendert die Seite die reduzierte Ansicht `settings/blocks-tenant-pdf` (Liste der Bausteine mit PDF-Vorlageneinstellungen, je Baustein Reiter der eigenen Vorlagen mit den bestehenden Formularen); Bibliotheksaktionen per POST → 403. Pflege nur durch Angebots-Administration oder Sysadmin (T7, auch beim Speichern). Wenzel (auch im Mandantenmodus) behält die vollständige Bibliothek.

### Prüfstand C-II-c2b

- `tests/tenant_pdf_template_settings_browser_test.js` (neu, vorher rot, nachher grün): reduzierte Ansicht, nur eigene Vorlage als Reiter, Speichern ändert nur die Mandantenkopie, Bibliotheksaktion 403, Mobil ohne Querscrollen, Wenzel erhält nie die Mandantenansicht.
- PHP-Vergleich 188 Tests gleich; Browser Vorlagenpflege (angepasst: „Bausteine“ jetzt erreichbar), Einstellungsnavigation, Navigationsbereiche, Startwerte grün.
- Befund: lokale Wenzel-Bibliothek bereits im Ausgangsstand HTTP 500 (Intermodal-Schemahilfe, strikte MariaDB); Inhalt der Wenzel-Seite daher lokal nicht im Browser geprüft, Ausschluss der Mandantenkopien im Dienst durch `tenant_pdf_templates_web_test.php` belegt.

## T3 – Schalter und Übernahme (06.11.2026)

- `TenantStartValues::OWN_TEMPLATE_COPIES = true`: „Startwerte übernehmen“ kopiert Standardangebot, Jahres-/Tagespreisofferte (mit vorhandenem Briefpapier des Mandanten) und Mustertexte als Eigentum des Mandanten; Freigaben der Jahres-/Tagespreisofferte bleiben für Bestandsangebote. Neue Mandanten erhalten die Kopien bei der Anlage.
- Lokal geprüft: Übernahme für Global Mind vollständig (Browsertest), danach auf Wenzels bisherigem Weg keine Dubletten (Vorlagenauswahl 3, Mustertexte 6, Briefpapier), Kontextauswahl Wenzel 2/3 und Global Mind eigene Kopien. Lokal erscheint bei Global Mind zusätzlich Wenzels Standardangebot, weil es in den Testdaten an Global Mind freigegeben ist; produktiv nicht freigegeben (lesend geprüft).
- Produktivstand vor der Übernahme lesend gesichert: `WeConnect-Sicherungen/20261106-startwerte-vorlagenkopien-t3/`.

## T8 – Mandantenreiter (Nutzerentscheidung 06.11.2026)

Die Seiten „PDF-Vorlagen“ (Briefpapier) und „Mustertexte“ erhalten die gemeinsamen Mandantenreiter wie Nummernkreise und Mailvorlagen: Reiter je Mandant, für den der Benutzer Angebots-Administration hat (aktiver Sysadmin: alle); im Arbeitsbereich eines weiteren Mandanten nur dessen Reiter. Wenzel pflegt so Briefpapier und Mustertexte anderer Mandanten ohne Arbeitsbereichswechsel.

### Umsetzung T8 (06.11.2026, Arbeitskopie `wc-t8`)

- `TenantOfferTemplateMaintenance::contexts/selected/requireTenant/ownFor/tabs`: Reiter mit gemeinsamer `wc-tenant-switcher`-Leiste (Muster Design/Nummernkreise); Bestandsmandant (bisheriges Seitenrecht) plus Mandanten mit Angebots-Administration (Sysadmin: alle mit Zugang); im Arbeitsbereich eines weiteren Mandanten nur dessen Reiter. Neuanlage gehört dem gewählten Mandanten; „Bestand auf Blocksatz“ nur im Wenzel-Reiter auf dem bisherigen Weg. Ohne Mandantenverwaltung im Schema bisheriges Verhalten ohne Reiter. Unbekannter Mandant → 403.
- Prüfstand: `tests/tenant_template_tabs_browser_test.js` (neu, vorher rot, nachher grün); PHP-Vergleich 133 Tests gleich. Testgrenze: Ansicht im Arbeitsbereich eines weiteren Mandanten diesmal nicht im Browser wiederholt (lokale Instanz von paralleler Sitzung auf `TENANT_OFFER_READS=0` gestellt); Regel unverändert aus C-II-c1.
