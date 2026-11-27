<?php

/** @var array<string,mixed>|null $edit */
/** @var array<string,mixed> $form */
/** @var list<array<string,mixed>> $templates */
/** @var list<array<string,mixed>> $blocks */
/** @var list<int> $selected */
/** @var array<int,array{number:string,is_child:bool,parent_label:string}> $templateNumberMap */
/** @var list<string> $mandatoryCodes */
/** @var array<string,string> $fieldErrors */
/** @var array<int,array<int,int>> $serviceOrder */
$fieldErrors = $fieldErrors ?? [];
$tenantRelease = $tenantRelease ?? ['ready' => false];
$serviceOrder = $serviceOrder ?? [];

$selectedSet = array_flip($selected);
$hiddenSelectedBasisIds = [];
$blocks = array_values(array_filter($blocks, static function (array $block) use ($blockSectors, $selectedSet, &$hiddenSelectedBasisIds): bool {
    $id = (int)$block['id'];
    $codes = $blockSectors[$id]['codes'] ?? [(string)($block['sector_code'] ?? 'general')];
    if (!in_array('basis', $codes, true)) {
        return true;
    }
    // This display filter must not remove existing template assignments on save.
    if (isset($selectedSet[$id])) {
        $hiddenSelectedBasisIds[] = $id;
    }
    return false;
}));

\page_back_action('/system/offers/blocks', 'Bausteine');
\page_start('Angebotsvorlagen', 'Mehrere Bausteine als Vorlage bündeln und gleichzeitig in ein Angebot laden.');
?>
<script>document.documentElement.classList.add('w-block-templates-sticky-root');document.body.classList.add('w-block-templates-sticky-root');</script>
<link rel="stylesheet" href="/assets/admin/block-templates.css?v=<?= substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/block-templates.css'), 0, 12) ?>">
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
            <a class="uk-button uk-button-default" href="/system/settings/block-groups">Kategorien</a>
        </div>
    </div>

    <form method="post" action="/system/settings/block-templates" class="w-block-template-form">
        <?= \csrf_field() ?>
        <input type="hidden" name="action" value="save_template">
        <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">

        <?php foreach ($hiddenSelectedBasisIds as $basisId): ?>
        <input type="hidden" name="block_ids[]" value="<?= $basisId ?>">
        <?php endforeach; ?>

        <?php if ($serviceGroupsReady): ?>
        <input type="hidden" name="service_groups_present" value="1">
        <input type="hidden" name="service_template_revision" value="<?= e(hash('sha256', json_encode($edit, JSON_THROW_ON_ERROR))) ?>">
        <?php require __DIR__.'/block-template-service-groups.php'; ?>
        <?php endif; ?>
        <div class="w-block-template-layout">
            <aside class="w-block-template-sidebar">
                <div class="w-block-template-sidebar__sticky">
                    <section class="wc-card w-block-template-editor">
                        <h3 class="wc-card__title"><?= $edit ? 'Vorlage bearbeiten' : 'Neue Vorlage' ?></h3>

                        <div class="uk-margin-small">
                            <label for="template-name">Name</label>
                            <input class="uk-input" id="template-name" name="name" value="<?= e((string)$form['name']) ?>" placeholder="Standard Stückgut Österreich"<?= isset($fieldErrors['name']) ? ' aria-invalid="true" aria-describedby="template-name-error"' : '' ?>>
                            <?php if (isset($fieldErrors['name'])): ?><p class="wc-field__error uk-margin-remove-bottom" id="template-name-error" data-template-field-error="name"><?= e($fieldErrors['name']) ?></p><?php endif; ?>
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
                        <?php if (!empty($tenantRelease['ready'])): ?>
                            <?php
                            $releaseIds = array_flip($tenantRelease['tenantIds']);
                            $releaseError = $fieldErrors['tenant_release'] ?? '';
                            ?>
                            <?php if (!empty($tenantRelease['canEdit'])): ?>
                            <fieldset class="uk-fieldset uk-margin-small w-block-template-tenants" id="template-tenants"<?= $releaseError !== '' ? ' aria-invalid="true" aria-describedby="template-tenants-error"' : '' ?>>
                                <input type="hidden" name="tenant_release_present" value="1">
                                <legend>Freigegeben für Mandanten</legend>
                                <label class="w-block-template-active"><input class="uk-checkbox" type="checkbox" name="all_tenants" value="1"<?= $tenantRelease['allTenants'] ? ' checked' : '' ?>> Für alle Mandanten (auch künftige)</label>
                                <div class="w-block-template-tenants__list">
                                    <?php foreach ($tenantRelease['options'] as $tenantOption): ?>
                                        <label class="w-block-template-active"><input class="uk-checkbox" type="checkbox" name="tenant_ids[]" value="<?= (int)$tenantOption['id'] ?>"<?= isset($releaseIds[(int)$tenantOption['id']]) ? ' checked' : '' ?><?= $releaseError !== '' ? ' aria-invalid="true"' : '' ?>> <?= e($tenantOption['name']) ?></label>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($releaseError !== ''): ?><p class="wc-field__error uk-margin-remove-bottom" id="template-tenants-error" data-template-field-error="tenant_release" role="alert"><?= e($releaseError) ?></p><?php endif; ?>
                            </fieldset>
                            <?php else: ?>
                            <?php
                            $releaseNames = [];
                            foreach ($tenantRelease['options'] as $tenantOption) {
                                if (isset($releaseIds[(int)$tenantOption['id']])) $releaseNames[] = $tenantOption['name'];
                            }
                            ?>
                            <fieldset class="uk-fieldset uk-margin-small w-block-template-tenants">
                                <legend>Freigegeben für Mandanten</legend>
                                <div class="wc-field__value"><?= e($tenantRelease['allTenants'] ? 'Für alle Mandanten (auch künftige)' : ($releaseNames ? implode(', ', $releaseNames) : '—')) ?></div>
                            </fieldset>
                            <?php endif; ?>
                        <?php endif; ?>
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
                                        <div class="w-small w-muted"><?= e((string)$template['code']) ?> · <?= (int)$template['item_count'] ?> Bausteine<?php if (!empty($tenantRelease['ready'])): ?><?php $releaseCount = (int)($tenantRelease['counts'][(int)$template['id']] ?? 0); ?> · <?= (int)($template['all_tenants'] ?? 1) === 1 ? 'alle Mandanten' : ($releaseCount === 1 ? '1 Mandant' : $releaseCount.' Mandanten') ?><?php endif; ?></div>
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
                <div class="wc-table-heading">
                    <div>
                        <h3 class="wc-card__title">Bausteine dieser Vorlage</h3>
                        <p class="wc-card__subtitle"><?= $serviceGroupsReady ? 'Ausgewählte Bausteine einer oder mehreren Leistungsgruppen zuordnen. Kleinere Reihenfolgenummern stehen zuerst. Bedingungen werden im Angebot gesammelt ans Ende gereiht.' : 'Die Reihenfolge folgt automatisch derselben Struktur wie im Angebot. Unterbausteine werden eingerückt und gemeinsam mit ihrem Überbaustein geladen.' ?></p>
                    </div>
                </div>
                <div class="wc-table-wrap w-block-template-table-wrap">
                    <table class="wc-table wc-table--responsive uk-table uk-table-divider uk-table-hover uk-table-middle w-block-template-table">
                        <thead><tr><th scope="col" class="w-block-template-selection">Aktiv</th><th scope="col">Baustein</th><?php if($serviceGroupsReady): ?><th scope="col" class="w-block-template-assignment">Leistungsgruppen / Reihenfolge</th><?php endif ?></tr></thead>
                        <tbody>
                        <?php foreach ($blocks as $block): ?>
                            <?php
                            $blockId = (int)$block['id'];
                            $mandatory = in_array((string)$block['code'], $mandatoryCodes, true);
                            $checked = isset($selectedSet[$blockId]) || $mandatory;
                            $meta = $templateNumberMap[$blockId] ?? ['number' => '—', 'is_child' => false, 'parent_label' => ''];
                            ?>
                            <tr>
                                <td data-label="Aktiv" class="w-block-template-selection">
                                    <input class="uk-checkbox" type="checkbox" name="block_ids[]" aria-label="<?= e('Baustein auswählen: '.$block['name']) ?>" value="<?= $blockId ?>"<?= $checked ? ' checked' : '' ?><?= $mandatory ? ' disabled' : '' ?>>
                                    <?php if ($mandatory): ?><input type="hidden" name="block_ids[]" value="<?= $blockId ?>"><?php endif; ?>
                                </td>
                                <td data-label="Baustein">
                                    <strong><?= e((string)$block['name']) ?></strong>
                                    <?php if ($mandatory): ?><span class="uk-label w-badge-active">Pflicht</span><?php endif; ?>
                                    <div class="w-small w-muted w-block-template-meta">
                                        <span>Nr. <?= e((string)$meta['number']) ?></span>
                                        <span>Kategorie: <?= e((string)($block['group_name'] ?: ($block['group_code'] ?: '—'))) ?></span>
                                        <span>Sparte: <?= e($blockSectors[$blockId]['label']) ?></span>
                                    </div>
                                    <div class="w-small w-muted"><?= e((string)$block['code']) ?></div>
                                    <?php if (!empty($meta['is_child'])): ?>
                                        <div class="w-small w-muted"><span class="w-child-arrow">↳</span> Unterbaustein von <?= e((string)$meta['parent_label']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <?php if($serviceGroupsReady): ?><td data-label="Leistungsgruppen / Reihenfolge" data-block-name="<?= e((string)$block['name']) ?>" data-template-membership="<?= $blockId ?>" data-service-kinds="<?= e(json_encode(\App\Services\OfferServiceGroupPolicy::kinds($block))) ?>">
                                  <?php foreach($serviceGroups as $key=>$g): $position=array_search($blockId,array_map('intval',$g['block_ids']),true); ?>
                                  <div data-membership-key="<?= (int)$key ?>"><label><input class="uk-checkbox" type="checkbox" aria-label="<?= e($block['name'].' zuordnen: '.$g['title']) ?>" name="service_membership[<?= $blockId ?>][]" value="<?= (int)$key ?>" <?= $position!==false?'checked':'' ?>> <span><?= e($g['title']) ?></span></label>
                                  <label class="w-template-order"><span class="w-small w-muted">Reihenfolge</span><input class="uk-input uk-form-width-xsmall" type="number" min="1" name="service_order[<?= $blockId ?>][<?= (int)$key ?>]" value="<?= (int)($serviceOrder[$blockId][(int)$key] ?? ($position===false?100:($position+1)*10)) ?>" aria-label="<?= e('Reihenfolge '.$block['name'].' in '.$g['title']) ?>"></label></div>
                                  <?php endforeach ?>
                                </td><?php endif ?>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$blocks): ?>
                            <tr><td colspan="<?= $serviceGroupsReady ? 3 : 2 ?>"><div class="w-empty">Keine aktiven Bausteine vorhanden.</div></td></tr>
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
