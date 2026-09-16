<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
use App\Views\IntermodalTransportDiagramRenderer as Diagram;
use App\Services\IntermodalDiagramAssetService as Icons;
function diagramAssert(bool $value,string $message): void { if (!$value) { throw new RuntimeException($message); } }
function design_setting_value(string $key,string $default=''): string { return $GLOBALS['diagramTheme'][$key] ?? $default; }
function offer_setting_value(string $key,mixed $default=null): mixed { return $default; }
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec('CREATE TABLE branding_assets(asset_key TEXT PRIMARY KEY,file_path TEXT,is_active INTEGER)');
$relation=[
 'sender_stops'=>[['name'=>'Kundenadresse','street'=>'Industriestraße 12','zip'=>'8010','city'=>'Graz','country'=>'AT']],
 'recipient_stops'=>[['name'=>'Empfängeradresse','street'=>'Hauptstraße 24','zip'=>'1100','city'=>'Wien','country'=>'AT']],
 'from_terminal'=>['name'=>'CCG Werndorf','city'=>'Werndorf','country'=>'AT'],
 'to_terminal'=>['name'=>'Wiencont','street'=>'Hafenstraße','city'=>'Wien','country'=>'AT'],
];
$long=$relation;
$long['sender_stops'][0]['name']='Müller & Söhne Internationale Logistik- und Handelsgesellschaft mit beschränkter Haftung';
$long['sender_stops'][]=['name'=>'Weitere Ladestelle'];
$long['recipient_stops'][]=['name'=>'Letzte Entladestelle','street'=>'Donaudampfschifffahrtsgesellschaftsstraße 123','city'=>'Wien','country'=>'AT'];
$long['from_terminal']['name']='Güterverkehrszentrum Österreich Süd – Cargo Center Werndorf';
$html=Diagram::html([$relation,$long],App\Services\IntermodalDiagramPresentationService::data($pdo));
diagramAssert(substr_count($html,'class="intermodal-transport-diagram"')===2,'One diagram for each relation');
diagramAssert(substr_count($html,'alt="LKW"')===4 && substr_count($html,'alt="Lok"')===2,'Truck – train – truck on each relation');
diagramAssert(substr_count($html,'r="9"')===8,'Exactly four station circles on each relation');
diagramAssert(str_contains($html,'Müller &amp; Söhne') && str_contains($html,'Letzte Entladestelle') && str_contains($html,'weitere Beladestellen'),'Escaped names, last delivery and additional stops retained');
diagramAssert(!str_contains($html,'<script') && !str_contains($html,'leaflet') && !str_contains($html,'overpass'),'No scripts or routing');
$icons=Icons::icons($pdo);
diagramAssert($icons['truck']['path']===Icons::defaultPath('truck'),'Bundled default used');
$insert=$pdo->prepare('INSERT OR REPLACE INTO branding_assets VALUES(?,?,1)');
foreach (['https://example.invalid/icon.svg','../../../../etc/passwd','public/assets/pdf/intermodal/train.svg','storage/branding/absent.svg'] as $bad) {
 $insert->execute(['pdf_intermodal_truck_icon_asset',$bad]);
 diagramAssert(Icons::icons($pdo)['truck']['path']===Icons::defaultPath('truck'),'Invalid or non-branding path falls back safely');
}
$GLOBALS['diagramTheme']=['color_primary'=>'#123456','color_background_dark'=>'<script>'];
$themed=Diagram::html([$relation],App\Services\IntermodalDiagramPresentationService::data($pdo));
diagramAssert(str_contains($themed,'#123456') && !str_contains($themed,'<script>'),'Central colors used and invalid values rejected');
$GLOBALS['diagramTheme']=[];
$empty=Diagram::html([[]],App\Services\IntermodalDiagramPresentationService::data($pdo));diagramAssert(str_contains($empty,'Keine Adresse angegeben'),'Missing address is explicit');
$pdf=new \Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-intermodal-test','fontDir'=>[dirname(__DIR__).'/storage/fonts/montserrat'],'fontdata'=>['montserrat'=>['R'=>'Montserrat-Regular.ttf','B'=>'Montserrat-Bold.ttf']],'default_font'=>'montserrat','margin_left'=>15,'margin_right'=>15]);
$pdf->showImageErrors=true;
$pdf->WriteHTML('<h1>Intermodal – Transportablauf</h1><p>PDF-Prüfmuster · Beispieldaten</p>'.$html);
$bytes=$pdf->Output('','S');diagramAssert(str_starts_with($bytes,'%PDF-'),'Actual PDF renders with bundled SVG icons');
if (!empty($argv[1])) { file_put_contents($argv[1],$bytes); }
echo "intermodal transport diagram tests passed\n";
