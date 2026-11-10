# Frachtmatrix-Import: Mengenstaffeln mit Lademitteln (IBC, „ab“, Sonderformat)

Stand 09.11.2026: lokal geprüft, im Projektordner bereitgestellt, **nicht hochgeladen**, produktive Abnahme offen. Keine Migration.

## Anlass

Eine IBC-Matrix mit „1 IBC / bis 3 IBC / bis 5 IBC / ab 6 IBC“ und Regionsnamen als Zonen wurde trotz der Preisbasis „Palettenpreise“ abgelehnt („Erwartet wird eine Gewichtsstaffel „bis … kg““). Ursache: Die Formaterkennung beachtete die Preisbasis nicht. Der Staffelparser kannte nur Paletten, deshalb griff der Paketparser bei jeder Zeile, die mit „bis“ beginnt.

## Nutzerentscheidungen 09.11.2026

1. **Die Preisbasis entscheidet.** Bei „Palettenpreise“ (FP) oder „Sendungspreise“ (VP) sind „1 / bis N / ab N <Lademittel>“ Mengenstaffeln. Paket-Gewichtsstaffeln „bis … kg“ gibt es nur bei „Paketpreise“ (PP).
2. **Palettenpreise = Preis je Lademittel** für jedes Lademittel. Ein Beispiel: „bis 3 IBC = 35,50 €“ bedeutet bei 2–3 IBC 35,50 € je IBC. „ab 6 IBC“ bedeutet ab 6 Stück je IBC. Das gilt auch bei Regionsnamen als Zonen; bisher war das bei Paletten gesperrt.
3. **Sendungspreise** behalten die bisherige Bedeutung: „bis N“ ist ein Pauschalpreis bis zur Menge. „ab N“ ist nur bei Palettenpreisen zulässig.
4. **Das Lademittel muss passen.** Das Lademittel aus den Zeilen wird gegen die Lademittel (Einstellungen → Lademittel) abgeglichen, über Code, Name oder Kurzbezeichnung, ohne Beachtung der Groß-/Kleinschreibung.
   - Weicht es vom Lademittel der Matrix ab, wird **nichts** importiert, und eine Meldung erscheint.
   - Ein nicht hinterlegtes Lademittel gilt als **Sonderformat**.
   - Nur eine Matrix **ohne** Lademittel übernimmt das erkannte Lademittel oder Sonderformat.
   - Zeilen ohne Lademittel („bis 3“) verwenden das Lademittel der Matrix.
5. **Kopfzeile:** Fehlt die leere erste Zelle („Zone 1“ steht in Spalte 1), bricht der Import mit einem klaren Hinweis ab. Es wird nichts automatisch verschoben.

## Umsetzung

| Datei | Änderung |
| --- | --- |
| `app/Services/FreightMatrixTierUnit.php` (neu) | Katalogabgleich, Sonderformat, Fehlermeldung bei Abweichung, Beschriftung („bis 3 IBC“), Übernahme in eine Matrix ohne Lademittel |
| `app/Services/FreightMatrixPalletTierParser.php` | Staffeln mit beliebigem Lademittel oder ohne, „ab N“ (nur FP, nur am Ende), ein Lademittel je Tabelle, Hinweis bei verschobener Kopfzeile, FP mit Textzonen zulässig |
| `app/Services/FreightMatrixImportSelection.php` | Bei FP/VP greift der Staffelparser vor dem Paketparser |
| `app/Services/FreightMatrixImportService.php` | Abgleich **vor** jedem Schreibzugriff; Lademittelübernahme in derselben Transaktion wie die Preise |
| `app/Views/settings/tariff-matrix-preview.php` | Untertitel der Vorschau bei FP-Staffeln „unveränderte Quellpreise … Palettenpreise bleiben Palettenpreise“ statt „Gesamtpreise je Sendung“; nur Text, Layout unverändert |

Unverändert:
- Paletten-Schreibweisen (Pal., Palette, Eup, Europalette) behalten die Beschriftung „Pal.“ und werden nicht gegen den Katalog abgeglichen (bisheriges Verhalten).
- Komplettladung bei FP bleibt gesperrt.
- Importe ohne gewählte Preisbasis (vor der Änderung geöffnete Formulare) laufen wie bisher.
- Gespeicherte Matrizen und Angebote werden nicht umgeschrieben.

Ein Sonderformat übernimmt den Text der Tabelle in die Beschriftung, z. B. „bis 3 Kanister“. Katalog-Lademittel verwenden ihre Kurzbezeichnung, sonst den Code (IBC: „IBC“).

## Prüfungen (lokal)

- `tests/freight_matrix_ibc_tiers_test.php`: Nutzermatrix in 6 Schreibweisen, FP-Stückpreise, verschobene Kopfzeile, Formatwahl bei VP/PP/GW/ohne Basis, Zeilen ohne bzw. mit unbekanntem Lademittel, Paletten, kg-Staffeln, 12 ungültige Fälle.
- `tests/freight_matrix_ibc_tiers_storage_test.php` (isolierte MariaDB `-matrix-block`):
  - 20 Preise, Mengen und Beschriftungen; Wiederholung ergibt denselben Stand.
  - Übernahme ins Angebot (`from_text` „bis 3 IBC“, 35,50 €).
  - 5 abgelehnte Abweichungen ohne jeden Schreibzugriff.
  - Lademittelübernahme IBC/Sonderformat, Zeilen ohne Lademittel, VP.
  - Rollback bei spätem DB-Fehler.
- Angepasst wegen Entscheidung 2: `tests/freight_matrix_pallet_tiers_test.php` und `tests/freight_matrix_pallet_unit_tiers_test.php`. FP mit Textzonen wird jetzt angenommen; die Preise werden als unverändert geprüft.
- Regression: 131 Freight-/Angebotsfracht-Tests, Ergebnis identisch zum Ausgangsstand. Die 29 schon vorher roten Tests scheitern an fehlenden Testinstanzen oder Migrationsschritten im Testaufbau. `composer check` grün.
- Vorschau Desktop 1440 px und Mobil 390 px (`tests/freight_matrix_ibc_tiers_browser_test.js`), Screenshots unter `_manual/nachweise/frachtmatrix-lademittel-staffeln-20261109/`. Kein horizontaler Seitenüberlauf; die Tabelle scrollt wie bisher in ihrem Rahmen.

## Offene Punkte

- Produktive Abnahme: IBC-Matrix mit Preisbasis „Palettenpreise“ importieren (Einstellungen-Matrix mit Lademittel IBC bzw. Angebot mit Lademittel IBC) und Angebots-PDF prüfen.
- Die Aktion „Zeilen neu nummerieren“ im Angebot behandelt „bis N <Lademittel>“ nur bei Paletten als feste Staffel. Bei IBC-Staffeln würde sie die Zeilen wie bisher fortlaufend umbenennen. Nicht geändert, gesondert abzustimmen.
- Die Spalte „Importlogik“ der Vorschau zeigt für FP weiterhin „FP – Fixpreis pro Palette“, auch bei IBC (bestehender Text, nicht geändert).
- Paletten-Schreibweisen in einer Matrix mit anderem Lademittel (z. B. „bis 3 Pal.“ in einer IBC-Matrix) werden nicht abgelehnt (bisheriges Verhalten).

## Rückweg

Sicherung `../WeConnect-Sicherungen/20261109-frachtmatrix-lademittel-staffeln/`: die vier Vorgängerdateien hochladen und `app/Services/FreightMatrixTierUnit.php` löschen. Keine Datenänderung nötig.
