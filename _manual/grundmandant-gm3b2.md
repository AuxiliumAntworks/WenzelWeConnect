# Grundmandant GM-3b-2: Wenzel-Darstellung aus dem Mandantendesign (26.11.2026)

Status: lokal geprüft und im Projektordner bereitgestellt. Nicht hochgeladen, nicht produktiv abgenommen.

## Umfang
Betrifft nur den Bestandsmandanten (Wenzel). Umgesetzt über den gemeinsamen Mandantenweg, ohne eigenen Wenzel-Code. Andere Mandanten sind unverändert.

| Bereich | vorher | nachher |
|---|---|---|
| Backend: Farben, Abstände, Logo, Favicon | `design_settings` / `branding_assets` | Wenzels Mandantendesign (Grundwert + eigene Werte) |
| Logo-Alt-Text | „Wenzel“ | Mandantenname „Wenzel Logistics GmbH“ (Nutzerentscheidung) |
| Lead-Bericht (Schrift, Ränder, Listensymbol, Briefpapier-Schalter) | `offer_settings` / Branding | Mandantendesign |
| Adresskarten-PDF: Schrift und Ränder | `offer_settings` | Mandantendesign (Briefpapier kam schon vorher daher) |

Ohne Mandantenkontext (z. B. CLI) und in der Designvorschau bleibt alles wie bisher. Die Navigation ist unverändert.

## Live-Abgleich (lesend, 26.11.2026)
- Designkatalog (184 Werte, ohne Medien): nach Migration 556 keine wirksame Abweichung. Unterschiede gibt es nur bei der Groß-/Kleinschreibung von Farbcodes. Bei Abständen greift heute der identische Layout-Standard. Die Ziel-Icon-Schlüssel liest kein Code.
- Medien: dunkles Logo und Favicon inhaltsgleich (nur XML-Kopf und Attributreihenfolge). Login-Hintergrund und Mail-Logo bytegleich. PDF-Briefpapiere mit gleichem Dateinamen; der Bytevergleich war nicht möglich, weil das Prüfwerkzeug `storage/` sperrt. Lead-Briefpapier ist bei Wenzel in beiden Ständen ausgeschaltet.
- Gerenderter Backend-Kopf mit Live-Werten, alter gegen neuen Code: CSS gleich bis auf Groß-/Kleinschreibung der Farben. Geändert sind nur die Favicon-URL (`/system/tenant-design-media`) sowie Logo-URL und Alt-Text.

## Tests (lokal)
- `tests/tenant_backend_design_test.php`: neuer Fall für den Bestandsmandanten. Mit dem alten Code schlägt er fehl.
- `tests/tenant_customer_leads_mariadb_test.php` mit `tests/support/lead_report_tenant_cases.php`: eigene Schrift des Bestandsmandanten wirkt. Mit dem alten Code schlägt der Test fehl.
- `tests/tenant_address_map_pdf_mariadb_test.php` mit `tests/support/tenant_address_map_pdf_cases.php`: 48 Fälle. Die Typografie kommt aus dem Profil, abweichende `offer_settings` werden ignoriert. Mit dem alten Code schlägt der Test fehl.
- Lead-PDF-, Adresskarten- und Designmuster-Tests: gleiches Ergebnis wie die Basis. `monolith_growth_guard_test` ist schon in der Basis rot.
- Leistung: für Wenzel pro Seitenaufruf eine zusätzliche Profilabfrage (je Request zwischengespeichert). Logo und Favicon werden jetzt mit `private, max-age=3600` statt ohne Cache ausgeliefert.

## Offen
- Bis zur Wenzel-Umstellung lesen für Wenzel weiterhin `design_settings`/`offer_settings`: Angebots-PDF (alter Weg), Transportauftrag, Anfrageformular und Designsystem. Über die Oberfläche sind diese Werte schon heute nicht mehr pflegbar. Änderungen an Wenzels Mandantendesign wirken dort erst nach der Umstellung.
- Kundenlink-Portal der Wenzel-Angebote (alter Weg): erst mit der Wenzel-Umstellung der Angebote. Die Farben sind gleich.
- Nach dem Upload: Backend als Wenzel-Benutzer normal neu laden. Logo, Favicon und Farben prüfen, einen Lead-Bericht und ein Adresskarten-PDF erzeugen.

## Rückweg
Sicherung `../WeConnect-Sicherungen/20261126-grundmandant-gm3b2/` (4 Dateien, SHA256SUMS, LIESMICH.md). Die Dateien zurückladen, keine Migration zurückzunehmen.
