<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Services/NewsContentService.php';
use App\Services\NewsContentService as C;
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
foreach([
 '<script>alert(1)</script><p onclick="bad()">Gut</p>',
 '<svg><foreignObject><p onmouseover="bad()">bad</p></foreignObject></svg><p>Gut</p>',
 '<img src="https://tracking.invalid/x"><iframe src="javascript:bad()"></iframe><p>Gut</p>',
 '<a href="java&#x73;cript:alert(1)">Gut</a>',
 '<a href="/\\evil.invalid">Gut</a>',
 '<math><mtext><table><mglyph><style><!--</style><img title="--><img src=1 onerror=bad()>">',
] as $input){$out=C::clean($input,[]);check(!preg_match('/<(script|svg|math|iframe|img|style)|onerror|onclick|onmouseover|javascript:|evil.invalid/i',$out),'Unsafe HTML: '.$out);check(C::clean($out,[])===$out,'Sanitizer idempotence');}
check(C::clean('<p>ÄÖ € <strong>fett</strong><br><a href="https://example.test/a?x=1&amp;y=2">Link</a></p>',[])==='<p>ÄÖ € <strong>fett</strong><br><a href="https://example.test/a?x=1&amp;y=2" rel="noopener noreferrer">Link</a></p>','Format and safe links');
check(C::imageIds("<img data-news-image-id='7'><img data-news-image-id=8>")===[7,8],'HTML image parsing');
check(!C::hasContent(C::clean('<p>&nbsp;<br></p>',[])),'Empty content');
check(C::hasContent(C::clean('<img data-news-image-id="7">',[7])),'Image-only news');
$row=['title'=>'<script>x</script>','author_name'=>'A & B','body_html'=>'<p>{news.title} {news.author} {news.date} {news.time}</p>','news_at'=>'2026-10-12 12:34:00'];$out=C::render($row,[]);check(str_contains($out,'&lt;script&gt;')&&str_contains($out,'A &amp; B')&&str_contains($out,'12.10.2026 12:34'),'Escaped variables');
echo "PASS: HTML5 allowlist, malformed markup, links, authorized images, empty text, escaped variables\n";
