<?php if(isset($statuses['not_offered'])&&$row['status_code']!=='not_offered'): ?>
<div data-status-reason><label class="wc-field" for="tender-status-reason"><span class="wc-field__label"><span data-status-reason-label>Grund für „Nicht angeboten“</span> <span class="wc-field__required">*</span></span><input class="wc-input" id="tender-status-reason" name="reason" maxlength="1000"></label></div>
<?php endif; ?>
