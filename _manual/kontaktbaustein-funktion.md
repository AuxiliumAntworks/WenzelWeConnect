# Funktion im Kontaktbaustein ausblenden (10.11.2026)

Nutzerauftrag 10.11.2026: „Funktion im Baustein Kontakt ausblenden“, Anlass Angebot 917 (WeCombi, Mandant 3).

## Entscheidungen (Nutzer, 10.11.2026)

- Dritte Option je Angebot neben „Funktion in der Einleitung“ und „Funktion in der Signatur“: **„Funktion im Kontaktbaustein“**. Standard angehakt, damit bleibt das bisherige Verhalten erhalten. Die Option gilt in allen PDF-Vorlagen und bei allen Mandanten.
- Abgewählt entfällt nur `function_title` (z. B. „Bereichsleitung“). `role_title`, Name, E-Mail, Telefon und Mobil bleiben.

## Umsetzung

- `OfferContactFunctionPdfService`: Bereich `contact` in `AREAS`/`DEFAULTS`. Gespeichert wird wie bisher unter `offers.contact_pdf_roles_json` → `function_display`. Fehlt `contact` (Altbestand, z. B. Angebot 917 `{"intro":false,"signature":false}`), gilt „angehakt“. Neue Methode `contactBlockPersons()`.
- Wenzel-Pfad: `OfferContactPresentationService::prepareRows()` liest die Auswahl einmal je PDF (eine Abfrage, nur wenn ein Kontaktbaustein vorhanden ist).
- Mandantenpfad: `TenantOfferPdfContactOutput` nimmt die Auswahl aus dem erfassten Angebotsstand, ohne Live-Abfrage.
- `OfferPdfIntroduction`: Die Erkennung „bereits ermittelte Auswahl“ akzeptiert jede Teilmenge der Bereiche. Vorher war genau die Schlüsselfolge intro/signature verlangt. Das Verhalten der Einleitung ist unverändert.
- Formular `offers/contact/pdf-controls.php`: dritte Checkbox im bestehenden Raster und angepasster Hilfetext. Kein Layoutumbau, Muster unverändert.
- Deckblatt, Einleitung, Signatur und E-Mails sind unverändert. Historische, bereits erzeugte PDFs werden nicht verändert.

## Prüfungen (lokal, isolierte Arbeitskopie)

- Neuer Test `tests/offer_contact_function_contact_block_pdf_test.php`: Mandantenpfad über den echten `TenantOfferPdfDocument`-Compose (ohne Auswahl, Altbestand, angehakt, abgewählt, ungültiger Wert) und Wenzel-Pfad über `prepareRows`. Ohne die Änderung ist der Test rot („tenant function switch ignored“), mit ihr grün.
- `tests/offer_contact_function_pdf_test.php` und `tests/offer_contact_pdf_controls_test.php` sind auf drei Checkboxen angepasst und um Altbestand, `role_title`-Erhalt sowie die Formularanzeige ergänzt.
- Regressionsvergleich über 204 Tests (Kontakt, Einleitung, Signatur, PDF, Mandanten-PDF, Formular, Monolith-Guard): vorher und nachher dieselben 45 roten Tests. Sie waren schon im Ausgangsstand rot, unter anderem „Page/font settings differ from existing path“. Einziger Unterschied ist der neue Test (grün). Listen: `nachweise/kontaktbaustein-funktion-20261110/regression-*.txt`.
- Echtes PDF (mPDF, Mandantenpfad, synthetische Daten): mit und ohne Funktion, siehe `pdf-kontaktbaustein-*.png`.
- Formular auf Desktop (1280 px) und Mobil (390 px): Checkboxen fluchten mit den Rollen-Checkboxen, kein waagerechtes Scrollen. Siehe `formular-*.png`.

Nicht geprüft: Ansicht im ausgelieferten Zielsystem (nach Upload) und produktives PDF von Angebot 917.

## Upload und Aktivierung

- Uploadliste: `kontaktbaustein-funktion-upload.json`. Alle Dateien gemeinsam hochladen, `OfferContactFunctionPdfService.php` zuerst. Keine Migration, keine `.env`-Änderung.
- Danach Angebot 917 bearbeiten, „Funktion im Kontaktbaustein“ abwählen, speichern und das PDF kontrollieren. „Klaus Kurzmann“ ohne „Bereichsleitung“ im Abschnitt Ansprechpartner.
- Sicherung: `../WeConnect-Sicherungen/20261110-kontaktbaustein-funktion/` (Herkunft: HEAD, per Hash = Server). Rückweg und Hinweis zu gespeicherten Abwahlen stehen in der `LIESMICH.md` dort.
