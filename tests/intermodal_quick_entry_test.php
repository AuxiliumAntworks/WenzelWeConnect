<?php
declare(strict_types=1);
require __DIR__.'/intermodal_fixed_connections_test.php';
use App\Services\IntermodalQuickEntryService as Quick;
use App\Services\IntermodalBlockService as QuickBlock;
use App\Services\IntermodalRenderer as QuickRenderer;

// No rail tables exist in this database: terminal-only saves must still succeed.
$quickPdo=new PDO('sqlite::memory:');$quickPdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$quickPdo->exec('CREATE TABLE offer_intermodal_terminals(id INTEGER PRIMARY KEY,name TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,is_active INTEGER)');
$quickPdo->exec("INSERT INTO offer_intermodal_terminals VALUES(1,'Wels','','','','AT',1),(2,'Wiencont','','','','AT',1),(3,'Archiviert','','','','AT',0)");
$relation=['quantity'=>'2','trailer'=>'Megatrailer Ö','price'=>'1.250,50','loading_type'=>'rear','adr'=>'1',
    'sender_stops'=>[['name'=>'Müller','street'=>'Straße 1','zip'=>'01234','city'=>'Graz','country'=>'AT']],
    'recipient_stops'=>[['name'=>'Empfänger','city'=>'Wien','country'=>'AT']],
    'from_terminal_id'=>2,'to_terminal_id'=>1];
$post=['intermodal_ftl_quick_present'=>1,'spot_request_ftl_relations'=>[$relation,$relation+['description'=>'Zweite Relation']]];
$catalog=Quick::terminals($quickPdo);
$standard=\App\Services\SpotPriceRequestRenderer::ftlRelationHtml('0',$relation);
$extended=\App\Services\SpotPriceRequestRenderer::ftlRelationHtml('0',$relation,true,$catalog);
$extension=(new \App\Views\ViewRenderer())->render('intermodal/terminal-fields',['base'=>'spot_request_ftl_relations[0]','relation'=>$relation,'terminals'=>$catalog]);
must(str_replace($extension,'',$extended)===$standard,'Intermodal reuses the complete FTL markup with only two terminal fields added');
$saved=(new QuickBlock())->saveData($quickPdo,$data,$post,fn()=>throw new RuntimeException('No geocoding allowed'));
must(count($saved['ftl_relations'])===2,'All FTL relations persisted');
must($saved['ftl_relations'][0]['from_terminal']['name']==='Wiencont','Terminal can be selected without coordinates or rail connection');
must($saved['rail_connection']===$data['rail_connection'],'Historic rail geometry preserved unchanged');
must($saved['ftl_relations'][0]['sender_stops'][0]['zip']==='01234','FTL address data retained');
$html=QuickRenderer::pdfHtml($saved);
// Seit 05.11.2026: Einzelpreise je Preisvariante, kein Gesamtpreis (Anzahl × Preis) mehr im Intermodal-PDF.
$flatHtml=trim(preg_replace('/\s+/u',' ',str_replace("\u{00A0}",' ',html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8'))));
must(str_contains($html,'€ 1.250,50') && !str_contains($flatHtml,'Wiencont → Wels') && !str_contains($html,'5.002,00'),'FTL prices rendered, Direkt ohne Terminalkopf (Nutzerauftrag 26.11.2026)');
must(!str_contains($html,'Bahnverbindung:') && !str_contains($html,'Kartendaten'),'No rail/map output or dependency in quick mode');
$invalid=$post;$invalid['spot_request_ftl_relations'][0]['to_terminal_id']=2;
rejects(fn()=>(new QuickBlock())->saveData($quickPdo,$saved,$invalid),'unterschiedliche');
$invalid=$post;$invalid['spot_request_ftl_relations'][0]['to_terminal_id']=3;
rejects(fn()=>(new QuickBlock())->saveData($quickPdo,$saved,$invalid),'nicht mehr verfügbar');
$quickPdo->exec('UPDATE offer_intermodal_terminals SET is_active=0 WHERE id=2');
$again=(new QuickBlock())->saveData($quickPdo,$saved,$post);
must($again['ftl_relations'][0]['from_terminal']['name']==='Wiencont','Existing archived assignment remains savable');
must(Quick::formData($saved,$invalid)['ftl_relations'][0]['to_terminal_id']==='3','Validation redisplays submitted values');
$plain=QuickRenderer::plain($saved);must(str_contains($plain,'Wiencont') && !str_contains($plain,'Bahnverbindung:'),'Text output uses terminal selections only');
echo "intermodal quick entry tests passed\n";
