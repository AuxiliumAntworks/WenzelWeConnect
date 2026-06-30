# v1373 – Externe Kundennummern und Adressnummern getrennt

- Shipping.net- und Translogica-Kundennummern werden getrennt von den jeweiligen Adressnummern je interner Kundenadresse gespeichert.
- Die externe Adressnummer bleibt der eindeutige Primärschlüssel für den automatischen Umsatzabgleich.
- Eine reine Kundennummer kann ohne Adressnummer hinterlegt werden und dient ausschließlich Anzeige, Plausibilitätsprüfung und manuellen Zuordnungsvorschlägen.
- Kundenakte und Verwaltungsseite zeigen Kundennummer und Adressnummer in getrennten Spalten.
- Manuelle Zuordnung nicht erkannter Umsatzbuchungen zeigt vorhandene Kandidaten anhand der Kundennummer, ordnet aber niemals automatisch nur über die Kundennummer zu.
- Beim Import wird eine Abweichung zwischen importierter und hinterlegter Kundennummer als Datenqualitätswarnung protokolliert.
- Ist eine Kundennummer bereits intern hinterlegt, die importierte Adressnummer aber noch unbekannt, wird ein Zuordnungshinweis erzeugt.
- Neue Migration: `166_shippingnet_customer_and_address_numbers.sql`.
- Build-ID: `v1373_external_customer_address_numbers`.
