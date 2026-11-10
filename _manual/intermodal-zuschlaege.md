# Intermodal-Zuschläge im Leistungskatalog (05.11.2026)

Auftrag: Im Leistungskatalog fehlten Zuschläge für die Intermodale Zustellung (ADR-Zuschlag in % oder € je Lademittel,
Infrastrukturbeitrag in € oder % des Frachtpreises). Entscheidungen: `_docs/intermodal-baustein-erweiterung-konzept.md`,
Abschnitt „fünfte Runde“.

## Verhalten

- **Einstellungen → Leistungen:** neue Frachtart „Intermodal“ (Migration 486). Neues Feld „Berechnung (Intermodal)“:
  „nur ausweisen“ (Standard, bisheriges Verhalten) oder „je Relation berechnen“ – Vorgabe für Angebote.
- **Leistungsgruppe Intermodal:** Laufzeiten-, Zusatzleistungs- und Zuschlagsbausteine verwenden die Frachtart
  „Intermodal“ (Anzeige „Automatisch · Intermodal“) und zeigen nur Katalogeinträge dieser Frachtart. Die Frachtart
  erscheint nicht in den Frachtart-Auswahllisten der Frachtbausteine.
- **Angebotskopie:** je Zuschlagszeile Auswahl „Berechnung“ (vierte Spalte neben Parameter/Aufpreis/Mindestwert);
  Einheit und Wert wie bisher über Parameter und Aufpreis.
- **PDF (Wenzel und Mandant, Jahres- und Tagespreisofferte):** Der Satz bleibt in der Zuschlagstabelle ausgewiesen.
  Bei „je Relation berechnen“ folgen darunter Zeilen „Relation 01: Start → Ziel · Fixplatz · Zustand“ mit Betrag in der
  Preisspalte (`pdf.table.numeric`). Basis ist der reine Relationspreis je Preisvariante; Zuschläge rechnen nicht
  aufeinander. %-Parameter (inkl. eigener %-Parameter): Preis × Satz, Mindestwert greift. €-Parameter („je Lieferung“
  oder eigener €-Parameter, z. B. „je Lademittel“): Betrag je Preisvariante. Andere Parameter (auf Anfrage, je Aviso,
  % vom Warenwert …) werden nur ausgewiesen. Relationen: alle Intermodal-Bausteine (Terminalmodus) derselben Gruppe.
- **ADR:** Der ADR-Zuschlag je Relation im Intermodal-Baustein bleibt unverändert und hat Vorrang. Den Katalogeintrag
  „ADR-Zuschlag“ daher mit „nur ausweisen“ pflegen (sonst würde er für alle Relationen gerechnet).

## Betrieb / Aktivierung

1. Migration `486_intermodal_service_surcharges.sql` einspielen (additiv, wiederholbar).
2. Unter Einstellungen → Leistungen → Parametertexte einen eigenen €-Parameter mit Einheit „je Lademittel“ anlegen.
3. Einträge anlegen: „ADR-Zuschlag“ und „Infrastrukturbeitrag“, Typ „Zuschläge“, Frachtart „Intermodal“, Parameter
   und Wert nach Bedarf, „Berechnung (Intermodal)“ wählen.

## Stand und Nachweise

- Lokal geprüft: `tests/intermodal_service_surcharge_test.php`, `tests/intermodal_service_surcharge_browser_test.js`
  (Desktop 1440 / Mobil 390), `tests/tenant_offer_pdf_intermodal_test.php` (erweitert, ohne Live-Abfragen), mPDF-Ausgabe
  beider Vorlagen, Migration auf lokaler MariaDB 10.11. Regressionsvergleich ohne neue Fehler.
  Nachweise: `_manual/nachweise/intermodal-zuschlaege-20261105/`.
- Server: Alle Code-Dateien lagen beim lesenden Abgleich bereits hashgleich auf dem Server (Upload 15:02–15:06, nicht
  durch den Agenten). Migration 486 ist **nicht** eingespielt. Bis dahin zeigt der Zuschlagsbaustein von Angebot 702
  (Entwurf, einzige Intermodal-Gruppe) keine Katalogzuschläge mehr (vorher alle 14 ungefiltert).
- Nicht geprüft: produktive Abnahme (Formular, PDF eines Testangebots).
- Sicherung/Rückweg: `../WeConnect-Sicherungen/20261105-intermodal-zuschlaege/LIESMICH.md`.
