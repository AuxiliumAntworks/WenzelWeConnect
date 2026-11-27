# Adresspool Paket 4b – Hinweiskarten Translogica/VIES und Kundenlistenfilter „Adressabgleich“

Stand 23.11.2026: hochgeladen, Migration 535 angewendet, erster Kennzeichenlauf 20:04 (228 TL-, 146 VIES-Abweichungen); Oberfläche im Zielsystem nicht geprüft. Konzept `_docs/adresspool-konzept.md` (Entscheidungen 1, 9, 16, 23). Alle Mandanten.

## Hinweiskarten im Reiter „Adressen“

Die Darstellung ist mit dem Entwurf von Paket 3 freigegeben. Die Karten stehen oberhalb der unveränderten Adresstabelle.

- **„Hauptadresse weicht von Translogica ab“:**
  - Verglichen wird mit der TL-Hauptadresse je Mandant und TL-Nummer, also der einzigen für den FiBu-Export freigegebenen Adresse.
  - Die Schreibweise wird ausgeglichen wie bei der VIES-Regel.
  - Die Karte zeigt WeConnect- und TL-Adresse nebeneinander und den Hinweis „Korrektur in Translogica“. Es gibt keinen Button (Entscheidung 23).
  - Angezeigt wird sie nur für sichtbare Mandanten.
- **„Hauptadresse weicht von VIES ab“:**
  - Grundlage ist die letzte gültige VIES-Prüfung der eingetragenen UID mit zerlegbarer Adresse.
  - „VIES-Adresse übernehmen“ (Recht „Kunden bearbeiten“, Route `/system/customer-source/vies-adopt`) setzt die Hauptadresse nach der Schreibregel vom 19.11.2026.
  - Bei einem Landwechsel wird das Bundesland geleert.
  - Innerhalb der Transaktion wird geprüft, ob die angezeigte VIES-Prüfung noch aktuell ist.
  - Protokoll: Audit-Log `customer.vies_address_adopted` mit Vorwerten, Änderungsprotokoll und Stammdaten-Audit.

## Filter „Adressabgleich“ in der Kundenliste

Das Feld steht unter „Suche & Filter“ neben „Neukunden seit Stichtag“ und gehört zur selben Feldart (Designfreigabe vom 23.11.2026).

| Auswahl | Grundlage |
| --- | --- |
| Prüfung erforderlich (gesperrt) | live |
| Abgleich offen | live |
| Hauptadresse weicht von Translogica ab | Vorberechnung |
| Hauptadresse weicht von VIES ab | Vorberechnung |
| Irgendeine Abweichung | beides |

- **Vorberechnung:**
  - Tabelle `customer_source_flags` (Migration 535), befüllt vom Translogica-Worker.
  - Der erste Lauf erfolgt sofort, danach täglich ab 0:45 Uhr. Cron-Status: `customer_source_flags`; Läufe in `customer_source_pool_runs` mit Quelle `flags`.
  - Die TL-Kennzeichen gelten je Mandant, der Filter berücksichtigt die sichtbaren Mandanten.
- **Aktualität:** Der Filter zeigt den Stand des letzten Laufs. Eine Adressänderung im Formular wirkt erst nach dem nächsten Lauf; die VIES-Übernahme entfernt ihr Kennzeichen sofort.

## Upload

Siehe `adresspool-paket-4b-upload.json`.
1. Migration 535 einzeln ausführen.
2. Die 15 Dateien hochladen.

Sicherung: `../WeConnect-Sicherungen/20261123-adresspool-paket-4b/`.
