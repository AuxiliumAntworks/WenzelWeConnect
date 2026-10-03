<section class="wc-section" id="tender-package-template">
    <div class="wc-section__header"><h3 class="wc-section__heading"><?= e($group['title']) ?></h3></div>
    <div class="wc-section__body wc-form-grid">
        <?php foreach($group['fields'] as $key=>$field): ?>
        <div class="wc-field">
            <label for="<?= e($key) ?>"><?= e($field['label']) ?></label>
            <div>
                <?php if(isset($tenant)&&$tenant>0): ?>
                <select class="uk-select" name="sources[<?= e($key) ?>]" data-mail-template-source="<?= e($key) ?>" data-mail-template-base="<?= e($field['base_value']) ?>" aria-label="<?= e($field['label'].' · Quelle') ?>">
                    <option value="base"<?= !$field['own']?' selected':'' ?>>Grundwert verwenden</option>
                    <option value="own"<?= $field['own']?' selected':'' ?>>Eigene Werte</option>
                </select>
                <?php endif; ?>
                <?php if($field['kind']==='textarea'): ?>
                <textarea class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" rows="8" id="<?= e($key) ?>" name="<?= e($key) ?>"<?= \App\Services\EditorVariableCatalogService::attributes(\App\Services\EditorVariableCatalogService::forMailField($key)) ?> data-editorjs="on" data-editor-type="mail"<?= isset($tenant)?' data-mail-template-field':'' ?><?= isset($tenant)&&$tenant>0&&!$field['own']?' disabled data-mail-template-inherited':'' ?>><?= e($field['value']) ?></textarea>
                <?php else: ?>
                <input class="uk-input" type="text" id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($field['value']) ?>"<?= isset($tenant)&&$tenant>0&&!$field['own']?' disabled':'' ?>>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</section>
