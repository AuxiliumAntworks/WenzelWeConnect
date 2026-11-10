# Vergleich Wenzel-Designprofil ↔ bisherige Einstellungen (lesend, prod-read, 06.11.2026)

Profil Grundwert (scope 0): Revision 1, 193 Schlüssel, zuletzt 13.10.2026 15:42. Wenzel (scope 1): Revision 4, 192 Schlüssel, zuletzt 13.10.2026 15:42.
Katalog 199 Felder; 20 ohne bisherige Einstellung; 47 abweichend, davon 36 nur Groß-/Kleinschreibung von Farbwerten und 1 nur Leerraum.

Inhaltliche Abweichungen (wirken bei TENANT_DESIGN_PARAMETERS=1 sofort für Wenzel):

| Feld | Profil (würde gelten) | bisher (gilt heute) |
| --- | --- | --- |
| pdf_footer_left_template | „Alle Angaben sind in Euro, netto zzgl. 20% Ust.“ + {{offer_number}} / {{offer_date}} / {{customer_name}} | {{offer_number}} / {{offer_date}} / {{customer_name}} |
| pdf_customer_logo_max_height_mm | 60 | 18 |
| pdf_line_01_color / _width_mm, pdf_line_02_color / _width_mm | kein Wert | #82BC21 / 0.35 |
| pdf_freight_matrix_large_row_padding_mm, pdf_freight_matrix_row_spacing_tiers | kein Wert | 0.35 / [{"from_rows":15,"padding_mm":0.5},{"from_rows":20,"padding_mm":0.35}] |
| pdf_destination_pickup_icon / _delivery_icon | kein Wert | upload / download |

Weitere Wirkungen der Aktivierung (laut Codeanalyse): Mail-Logo aus Profil (`asset:main_logo_mail`), WeMail-Darstellung, Kartenkreisfarbe, fünf Design-Seiten pflegen danach nur noch die Profile (bisherige Einstellungen nicht mehr über die Oberfläche änderbar). Grund für das frühere Abschalten des Schalters: nicht dokumentiert.
