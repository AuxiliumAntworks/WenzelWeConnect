# v1374 – SN-Kundennummer als Umsatz-Primärschlüssel je Adresse

- Shipping.net-Umsätze werden ausschließlich über die **SN-Kundennummer** zugeordnet.
- Die **SN-Adressnummer ist nur informativ** und hat keinerlei automatische Zuordnungswirkung. Sie erzwingt auch keine eindeutige Umsatzzuordnung mehr.
- SN-Kundennummer und SN-Adressnummer sind direkt in jeder Adresse pflegbar:
  - Hauptadresse
  - Projektadresse als eigener Adresstyp
  - Liefer-/Abholadresse
  - Niederlassung und sonstige Subadresse
- Kunden- und Adresssuchen berücksichtigen SN-Kundennummer und informative SN-Adressnummer; die zentrale Adressliste zeigt beide Felder.
- Die SN-Kundennummer wird bei der Eingabe als eindeutiger aktiver Primärschlüssel geprüft.
- Bestehende und neue Shipping.net-Umsätze werden nach Änderungen der SN-Kundennummer automatisch neu zugeordnet.
- Doppelte SN-Kundennummern führen nicht zu einer stillen Falschzuordnung, sondern bleiben offen; Alt-Dubletten derselben internen Adresse werden bereinigt.
- Translogica bleibt unverändert adressnummernbasiert, bis fachlich eine andere Regel festgelegt wird.
- Neue Migration: `167_shippingnet_customer_number_primary.sql`.
- Build-ID: `v1374_shippingnet_customer_number_primary`.
