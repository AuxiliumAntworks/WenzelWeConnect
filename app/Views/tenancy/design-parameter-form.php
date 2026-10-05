<?php
use App\Tenancy\TenantDesignParameterContext as DesignContext;
if (DesignContext::active()): $designPanel=DesignContext::panel(); ?>
<input type="hidden" name="design_scope" value="<?= (int)$designPanel['scope'] ?>">
<input type="hidden" name="design_context" value="<?= e($designPanel['form']['context']) ?>">
<input type="hidden" name="design_signature" value="<?= e($designPanel['form']['signature']) ?>">
<input type="hidden" name="_design_controls_ready" value="0">
<?php endif; ?>
