# Changelog v1365 – Freigabe-Fehler 500 behoben

- PDO-Fehler `SQLSTATE[HY093]: Invalid parameter number` im Freigabe-Endpunkt behoben.
- Doppelt verwendete benannte Parameter in Freigabe anfordern, freigeben und Änderungen anfordern durch eindeutige Parameter ersetzt.
- `NULL`-Werte bei `approval_status` werden bei der Freigabe korrekt berücksichtigt.
- Freigabeaktionen erhalten eine Fehlerreferenz statt einer leeren Fehler-500-Seite.
- Mailfehler nach erfolgreicher fachlicher Freigabe nehmen die Freigabe weiterhin nicht zurück.
