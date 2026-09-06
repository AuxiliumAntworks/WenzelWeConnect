<?php
declare(strict_types=1);

$assert = static function(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } };
foreach (['blocks'=>['Angebotsbausteine noch nicht installiert','007_offer_document_blocks.sql'], 'editor'=>['Baustein-Editor noch nicht installiert','014_fix_offer_block_editor.sql']] as $kind=>[$title,$migration]) {
    foreach (['complete','missing','metadata-error','connection-error'] as $state) {
        $process = proc_open([PHP_BINARY,__DIR__.'/support/offer_block_prerequisite_request.php',$kind,$state],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $status = proc_close($process);
        $assert($status === 0 && $errors === '', 'Readiness request failed: '.$kind.'/'.$state.' '.$errors);
        if ($state === 'complete') {
            $assert($output === 'CONTINUED;connections=1','Complete schema blocked request or produced output.');
        } else {
            $assert(str_contains($output,$title) && str_contains($output,$migration),'Missing schema lost its installation hint.');
            $assert(!str_contains($output,'CONTINUED') && str_ends_with($output,'</main>'),'Rejected request continued or left an incomplete page.');
            $assert(!str_contains($output,'unavailable'),'Internal database exception leaked into installation page.');
        }
    }
    $process = proc_open([PHP_BINARY,__DIR__.'/support/offer_block_prerequisite_request.php',$kind,'complete','explicit'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    $assert($status === 0 && $errors === '' && $output === 'CONTINUED;connections=0','Explicit HTTP connection was ignored.');
}

// The diagnostic view must use its provided values, including escaped request details.
require __DIR__.'/../app/Views/ViewRenderer.php';
function e(mixed $value): string { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
function page_start(string $title,string $subtitle = ''): void { echo '<main>'; }
function page_end(): void { echo '</main>'; }
$_SERVER['REQUEST_URI'] = 'ambient request must not appear';
$_SERVER['SCRIPT_FILENAME'] = 'ambient file must not appear';
$html = (new App\Views\ViewRenderer())->render('offers/load-block-check',[
    'blocksReady'=>true,'blockEditorReady'=>false,'requestUri'=>'/diagnose?a=<Grüße>','scriptFilename'=>'/test/Ä & Ö.php',
]);
$assert(str_contains($html,'&lt;Grüße&gt;') && str_contains($html,'Ä &amp; Ö.php'),'Diagnostic values lost Unicode or escaping.');
$assert(str_contains($html,'Bausteine installiert</th><td>OK') && str_contains($html,'FEHLT / nicht vollständig'),'Diagnostic readiness values changed.');
$assert(!str_contains($html,'ambient'),'Diagnostic view used ambient request data.');
echo "offer block prerequisites test passed\n";
