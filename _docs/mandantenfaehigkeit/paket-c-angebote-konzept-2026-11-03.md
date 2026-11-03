# Paket C – Angebote für weitere Mandanten: Konzept

Stand 03.11.2026. Grundlagen:
- Code-Inventar vom 03.11.2026 (lesend; die tragenden Befunde sind selbst nachgeprüft);
- `_manual/angebotsumschaltung-2026-10-16.md` (Entscheidung „keine Freigabe zur vollständigen Umschaltung“);
- Arbeitsliste OP-002 bis OP-014 in `../projektauftrag-mandantenfaehigkeit.md`;
- Pakete A, B-I und B-II-a, alle produktiv abgenommen.

Noch keine Umsetzung.

## Befunde

### Stand des Angebots-Mandantenwegs

- **Routen:** Unter `/system/offers` gibt es 140 Deklarationen; 75 sind mandantenfähig markiert, 65 nicht. Die nicht markierten verteilen sich so:
  - 19 Einstellungs- und Katalogrouten;
  - 16 Preisanfragen;
  - die gesamte Baustein- und Kalkulationsbearbeitung (`block-edit`, `load-block*`, `move`/`remove`/`renumber`/`clear-blocks`, `freight`, `service-groups`);
  - Übernahme aus Mail, KI-Adresse, Ladungsimport, Logistik-Wiederverwendung, Auswertung, Dokumentseite, Kontaktanlage aus dem Angebot.
- **Mit Mandantenweg und mandantenfähiger Route:**
  - Liste und Detail (verkürzte Pilotansicht);
  - Anlegen und Bearbeiten der Kopfdaten;
  - Kopie und Version, Freigabe;
  - PDF, Archiv, Download-Protokoll;
  - PDF-Mail, interne Mail, Link-Mail;
  - Status, Papierkorb, Kommentare, Notizen;
  - Kooperationen, Einzel-Downloads, Absatzpotenzial, Statistik.
- **Vorbereitet, aber nicht angebunden:**
  - die vollständige Detailansicht (`TenantOfferFullPageController`);
  - das Entfernen von Bausteinen (`TenantOfferBlockRemovalController`);
  - die Leistungsgruppen (`TenantOfferServiceGroupController`);
  - die Dokumentseite (OP-012).
- **Nur Wenzel-Weg:** Kalkulation und Bausteinbearbeitung, Preisanfragen, Übernahme aus Mail, Ladungsimport, KI-Adresse.
- **Vorbereitete Pakete:** Rund 80 Teilpakete unter `_manual/angebotsdetail-*`, `angebotsversand-*` und `angebotsportal-*` sind laut Paketdokument „lokal geprüft/bereitgestellt“, aber nicht hochgeladen oder abgenommen (OP-002, OP-005, OP-008, OP-009).

### Blocker für eine Freischaltung bei einem weiteren Mandanten

1. **Bestandsmandant:**
   - `TenantOfferRouteBoundary` (`app/Http/TenantOfferRouteBoundary.php:11`) sperrt im Angebotsmodus jede nicht markierte Angebotsroute, auch für Wenzel.
   - Eine Angebotsfreischaltung für Wenzel würde Kalkulation, Bausteine und Preisanfragen mit 403 sperren.
   - Wie bei den Kundendaten muss Wenzel bis zur gesonderten Umschaltung ausgenommen bleiben.
2. **Öffentliche Kundenlinks:**
   - Anonyme Aufrufe haben keinen Anfragekontext, deshalb ist `OfferReadMode` live dort aus (`app/Tenancy/OfferReadMode.php:12`).
   - `/angebot` nutzt dann den Wenzel-Portalweg, und `/angebot/access` antwortet „Kundenlink nicht verfügbar“ (`TenantPublicOfferController.php:52`).
   - Kundenlinks weiterer Mandanten funktionieren live damit nicht.
3. **Kalkulation und Bausteine:** Für weitere Mandanten nicht erreichbar, weil die Routen nicht markiert sind. Ein Angebot ließe sich nur mit Kopfdaten anlegen.
4. **Pfade außerhalb von `/system/offers`:**
   - Als Mandantenpfad markierte Routen außerhalb dieses Bereichs liefern für weitere Mandanten trotzdem 403 (`TenantAreaBoundary.php:28`).
   - Betroffen sind unter anderem `/system/documents*`, die Angebots-Einstellungen unter `/system/settings/*` (Vorlagen, Texte, Status, Briefpapier), `/system/tools/address-map*` und `/system/intermodal/*`.
5. **Voraussetzungen der Anlage:**
   - Ein neues Angebot verlangt ein dem Mandanten gehörendes oder freigegebenes anbietendes Unternehmen (`TenantOfferWriter.php:32`).
   - Die Freigabeprüfung kennt bisher nur Nummernkreis und Rollen; Unternehmen, Vorlagen und Postfach fehlen dort.
6. **Weitere Schalter fehlen in der Live-`.env`:** `TENANT_OFFER_STATUS_WRITES`, `TENANT_OFFER_TRASH`, `TENANT_OFFER_COMMENTS`, `TENANT_PUBLIC_OFFER_LINKS`. Der Live-Stand ist noch lesend zu prüfen.
7. **Adresskarten-Werkzeug:** nicht mandantengebunden (OP-012).
8. **Links von der Kundenseite:** `/system/offers?q=…` ohne `tenant=` führt im Mandantenweg zu 403, und die Kundenvorauswahl bei „Angebot anlegen“ geht verloren (`app/Views/customers/show.php:434`).

## Offene Nutzerentscheidungen

Beantwortet am 03.11.2026:
- **C1 – Ansatz Hybrid:**
  - Vorhandene, fertige Mandantenwege nutzen (PDF, Versand, Freigabe, Kopie, Nummernkreis).
  - Die bestehenden Wenzel-Wege für Kalkulation, Bausteine und Detailansicht mit Mandanten- und Rechteprüfung absichern und für weitere Mandanten öffnen; gleiche Oberfläche und gleicher Funktionsumfang wie bei Wenzel.
- **C2 – Erst Gesamtabgleich:**
  - Lesend feststellen, welche Dateien im Projektordner vom Server abweichen, und sie den Paketen zuordnen.
  - Für Paket C nur das Nötige bündeln, prüfen und hochladen; den Rest ausdrücklich zurückstellen.
- **C3 – Erstes Ziel „Angebot bis PDF“:** Anlegen, Kopfdaten, Kalkulation und Bausteine, Freigabe, PDF und Archiv für einen weiteren Mandanten. Versand per Mail und Kundenlink folgen in einem zweiten Schritt.
