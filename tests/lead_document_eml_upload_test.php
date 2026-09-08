<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$legacy = (string) file_get_contents($root.'/app/Services/LeadDocumentStorageService.php');
$detailView = (string) file_get_contents($root.'/app/Admin/lead_detail_view.php');
$leadController = (string) file_get_contents($root.'/app/Http/Controller/LeadController.php');

$backendInvariants = [
    "\$emlMimeTypes=['message/rfc822','text/plain','application/octet-stream']",
    "\$isEml=\$extension==='eml'",
    "!(\$isEml && in_array(\$mime,\$emlMimeTypes,true))",
    "if(\$isEml){\$mime='message/rfc822';}",
];
foreach ($backendInvariants as $needle) {
    if (!str_contains($legacy, $needle)) {
        fwrite(STDERR, "Missing EML upload invariant: {$needle}\n");
        exit(1);
    }
}

foreach ([$detailView, $leadController] as $source) {
    if (!str_contains($source, '.eml,message/rfc822')) {
        fwrite(STDERR, "Lead file picker does not offer EML files.\n");
        exit(1);
    }
}

if (!str_contains($legacy, "if(!in_array(\$mime,\$allowed,true) && !(\$isEml && in_array(\$mime,\$emlMimeTypes,true)))")) {
    fwrite(STDERR, "Generic application/octet-stream uploads must remain forbidden.\n");
    exit(1);
}

echo "lead_document_eml_upload_test: ok\n";
