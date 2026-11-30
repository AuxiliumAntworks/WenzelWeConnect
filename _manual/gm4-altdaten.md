# GM-4: Altdaten ohne Mandant zuordnen (28.11.2026)

**Anlass:** Grundmandant-Konzept, Paket GM-4 (`_docs/mandantenfaehigkeit/grundmandant-konzept-2026-11-25.md`). Nach der Wenzel-Umschaltung sollen Altdaten ohne Mandantenbezug dem Bestandsmandanten gehören.

## Bestand (lesend geprüft 28.11.2026)

Bereits vollständig zugeordnet: Leads, Ausschreibungen und Portale, Kundendokumente, Umsätze, Translogica-Nummern und -Aufträge, Preiserhöhungsläufe.

| Gruppe | Tabelle | ohne Mandant |
|---|---|---|
| Preisanfragen | `spot_price_requests` | 8 |
| Newsletter | `newsletter_campaigns` 37, `_campaign_templates` 5, `_recipient_lists` 3, `_global_attachments` 4, `_attachment_categories` 2, `_images` 2 | 53 |
| Kundennummern CAS/Shipping.net | `customer_external_ids` (`cas_address0` 897, `shippingnet` 349) | 1.246 |
| Alter Outlook-Lead-Eingang (Juni 2026) | `lead_outlook_inbox` | 11 |
| Protokolle | `mail_logs` 91, `ai_request_logs` 33, `workflow_approval_policy_audit` 10 | 134 |

Bewusst ohne Mandant und nicht geändert: `system_news` (NULL = an alle), `tenant_design_profiles` (Grundwert), `tenant_address_map_legacy_binding`.

## Nutzerentscheidungen 27./28.11.2026

- Alle vier Gruppen werden dem Bestandsmandanten zugeordnet, die Protokolle ebenfalls.
- Zunächst nur die Daten. Pflichtbezug (`NOT NULL`) und das Entfernen des NULL-Rückfalls im Code folgen als eigener Schritt, wenn geprüft ist, dass kein Schreibweg mehr NULL erzeugt.
- Den Kundenspiegel abzulösen (B-II-b, B12) bleibt zurückgestellt.

## Umsetzung

Migration `566_legacy_owner_data_assignment.sql`: setzt `tenant_id` nur bei NULL-Zeilen auf den Bestandsmandanten aus `tenant_operation_primary`. Bei den Kundennummern gilt das nur für die Quellen `cas_address0` und `shippingnet`. Keine Codeänderung.

**Vorab lesend geprüft:**
- Keine verknüpfte Zeile gehört einem anderen Mandanten. Geprüft wurden Lead der Kampagne, Kampagnenersteller, Angebot der Preisanfrage sowie die Benutzer der Protokolle und des Outlook-Eingangs.
- Keine Kollision bei eindeutigen Indizes (`tenant_owner`+Name: Alle Zeilen dieser Tabellen sind ohne Mandant). Keine Trigger, keine Fremdschlüssel auf `tenant_id`.
- Alle Codestellen werten NULL bereits als Bestandsmandanten (`COALESCE`) oder akzeptieren beide Werte. Sichtbar ändert sich nichts.

## Prüfung

- **Lokal:** Isolierte MariaDB mit der Live-Struktur der 13 Tabellen. Geprüft:
  - NULL-Zeilen werden zugeordnet.
  - Zeilen anderer Mandanten und Translogica-Zeilen ohne Mandant bleiben unberührt.
  - Ein zweiter Lauf ändert nichts.
  - Ohne Bestandsmandant passiert nichts.
  - `MigrationRunner`: Dry-run ohne Änderung, Lauf und Status korrekt.
- **Nicht lokal:** Lauf gegen die Produktionsdaten. Nach der Ausführung prüfe ich lesend, dass in den betroffenen Tabellen keine NULL-Zeilen mehr stehen.

## Ablauf

1. `_database/migrations/566_legacy_owner_data_assignment.sql` hochladen.
2. Migration 566 **einzeln** ausführen, nicht `tools/migrate.php migrate`.

**Sicherung/Rückweg:** `../WeConnect-Sicherungen/20261128-gm4-altdaten/`. Sie enthält die IDs je Tabelle und `ruecksicherung.sql`, das diese IDs wieder auf NULL setzt.

**Status:** hochgeladen und ausgeführt (28.11.2026: Hash gleich; lesend geprüft, 0 Zeilen ohne Mandant in allen 12 Tabellen, CAS 897 und Shipping.net 349 bei Wenzel). **Upload:** `_manual/gm4-altdaten-upload.json`.
