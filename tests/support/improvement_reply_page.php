<?php
declare(strict_types=1);
require __DIR__.'/improvement_reply_bootstrap.php';
use App\Services\ImprovementReplyImageService as Images;
use App\Services\ImprovementSuggestionReplyService as Replies;
if (str_starts_with($_SERVER['REQUEST_URI'], '/assets/')) {
    header('Content-Type: text/javascript');
    readfile(dirname(__DIR__,2).'/public/assets/admin/improvement-reply-images.js'); return;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = replyFixture(!isset($_GET['legacy']));
    $transport = replyTransport(!isset($_GET['fail']));
    $root = sys_get_temp_dir().'/reply-http-test-'.bin2hex(random_bytes(8));
    $images = new Images($root);
    try {
        $result = Replies::send($pdo,['id'=>11,'user_email'=>'recipient@example.test','user_name'=>'Jörg'],(string)($_POST['reply_subject'] ?? ''),(string)($_POST['reply_message'] ?? ''),$_FILES['reply_images'] ?? [],$transport,$images);
        $rows = $pdo->query('SELECT * FROM improvement_suggestion_replies')->fetchAll();
        $served = [];
        foreach ($rows as $row) foreach (Images::metadata($row) as $index => $image) {
            $file = $images->find($pdo,(int)$row['id'],$index);
            $served[] = hash_file('sha256',$file['path']);
        }
        $attachments = array_map(static fn($a) => ['name'=>$a['name'],'mime'=>$a['mime'],'sha256'=>hash('sha256',$a['content'])],$transport->messages[0]->attachments ?? []);
        header('Content-Type: application/json');
        echo json_encode(['result'=>$result,'attachments'=>$attachments,'served'=>$served,'rows'=>$rows,'calls'=>count($transport->messages)],JSON_THROW_ON_ERROR);
    } finally {
        foreach ($pdo->query('SELECT * FROM improvement_suggestion_replies')->fetchAll() as $row) $images->remove(Images::metadata($row));
        if (is_dir($root)) rmdir($root);
    }
    return;
}
$replyImagesReady = true;
?>
<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<style>body{font-family:Arial;margin:20px}input,textarea{box-sizing:border-box;max-width:100%}.uk-flex{display:flex}.uk-flex-wrap{flex-wrap:wrap}form{max-width:800px}</style>
<form id="reply-form" method="post" enctype="multipart/form-data">
<label for="replySubject">Betreff</label><input id="replySubject" name="reply_subject" value="Antwort" required>
<label for="replyMessage">Nachricht</label><textarea id="replyMessage" name="reply_message" required>Grüße aus WeConnect</textarea>
<?php require dirname(__DIR__,2).'/app/Views/system/improvement-reply-images.php'; ?>
<button type="submit">Antwort senden</button></form></html>
