<?php
declare(strict_types=1);
require __DIR__.'/support/offer_comment_bootstrap.php';
use App\Services\OfferCommentService as C;
use App\Views\OfferCommentRenderer as R;

foreach ([null,'','   ',"\n",'{"time":1788700524292,"blocks":[],"version":"2.31.6"}'] as $empty) {
    commentSame('',C::plainText($empty),'Empty text and empty editor document.');
    commentSame('<em>Leer</em>',R::contentHtml($empty,'<em>Leer</em>'),'Empty placeholder.');
}
commentSame("Größe & Süd\nStraße",C::plainText(' Größe &amp; Süd<br />Straße '),'HTML fallback preserves line breaks without added indentation.');
commentSame("Größe\n\nSüd",C::normalizeForStorage("Größe \t\n\n\n\nSüd"),'Historical storage whitespace.');
$editor=json_encode(['blocks'=>[
    ['type'=>'paragraph','data'=>['text'=>'Größe &amp; Süd<br><b>Österreich</b>']],
    ['type'=>'list','data'=>['style'=>'unordered','items'=>[['content'=>'Straße','items'=>[['content'=>'Lager']]]]]],
]],JSON_UNESCAPED_UNICODE);
commentSame("Größe & Süd\nÖsterreich\n\n• Straße\n  • Lager",C::plainText($editor),'Editor paragraphs and nested list survive normalization.');
$html=R::contentHtml($editor);
commentSame(true,str_contains($html,'<b>Österreich</b>') && str_contains($html,'Größe &amp; Süd'),'Safe rich formatting and umlauts preserved.');
$unsafe=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b onclick="bad()">Text</b><img src=x onerror=bad()>']]]]);
$html=R::contentHtml($unsafe);
commentSame(false,str_contains($html,'onclick') || str_contains($html,'onerror') || str_contains($html,'<img'),'Unsafe editor markup removed.');
commentSame('<div class="w-editor-content">&lt;script&gt;unsafe&lt;/script&gt;</div>',R::contentHtml('&lt;script&gt;unsafe&lt;/script&gt;'),'Encoded markup stays escaped in display.');
commentSame('unsafe',C::normalizeForStorage(C::normalizeForStorage('&lt;script&gt;unsafe&lt;/script&gt;')),'Existing HTTP + storage normalization is intentionally preserved.');
commentSame('<div class="w-editor-content">Erste<br />'."\n".'Zweite</div>',R::contentHtml("Erste\nZweite"),'Plain text emits one line break.');
echo "offer comment text test passed\n";
