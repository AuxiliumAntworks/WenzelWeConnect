# Mustertexte und Briefkopf je Mandant (Paket C-II-c1)

Stand 06.11.2026: lokal isoliert geprüft, am 06.11.2026 hochgeladen, lesend nachgeprüft (8/8 hashgleich; während der Übertragung 09:50–09:51 kurz HTTP 500, danach 200) und vom Nutzer abgenommen. Entscheidungen T1–T7, Umsetzung und Prüfstand: `_docs/mandantenfaehigkeit/paket-c2c-vorlagenpflege-konzept-2026-11-06.md`.

## Wirkung

- **Weitere Mandanten** (Angebotsbereich freigegeben): Im eigenen Arbeitsbereich sind unter Einstellungen „Mustertexte“ und „PDF-Vorlagen“ (Briefpapier) erreichbar – für die Angebots-Administration des Mandanten und Sysadmins. Ein Mandant sieht und ändert nur eigene Mustertexte; neue gehören ihm. Übersicht und Menüs zeigen dort nur diese Einstellungen.
- **Wenzel:** Seiten und Abläufe unverändert. Neue Mustertexte werden Wenzel zugeordnet (fließen so in spätere Startwerte-Kopien ein). Sichtbar neu: Kennzeichnung „M“ bei Mustertexte.
- Noch nicht enthalten: eigene Jahres-/Tagespreisofferte und deren PDF-Layout je Mandant (C-II-c2), Nachholen der Vorlagenkopien (danach über „Startwerte übernehmen“).

## Upload

Uploadliste `angebote-vorlagenpflege-c2c1-upload.json` (8 Dateien, 1 neu): zuerst `app/Tenancy/TenantOfferTemplateMaintenance.php`, `app/Http/routes.php` zuletzt. Keine Migration, keine `.env`-Änderung. Sicherung: `../WeConnect-Sicherungen/20261106-angebote-vorlagenpflege-c2c1/`.
