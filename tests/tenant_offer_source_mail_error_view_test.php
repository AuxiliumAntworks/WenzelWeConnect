<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Helpers/helpers.php';
function page_start(string $title,string $subtitle=''): void {echo 'START:'.e($title).'|'.e($subtitle).'|';}
function page_end(): void {echo '|END';}
$message='Originalmail <fremd> nicht verfügbar.';
ob_start();require dirname(__DIR__).'/app/Views/offers/source-mail-error.php';$actual=ob_get_clean();
$expected='START:Originalmail nicht verfügbar|Die gespeicherte E-Mail konnte nicht geladen werden.|'
    .'<div class="uk-alert-danger" uk-alert>'.e($message).'</div>|END';
if($actual!==$expected)throw new RuntimeException('Originalmail error layout/content differs from legacy or message is not escaped');
echo "Offer source mail error view: legacy title, alert structure and escaping passed.\n";
