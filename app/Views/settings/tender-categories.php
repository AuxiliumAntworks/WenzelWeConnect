<?php
declare(strict_types=1);
\page_start('Ausschreibungskategorien', 'Kategorien für Erfassung, Listen und Auswertungen');
?>
<div class="w-actionbar"><h2 class="w-card-title">Ausschreibungskategorien</h2><a class="uk-button uk-button-default" href="/system/settings">Zurück zu Einstellungen</a></div>
<p>Bezeichnungen und Reihenfolge gelten auch für bestehende Ausschreibungen und Excel-Auswertungen. Deaktivierte Kategorien bleiben bei bestehenden Zuordnungen und in Auswertungen sichtbar; für neue Zuordnungen stehen sie nicht mehr zur Auswahl.</p>
<?php if (!$installed): ?><div class="uk-alert uk-alert-warning" role="alert">Zum Verwalten bitte zuerst Datenbankmigration 333 ausführen.</div><?php endif; ?>
<?php if ($error !== ''): ?><div class="uk-alert uk-alert-danger" role="alert"><?= \e($error) ?></div><?php elseif (isset($_GET['saved'])): ?><div class="uk-alert uk-alert-success" role="status">Kategorie gespeichert.</div><?php endif; ?>
<?php
$rows[]=['code'=>'','name'=>'','sort_order'=>100,'is_active'=>1];
foreach ($rows as $row):
    $code=$row['code'];$new=$code==='';
    if ($input && ($input['code'] ?? '') === $code) {
        foreach (['name','sort_order','is_active'] as $field) {
            $row[$field]=is_scalar($input[$field] ?? null) ? $input[$field] : ($field === 'is_active' ? 0 : '');
        }
    }
    $fieldId=$new ? 'new' : $code;
?>
<form method="post" action="/system/settings/tender-categories" class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
<?= \csrf_field() ?><input type="hidden" name="code" value="<?= \e($code) ?>">
<h3 class="w-card-title"><?= $new ? 'Neue Kategorie' : \e($row['name']) ?></h3>
<fieldset class="uk-fieldset"<?= !$installed || !$canEdit ? ' disabled' : '' ?>>
<div class="uk-grid uk-grid-small uk-flex-bottom" uk-grid>
<div class="uk-width-1-2@m"><label for="category-name-<?= \e($fieldId) ?>">Bezeichnung</label><input class="uk-input" id="category-name-<?= \e($fieldId) ?>" name="name" value="<?= \e((string)$row['name']) ?>" maxlength="160" required></div>
<div class="uk-width-1-4@m"><label for="category-sort-<?= \e($fieldId) ?>">Sortierung</label><input class="uk-input" id="category-sort-<?= \e($fieldId) ?>" name="sort_order" type="number" min="0" max="10000" value="<?= \e((string)$row['sort_order']) ?>" required></div>
<div class="uk-width-1-4@m"><label><input class="uk-checkbox" type="checkbox" name="is_active" value="1"<?= (int)$row['is_active'] === 1 ? ' checked' : '' ?>> Aktiv</label></div>
</div><button class="uk-button w-primary uk-margin-top" type="submit"><?= $new ? 'Kategorie anlegen' : 'Speichern' ?></button>
</fieldset></form>
<?php endforeach; \page_end(); ?>
