<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
use App\Services\LeadPdfDesignService as Design;
if(($argv[1]??'')==='normalize'){
    parse_str(stream_get_contents(STDIN),$post);$values=[];
    foreach($post as $key=>$value)if(str_starts_with($key,'lead_pdf_'))$values[substr($key,9)]=$value;
    echo json_encode(Design::normalize($values),JSON_THROW_ON_ERROR);exit;
}
$leadReportDesign=Design::normalize(isset($argv[1])?json_decode($argv[1],true):[]);
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/design-settings.css"></head><body class="wc-design-system"><main class="uk-container wc-design-settings uk-padding"><form action="/save" method="post">';
require __DIR__.'/../../app/Views/settings/lead-report-design.php';
echo '<button class="wc-button wc-button--primary" type="submit">Layout speichern</button></form><form>';
$reportOptions=['ready'=>true,'page_break'=>false];require __DIR__.'/../../app/Views/leads/report-options.php';
echo '</form></main></body></html>';
