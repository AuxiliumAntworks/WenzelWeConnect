# Installation v1428

1. Vollständiges Paket in die bestehende Installation einspielen.
2. Vorhandene Dateien überschreiben.
3. PHP-/OPcache und gegebenenfalls Reverse-Proxy-/Browser-Cache leeren.
4. `/admin/offers/create/` öffnen und folgende Fälle prüfen:
   - Unternehmen direkt suchen und auswählen.
   - Nach Unternehmensauswahl einen Ansprechpartner suchen.
   - Ohne Unternehmensauswahl einen Ansprechpartner global suchen; das Unternehmen muss automatisch übernommen werden.
   - Unternehmen wechseln; ein nicht mehr passender Ansprechpartner muss entfernt werden.
   - Interne Kundennotiz und Standard-Innen-/Außendienst prüfen.
   - Angebot speichern und Daten in der Detailansicht kontrollieren.

Keine Datenbankmigration erforderlich.
