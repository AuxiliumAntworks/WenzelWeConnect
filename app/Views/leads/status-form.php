            <?php if (!$leadIsDeleted && \App\Auth\Auth::can('customers.edit')): ?>
                <div class="w-lead-sidebar-card w-lead-next-card">
                    <div class="w-lead-kicker">Nächster Schritt</div><h3>Status & Wiedervorlage</h3>
                    <form method="post" action="/system/leads/show?id=<?= (int)$leadId ?>" class="uk-margin-small-top">
                        <?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="id" value="<?= (int)$leadId ?>"><input type="hidden" name="lead_action" value="update_status">
                        <label>Status</label><select class="uk-select" name="status_code" id="leadQuickStatus"><?php foreach ($leadStatusOptions as $optionCode => $optionLabel): ?><option value="<?= e($optionCode) ?>"<?= selected($statusCode, $optionCode) ?>><?= e($optionLabel) ?></option><?php endforeach; ?></select>
                        <div class="uk-margin-small-top" id="leadQuickFollowupWrap"><label>Wiedervorlage</label><input class="uk-input" type="datetime-local" name="follow_up_at" id="leadQuickFollowup" value="<?= e($followUpAt !== '' ? date('Y-m-d\TH:i', strtotime($followUpAt)) : '') ?>"></div>
                        <button class="uk-button w-primary uk-margin-small-top" type="submit"><span uk-icon="check"></span> Speichern</button>
                    </form>
                </div>
            <?php endif; ?>
