# v632 – Kundenadresse bearbeiten: Fehler 500 behoben

- PDO-Parameter für UPDATE und INSERT strikt getrennt.
- Fehler `SQLSTATE[HY093]: Invalid parameter number` beim Bearbeiten bestehender Adressen behoben.
- Kunden-ID wird vor dem Laden geprüft.
- Nicht vorhandene oder einem anderen Kunden zugeordnete Adress-IDs werden sauber abgefangen.
- Route `/admin/customer-address/edit` robust strukturiert.
