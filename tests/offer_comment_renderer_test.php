<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Views/ViewRenderer.php';
require_once dirname(__DIR__).'/app/Views/OfferCommentRenderer.php';
require __DIR__.'/support/offer_comment_bootstrap.php';
use App\Views\OfferCommentRenderer as R;

$pdo=commentFixture();$pdo->failure='';
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$notes=[['note_text'=>"Größe & Süd\nStraße",'user_name'=>'Müller <script>bad()</script>','created_at'=>'2026-09-06 12:34:56'],['note_text'=>'{"blocks":[]}','user_name'=>'','created_at'=>'0000-00-00 00:00:00']];
$leads=[['id'=>17,'description'=>'{"blocks":[{"type":"paragraph","data":{"text":"<b>Österreich</b><img src=x onerror=bad()>"}}]}','user_name'=>'Lead-Benutzer','created_at'=>'unbekannt','status_label'=>'Offen & Rückfrage']];
$queries=$pdo->queries;
$csrf='<input type="hidden" name="_csrf" value="fixed-token">';
$html=R::render(11,$notes,$leads,$csrf);
commentSame($queries,$pdo->queries,'Renderer performs no database operations.');
commentSame(true,str_contains($html,'Größe &amp; Süd') && str_contains($html,'<b>Österreich</b>'),'Plain and rich content render with umlauts.');
commentSame(false,str_contains($html,'<script>bad()') || str_contains($html,'onerror=bad()') || str_contains($html,'"blocks"'),'No unsafe markup or raw editor JSON.');
commentSame(true,str_contains($html,'Benutzer unbekannt') && str_contains($html,'Kein Notiztext gespeichert.'),'Empty user and text placeholders.');
commentSame(true,str_contains($html,'06.09.2026 12:34') && str_contains($html,'unbekannt'),'Date formatting and invalid-date fallback.');
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);$xpath=new DOMXPath($dom);
commentSame(2,$xpath->query('//article[contains(@class,"wc-offer-comment--note")]')->length,'Two distinct note cards.');
commentSame(1,$xpath->query('//article[contains(@class,"wc-offer-comment--lead")]')->length,'One distinct lead card.');
commentSame('Offen & Rückfrage',$xpath->query('//span[contains(@class,"wc-badge--info")]')->item(0)->textContent,'Prepared status label remains escaped and readable.');
foreach(['offerNoteSubmitButton'=>'/system/offers/note-create/','offerCommentSubmitButton'=>'/system/offers/comment-create/'] as $button=>$action) {
    commentSame($action,$xpath->query('//button[@id="'.$button.'"]')->item(0)->getAttribute('formaction'),'Correct form action.');
}
commentSame('off',$xpath->query('//textarea[@name="comment_text"]')->item(0)->getAttribute('data-editorjs'),'Comment input remains plain text.');
commentSame('fixed-token',$xpath->query('//input[@name="_csrf"]')->item(0)->getAttribute('value'),'CSRF supplied by request boundary.');
commentSame('11',$xpath->query('//input[@name="offer_id"]')->item(0)->getAttribute('value'),'Offer ID supplied to form.');
commentSame(1,$xpath->query('//a[@href="/system/leads/show?id=17"]')->length,'Correct lead link.');
$empty=R::render(11,[],[],$csrf);
commentSame(true,str_contains($empty,'Noch keine Kommentare oder Notizen'),'Empty history displayed.');
$readOnly=R::render(11,$notes,$leads,$csrf,false,false);
commentSame(false,str_contains($readOnly,'offerCommentCreateForm') || str_contains($readOnly,'Als Notiz speichern')
    || str_contains($readOnly,'Als Lead-Kommentar speichern'),'Read-only history exposed a composer.');
commentSame(true,str_contains($readOnly,'Größe &amp; Süd') && str_contains($readOnly,'Österreich'),
    'Read-only history lost visible content.');
$noteOnly=R::render(11,[],[],$csrf,true,false);
$noteDom=new DOMDocument();@$noteDom->loadHTML('<?xml encoding="utf-8" ?>'.$noteOnly);$noteXpath=new DOMXPath($noteDom);
commentSame(true,$noteXpath->query('//button[@id="offerNoteSubmitButton"]')->length===1
    && $noteXpath->query('//button[@id="offerCommentSubmitButton"]')->length===0,
    'Note-only permission showed the lead write action.');
$leadOnly=R::render(11,[],[],$csrf,false,true);
$leadDom=new DOMDocument();@$leadDom->loadHTML('<?xml encoding="utf-8" ?>'.$leadOnly);$leadXpath=new DOMXPath($leadDom);
commentSame(true,$leadXpath->query('//button[@id="offerNoteSubmitButton"]')->length===0
    && $leadXpath->query('//button[@id="offerCommentSubmitButton"]')->length===1,
    'Lead-only permission showed the note write action.');
echo "offer comment renderer test passed\n";
