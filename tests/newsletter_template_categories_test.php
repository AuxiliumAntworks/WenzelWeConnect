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
$newsletterCss=(string)file_get_contents($root.'/public/assets/admin/newsletters.css');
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
$assert(str_contains($routes,'/system/newsletters/campaigns/apply-template'),'Route für die Vorlagenübernahme fehlt.');
$assert(str_contains($service,'function importGlobalAttachmentImage'),'Globale Bildanhänge können nicht in die Bildverwaltung übernommen werden.');
$assert(str_contains($templateEdit,'Bilder aus globalen Anhängen'),'Globale Bildanhänge fehlen im Bilddialog des Vorlageneditors.');
$assert(str_contains($controller,'newsletter.global_attachment_image_imported'),'Übernommene globale Bildanhänge werden nicht auditiert.');
$assert(str_contains($routes,'/system/newsletters/images/import-attachment'),'Route für die Übernahme globaler Bildanhänge fehlt.');
$assert(str_contains($routes,'/newsletter/attachment-image'),'Öffentliche Vorschau globaler Bildanhänge fehlt.');
$assert(str_contains($newsletterJs,'data-import-global-attachment-image'),'Der Bilddialog kann globale Bildanhänge nicht auswählen.');
$assert(str_contains($service,"'two_column'"),'Der 2-Spalten-Baustein wird serverseitig nicht akzeptiert.');
$assert(str_contains($service,'wc-newsletter-column'),'Der 2-Spalten-Baustein wird nicht mailtauglich ausgegeben.');
$assert(str_contains($service,'$visibleColumnText'),'Leere Editorabsätze werden im 2-Spalten-Baustein nicht unterdrückt.');
$assert(str_contains($service,'margin:0 0 8px'),'Der untere Abstand des 2-Spalten-Bausteins ist nicht reduziert.');
$assert(str_contains($newsletterJs,"data-add-block','two_column"),'Button für den 2-Spalten-Baustein fehlt.');
$assert(str_contains($newsletterJs,'data-column-image-id'),'Spaltenbilder werden im Editor nicht gespeichert.');
$assert(substr_count($newsletterJs,"'paragraph','align','link'")>=2,'Textausrichtung einschließlich Blocksatz fehlt in einem Newsletter-Editor.');
$assert(str_contains($service,'text-align:'),'Die gewählte Textausrichtung wird serverseitig nicht erhalten.');
$assert(str_contains($service,'newsletter_column_gap'),'Der Spaltenabstand wird nicht zentral gespeichert.');
$assert(str_contains($newsletterJs,"gap:'+columnGap+'px"),'Die Live-Vorschau verwendet den eingestellten Spaltenabstand nicht.');
$assert(str_contains($service,'newsletter_two_column_background_color'),'Die Hintergrundfarbe für 2-spaltige Bausteine wird nicht zentral gespeichert.');
$assert(str_contains($newsletterJs,'data-two-column-background'),'Die Hintergrundauswahl fehlt im 2-Spalten-Editor.');
$assert(str_contains($service,'newsletter_two_column_ratios'),'Die wählbaren Spaltenverteilungen werden nicht zentral gespeichert.');
$assert(str_contains($service,'twoColumnRatioFromKey'),'Die gewählte Spaltenverteilung wird serverseitig nicht ausgewertet.');
$assert(str_contains($newsletterJs,'data-two-column-ratio'),'Die Auswahl der Spaltenverteilung fehlt im 2-Spalten-Editor.');
$assert(str_contains($newsletterCss,'.wc-newsletter-block [data-two-column-wrap] { display: grid; grid-template-columns: minmax(0,1fr);'),'Die Bearbeitungsbereiche des 2-Spalten-Bausteins stehen nicht untereinander.');
$assert(str_contains($service,"'background'=>(string)(\$block['background']"),'Die Hintergrundauswahl wird serverseitig nicht gespeichert.');
$assert(str_contains($service,'$columnIndex===0 ? $twoColumnTextPaddingTop'),'Die Textinnenabstände berücksichtigen die Position der Textspalte nicht.');
$assert(str_contains($newsletterJs,"twoColumnTextPaddingBottom+'px 0'"),'Die Vorschau entfernt den zusätzlichen inneren Abstand der rechten Textspalte nicht.');
$assert(str_contains($service,'removeRichTextOuterParagraphMargins'),'Äußere Absatzabstände verlängern weiterhin die Textspalte des 2-Spalten-Bausteins.');
$assert(str_contains($newsletterJs,'.preview-text p:last-child{margin-bottom:0}'),'Die Vorschau entfernt den unteren Absatzabstand der Textspalte nicht.');
$assert(str_contains($service,'newsletter_mail_width'),'Die Mailingbreite wird nicht zentral gespeichert.');
$assert(str_contains($newsletterSettings,"'mail_width'"),'Eingabe der Mailingbreite fehlt in den Einstellungen.');
$assert(str_contains($newsletterSettings,"'column_gap'"),'Eingabe des Spaltenabstands fehlt in den Einstellungen.');
$assert(str_contains($newsletterSettings,"'two_column_background_color'"),'Eingabe der 2-Spalten-Hintergrundfarbe fehlt in den Einstellungen.');
$assert(str_contains($newsletterSettings,"'two_column_ratios'"),'Pflege der wählbaren Spaltenverteilungen fehlt in den Einstellungen.');
$assert(str_contains($newsletterSettings,"'two_column_text_padding_top'"),'Pflege des oberen Textabstands fehlt in den Einstellungen.');
$assert(str_contains($newsletterSettings,"'two_column_text_padding_bottom'"),'Pflege des unteren Textabstands fehlt in den Einstellungen.');
$assert(str_contains($newsletterSettings,"'two_column_text_padding_outer'"),'Pflege des äußeren Textabstands fehlt in den Einstellungen.');

echo "newsletter template categories test passed\n";
