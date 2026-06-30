# v1417 – Angebotsversionen als Nummernfamilie

- „Neue Version anlegen“ verwendet keine neue unabhängige Angebotsnummer mehr.
- Versionen erhalten die Nummernfolge `AN26-00001`, `AN26-00001-V2`, `AN26-00001-V3` usw.
- „Duplizieren“ bleibt ein eigenständiges Angebot mit neuer Angebotsnummer.
- Versionsfamilie, Versionsnummer und Quellangebot werden in `offers` gespeichert.
- Die Angebotsliste kennzeichnet Versionen eindeutig und verlinkt zum Basisangebot.
- Versionsnummern werden innerhalb einer Transaktion und mit Sperre ermittelt.
