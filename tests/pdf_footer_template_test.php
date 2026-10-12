<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\PdfFooterTemplateService as Footer;
function footerAssert(bool $test,string $message):void{if(!$test)throw new RuntimeException($message);}
$word=str_repeat('W',200);
footerAssert(!str_contains(Footer::normalize(Footer::editorValue($word)),"\u{200B}"),'Wrapping changed stored text');
footerAssert(Footer::plain(Footer::editorValue($word))===$word,'Wrapping changed plain text');
$tokens=['{{offer_number}}'=>'AN-TEST','{{customer_name}}'=>'Muster <b> & Partner','{offer_date}'=>'09.10.2026'];
$legacy="Netto<br>{{offer_number}} / {{customer_name}}\n{offer_date}";
$editor=Footer::editorValue($legacy);
footerAssert(Footer::html($legacy,$tokens)===Footer::html($editor,$tokens),'Legacy/editor parity lost');
footerAssert(Footer::plain($editor,$tokens)==="Netto\nAN-TEST / Muster <b> & Partner\n09.10.2026",'Plain footer damaged tokens or newlines');
$rich=json_encode(['blocks'=>[
 ['type'=>'paragraph','data'=>['text'=>'<b>Netto</b><br><small>{{customer_name}}</small>']],
 ['type'=>'list','data'=>['style'=>'ordered','items'=>[['content'=>'{{offer_number}}','items'=>[['content'=>'Zweite Ebene']]]]]],
 ['type'=>'paragraph','data'=>['text'=>'<img src="https://bad.test/image" onerror="alert(1)"><script>bad()</script><a href="javascript:alert(1)">Text</a>']],
]]);
$clean=Footer::normalize($rich);$html=Footer::html($clean,$tokens);
footerAssert(str_contains($html,'<b>Netto</b><br><small>Muster &lt;b&gt; &amp; Partner</small>'),'Formatting or escaping lost');
footerAssert(!str_contains($html,'bad')&&!str_contains($html,'javascript')&&!str_contains($html,'<img'),'Active content survived');
footerAssert(str_contains($html,'1. AN-TEST')&&str_contains($html,'Zweite Ebene'),'Lists lost');
footerAssert(Footer::plain('{"blocks":[]}')==='','Explicit empty footer lost');
foreach([str_repeat('x',3001),json_encode(['blocks'=>[['type'=>'image','data'=>[]]]]),json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>['invalid']]]]])] as $invalid){
 try{Footer::normalize($invalid);throw new RuntimeException('Invalid footer accepted');}catch(InvalidArgumentException){}
 footerAssert(is_array(json_decode(Footer::editorValue($invalid),true)),'Rejected input cannot be redisplayed');
}
$stand=['tenant_id'=>2,'offer_id'=>7,'content'=>['offer'=>['id'=>7,'tenant_id'=>2,'customer_id'=>9,'offer_number'=>'AN-TEST','offer_date'=>'2026-10-09']],
 'design'=>['tenant_id'=>2,'values'=>App\Tenancy\TenantDesignCatalog::defaults()], 'parties'=>['recipient'=>['id'=>9,'name'=>'Muster <b> & Partner']],
 'pdf_settings'=>['tenant_id'=>2,'source'=>'tenant_design','footer_template'=>$editor]];
$layout=(new App\Tenancy\TenantOfferPdfLayout())->build($stand);
footerAssert(str_contains($layout['footer_html'],'Netto<br>AN-TEST / Muster &lt;b&gt; &amp; Partner<br>09.10.2026'),'Captured rich footer not rendered');
$historical=$stand;unset($historical['pdf_settings']);$historical['design']['values']['pdf_footer_left_template']='Alt<br>{offer_number}';
footerAssert(str_contains((new App\Tenancy\TenantOfferPdfLayout())->build($historical)['footer_html'],'Alt&lt;br&gt;AN-TEST'),'Historical footer reinterpreted');
echo "PASS: legacy/editor parity, multiline, formatting, tokens, empty values, validation, injection and captured layout\n";
