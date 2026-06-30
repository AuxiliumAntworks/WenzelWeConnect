# Installation v1321 – Entfernungsberechnung

1. Paket vollständig über den bestehenden Projektstand kopieren.
2. Migration `_database/migrations/154_route_distance_tool.sql` ausführen.
   - Die Tabellen werden zusätzlich beim ersten Aufruf automatisch abgesichert.
3. Sicherstellen, dass PHP-cURL aktiv ist und ausgehende HTTPS-Verbindungen erlaubt sind.
4. Optional einen eigenen OSRM-Endpunkt in `.env` hinterlegen:

```env
ROUTE_OSRM_BASE_URL=https://router.project-osrm.org
ROUTE_NOMINATIM_EMAIL=technik@example.com
```

## Aufruf

- Navigation: **Kunden → Entfernungsberechnung**
- URL: `/admin/tools/route-distance`
- Direkt aus einem Kunden: Button **Entfernung** oder Abschnitt **Gespeicherte Routen**

## Berechtigungen

- `customers.view`: Seite, Adresssuche und Berechnung
- `customers.edit`: Route beim Kunden speichern und löschen

## Datenbanktabellen

- `route_distance_geocode_cache`
- `route_distance_cache`
- `customer_routes`

## Fachlicher Hinweis

Die Fahrzeit ist ein Richtwert des allgemeinen Straßenroutings. Lkw-spezifische Einschränkungen wie Fahrzeughöhe, Gesamtgewicht, Achslast, Gefahrgut oder Lkw-Fahrverbote sind in dieser Ausbaustufe noch nicht berücksichtigt.

## Datenschutz und Betrieb

Für Geocoding werden die eingegebenen Adressdaten an den konfigurierten Nominatim-Dienst übertragen. Der öffentliche Demo-Dienst sollte nur für geringe Last und Tests verwendet werden. Für den produktiven Dauerbetrieb sind ein eigener beziehungsweise vertraglich abgesicherter Geocoding- und OSRM-Dienst sowie eine passende Datenschutzhinweis-/Auftragsverarbeitungsprüfung vorzusehen.
