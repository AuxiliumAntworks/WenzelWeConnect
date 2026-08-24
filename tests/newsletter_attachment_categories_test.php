<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$migration=(string)file_get_contents($root.'/_database/migrations/298_newsletter_attachment_categories.sql');
$service=(string)file_get_contents($root.'/app/Services/NewsletterService.php');
$controller=(string)file_get_contents($root.'/app/Http/Controller/NewsletterController.php');
$routes=(string)file_get_contents($root.'/app/Http/routes.php');
$settings=(string)file_get_contents($root.'/app/Views/newsletters/settings.php');
$attachments=(string)file_get_contents($root.'/app/Views/newsletters/attachments.php');
$campaign=(string)file_get_contents($root.'/app/Views/newsletters/campaign-edit.php');

$assert=static function(bool $condition,string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};

foreach (['CREATE TABLE IF NOT EXISTS newsletter_attachment_categories','category_id BIGINT UNSIGNED','Allgemein','fk_newsletter_global_attachment_category'] as $needle) {
    $assert(str_contains($migration,$needle),'Migration der Anhangskategorien fehlt: '.$needle);
}
foreach (['function attachmentCategories','function saveAttachmentCategory','function archiveAttachmentCategory','function restoreAttachmentCategory','category.name category_name'] as $needle) {
    $assert(str_contains($service,$needle),'Service-Logik der Anhangskategorien fehlt: '.$needle);
}
$assert(str_contains($controller,"(int)(\$_POST['category_id'] ?? 0)"),'Kategorie wird beim Upload nicht serverseitig übernommen.');
$assert(str_contains($controller,'newsletter.attachment_category_saved'),'Änderungen an Anhangskategorien werden nicht auditiert.');
$assert(str_contains($routes,'attachment-categories/save'),'Speicherroute für Anhangskategorien fehlt.');
$assert(str_contains($routes,'attachment-categories/archive'),'Archivroute für Anhangskategorien fehlt.');
$assert(str_contains($routes,'attachment-categories/restore'),'Reaktivierungsroute für Anhangskategorien fehlt.');
$assert(str_contains($settings,'Kategorien für globale Anhänge'),'Kategorieverwaltung fehlt in den Newsletter-Einstellungen.');
$assert(str_contains($attachments,'name="category_id"'),'Kategorie kann beim globalen Anhang nicht gewählt werden.');
$assert(str_contains($attachments,"category_name"),'Kategorie fehlt in der Anhangsübersicht.');
$assert(str_contains($campaign,"category_name"),'Kategorie fehlt bei der Kampagnenauswahl globaler Anhänge.');

echo "newsletter attachment categories test passed\n";
