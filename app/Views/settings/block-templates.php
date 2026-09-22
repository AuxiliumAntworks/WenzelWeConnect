<?php

/** @var array<string,mixed>|null $edit */
/** @var array<string,mixed> $form */
/** @var list<array<string,mixed>> $templates */
/** @var list<array<string,mixed>> $blocks */
/** @var list<int> $selected */
/** @var array<int,array{number:string,is_child:bool,parent_label:string}> $templateNumberMap */
/** @var list<string> $mandatoryCodes */

$selectedSet = array_flip($selected);

\page_start('Angebotsvorlagen', 'Mehrere Bausteine als Vorlage bündeln und gleichzeitig in ein Angebot laden.');
?>
<script>document.documentElement.classList.add('w-block-templates-sticky-root');document.body.classList.add('w-block-templates-sticky-root');</script>
<link rel="stylesheet" href="/assets/admin/block-templates.css?v=4">
<div class="wc-stack wc-stack--vertical w-block-templates-page">
    <?php \alert_saved(); ?>
    <?php if (isset($_GET['deleted'])): ?>
        <div class="uk-alert-success" uk-alert>Bausteinvorlage wurde deaktiviert.</div>
    <?php endif; ?>

    <div class="wc-actionbar">
        <div>
            <h2 class="wc-card__title">Angebotsvorlagen</h2>
            <p class="wc-card__subtitle">Beispiel: Standard Stückgut Österreich. Eine Vorlage lädt alle ausgewählten Bausteine gleichzeitig in ein Angebot.</p>
        </div>
        <div class="wc-actions">
            <a class="uk-button uk-button-default" href="/system/offers/blocks"><span uk-icon="arrow-left"></span> Bausteine</a>
            <a class="uk-button uk-button-default" href="/system/settings/block-groups">Kategorien</a>
        </div>
    </div>

    <form method="post" action="/system/settings/block-templates" class="w-block-template-form">
        <?= \csrf_field() ?>
        <input type="hidden" name="action" value="save_template">
        <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">

        <div class="w-block-template-layout">
            <aside class="w-block-template-sidebar">
                <div class="w-block-template-sidebar__sticky">
                    <section class="wc-card w-block-template-editor">
                        <h3 class="wc-card__title"><?= $edit ? 'Vorlage bearbeiten' : 'Neue Vorlage' ?></h3>

                        <div class="uk-margin-small">
                            <label for="template-name">Name</label>
                            <input class="uk-input" id="template-name" name="name" value="<?= e((string)$form['name']) ?>" placeholder="Standard Stückgut Österreich">
                        </div>
                        <div class="uk-margin-small">
                            <label for="template-code">Code</label>
                            <input class="uk-input" id="template-code" name="code" value="<?= e((string)$form['code']) ?>"<?= $edit ? ' readonly' : '' ?> placeholder="standard_stueckgut_at">
                            <div class="w-small w-muted"><?= $edit ? 'Der Code bleibt beim Bearbeiten stabil und wird nicht automatisch aus dem Namen neu erzeugt.' : 'Leer lassen, um den Code automatisch aus dem Namen zu erzeugen.' ?></div>
                        </div>
                        <div class="uk-margin-small">
                            <label for="template-description">Beschreibung</label>
                            <textarea class="uk-textarea" id="template-description" name="description" rows="4" data-editorjs="off"><?= e((string)$form['description']) ?></textarea>
                        </div>
                        <div class="w-block-template-editor__settings">
                            <div>
                                <label for="template-sort">Sortierung</label>
                                <input class="uk-input" id="template-sort" type="number" name="sort_order" value="<?= (int)$form['sort_order'] ?>">
                            </div>
                            <label class="w-block-template-active"><input class="uk-checkbox" type="checkbox" name="is_active" value="1"<?= !empty($form['is_active']) ? ' checked' : '' ?>> aktiv</label>
                        </div>
                        <hr>
                        <button class="uk-button w-primary uk-width-1-1" type="submit" name="action" value="save_template"><span uk-icon="check"></span> Vorlage speichern</button>
                        <?php if ($edit): ?>
                            <button class="uk-button uk-button-danger uk-width-1-1 uk-margin-small-top" type="submit" name="action" value="delete_template" formnovalidate onclick="return confirm('Bausteinvorlage wirklich deaktivieren/löschen? Sie wird danach nicht mehr zur Auswahl angeboten.');"><span uk-icon="trash"></span> Vorlage löschen</button>
                            <a class="uk-button uk-button-default uk-width-1-1 uk-margin-small-top" href="/system/settings/block-templates">Neue Vorlage</a>
                        <?php endif; ?>
                    </section>

                    <section class="wc-card w-block-template-existing">
                        <h3 class="wc-card__title">Bestehende Vorlagen</h3>
                        <p class="wc-card__subtitle">Direkt auswählbar – kein horizontales Scrollen notwendig.</p>
                        <div class="w-block-template-list">
                            <?php foreach ($templates as $template): ?>
                                <?php $isCurrent = (int)$form['id'] === (int)$template['id']; ?>
                                <article class="w-block-template-list__item<?= $isCurrent ? ' is-current' : '' ?>">
                                    <div>
                                        <strong><?= e((string)$template['name']) ?></strong>
                                        <div class="w-small w-muted"><?= e((string)$template['code']) ?> · <?= (int)$template['item_count'] ?> Bausteine</div>
                                    </div>
                                    <a class="uk-button <?= $isCurrent ? 'w-primary' : 'uk-button-default' ?> uk-button-small" href="/system/settings/block-templates?edit=<?= (int)$template['id'] ?>"><span uk-icon="pencil"></span> Bearbeiten</a>
                                </article>
                            <?php endforeach; ?>
                            <?php if (!$templates): ?>
                                <div class="w-empty">Noch keine Vorlagen vorhanden.</div>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>
            </aside>

            <section class="wc-card w-block-template-blocks">
                <div class="wc-card__header">
                    <div>
                        <h3 class="wc-card__title">Bausteine dieser Vorlage</h3>
                        <p class="wc-card__subtitle">Die Reihenfolge folgt automatisch derselben Struktur wie im Angebot. Unterbausteine werden eingerückt und gemeinsam mit ihrem Überbaustein geladen.</p>
                    </div>
                </div>
                <div class="w-block-template-table-wrap">
                    <table class="uk-table uk-table-divider uk-table-hover uk-table-middle">
                        <thead><tr><th>Aktiv</th><th>Nr.</th><th>Baustein</th><th>Kategorie</th><th>Sparte</th></tr></thead>
                        <tbody>
                        <?php foreach ($blocks as $block): ?>
                            <?php
                            $blockId = (int)$block['id'];
                            $mandatory = in_array((string)$block['code'], $mandatoryCodes, true);
                            $checked = isset($selectedSet[$blockId]) || $mandatory;
                            $meta = $templateNumberMap[$blockId] ?? ['number' => '—', 'is_child' => false, 'parent_label' => ''];
                            ?>
                            <tr<?= !empty($meta['is_child']) ? ' class="w-template-child-row"' : '' ?>>
                                <td>
                                    <input class="uk-checkbox" type="checkbox" name="block_ids[]" value="<?= $blockId ?>"<?= $checked ? ' checked' : '' ?><?= $mandatory ? ' disabled' : '' ?>>
                                    <?php if ($mandatory): ?><input type="hidden" name="block_ids[]" value="<?= $blockId ?>"><?php endif; ?>
                                </td>
                                <td><strong><?= e((string)$meta['number']) ?></strong></td>
                                <td>
                                    <strong><?= e((string)$block['name']) ?></strong>
                                    <?php if ($mandatory): ?><span class="uk-label w-badge-active">Pflicht</span><?php endif; ?>
                                    <div class="w-small w-muted"><?= e((string)$block['code']) ?></div>
                                    <?php if (!empty($meta['is_child'])): ?>
                                        <div class="w-small w-muted"><span class="w-child-arrow">↳</span> Unterbaustein von <?= e((string)$meta['parent_label']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e((string)($block['group_name'] ?: ($block['group_code'] ?: '—'))) ?></td>
                                <td><?= e($blockSectors[(int)$block['id']]['label']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$blocks): ?>
                            <tr><td colspan="5"><div class="w-empty">Keine aktiven Bausteine vorhanden.</div></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="w-block-template-blocks__footer">
                    <button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Auswahl speichern</button>
                </div>
            </section>
        </div>
    </form>
</div>
<?php \page_end(); ?>
