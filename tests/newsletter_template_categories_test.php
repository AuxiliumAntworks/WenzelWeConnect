<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$migration=(string)file_get_contents($root.'/_database/migrations/297_newsletter_template_categories.sql');
$service=(string)file_get_contents($root.'/app/Services/NewsletterService.php');
$controller=(string)file_get_contents($root.'/app/Http/Controller/NewsletterController.php');
$templateEdit=(string)file_get_contents($root.'/app/Views/newsletters/template-edit.php');
$templateList=(string)file_get_contents($root.'/app/Views/newsletters/templates.php');
$customerShowService=(string)file_get_contents($root.'/app/Services/CustomerShowService.php');
$customerShow=(string)file_get_contents($root.'/app/Views/customers/show.php');
$introductionService=(string)file_get_contents($root.'/app/Services/CustomerContactIntroductionService.php');
$leadDetail=(string)file_get_contents($root.'/app/Admin/lead_detail_view.php');
$campaignEdit=(string)file_get_contents($root.'/app/Views/newsletters/campaign-edit.php');
$routes=(string)file_get_contents($root.'/app/Http/routes.php');
$newsletterJs=(string)file_get_contents($root.'/public/assets/admin/newsletters.js');
$newsletterSettings=(string)file_get_contents($root.'/app/Views/newsletters/settings.php');

$assert=static function(bool $condition,string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};

foreach (["DEFAULT 'general'","category='presentation'",'name=\'Firmenvorstellung\''] as $needle) {
    $assert(str_contains($migration,$needle),'Migration der Vorlagenkategorien fehlt: '.$needle);
}
foreach (['campaignTemplateCategoryOptions','presentation\'=>\'Vorstellung','WHERE category=:category','nur eine Vorlage der Kategorie „Vorstellung“','category=:category'] as $needle) {
    $assert(str_contains($service,$needle),'Kategorielogik im NewsletterService fehlt: '.$needle);
}
$assert(str_contains($templateEdit,'name="category"'),'Kategorie kann in der Vorlagenbearbeitung nicht gepflegt werden.');
$assert(str_contains($templateList,'$categoryOptions'),'Kategorie wird in der Vorlagenübersicht nicht angezeigt.');
$assert(str_contains($customerShowService,"campaignTemplates('presentation')"),'Vorstellungsvorlagen werden im Kundendetail nicht gefiltert geladen.');
$assert(str_contains($customerShow,'name="template_id"'),'Vorstellungsvorlage kann im Kundendetail nicht gewählt werden.');
$assert(str_contains($controller,"'template_id'=>\$templateId"),'Gewählte Vorstellungsvorlage wird nicht protokolliert.');
$assert(str_contains($controller,"'&template_id='.\$templateId"),'Gewählte Vorstellungsvorlage wird nicht an den Editor übergeben.');
$assert(str_contains($introductionService,"campaignTemplates('presentation')"),'Kontaktvorstellung ist nicht auf Vorstellungsvorlagen begrenzt.');
$assert(str_contains($leadDetail,'wc-lead-presentation-choice'),'Vorlagenauswahl fehlt in der Lead-Detailseite.');
$assert(str_contains($leadDetail,'name="template_id"'),'Leadkampagnen übergeben die gewählte Vorstellungsvorlage nicht.');
$assert(str_contains($service,'function applyCampaignTemplate'),'Vorlagen können nicht auf bestehende Kampagnen angewendet werden.');
$assert(str_contains($service,'design_style=:design,subject=:subject,preview_text=:preview,content_json=:content'),'Vorlagenübernahme verändert nicht die vorgesehenen Inhaltsfelder.');
$assert(str_contains($controller,'newsletter.campaign_template_applied'),'Vorlagenübernahme wird nicht auditiert.');
$assert(str_contains($campaignEdit,'Vorlage übernehmen'),'Vorlagenauswahl fehlt im bestehenden Kampagnenentwurf.');
$assert(str_contains($campaignEdit,'Empfänger, Absender und Anhänge bleiben erhalten'),'Überschreibungswirkung wird nicht klar kommuniziert.');
$assert(str_contains($routes,'/admin/newsletters/campaigns/apply-template'),'Route für die Vorlagenübernahme fehlt.');
$assert(str_contains($service,'function importGlobalAttachmentImage'),'Globale Bildanhänge können nicht in die Bildverwaltung übernommen werden.');
$assert(str_contains($templateEdit,'Bilder aus globalen Anhängen'),'Globale Bildanhänge fehlen im Bilddialog des Vorlageneditors.');
$assert(str_contains($controller,'newsletter.global_attachment_image_imported'),'Übernommene globale Bildanhänge werden nicht auditiert.');
$assert(str_contains($routes,'/admin/newsletters/images/import-attachment'),'Route für die Übernahme globaler Bildanhänge fehlt.');
$assert(str_contains($routes,'/newsletter/attachment-image'),'Öffentliche Vorschau globaler Bildanhänge fehlt.');
$assert(str_contains($newsletterJs,'data-import-global-attachment-image'),'Der Bilddialog kann globale Bildanhänge nicht auswählen.');
$assert(str_contains($service,"'two_column'"),'Der 2-Spalten-Baustein wird serverseitig nicht akzeptiert.');
$assert(str_contains($service,'wc-newsletter-column'),'Der 2-Spalten-Baustein wird nicht mailtauglich ausgegeben.');
$assert(str_contains($newsletterJs,"data-add-block','two_column"),'Button für den 2-Spalten-Baustein fehlt.');
$assert(str_contains($newsletterJs,'data-column-image-id'),'Spaltenbilder werden im Editor nicht gespeichert.');
$assert(str_contains($service,'newsletter_mail_width'),'Die Mailingbreite wird nicht zentral gespeichert.');
$assert(str_contains($newsletterSettings,"'mail_width'"),'Eingabe der Mailingbreite fehlt in den Einstellungen.');

echo "newsletter template categories test passed\n";
