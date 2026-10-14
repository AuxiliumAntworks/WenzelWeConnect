<?php
/** Optional tenant binding for the unchanged mail settings form. */
$mailUrl=static function(string $url)use($tenant):string{
    [$path,$anchor]=array_pad(explode('#',$url,2),2,'');
    if(str_starts_with($path,'/system/settings/mail'))$path.=(str_contains($path,'?')?'&':'?').'tenant='.(int)$tenant;
    return $path.($anchor!==''?'#'.$anchor:'');
};
$sourceLabels=[
'offer_mail_font_size_pt'=>'Standardschriftgröße','system_mail_template_enabled'=>'Allgemeine Mailvorlage',
'system_mail_template_logo_url'=>'Logo-URL Mailkopf','system_mail_template_logo_height'=>'Logo-Höhe Mailkopf','system_mail_template_primary'=>'Akzentfarbe','system_mail_template_footer'=>'Fußzeile',
'offer_mail_reply_to_mode'=>'Reply-To-Vorbelegung','offer_mail_user_copy_enabled'=>'User-Kopie','offer_mail_user_copy_subject_prefix'=>'Betreffpräfix User-Kopie',
'offer_mail_signature_enabled'=>'Allgemeine Signatur','offer_mail_signature_text'=>'Signatur-Text','offer_mail_signature_logo_url'=>'Signaturlogo','offer_mail_signature_logo_height'=>'Signaturlogo-Höhe',
'offer_customer_reminder_enabled'=>'Kunden-Reminder','offer_customer_reminder_default_days'=>'Kunden-Reminder Tage','offer_customer_reminder_repeat_days'=>'Kunden-Reminder Wiederholung',
'offer_sales_reminder_enabled'=>'Kundenbetreuer-Reminder','offer_sales_reminder_default_days'=>'Kundenbetreuer-Reminder Tage','offer_sales_reminder_repeat_days'=>'Kundenbetreuer-Reminder Wiederholung',
'offer_mail_test_mode'=>'Testmodus','tender_final_documents_link_valid_days'=>'Gültigkeit Ergebnisdokumente'];
$fieldSource=static function(string $key)use($tenant,$panel,$sourceLabels):string{
    if($tenant===0 || !array_key_exists($key,\App\Services\TenantMailConfiguration::DEFAULTS))return '';
    $own=array_key_exists($key,$panel['own']);
    return '<select class="uk-select" name="sources['.e($key).']" data-mail-template-source="'.e($key).'" data-mail-template-base="'.e((string)($panel['base'][$key]??\App\Services\TenantMailConfiguration::DEFAULTS[$key])).'" aria-label="'.e($sourceLabels[$key]??'Einstellung').' · Quelle"><option value="base"'.(!$own?' selected':'').'>Grundwert verwenden</option><option value="own"'.($own?' selected':'').'>Eigene Werte</option></select>';
};
$fieldAttributes=static function(string $key)use($tenant,$panel):string{
    $inherited=$tenant>0&&array_key_exists($key,\App\Services\TenantMailConfiguration::DEFAULTS)&&!array_key_exists($key,$panel['own']);
    $credential=isset(\App\Services\TenantMailConfiguration::PROFILE[$key])||in_array($key,['offer_mail_m365_client_secret','offer_mail_m365_connected_email'],true);
    return ' id="'.e($key).'"'.($inherited?' disabled data-mail-template-inherited':'').($credential&&($tenant===0||(!$panel['credentials']&&!in_array($key,\App\Services\TenantMailConfiguration::GENERAL_PROFILE_FIELDS,true)))?' disabled':'');
};
?>
<div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" aria-label="Mandanten"><?php foreach($contexts as $context): ?><a class="w-tab-button" href="<?= e('/system/settings/mail?tenant='.(int)$context['id']) ?>"<?= (int)$context['id']===$tenant?' aria-current="page"':'' ?>><?= e($context['name']) ?></a><?php endforeach; ?></nav></div>
<?php if($error!==''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
