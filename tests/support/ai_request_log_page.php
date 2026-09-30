<?php
declare(strict_types=1);
ob_start(); $argv[1] = '/system/settings/ai-request-log'; require __DIR__.'/settings_navigation_page.php'; ob_end_clean();
$error = ''; $operation = 'contact_signature'; $status = ''; $userId = 0; $tenantId = 0; $beforeId = 0; $nextBeforeId = 42; $hasMore = true;
$operations = App\Services\AiRequestLogService::OPERATIONS;
$summary = ['user_count'=>12, 'request_count'=>1234, 'average_tokens'=>2345.67];
$rows = [
    ['id'=>43,'created_at'=>'2026-09-29 12:34:56','user_id'=>1,'user_name'=>'Testbenutzer','tenant_id'=>2,'operation'=>'contact_signature','model'=>'gpt-4.1-mini','status'=>'success','http_status'=>200,'error_code'=>null,'duration_ms'=>1423,'input_tokens'=>550,'output_tokens'=>92,'total_tokens'=>642],
    ['id'=>42,'created_at'=>'2026-09-29 12:31:00','user_id'=>1,'user_name'=>'Testbenutzer','tenant_id'=>2,'operation'=>'contact_signature','model'=>'gpt-4.1-mini','status'=>'error','http_status'=>429,'error_code'=>429,'duration_ms'=>256,'input_tokens'=>null,'output_tokens'=>null,'total_tokens'=>null],
];
if (($argv[2] ?? '') === 'empty') {
    $summary = ['user_count'=>0, 'request_count'=>0, 'average_tokens'=>null];
    $rows = []; $hasMore = false;
} elseif (($argv[2] ?? '') === 'large') {
    $summary = ['user_count'=>123456789, 'request_count'=>123456789012, 'average_tokens'=>123456789012.34];
}
require __DIR__.'/../../app/Views/system/ai-request-log.php';
