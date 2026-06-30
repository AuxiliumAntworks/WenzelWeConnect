# Deployment v1330

Paket vollständig über den bestehenden Stand kopieren. Es ist keine Datenbankmigration erforderlich.

Nach dem Deployment prüfen:

1. Einen Baustein „Frachtkosten Tagespreise / Frachtkosten SPOT“ öffnen.
2. Der neue Schalter „Einzelpreise für Stückgut / LTL im PDF andrucken“ ist vorhanden und standardmäßig deaktiviert.
3. Mit deaktiviertem Schalter bleibt das bisherige PDF ohne Einzelpreisspalte.
4. Schalter aktivieren, Baustein speichern und PDF neu erzeugen.
5. LTL-/Stückgut-Tabellen zeigen die Spalte „Einzelpreis“; FTL-Tabellen zeigen sie nicht.
6. Der Gesamtpreis wird weiterhin unter der Aufstellung ausgegeben.
