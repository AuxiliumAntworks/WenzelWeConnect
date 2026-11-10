# Angebots-Spezialfunktionen im Mandantenweg (Paket C-II-b1)

Stand 05.11.2026: lokal isoliert geprüft, am 05.11.2026 hochgeladen, lesend nachgeprüft (17/17 Hashes, Syntax, Schalter aus, Fehlerlog ohne Befund) und vom Nutzer an einem Wenzel-Angebot abgenommen. Konzept, Entscheidungen W1–W4, Befunde und Prüfstand: `_docs/mandantenfaehigkeit/paket-c2b-spezialfunktionen-konzept-2026-11-05.md`.

## Wirkung

- Im Mandantenweg (weitere Mandanten nach Freischaltung der Angebote) werden folgende Funktionen nutzbar, jeweils mit eigener Mandantenprüfung im Dienst:
  - **Neuen Ansprechpartner anlegen** aus dem Angebot: Recht „Ansprechpartner bearbeiten“ des Mandanten, Kunde für den Mandanten zulässig. Der Kontakt landet im gemeinsamen Kundenstamm, die Anlage wird mit Mandant protokolliert.
  - **Logistik übernehmen / Logistik für anderen Kunden:** nur zwischen Angeboten desselben Mandanten, Recht „Logistik aus anderem Angebot übernehmen“, Ziel muss bearbeitbar sein.
  - **KI-Adresserkennung, KI-Lademittelerkennung, Signaturerkennung, Frachtmatrix-KI:** zentraler KI-Zugang wie bisher, nur für Angebote des eigenen Mandanten; Aufrufe werden mit Mandant protokolliert.
  - **Frachtmatrix-Import (Excel/KI):** Der dabei angelegte Tarifsatz gehört dem importierenden Mandanten. Zonenmodelle bleiben allgemein.
- **Wenzel (bisheriger Weg):** keine sichtbare Änderung. Tarifsatz-Auswahllisten blenden künftig Sätze aus, die einem anderen Mandanten gehören; heute gibt es keine solchen Sätze.
- Preisanfragen an Disponenten bleiben im Mandantenweg gesperrt (folgt mit C-II-b2).
- Produktiv ohne Wirkung für weitere Mandanten, solange der Mandantenmodus für Angebote aus ist.

## Upload

Uploadliste mit SHA-256: `angebote-spezialfunktionen-c2b1-upload.json` (17 Dateien, davon 1 neu). Zuerst `app/Tenancy/TenantOfferLogisticsReuse.php`, dann `app/Tenancy/LegacyOfferTenantGate.php` und `app/Tenancy/LegacyOfferResourceFilter.php`, danach die übrigen Dateien, zuletzt `app/Http/routes.php`. Keine Migration, keine `.env`-Änderung. Sicherung: `../WeConnect-Sicherungen/20261105-angebote-spezialfunktionen-c2b1/`.

## Nach dem Upload prüfen

- Lesend: Hashes, PHP-Syntax, Fehlerlog.
- Wenzel: ein Angebot öffnen (Detailansicht, Bearbeiten, Frachtkosten-Baustein); Schaltflächen „Logistik übernehmen“, „Neuen Ansprechpartner anlegen“ und „Mit KI erkennen“ wie bisher.

## Offene Befunde (nicht geändert)

- Frachtimport: Lademittelcode in Enum-Spalte `tariff_basis` (leerer Wert ohne Strict-Modus).
- Massen-Preisanpassung ohne Mandantenbezug – vor Freischaltung weiterer Mandanten zu entscheiden.
- „Logistik für anderen Kunden“ auf der Sperrseite nicht an das Recht gebunden (Server verweigert ohne Recht).
