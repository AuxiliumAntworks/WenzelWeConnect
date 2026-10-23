<div class="uk-width-1-1">
    <div class="wc-form-grid">
        <div class="wc-field">
            <label for="<?= e($key) ?>"><?= e($field['label']) ?></label>
            <input class="uk-input" type="email" multiple maxlength="16000" id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($field['value']) ?>" aria-describedby="document-recipient-hint document-recipient-error"<?= !empty($documentRecipientError)?' aria-invalid="true"':'' ?><?= isset($tenant)&&$tenant===0?' disabled':'' ?>>
            <div>
                <div id="document-recipient-error" class="w-small uk-text-danger"<?= empty($documentRecipientError)?' hidden':'' ?>><?= e($documentRecipientError ?? '') ?></div>
                <div id="document-recipient-hint" class="w-small w-muted"><?= e($field['description']) ?></div>
            </div>
        </div>
    </div>
</div>
