# Angebot: nach „Baustein entfernen“ an die Position zurückspringen (12.11.2026)

Nutzerauftrag 12.11.2026 (Anlass Angebot 826): Nach dem Löschen eines Bausteins springt die neu geladene Angebotsansicht wieder an die Stelle, an der der Baustein stand.

- Beim Klick auf „Baustein entfernen“ merkt sich `public/assets/admin/offer-block-remove-position.js` (sessionStorage, je Angebot, 2 Minuten gültig) den nächsten sichtbaren Baustein darunter – beim letzten Baustein den darüber – und dessen Bildschirmposition. Nach der Weiterleitung (`saved=1` bzw. `remove_link_refreshed=1`) steht dieser Baustein an derselben Bildschirmhöhe wie zuvor der entfernte. Wurde nicht entfernt (aktualisierter Mandanten-Link), bleibt der Baustein selbst das Ziel.
- Gilt für Wenzel- und Mandantenpfad (gemeinsame View `app/Views/offers/show.php`). Leistungsgruppen-Löschung (eigener Dialog) ist nicht betroffen.
- Nur Darstellung: Entfernen-Link, Signaturen, Berechtigungen, Serverablauf, Layout unverändert. Normales Neuladen ohne Entfernen springt nicht. Keine Migration, keine `.env`-Änderung.
- Asset-Version: Inhalts-Hash in der Script-URL.
- Geprüft lokal: `php -l`, `tests/offer_block_remove_position_browser_test.js` (Desktop 1440 px und Mobil 390 px, Wenzel- und Mandanten-Weiterleitung, letzter Baustein, versteckte Zeilen, nicht entfernt, veralteter/fremder Merker; Gegenprobe ohne Skript rot), `tests/offer_show_new_structure_test.php`, `tests/tenant_offer_show_bindings_test.php`, `tests/offer_lists_shared_table_test.php`. `tests/monolith_growth_guard_test.php` (matrix-pdf.php) und `tests/tenant_offer_removal_links_view_test.php` sind auch im Ausgangsstand rot, nicht durch dieses Paket.
- Offen: Prüfung im echten Angebot nach Upload (Zielsystemabnahme).
- Sicherung: `../WeConnect-Sicherungen/20261112-baustein-entfernen-position/`.
