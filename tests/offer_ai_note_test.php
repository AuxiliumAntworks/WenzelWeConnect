<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{OfferAiNoteService as Notes,OfferFormValidationException};
function aiNoteCheck(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function aiNoteFails(callable $call,string $code): void {try{$call();}catch(OfferFormValidationException $e){aiNoteCheck($e->errorCode===$code,'Unexpected validation');return;}throw new LogicException('Expected validation failure');}
$pdo=new PDO('sqlite::memory:');$pdo->exec('CREATE TABLE offers(id INT,internal_note TEXT)');
aiNoteCheck(Notes::fromPost($pdo,[])===null,'Absent field must preserve existing value');
aiNoteFails(fn()=>Notes::fromPost($pdo,['ai_assistant_note'=>'Analyse']),'ai_note_schema');
$pdo->exec('ALTER TABLE offers ADD COLUMN ai_assistant_note TEXT');
aiNoteCheck(Notes::fromPost($pdo,['ai_assistant_note'=>"  Analyse\nDetails  "])==="Analyse\nDetails",'Plain multiline text changed');
aiNoteCheck(Notes::fromPost($pdo,['ai_assistant_note'=>''])==='','Explicit clearing must remain possible');
foreach([[],str_repeat('ä',100001),"bad\0input","\xff"] as $value)aiNoteFails(fn()=>Notes::fromPost($pdo,['ai_assistant_note'=>$value]),'ai_note_invalid');
$legacy=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'KI-Auswertung der Kundenanfrage<br>Ursprungsmail<br>Fiktiver Text']]]])."\nAngebotsvorlage: Standard Spot (#2)";
aiNoteCheck(str_contains(Notes::legacyCopy($legacy),'Fiktiver Text')&&!str_contains(Notes::legacyCopy($legacy),'"blocks"'),'Legacy copy is not readable');
aiNoteCheck(Notes::legacyCopy('Operative interne Anweisung')==='','Ordinary internal note classified as AI');
$o=['ai_assistant_note'=>'<script>alert(1)</script> & Analyse'];
ob_start();require __DIR__.'/../app/Views/offers/ai-note-display.php';$display=ob_get_clean();
aiNoteCheck(str_contains($display,'&lt;script&gt;')&&!str_contains($display,'<script>')&&!str_contains($display,'uk-modal'),'AI output unsafe or opens internal modal');
$offer=['ai_assistant_note'=>'Analyse','internal_note'=>$legacy];
ob_start();require __DIR__.'/../app/Views/offers/ai-note-field.php';$field=ob_get_clean();
aiNoteCheck(str_contains($field,'name="ai_assistant_note"')&&str_contains($field,'data-editorjs="off"'),'Separate plaintext field missing');
aiNoteCheck(str_contains($field,'data-offer-ai-copy disabled'),'Copy may overwrite existing AI edits');
echo "Offer AI note: separate plaintext, schema/size validation, absent-versus-empty updates, conservative legacy copy and safe non-modal rendering passed.\n";
