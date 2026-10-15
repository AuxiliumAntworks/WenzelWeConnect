<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\EditorVariableTokenService as Tokens;
$checks=0;
$assert=static function(string $source,string $expected)use(&$checks):void{
 if(Tokens::joinFormattingRuns($source)!==$expected)throw new RuntimeException('Unexpected normalization: '.$source);
 $checks++;
};
foreach(['small','b','strong','em','i','u','s','strike'] as $tag)foreach(['{','{{'] as $open){
 $close=str_repeat('}',strlen($open));
 $assert('<'.$tag.'>'.$open.'mandant_innen</'.$tag.'><'.$tag.'>dienst_email'.$close.'</'.$tag.'>', '<'.$tag.'>'.$open.'mandant_innendienst_email'.$close.'</'.$tag.'>');
}
foreach([
 '<small>Text</small><small> bleibt</small>',
 '<small>{mandant_innen</small><b>dienst_email}</b>',
 '<small>{mandant_innen</small> <small>dienst_email}</small>',
 '<small>{mandant_innen<br>dienst_email}</small>',
 '<p>{mandant_innen</p><p>dienst_email}</p>',
 '<small>{mandant_innen</small><small class="other">dienst_email}</small>',
 '<span title="{mandant_innen</small><small>dienst_email}">Text</span>',
 "<span title='{mandant_innen</small><small>dienst_email}'>Text</span>",
 '<!-- {mandant_innen</small><small>dienst_email} -->',
 '{mandant_innen<script>evil</script>dienst_email}',
 '{mandant_innen</small><small>dienst_email}}',
 '{{mandant_innen</small><small>dienst_email}',
] as $unchanged)$assert($unchanged,$unchanged);
$assert('<small>{{mandant_in</small><small>nen</small><small>dienst_email}}</small>','<small>{{mandant_innendienst_email}}</small>');
echo "Editor variable tokens: $checks cases, identical typography, braces, attributes and markup boundaries passed.\n";
