# Backend weiterer Mandanten: eigenes Design, nur erreichbare Menüpunkte (09.11.2026)

## Anlass
Auf `weconnect.wecombi-intermodal.com` zeigte das Backend „Wenzel“ statt eines Logos und in der Fußzeile „Wenzel WeConnect“. Außerdem führten mehrere Menüeinträge auf „Bereich nicht freigegeben“.

Festgestellte Ursachen (Code und produktive Designwerte, lesend):
- Normale Backend-Seiten verwenden immer das globale Design. Das Mandantendesign greift nur in der Dashboard-Vorschau, in WeMail, im Kundenportal und in den Designeinstellungen. WeCombi hätte die Fußzeile „WeConnect“ und eigene Logos.
- Das Logo lädt über `/system/asset`. Diesen Pfad sperrt die Mandantengrenze (403), deshalb zeigt der Browser den Ersatztext „Wenzel“.
- Das Hauptmenü filtert nicht nach Mandantenfreigaben.

## Entscheidungen (Nutzer, 09.11.2026)
- „Mandantendesign anwenden“
- „Gesperrtes ausblenden“

## Umsetzung
Die Änderung gilt nur in weiteren Mandanten. Für den Altmandanten (Wenzel) und Anfragen ohne Mandantenkontext bleibt alles unverändert.

- **`App\Tenancy\TenantBackendDesign`**
  - Legt die Layoutwerte des aktuellen Mandanten über die globalen Werte: Grundprofil plus eigenes Profil, wie in WeMail. Betroffen sind Titel, Untertitel, Fußzeile, Farben und Buttons.
  - Die Crawler-Regel `seo_noindex_nofollow` bleibt operativ.
  - Logo und Favicon kommen über die neue Grundfunktion `/system/tenant-design-media`. Die Route ist eine Login-Route und liefert nur Medien des aktuellen Mandanten; sie nimmt weder Mandant noch Hash aus der Anfrage an.
  - Fehlt ein eigenes Logo, bleibt der Platz leer. Ein fehlendes Favicon fällt auf das bisherige zurück.
  - Der Alt-Text des Logos nennt den Mandanten.
  - Vorschauen (Designeinstellungen, Dashboard-Vorschau, WeMail) behalten ihre eigenen Werte.
- **`App\Tenancy\TenantNavigationFilter`**
  - Blendet Menüeinträge sowie Kopf- und Fußaktionen aus, deren Ziel im Mandanten gesperrt ist. Er nutzt dieselbe Regel wie die Sperrseite (`TenantAreaBoundary::opens`).
  - Betroffen sind Hauptmenü, Kunden, Leads, Angebote, Tools, Einstellungen, Benutzermenü und die Mobilgruppen. Dazu kommen Schnellsuche und Schreibtisch, das WeMail-Symbol, der Hilfe-Button, Impressum und „Verbesserung vorschlagen“.
  - Ein Menü-Elternpunkt verlinkt auf den ersten erreichbaren Eintrag. Ohne erreichbaren Eintrag entfällt er.
  - Nach einer Bereichsfreigabe erscheinen die Einträge automatisch wieder.
  - „Dashboard“ bleibt sichtbar, weil es auf die Mandanten-Startseite führt.
- Kein mandantenspezifischer Code, keine Migration, keine `.env`-Änderung.
- Performance: Für weitere Mandanten kommt eine Abfrage je Request hinzu, die zwischengespeichert wird. Für Wenzel fällt keine zusätzliche Abfrage an.

## Prüfung
- Lokal: `tests/tenant_backend_design_test.php` mit synthetischen SQLite-Daten. Der Test ist am alten Code rot und am neuen grün.
- Lokal: 30 Tests mit Bezug zu Layout, Navigation und Bereichsgrenze liefern vorher und nachher dasselbe Ergebnis. `composer check` ist grün.
- **Offen:**
  - Sichtprüfung auf Desktop und Mobil mit vollständigem Layout. Die lokale Web-Testinstanz hängt an der defekten gemeinsamen MariaDB.
  - Die MariaDB-Tests für Dashboard-Vorschau und WeMail-Design konnten nicht laufen.
  - Nach dem Upload auf der WeCombi- und der Wenzel-Domain prüfen.

Details: `mandanten-backend-darstellung-upload.json`.
Sicherung: `../WeConnect-Sicherungen/20261109-mandanten-backend-darstellung/`.

## Nachtrag Schreibtisch (09.11.2026)
Nach dem Upload öffnete sich in WeCombi auf breiten Bildschirmen „Mein Schreibtisch“ automatisch, weil er angedockt war. Das Panel zeigte „Sitzung abgelaufen oder Antwort nicht verfügbar“, weil `/system/workspace/*` dort gesperrt ist.

`WorkspaceRenderer` gibt Schreibtisch und Schnellsuche jetzt nur aus, wo ihre Routen erreichbar sind. Das ist dieselbe Regel wie beim Menü. Für Wenzel ändert sich nichts.

Uploadumfang des Nachtrags:
- `app/Views/WorkspaceRenderer.php`
- `tests/tenant_backend_design_test.php`

**Zurückgenommen 09.11.2026:** Der Nachtrag Schreibtisch widersprach der parallelen Nutzerentscheidung „Schreibtisch in jedem Mandanten“ (`schreibtisch-mandanten.md`). Ursache des Ladefehlers war das Überschreiben von `PERSONAL_WORKSPACE` durch dieses Paket. Korrektur: `kundennummern-schreibtisch.md`.
