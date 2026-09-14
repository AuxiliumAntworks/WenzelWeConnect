<?php
declare(strict_types=1);
require __DIR__.'/support/improvement_reply_bootstrap.php';
use App\Services\ImprovementReplyImageService as Images;
use App\Services\ImprovementSuggestionReplyService as Replies;

$root = sys_get_temp_dir().'/reply-images-'.bin2hex(random_bytes(8));
$images = new Images($root);
$canvas = imagecreatetruecolor(8,8); ob_start(); imagepng($canvas); $png = ob_get_clean(); unset($canvas);
$normal = Images::normalize($png.'<script>untrusted trailing payload</script>', 1);
mailSame('image/png', $normal['mime'], 'Real MIME');
mailCheck(!str_contains($normal['content'], '<script>'), 'Re-encoding strips trailing payload');
$canvas = imagecreatetruecolor(8,8);
ob_start(); imagejpeg($canvas); $jpeg = ob_get_clean();
mailSame('image/jpeg',Images::normalize($jpeg,2)['mime'],'JPEG supported');
if (function_exists('imagewebp')) {
    ob_start(); imagewebp($canvas); $webp = ob_get_clean();
    mailSame('image/png',Images::normalize($webp,3)['mime'],'WebP converted to PNG');
}
unset($canvas);
$wide = imagecreatetruecolor(8001,1); ob_start(); imagepng($wide); $widePng = ob_get_clean(); unset($wide);
mailThrows(fn() => Images::normalize($widePng,1), 'Megapixel');
mailThrows(fn() => Images::normalize('<svg onload="alert(1)"></svg>', 1), 'PNG');
mailThrows(fn() => Images::normalize(str_repeat('a', Images::MAX_BYTES + 1), 1), '5 MB');
mailSame([], $images->fromUploads(['error'=>[UPLOAD_ERR_NO_FILE]]), 'Optional upload');
mailThrows(fn() => $images->fromUploads(['error'=>[UPLOAD_ERR_PARTIAL]]), 'hochgeladen');
mailThrows(fn() => $images->fromUploads(['error'=>array_fill(0,6,UPLOAD_ERR_OK)]), 'fünf');
mailThrows(fn() => $images->fromUploads(['error'=>[UPLOAD_ERR_OK], 'tmp_name'=>[__FILE__]]), 'Ungültiger');
mailThrows(fn() => $images->path(['file'=>'../../index.php']), 'nicht gefunden');
$stored = [];
try {
    $stored = $images->store([$normal]);
    $pdo = replyFixture();
    mailCheck(Images::ready($pdo), 'Migration ready');
    $pdo->prepare('INSERT INTO improvement_suggestion_replies(id,attachments_json) VALUES(12,?)')->execute([json_encode($stored)]);
    $found = $images->find($pdo,12,0);
    mailSame($normal['content'],file_get_contents($found['path']),'Stored image served');
    mailSame($normal['content'],$images->mailAttachments($stored)[0]['content'],'Mail gets actual image bytes');
    mailThrows(fn() => $images->find($pdo,13,0), 'nicht gefunden');
    mailThrows(fn() => $images->find($pdo,12,-1), 'nicht gefunden');
    $legacy = replyFixture(false); $transport = replyTransport();
    mailThrows(fn() => $images->find($legacy,12,0), 'nicht gefunden');
    $suggestion = ['id'=>11,'user_email'=>'reply@example.test','subject'=>'Müller & Söhne','user_name'=>'Jörg'];
    $result = Replies::send($legacy,$suggestion,'Betreff','Grüße <script>',[], $transport, $images);
    mailCheck($result['sent'], 'Text replies work before image migration');
    mailSame([], $transport->messages[0]->attachments, 'Legacy reply has no attachments');
    mailCheck(str_contains($transport->messages[0]->body,'&lt;script&gt;'), 'Text remains escaped');
    $result = Replies::send($legacy,$suggestion,'Betreff','',[], $transport,$images);
    mailCheck(!$result['sent'], 'Empty text rejected');
    mailSame(1,count($transport->messages), 'Invalid reply never sent');
    $controller = file_get_contents(dirname(__DIR__).'/app/Http/Controller/ImprovementSuggestionController.php');
    mailCheck(strpos($controller,'current_user_is_sysadmin()') < strpos($controller,'->find('), 'Sysadmin checked before image lookup');
    mailCheck(str_contains($controller,"requirePermission('settings.view')"), 'Image permission');
    $view = file_get_contents(dirname(__DIR__).'/app/Views/system/improvement-suggestion-show.php');
    mailCheck(str_contains($view,'enctype="multipart/form-data"'), 'Multipart form');
    mailCheck(str_contains($view,'improvement-reply-history-images.php'), 'Image history integrated');
    echo "Improvement reply image validation, persistence, access guards and legacy mail tests passed\n";
} finally { $images->remove($stored); if (is_dir($root)) rmdir($root); }
