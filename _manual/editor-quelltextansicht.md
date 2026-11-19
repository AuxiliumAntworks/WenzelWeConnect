# Editor.js: Quelltextansicht (HTML)

Nutzerauftrag 12.11.2026: „Jeden Editor auf Quelltextansicht umschalten können“.

## Entscheidungen (Rückfrage 12.11.2026)

| Punkt | Entscheidung |
| --- | --- |
| Inhalt der Quelltextansicht | HTML der Editor.js-Blöcke, bearbeitbar; beim Zurückschalten wieder Blöcke; gespeichert bleibt JSON |
| Umschalter | neutrales „</>“-Icon rechts in der Editorleiste neben „{ } Variablen“, 44-px-Klickfläche |
| Umfang | alle Editor.js-Felder (zentral `editorjs-init.js`); **nicht** Jodit-Editoren (WeMail, Lead-Mail, Newsletter, News, Ausschreibungsnotizen – Signaturen/Dokumente haben bereits Quelltext) und **nicht** der alte Mail-Editor (`data-mail-editor="legacy"`) |
| Berechtigung | alle, die das Feld bearbeiten dürfen; schreibgeschützte Editoren ohne Umschalter |

## Verhalten

- Quelltext: ein Block je Zeile, Listen eingerückt; Zeilenumbrüche im Blocktext als `<br>` (entspricht der Serverausgabe `nl2br`).
- Übernommen beim Zurückschalten: `<p>`, `<h2>`–`<h4>` (H1/H5/H6 werden auf H2/H4 gesetzt), `<ul>`/`<ol>` (auch verschachtelt, `start`), Checklisten (`data-checklist`, `data-checked`), inline `<b>`/`<strong>`, `<i>`/`<em>`, `<small>`, `<a href>`, `<br>`. Andere Tags werden entfernt (Text bleibt), `<script>`/`<style>` u. Ä. samt Inhalt; Links mit `javascript:`/`data:`-Ziel verlieren den Link. Die Leiste nennt, was nicht übernommen bzw. angepasst wurde.
- Unveränderter Quelltext ändert die gespeicherten Daten nicht (kein Neuaufbau).
- Speichern/Vorschau bei geöffneter Quelltextansicht: `editor.save()` übernimmt den Quelltext vorher (gilt für Formularversand und alle Skripte, die `_wenzelEditorJS.save()` aufrufen). Ersetzen des Inhalts durch andere Skripte (`render`, `blocks.clear`, `readOnly.toggle`, z. B. „Bausteinstandard laden“, Mandanten-Vorlagenwechsel) schließt die Quelltextansicht ohne Übernahme.
- In der Quelltextansicht ist „{ } Variablen“ deaktiviert (Einfügen in der Editoransicht). Einfügen aus der Zwischenablage erfolgt als reiner Text; die Editor-Zwischenablagebereinigung greift dort nicht.
- Die Quelltextfläche ist kein Formularfeld (kein `name`, kein `textarea`); es entstehen keine zusätzlichen Formularwerte.
- Serverseitige Bereinigung (`editorjs_clean_inline_html`) bleibt unverändert verbindlich. Keine neuen Rechte, Routen, Daten oder Migrationen.

## Sichtbare Änderung

Editor.js-Felder **ohne** Variablenauswahl erhalten jetzt dieselbe Editorleiste wie Felder mit Variablen (heller Kopf mit Umschalter rechts, Inhalt mit dem dort üblichen Innenabstand). Felder mit Variablen erhalten nur zusätzlich den Umschalter rechts.

## Geänderte Dateien

- `public/assets/admin/editorjs-init.js` – Quelltextansicht, Umwandlung, Absicherung von `save`/`render`/`readOnly.toggle`/`blocks.clear`
- `public/assets/admin/editor-variables.js` – nutzt eine vorhandene Editorleiste mit, statt eine zweite anzulegen
- `public/assets/admin/editor-variables.css` – Umschalter, Status, Quelltextfläche (Desktop/Mobil)
- `public/assets/admin/tenant-mail-templates.js` – erkennt die Variablenauswahl am Button statt an der Leiste (die Leiste kann jetzt schon durch den Umschalter existieren)
- Tests: neu `tests/editorjs_source_view_browser_test.js`; `tests/intermodal_load_securing_default_browser_test.js` und `tests/intermodal_relation_duplicate_browser_test.js` zählen den Umschalter gesondert

Asset-Versionen kommen automatisch aus mtime (`Layout::staticAssetVersion`) bzw. Inhalts-Hash (`tenant-mail-templates.js`).

## Prüfungen (lokal, isolierte Arbeitskopie)

- `tests/editorjs_source_view_browser_test.js` grün (1280 px und 390 px): Position des Umschalters, Quelltextinhalt, unveränderte Rückkehr ohne Datenänderung, Umwandlung inkl. entfernter/angepasster Tags, Formularversand bei offener Quelltextansicht (keine Zusatzfelder), Serverausgabe `editorjs_html`, Einfügen als Text, `render`/`readOnly.toggle` schließen die Ansicht, schreibgeschützte Editoren, nicht darstellbare Blocktypen, kein horizontaler Überlauf.
- 33 Bestandstests mit Bezug zu Editor.js/Variablen im Vergleich mit dem Ausgangsstand: keine neuen Fehlschläge außer den beiden Intermodal-Tests, die nur die Buttonanzahl der Leiste prüfen (angepasst, danach grün). Im Ausgangsstand bereits rot und unverändert: u. a. `editor_variables_browser_test.js`, `editorjs_small_text_browser_test.js`, `editorjs_paste_browser_test.js`, `editor_variable_links_browser_test.js`, `lead_history_editor_test.php`, Kundendokument- und `.cjs`-Tests mit fehlender Umgebung.
- Screenshots Desktop/Mobil visuell geprüft (Editoransicht, Quelltextansicht, Statusmeldung).

## Nicht geprüft / offen

- Keine Prüfung auf den echten Seiten mit Produktivdaten und kein Test im Zielsystem; die Abnahme im Zielsystem steht aus (z. B. Angebotsbaustein bearbeiten, Mailvorlage Mandant mit Grundwert-Umschaltung, Intermodal-Relation duplizieren).
- Safari/Firefox nicht getestet (nur Chromium). Für Browser ohne `contenteditable="plaintext-only"` greift ein Rückfall auf Texteingabe mit erzwungenem Einfügen als Text.
