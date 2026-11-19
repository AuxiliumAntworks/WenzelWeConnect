# Preiserhöhungstool je Angebot – Bestandsaufnahme und Entscheidungsfragen

Stand: 11.11.2026 · Pakete 1–3 und Gültigkeit +1 Jahr umgesetzt (`_manual/preiserhoehung.md`), Voraussetzung Katalogkopie (`_manual/leistungskatalog-im-angebot.md`). Ursprünglich nur Konzept. Projektordner wurde ausschließlich gelesen. Produktivdaten nur lesend über `prod-read.py sql` (Zählungen/Strukturen, keine personenbezogenen Daten).

**Zählbasis „aktiv“** (alle Produktivzahlen unten): `offer_block_instances.is_enabled=1` und `offers.hidden_at IS NULL`.
**„bearbeitbar“** = zusätzlich `offers.status IN ('draft','calculation','review')` und `sent_at`, `delivered_at`, `customer_response_at` leer. Das ist eine **Näherung** an `OfferEditLockService::isLocked()` (prüft zusätzlich `downloaded_at`, das es in `offers` produktiv nicht als Spalte gibt, und `sent_edit_unlocked_at`); der Mandantenpfad sperrt außerdem bei `approval_status IN ('requested','approved')` (s. Abschnitt C). Produktiv: 933 sichtbare Angebote, davon 86 nach dieser Näherung bearbeitbar, 15 mit `version_number>1`.

---

## 0. Wichtiger Vorbefund: Es gibt bereits eine „Zentrale Preiswartung“

- Route `/system/settings/price-adjustments` und `/system/offers/price-adjustments`, Recht `offers.price_adjustments`, **ohne** `tenantReady` (`app/Http/routes.php:473-476`); im Einstellungsmenü als „Preiswartung“ (`app/Admin/SettingsNavigationCatalog.php:151`).
- Logik: `app/Services/OfferPriceAdjustmentSettingsService.php:13-50`, Hilfsklasse `app/Services/PriceAdjustmentService.php`.
- Arbeitet **global, nicht je Angebot**: `UPDATE freight_tariff_prices` (Stamm-Matrizen), `offer_blocks.default_data_json`, **alle** `offer_block_instances.data_json` (Zeile 38, ohne Angebots-, Status-, Sperr- oder Mandantenfilter), **alle** `offer_freight_tariff_lines` (Zeile 39), `offer_svs_insurance_scale`, `offer_service_options`.
- Textzellen werden heuristisch erhöht (`PriceAdjustmentService::adjustValue`, Z. 35-66): jeder String mit „€“ oder Dezimalzahl wird geparst und multipliziert. Das würde produktiv u. a. **Warenwert-Grenzen** in SVS/LVS („€ 0,-- bis € 2.500,--“) mit erhöhen, Prozent-Leistungen (`price_mode=percent`) mit erhöhen und Formatierungen ändern („€ 65,-“ → „€ 66,95“). Kombinierte Zellen („Warenwert bis € 1.000,-- pro Sendung € 4,16“) liefern über `parse()` eine unsinnige Zahl.
- Ändert `offer_freight_tariff_lines` ohne anschließendes `OfferFreightMatrixService::syncSnapshot()` → PDF-Snapshot `offer_freight_matrix_cells` bliebe unverändert (s. Art 1).
- Protokoll `price_adjustment_runs`: produktiv **0 Zeilen** (Abfrage `SELECT … FROM price_adjustment_runs` → leer) – das Werkzeug wurde produktiv nie angewendet.
- **Ergebnis:** Für ein Preiserhöhungstool je Angebot ist dieser Bestand nicht wiederverwendbar (Umfang, Sperren, Mandantentrennung, Text-Heuristik). Ob er bestehen bleiben soll, ist eine eigene Frage (F11).

Zweiter Bestand: **zonenweise Preisänderung im Frachtmatrix-Editor** je Angebot/Matrix (`app/Services/OfferFreightSaveService.php:~660-750`): `%` oder fester Betrag je Zone, `ROUND(GREATEST(0, net_price*faktor),2)`, danach `syncSnapshot`, Protokoll in `offer_freight_price_adjustments` (produktiv 5 Einträge 06–09/2026, 2× `zone_percent`, 3× `zone_amount`). Läuft hinter `OfferEditLockService::isLocked()` (Z. 1025). Das ist das beste Vorbild für Art 1.

---

## A. Die 9 Arten im Einzelnen

Editor-Erkennung: `OfferBlockEditorRegistry::kind()` (`app/Services/OfferBlockEditorRegistry.php:143-244`). Bibliothekseinträge produktiv aus `offer_blocks.config_json.editor`.

### 1. Frachtmatrizen
- **Bausteine:** `freight.table` „Frachtkosten-Tabelle“ (ohne Editor-Config); `freight.tariff_matrix` (0 aktiv).
- **Speicherort (führend):** `offer_freight_tariff_lines.net_price` DECIMAL, dazu `net_total` (= quantity × net_price), je `offer_id`, `block_instance_id`, `tariff_set_id`, `zone_id`, `price_row_id`.
- **PDF-Snapshot:** `offer_freight_matrices` → `offer_freight_matrix_rows` → `offer_freight_matrix_cells.price` DECIMAL; wird durch `OfferFreightMatrixService::syncSnapshot()` aus den Tariff-Lines neu aufgebaut (`app/Services/OfferFreightMatrixService.php:40-130`, Löschen/Neuanlegen der Zellen Z. 110-121). PDF liest den Snapshot (`app/Services/OfferFreightPdfDataService.php:270-272`).
- **Numerisch:** ja.
- **Produktiv aktiv:** 145 Bausteine in 74 Angeboten, 8 664 Preiszeilen, 0 ohne Preis; bearbeitbar: 6 660 Zeilen in 53 Angeboten. Alle Tariff-Lines hängen an `freight.table` (keine Lines ohne Baustein in sichtbaren Angeboten).
- **Nebenpreise in der Matrix:** `offer_freight_matrices.bulkiness_rules_json` (16 von 192 Matrizen befüllt; laut `OfferFreightBulkinessService.php:11` „Never participates in freight price calculation“ – Inhalt/Preise darin nicht geprüft → **ungeklärt**, ob dort Beträge stehen); Matrix-Maut (`FreightMatrixPalletToll*`) schreibt in die Stammtabellen `freight_tariff_*` – ob angebotsbezogene Mautzeilen als normale Tariff-Lines vorliegen, **nicht geprüft**.
- **Fehlt für %-Erhöhung:** wenig – vorhandene Zonenlogik auf „alle Zonen/alle Matrizen des Angebots“ erweitern, je Matrix `syncSnapshot`, Protokoll je Matrix. Klären: Erhöhung auf Tariff-Lines und Snapshot synchron; `quantity`/`net_total` mitrechnen.

### 2. Tauschgebühren
- **Baustein:** `surcharge.swap_fees` (Bibliothek: `editor: amount_text`). `amount_text` wird von `kind()` nicht erkannt → Fallback `free_text` (Registry Z. 178-244).
- **Speicherort heute:** `offer_block_instances.content` als Editor.js-JSON mit Freitext, z. B. `"€ 3,00 pro Europalette"`, `"Kein Palettentausch"`, `"Keine Verrechnung"`. `data_json.amount` produktiv leer.
- **Numerisch (Stand 11.11.2026, Paket `tauschgebuehren-zeilen`):** strukturierte Zeilen in `data_json.swap_fees.rows[]` mit `price` als Dezimalzeichenkette (z. B. `"2.06"`, bis 3 Nachkommastellen), `loading_unit`, `loading_unit_code`, `note`; `content` wird daraus über `App\Services\OfferSwapFeeService::forSave()`/`compose()` erzeugt (`content_sha256` verknüpft). Eine Erhöhung muss daher Zeilen ändern und `content` über den Service neu erzeugen.
- **Produktiv aktiv:** 87 (bearbeitbar 58).
- **Fehlt:** Altinstanzen haben bis zum ersten Speichern nur Freitext; der Service liefert beim Öffnen einen Zeilenvorschlag (`editorState()`, `suggested=true`). Ob das Preistool solche Instanzen über den Vorschlag erhöht oder zur manuellen Prüfung markiert, ist offen (F4/F8).

### 3. Stückgut / Teilladung / Komplettladung (Tagespreis)
- **Bausteine:** `freight.spot` „Frachtkosten Tagespreis“, `freight.tl` „Frachtkosten Teil- & Komplettladungen“ (beide `editor: freight_spot`); `freight.ftl_price_list` (0 Instanzen).
- **Speicherort:** `offer_block_instances.data_json.spot_rows[]`: `price` (Einzelpreis je Position, String), `relation_price_mode` (`positions`|`total`), `relation_total_price` (String), `price_up_to_quantity`, `price_package`, neu `relation_toll`/`relation_toll_extra` (parallel/uncommitted Arbeitsstand „Mautkosten je Relation“, `OfferFreightSpotService.php` lokal +43 Zeilen ggü. HEAD).
- Im Modus `total` wird `price` aus `relation_total_price` abgeleitet (6 Nachkommastellen, `OfferFreightSpotService.php:296-300`, Einzelpreis Z. 258). Paketsummen werden berechnet, nicht gespeichert (`SpotPricePackageService::summaries`).
- **Numerisch:** Strings, überwiegend Punkt-Dezimal; produktiv auch Komma-Schreibweise und leere Preise. Verteilung (aktive Zeilen): ltl 314 total/147 positions/… ; ftl 268 positions/…; `piecegut` 115 positions/104 total; mit Komma 41 Zeilen; leer 23 Zeilen; `spot_type` NULL 5. Parser vorhanden: `OfferFreightSpotService::decimalFloat()` (Z. 536-559).
- **Produktiv aktiv:** `freight.spot` 795 (bearbeitbar **2**), `freight.tl` 25 (bearbeitbar 5). Tagespreisangebote sind also fast alle bereits versendet/abgeschlossen.
- **Fehlt:** Regel „Total-Modus → nur `relation_total_price` erhöhen und `price` neu ableiten“; Normalisierung Komma/Punkt beim Zurückschreiben; Entscheidung ob Maut je Relation (`relation_toll`) mit erhöht wird (F5); Unterscheidung Stückgut (`piecegut`) / Teilladung (`ltl`) / Komplettladung (`ftl`) als getrennte Auswahl? (F3).

### 4. SVS-Versicherung
- **Baustein:** `surcharge.svs` (`editor: scale`, `scale_table: offer_svs_insurance_scale`). Editor lädt die zentrale Staffel als Vorlage (`app/Services/OfferBlockEditSupplementService.php:154`).
- **Speicherort im Angebot:** `data_json.scale_headers` / `data_json.scale_rows` (Array von String-Arrays). Beispiele produktiv: `["€ 0,-- bis € 2.500,--","€ 2,30 pro Sendung"]`; aber auch einspaltig kombiniert `["Bei einen Warenwert bis € 1.000,-- pro Sendung € 4,16",""]` und `"auf Anfrage möglich"`.
- **Zentral:** `offer_svs_insurance_scale.price_per_shipment` DECIMAL (3 aktive Zeilen, 2,30/3,50/4,60).
- **Numerisch:** im Angebot **nein** (Text, Warenwert und Preis teils in derselben Zelle).
- **Produktiv aktiv:** 72 (bearbeitbar 55); 11 davon mit leeren `scale_rows`.
- **Fehlt:** strukturierte Trennung Warenwert ↔ Preis oder eine verlässliche Spaltenregel („nur Spalte Tarif“); kombinierte Zellen nicht maschinell sicher erhöhbar.

### 5. „LSV“-Versicherung
- Im System existiert **kein** „LSV“, sondern `custom.text.lvs_versicherung` „**LVS**-Versicherung“ (`editor: scale`); Kundensperre `lvs_prohibited_customer` (`CustomerInsuranceStatusService.php:16`). Annahme LSV = LVS ist **nicht belegt** → F1.
- **Speicherort:** `data_json.scale_rows`; Kopfzeilen variieren: `["Staffel","Tarif"]`, `["Staffel","Wert","Hinweis"]`, `["Versicherungssumme bis EUR","Prämie SP in EUR","Prämie LP in EUR"]` (zwei Preisspalten, Werte wie `"2,84 €"`).
- **Numerisch:** nein (Text).
- **Produktiv aktiv:** 5 (bearbeitbar 1).
- **Fehlt:** wie SVS; zusätzlich mehrere Preisspalten je Zeile.

### 6. Leistungen
- **Begriff nicht eindeutig.** Kandidaten im Code:
  a) `surcharge.transit_time` „Laufzeiten“ (`service_options`): Ausgabe setzt `price_value=''` (`OfferServiceOptionsService.php:~395`), Preise allenfalls in `scale_rows[].price` der Leistung; Leistung kommt **live aus dem Zentralkatalog** `offer_service_options` (über `selected_service_id`), nicht als Angebotskopie. Aktiv 90 (bearbeitbar 61).
  b) Leistungsgruppen-Überbaustein `logistics.services` (952 aktiv) – enthält selbst keine Preise, bündelt Kinder.
  c) `warehouse.logistics` „Lagerlogistik“ (32 aktiv, bearbeitbar 5), `intermodal.delivery` (21), `customs.services` „Zoll“ (Tabelle, 4), `sea.freight` (4) – jeweils eigene Datenstrukturen, **nicht im Detail untersucht**.
- → F2 (Begriffsklärung) vor jeder weiteren Analyse.

### 7. Zusatzleistungen
- **Bausteine:** `surcharge.additional_services` „Zusatzleistungen“ (79 aktiv, bearbeitbar 61) und `surcharge.catalog` „Zuschläge“ (22 aktiv, bearbeitbar 21), beide `service_options`.
- **Zwei Betriebsarten** (`OfferServiceOptionsService::baseOutputItems`, Z. 369-423):
  - **Angebotskopie** (`additional_services_offer_specific`/`service_options_source`): Preise in `data_json.service_options[]`: `price_mode`, `price_value` (String mit 2 Nachkommastellen, z. B. `"0.00"`), `minimum_value`, `scale_rows[].price`. Produktiv 63 Zusatzleistungs- und 17 Zuschlagsbausteine.
  - **Live aus Zentralkatalog** `offer_service_options.price_value` DECIMAL (ohne Kopie): produktiv 16 Zusatzleistungs- und 5 Zuschlagsbausteine. Eine Erhöhung nur für ein Angebot erfordert hier zuerst eine Angebotskopie (vorhandener Weg: `offer.additional_services.snapshot.created`, `OfferBlockEditSaveService.php:118`).
- **Preisarten** (Zentralkatalog, 56 Leistungen): `absolute`, `percent`, `percent_freight`, `man_15`, `per_aviso`, `on_request`, benutzerdefinierte `custom_eur_*`. Prozentarten dürfen nicht wie Beträge erhöht werden (F6).
- **Numerisch:** ja (`price_value`, `minimum_value`), `scale_rows[].price` als String.
- **Fehlt:** Regeln je `price_mode`, Behandlung Mindestwert, Live-Bausteine (Kopie erzwingen?).

### 8. Mehrkosten
- **Baustein:** `surcharge.additional_costs` „Mehrkosten“ (`scale`), aktiv 95 (bearbeitbar 58). `custom.text.mehrkosten`/`_aut` (Freitext): 0 aktiv.
- **Speicherort:** `data_json.scale_rows`, Kopf `["Art","Ladezeit","Tarif"]`; Inhalt fast einheitlich `["Teilladungen","1 Stunde frei","jede weitere Stunde € 65,-"]` (89×); Varianten mit „2. Abladestelle … € 50,-“ (Zeile mit nur 2 Zellen in 3-Spalten-Kopf).
- **Numerisch:** nein (Text mit eingebettetem Betrag, Schreibweise „€ 65,-“).
- **Fehlt:** Spalten-/Zellregel und Ausgabeformat (bleibt „,-“ erhalten? → F7).

### 9. Übermaße und Gewichtsüberschreitungen
- **Baustein:** `surcharge.length` – Bibliotheksname „Übermaße und Gewichtsüberschreitungen“ (`scale`), aktiv 73 (bearbeitbar 53).
- **Speicherort:** `data_json.scale_rows`, Kopf `["von","bis","Tarif"]`; Tarifzellen z. B. `"€ 33,28  / Sendung"`, `"47,84 Pauschal € / Sendung"`, `"€ 33,28 je Lademittel"`, `"auf Anfrage, Tagespreis"`. Spalten „von/bis“ enthalten Längen („Ab 2,00 m“) – dürfen nicht erhöht werden.
- Zusätzlich `custom.text.uebermasse` „Übermaße“ (Freitext, 11 aktiv): enthält **Prozentregel** („+ 25% auf die Frachtkosten“), keinen Betrag → bei %-Erhöhung nicht anzufassen; Zuordnung zu Art 9 offen (F2).
- **Numerisch:** nein (Text).

### Übersicht

| # | Art | Baustein(e) | Speicherort | Typ | aktiv | bearbeitbar* |
|---|---|---|---|---|---|---|
| 1 | Frachtmatrizen | `freight.table` | `offer_freight_tariff_lines.net_price` (+Snapshot `offer_freight_matrix_cells.price`) | numerisch | 145 Bst./74 Ang./8 664 Zeilen | 53 Ang./6 660 Zeilen |
| 2 | Tauschgebühren | `surcharge.swap_fees` | `data_json.swap_fees.rows[].price` (neu), Altbestand `content` | ja (neu gespeicherte), Altbestand Text | 87 | 58 |
| 3 | Stückgut/Teil-/Komplettladung | `freight.spot`, `freight.tl` | `data_json.spot_rows[].price` / `.relation_total_price` | String-Zahl | 795 + 25 | 2 + 5 |
| 4 | SVS | `surcharge.svs` | `data_json.scale_rows` | Text | 72 | 55 |
| 5 | LVS („LSV“?) | `custom.text.lvs_versicherung` | `data_json.scale_rows` | Text | 5 | 1 |
| 6 | Leistungen | ungeklärt (F2) | – | – | – | – |
| 7 | Zusatzleistungen | `surcharge.additional_services`, `surcharge.catalog` | `data_json.service_options[].price_value` bzw. live `offer_service_options` | numerisch (String) | 79 + 22 | 61 + 21 |
| 8 | Mehrkosten | `surcharge.additional_costs` | `data_json.scale_rows` | Text | 95 | 58 |
| 9 | Übermaße/Gewicht | `surcharge.length` (+ `custom.text.uebermasse`?) | `data_json.scale_rows` | Text | 73 (+11) | 53 (+3) |

\* Näherung, siehe Kopf.

---

## B. Versionierung und Kopie

- `OfferCloneService::create($pdo, $sourceId, $actor, 'version'|'duplicate', $tenantId)` (`app/Services/OfferCloneService.php:20-170`): neue Zeile in `offers` mit `status='draft'`, `approval_status='not_requested'`, neuem `offer_date`, neuer Gültigkeit, `version_root_id`/`version_number`(+1)/`source_offer_id`; kopiert alle `offer_block_instances` inkl. `content`/`data_json` (Z. 132-145), Leistungsgruppen-Remap, Frachtdaten (`OfferFreightCloneService::copy` bzw. Mandantenpfad `TenantOfferCloneChildren`, inkl. `offer_freight_tariff_lines`, `offer_freight_matrices`, `offer_freight_price_adjustments`). Version übernimmt Zahlungsziel-Übersteuerung, Kopie nicht (Z. 38-41).
- Mandantenpfad `TenantOfferClone::create` (`app/Tenancy/TenantOfferClone.php`): SERIALIZABLE-Transaktion, Aktionsrecht `version.create`/`duplicate`, Optimistic-Lock über `expected`-Version, Idempotenz über `request_key`, Workflow-Audit `tenant_offer_workflow_audit`.
- Eine Preiserhöhung als **neue Version** könnte diesen Weg 1:1 nutzen und anschließend auf der neuen Version (Status `draft`, entsperrt) erhöhen – bestehende Versionen/PDFs bleiben unberührt.

## C. Sperren (Status, Versand, Freigabe)

- `OfferStatusService::isEditLocked()` (`app/Services/OfferStatusService.php:90-93`): bearbeitbar nur `draft`, `calculation`, `review`; **alle anderen gesperrt, auch `created`**.
- `OfferEditLockService::isLocked()` (`app/Services/OfferEditLockService.php:65-67`): zusätzlich Versandsperre (`sent_at`/`delivered_at`/`downloaded_at`/`customer_response_at` oder Status sent/accepted/rejected), aufhebbar über „Bearbeitung entsperren“ (`sent_edit_unlocked_at`, Z. 69-84, Audit `offer.sent_edit_unlocked`).
- Mandantenpfad `TenantOfferAccess::editable()` (`app/Tenancy/TenantOfferAccess.php:42-49`): zusätzlich gesperrt bei `approval_status IN ('requested','approved')`.
- Hinweis: `OfferEditLockService::reason()` führt `review` als Sperrgrund, `isEditLocked()` aber nicht – Inkonsistenz im Bestand, nur zur Kenntnis.

## D. PDF/Archiv-Unveränderlichkeit

- Archiv: `OfferPdfArchiveService::snapshot()` legt bei Ereignissen (Versand, Freigabe, Annahme, Statuswechsel) eine PDF-Datei mit `sha256` und `is_immutable=1` in `offer_documents` ab (`app/Services/OfferPdfArchiveService.php:31-96`); Download prüft die Prüfsumme (Z. 142-143). Diese Archive bleiben von jeder Datenänderung unberührt.
- **Aber:** Der öffentliche Kundenlink `/angebot/download` erzeugt das PDF **live** aus den aktuellen Daten (`app/Http/Controller/PublicOfferAssetController.php:32`, `OfferPdfAttachmentService::create`). Eine In-place-Erhöhung an einem versendeten Angebot würde also den Kundenlink-Inhalt ändern – Widerspruch zum Echtbetriebsschutz („versendete PDFs … nicht neu interpretieren“).

## E. Mandantenrechte

- Bausteinbearbeitung: Wenzel-Pfad Recht `offers.edit` (z. B. `routes.php:429-430`, `tenantReady: true`), Sperrprüfung `OfferEditLockService::blockIsLocked` in `OfferController.php:740` / `OfferSettingsController.php:494`; Mandantenpfad über `TenantOfferAccess::requireAction()` → `OfferActionPermissionResolver` (`action.offers.<aktion>`) plus Workspace-Freigabe (`TenantOfferAccess.php:14-22`).
- Die bestehende Preiswartung (`offers.price_adjustments`) ist **nicht mandantengebunden**. Welche Rollen produktiv dieses Recht haben, wurde **nicht geprüft**.
- Sysadmin: Vollzugriff über `SysadminAccess` (AGENTS.md); Sperren/Integrität bleiben wirksam.

---

## Nutzerentscheidungen 11.11.2026

- F1: „LSV“ ist die LVS-Versicherung (`custom.text.lvs_versicherung`).
- F2: „Leistungen“ = Laufzeiten, Zusatzleistungen, Mehrkosten.
- Ablauf: Erhöhung nur auf Knopfdruck, nur in nicht gesperrten Angeboten; Vorschau aller betroffenen Preise, Übernahme erst nach Bestätigung; rückgängig machbar.
- F6 (erweitert): **%-Angaben dürfen nicht verändert werden** – weder Prozent-Preisarten von Leistungen noch Prozentwerte in Staffeln/Textzellen (z. B. „+25 % auf die Frachtkosten“, Treibstoffzuschlag). Sie erscheinen in der Vorschau höchstens als „unverändert (Prozentangabe)“.
- F8 (Textzellen, 11.11.2026): kein Umbau vorab. Beträge mit Währungsangabe werden erkannt und erhöht: „€ 122,22“, „EUR 122,22“, „122,22 €“, „122,22 EUR“. Zahlen ohne € bzw. EUR (Längen, Gewichte, Zeiten) und %-Angaben bleiben unverändert. Die Vorschau hebt jeden geänderten Betrag rot hervor.
- F12 (Recht): jeder, der Angebote bearbeiten darf (bestehendes Bearbeitungsrecht, keine neue Berechtigung).
- F7 (Rundung): jeder erhöhte Preis kaufmännisch auf 2 Nachkommastellen (auch bisher dreistellige, z. B. € 1,114 + 3 % → € 1,15).
- F10 (Rückgängig): jede Erhöhung einzeln, nur rückwärts von der neuesten zur ältesten; Ergebnis exakt der gespeicherte Vorher-Preis. Nach der Erhöhung kann normal weitergearbeitet werden; sobald ein betroffener Baustein danach bearbeitet wurde, ist die Erhöhung nicht mehr rückgängig zu machen (Hinweis im Angebot).
- Damit sind alle fachlichen Grundsatzfragen beantwortet. Noch festzulegen bei der Umsetzung: Platzierung des Buttons/der Vorschau (Designfreigabe), Arbeitspakete und Reihenfolge.

## F. Offene Entscheidungsfragen

**F1 – „LSV“ = „LVS“?** Im System gibt es nur „LVS-Versicherung“ (`custom.text.lvs_versicherung`). *Optionen:* a) LSV ist Schreibfehler für LVS; b) andere Versicherung, die noch nicht existiert. *Empfehlung:* a) bestätigen lassen.

**F2 – Was ist „Leistungen“ (Art 6), und welche Übermaß-Bausteine zählen zu Art 9?** *Optionen:* a) Laufzeiten-Staffelpreise (`surcharge.transit_time`, Preise live im Zentralkatalog); b) Lagerlogistik (`warehouse.logistics`); c) Intermodal/Zoll/Seefracht; d) Kombination. Für Art 9: nur `surcharge.length` oder auch `custom.text.uebermasse` (enthält nur „+25 %“). *Empfehlung:* Nutzer benennt die Bausteine konkret; `custom.text.uebermasse` nicht erhöhen (Prozentregel).

**F3 – Neue Version oder in-place?** *Optionen:* a) immer neue Version (über `OfferCloneService`, Status `draft`), Erhöhung nur auf der neuen Version; b) in-place nur bei bearbeitbaren Angeboten (Sperrlogik wie Bestand); c) beides wählbar. *Auswirkung:* in-place an versendeten Angeboten würde den live erzeugten Kundenlink ändern (D). *Empfehlung:* b) als Grundfunktion mit harter Sperrprüfung + optional a) als Knopf „als neue Version erhöhen“ für gesperrte Angebote; nie in-place an gesperrten Angeboten.

**F4 – Auswahl der Arten und Granularität.** *Optionen:* a) je Art eine Checkbox und ein Prozentsatz; b) ein Prozentsatz für alle gewählten Arten; c) zusätzlich Auswahl einzelner Bausteine/Matrizen/Relationen. Getrennt Stückgut/Teil-/Komplettladung (`piecegut`/`ltl`/`ftl`)? *Empfehlung:* a) mit je Art eigenem % und Vorschau; feinere Auswahl nur bei konkretem Bedarf.

**F5 – Nebenpositionen mit erhöhen?** Maut je Relation (`relation_toll`, Parallelumbau), Mindestwerte (`minimum_value`), `relation_total_price` vs. Einzelpreise, Matrix-Maut/Sperrigkeit. *Empfehlung:* je Art explizit festlegen; Total-Modus nur Gesamtpreis erhöhen und Einzelpreise wie im Bestand ableiten.

**F6 – Prozent- und Sonderpreisarten bei Leistungen.** `percent`, `percent_freight`, `man_15`, `on_request`, `custom_eur_*`. *Empfehlung:* nur Betragsarten (`absolute`, `per_aviso`, `custom_eur_*` nach Bestätigung) erhöhen; Prozentwerte und „auf Anfrage“ unverändert.

**F7 – Rundung und Ausgabeformat.** *Optionen:* a) kaufmännisch auf 2 Nachkommastellen (wie Zonenänderung `ROUND(…,2)`); b) auf 0,05/0,10/ganze Euro; c) wählbar. Textformate: „€ 65,-“ bleibt „€ 66,95“ oder wird auf ganze Euro gerundet? *Empfehlung:* a) als Standard, b)/c) nur auf Wunsch; Format des Bestandstextes (Präfix/Suffix) erhalten.

**F8 – Textzellen (SVS, LVS, Mehrkosten, Übermaße).** *Optionen:* a) nur Zellen einer festgelegten Tarif-/Prämienspalte erhöhen, kombinierte oder nicht eindeutig erkennbare Zellen in der Vorschau als „manuell prüfen“ markieren und **nicht** ändern; b) Bausteine vorher auf strukturierte numerische Zeilen umbauen (wie Tauschgebühren); c) Freitext-Heuristik wie bestehende Preiswartung. *Empfehlung:* b) mittelfristig, a) als Übergang; c) nicht (würde Warenwert-Grenzen und Längen erhöhen).

**F9 – Zusatzleistungen ohne Angebotskopie (live aus Zentralkatalog).** *Optionen:* a) vor Erhöhung automatisch Angebotskopie anlegen (bestehender Snapshot-Weg); b) überspringen und melden. *Empfehlung:* a) mit Hinweis in der Vorschau.

**F10 – Protokollierung und Rückgängig.** *Optionen:* a) Lauf-Protokoll je Angebot (wer, wann, Arten, %, Rundung, Anzahl) + Vorher/Nachher-Werte je Feld in neuer Tabelle (Migration) → ermöglicht gezieltes Rückgängig; b) nur Audit-Eintrag, Rückgängig = alte Version weiterverwenden; c) Rückgängig als erneute negative Erhöhung (rundungsbedingt nicht exakt). *Empfehlung:* a) bei in-place; bei „neue Version“ genügt b) (Vorgängerversion bleibt unverändert). Rückgängig nur solange Angebot noch bearbeitbar und Werte seitdem unverändert.

**F11 – Bestehende „Zentrale Preiswartung“.** Global, ohne Sperr-/Mandantenfilter, nie produktiv angewendet. *Optionen:* a) unverändert lassen; b) Angebotsoptionen (`apply_to_offer_blocks`, `apply_to_offer_freight_lines`) entfernen/sperren; c) später auf das neue Werkzeug umstellen. *Empfehlung:* gesondert entscheiden; mindestens die Angebots-Checkboxen sind ein Risiko für versendete/fremde Angebote. Nicht ohne Auftrag ändern.

**F12 – Rechte.** *Optionen:* a) wer das Angebot bearbeiten darf (`offers.edit` bzw. `action.offers.edit` im Mandanten); b) eigenes Recht `offers.price_increase` (Wenzel) bzw. `action.offers.price_increase` (Mandant); c) nur Sysadmin/Admin. *Empfehlung:* b) – eigene Aktion, aber zusätzlich immer die Bearbeitungs-/Sperrprüfung des Angebots; Sysadmin über `SysadminAccess`.

**F13 – Ort in der Oberfläche.** Neue Aktion in der Angebotsansicht/Aktionsleiste oder im Bearbeitungsablauf? Designänderung → vorher Freigabe nötig (AGENTS.md „Design ist eingefroren“). *Empfehlung:* Vorschlag mit Mockup vorlegen, erst nach Freigabe umsetzen.

**F14 – Abhängigkeit vom Parallelumbau Tauschgebühren und Maut je Relation.** Reihenfolge: Preiserhöhung für Art 2 erst nach Abschluss/Upload des Tauschgebühren-Umbaus? *Empfehlung:* ja; Art 2 und `relation_toll` erst nach deren Abnahme einbeziehen.

## G. Ungeklärt / nicht geprüft
- Rollenbelegung des Rechts `offers.price_adjustments` produktiv.
- Preisinhalte in `offer_freight_matrices.bulkiness_rules_json` und angebotsbezogener Matrix-Maut.
- Datenstrukturen von Lagerlogistik, Intermodal, Zoll, Seefracht (nur relevant je nach F2).
- Ob `OfferBlockEditSaveService` beim Speichern selbst sperrt oder nur der Controller (Controller-Prüfung belegt, Service-intern nicht geprüft).
- Ob bei „Version“ die Gültigkeit/`valid_from` für Preiserhöhungen anders gesetzt werden soll (heute: neues Datum + Standardgültigkeit).
