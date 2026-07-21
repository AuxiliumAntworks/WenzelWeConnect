<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$controller = (string) file_get_contents($root.'/app/Http/Controller/LeadDocumentController.php');
$service = (string) file_get_contents($root.'/app/Services/LeadDocumentService.php');
$legacy = (string) file_get_contents($root.'/public/index.php');

$expectedRoutes = [
    "->post('/admin/leads/document-upload', [LeadDocumentController::class, 'upload'], 'customers.edit')",
    "->get('/admin/leads/document-download', [LeadDocumentController::class, 'download'], 'customers.view')",
    "->post('/admin/leads/document-delete', [LeadDocumentController::class, 'delete'], 'customers.edit')",
    "->get('/admin/leads/pdf', [LeadDocumentController::class, 'pdf'], 'customers.view')",
    "->get('/admin/leads/pdf-with-documents', [LeadDocumentController::class, 'pdfWithDocuments'], 'customers.view')",
];
foreach ($expectedRoutes as $needle) {
    if (!str_contains($routes, $needle)) {
        fwrite(STDERR, "Missing lead document route: {$needle}\n");
        exit(1);
    }
}

foreach (['upload', 'download', 'delete', 'pdf', 'pdfWithDocuments'] as $method) {
    if (!str_contains($controller, "function {$method}(): void") || !str_contains($service, "function {$method}(): void")) {
        fwrite(STDERR, "Missing lead document method: {$method}\n");
        exit(1);
    }
}

foreach (["Auth::requirePermission('customers.view')", "Auth::requirePermission('customers.edit')", 'csrf_check()', 'X-Content-Type-Options', 'lead.documents.uploaded', 'lead.document.deleted'] as $needle) {
    if (!str_contains($service, $needle)) {
        fwrite(STDERR, "Missing lead document invariant: {$needle}\n");
        exit(1);
    }
}

foreach (['document-upload', 'document-download', 'document-delete', 'pdf-with-documents'] as $action) {
    if (str_contains($legacy, "if(\$path==='/admin/leads/{$action}'")) {
        fwrite(STDERR, "Legacy lead document action remains: {$action}\n");
        exit(1);
    }
}
if (str_contains($legacy, "if(\$path==='/admin/leads/pdf'")) {
    fwrite(STDERR, "Legacy lead PDF action remains.\n");
    exit(1);
}

echo "lead_documents_new_structure_test: ok\n";
