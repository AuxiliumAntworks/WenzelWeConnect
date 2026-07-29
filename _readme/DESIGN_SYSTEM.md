# WeConnect Design-System

## Verbindlicher Grundsatz

Neue Oberflächen und Designänderungen werden nicht mehr isoliert auf einzelnen Seiten gestaltet. Zuerst wird geprüft, welche globale Komponente betroffen ist. Neue Komponenten verwenden den Präfix `wc-` und ausschließlich zentrale Design-Tokens.

## Technische Quellen

- Tokens und Komponenten: `public/assets/design-system/wc-design-system.css`
- PHP-Komponenten: `app/Admin/Ui.php`
- UI-Katalog: `/admin/settings/design-system`
- Designprüfung: `php tools/design-system-audit.php`
- Markenwerte: `/admin/settings/design`

## Ebenen

1. **Markenwerte:** Primärfarbe, dunkle Farbe, Hintergrund, Text, Schrift und Logos werden zentral administriert.
2. **System-Tokens:** Abstände, Radien, Höhen, Schatten, Fokus und Statusfarben sind technisch verbindlich.
3. **Komponenten:** Seiten-Header, Buttons, Aktions-Badges, Felder, Checkboxen, Schalter, Karten, Tabellen, Pagination, Toasts, Hinweise, Status und Registerkarten.

## Entwicklungsregeln

- Keine neuen Inline-Styles.
- Keine neuen Hex-Farben außerhalb der Token-Datei.
- Keine neuen individuellen Button-, Feld-, Checkbox- oder Status-Varianten.
- Klickflächen mindestens 44 px.
- Jede Bedienkomponente besitzt einen sichtbaren Tastaturfokus.
- Farbe ist nie der einzige Statusindikator.
- Mobile Darstellung und lange reale Inhalte müssen geprüft werden.
- Neue UI-Komponenten werden im UI-Katalog dokumentiert.

## Bevorzugte Komponenten

```php
<?= \App\Admin\Ui::button('Speichern', '', 'primary', 'check', ['type' => 'submit']) ?>
<?= \App\Admin\Ui::checkbox('is_active', 'Zugang aktiv', true) ?>
<?= \App\Admin\Ui::textField('title', 'Titel', $title, ['required' => true]) ?>
<?= \App\Admin\Ui::badge('Angenommen', 'success') ?>
<?= \App\Admin\Ui::filePicker('documents[]', 'documents', true, '.pdf,.docx') ?>
```

## Migration des Bestands

Bestehende `w-*`- und UIkit-Komponenten bleiben kompatibel und werden durch die zentrale CSS-Schicht vereinheitlicht. Bei jeder fachlichen Anpassung wird der berührte Bereich schrittweise auf `wc-*` umgestellt.


## Verbindliche Komponentenrichtlinien

### Seiten-Header

- Jede Administrationsseite besitzt genau einen Seiten-Header und genau eine H1.
- Reihenfolge: Kicker → Titel → Untertitel; optionale primäre Aktion rechts.
- Filter, Tabellen, Statusmeldungen und Fachinhalte gehören unter den Header.
- Mobil werden Aktionen unter dem Titel über die volle Breite angeordnet.
- Detail- und Bearbeitungsseiten mit übergeordneter Übersicht müssen den globalen Rücksprung im Header setzen. Dafür wird `page_back_action('/ziel', 'Zurück zur Übersicht')` unmittelbar **vor** `page_start()` aufgerufen.
- Ein Rücksprung innerhalb einer Aktionsleiste, Karte oder Detail-Aktionsfläche ersetzt den globalen Header-Rücksprung nicht.
- Operative Formularaktionen stehen unterhalb des Seiten-Headers in der globalen Aktionsleiste `w-actionbar` mit `w-actions`. Eine Detail-Aktionsfläche ersetzt weder Seiten-Header noch Aktionsleiste.

Beispiel:

```php
page_back_action('/admin/documents', 'Zurück zur Übersicht');
page_start('Dokument bearbeiten', 'Kundendokument');
```

### Aktions-Badges und Aktionsfarben

- `positive` = Annehmen/Bestätigen, `review` = Prüfen/Änderung, `negative` = Ablehnen, `neutral` = keine Entscheidung.
- Die Farben werden unter `/admin/settings/project-colors` administriert und stehen als `--wc-action-positive`, `--wc-action-review` und `--wc-action-negative` global bereit.
- Ein Aktions-Badge enthält immer Icon und Verb. Es ersetzt keinen primären Button. Die Textfarbe wird automatisch kontrastreich berechnet.
- Allgemeine Zustände verwenden weiterhin `Ui::badge()` und die semantischen Statusfarben.

### Paginierung

- Suche und Filterung erfolgen auf dem Gesamtbestand; erst das Ergebnis wird paginiert.
- Reihenfolge: Trefferbereich, Einträge pro Seite, Seitennavigation.
- Aktive Seiten sind dunkel und nicht grün, damit Navigation nicht wie eine Geschäftsaktion wirkt.
- Seitenlinks besitzen mindestens 44 × 44 px Klickfläche und einen sichtbaren Tastaturfokus.

### Toast-Meldungen

- Toasts bestätigen eine kurzfristige Benutzeraktion. Dauerhafte Hinweise bleiben als `Ui::alert()` im Inhalt.
- Ergebnisse abgeschlossener Speichern-, Status-, Freigabe-, Versand- oder sonstiger Dokumentaktionen werden nach einem Redirect verbindlich mit `Ui::toast()` ausgegeben. Query-Parameter wie `saved`, `action_done` oder `action_error` dürfen dafür keine inhaltliche Alert-Box erzeugen.
- `Ui::alert()` ist ausschließlich für Hinweise oder Fehler bestimmt, die im Seiteninhalt sichtbar bleiben und dort unmittelbar bearbeitet beziehungsweise behoben werden müssen.
- Position: unten rechts; mobil mit seitlichem Sicherheitsabstand über die verfügbare Breite.
- Maximal vier Meldungen gleichzeitig. Hover und Tastaturfokus pausieren den Ablauf.
- `danger` verwendet `role="alert"`; alle anderen Varianten verwenden `role="status"`.

### Datei-Uploads und Drag-and-drop

- `Ui::filePicker()` ist die verbindliche Upload-Komponente für neue WeConnect-Administrationsoberflächen.
- Jeder Dateiwähler unterstützt standardmäßig sowohl den nativen Dateidialog als auch Drag-and-drop. Drag-and-drop ist eine zusätzliche Bedienmöglichkeit und darf Tastaturbedienung oder mobile Dateiauswahl nicht ersetzen.
- Bereits vorhandene `input[type=file]` werden durch `public/assets/admin/file-picker.js` automatisch auf den globalen Standard angehoben. Ein optisches oder funktionales Opt-out ist nicht vorgesehen.
- Einzel- und Mehrfachauswahl werden mit dem Parameter `multiple`, sichtbare Dateifilter mit `accept` konfiguriert. Die ausgewählten Dateinamen werden in einem Bereich mit `aria-live="polite"` ausgegeben.
- Erlaubte MIME-Typen, Dateiendungen, Größenlimits und Berechtigungen müssen zusätzlich serverseitig geprüft werden. Das HTML-Attribut `accept` ist keine Sicherheitsprüfung.
- Größenlimit und erlaubte Formate stehen als Hilfetext unmittelbar beim Dateiwähler.

Beispiel:

```php
<?= \App\Admin\Ui::filePicker(
    'documents[]',
    'customer-documents',
    true,
    '.pdf,.doc,.docx,.xls,.xlsx'
) ?>
```

## Kommentare und Notizen in Detailansichten

- Kommentare werden als strukturierte Chronik mit Typ, Autor, Zeitpunkt und Inhalt dargestellt.
- Metadaten und eigentlicher Kommentartext sind visuell getrennt.
- Kommentartext verwendet `white-space: normal`; Zeilenumbrüche werden ausschließlich durch die Inhaltsausgabe erzeugt.
- Notizen und verknüpfte Lead-Kommentare müssen durch Icon, Bezeichnung und semantischen Seitenindikator unterscheidbar sein.
- Eingabe, Verlauf und leerer Zustand verwenden die zentralen `wc-offer-comment*`-Komponenten.
