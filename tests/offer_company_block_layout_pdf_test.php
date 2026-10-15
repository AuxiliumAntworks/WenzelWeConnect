<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

use App\Views\OfferContactRenderer;
use App\Views\OfferPdfDocumentRenderer;

$out = getenv('WECONNECT_COMPANY_LAYOUT_OUTPUT');
if (!$out) throw new RuntimeException('Isolated PDF output directory required.');
if (!is_dir($out)) mkdir($out, 0700, true);
$central = ['company_name'=>'Wenzel Logistics GmbH','street'=>'Am Terminal 5A','zip'=>'8402','city'=>'Werndorf','country'=>'AT',
    'phone'=>'+43 3136 60 60 - 0','email'=>'office@wenzel-logistics.com','website'=>'https://wenzel-logistics.com',
    'uid'=>'ATU 46153102','company_register'=>'FN 169060v','court'=>'LG für ZRS Graz','legal_notes'=>'',
    'certifications'=>"ISO 9001:2015\nAEO-Bewilligung\nGLA Golden Membership"];
$branches = [
    ['name'=>'Logistikstandort Premstätten','street'=>'Ziegelstraße 1','zip'=>'8141','city'=>'Premstätten','country'=>'AT'],
    ['name'=>'Logistikstandort Peggau','street'=>'Wilhelm Jentsch-Straße 14','zip'=>'8120','city'=>'Peggau','country'=>'AT'],
    ['name'=>'Logistikstandort St. Michael','street'=>'Kärntnerstraße 6','zip'=>'8770','city'=>'St. Michael','country'=>'AT'],
];
$cases = ['standard'=>[$central,$branches,10,0], 'page-end'=>[$central,$branches,10,175],
    'empty'=>[['company_name'=>'Beispiel GmbH'],[],10,0], 'large-font'=>[$central,$branches,12,0]];
$long = $central;
$long['company_name']='Beispiel & Partner Internationale Transport- und Lagerlogistik Gesellschaft mbH';
$long['street']='Lange Musterstraße 123, Gebäude Nord, Eingang 4';
$long['email']='internationale.transportkoordination@example.invalid';
$long['website']='https://www.beispiel-internationale-transportlogistik.invalid/kontakt';
$long['legal_notes']='Weitere rechtliche Angaben mit <script>Text</script> & Sonderzeichen.';
$long['certifications']="ISO 9001:2015\nZertifizierung für internationale Lieferketten und temperaturgeführte Transporte";
$longBranches=$branches;
$longBranches[0]['name']='Internationaler Logistikstandort Premstätten und regionale Transportkoordination';
$longBranches[0]['email']='standort.koordination@example.invalid';
$longBranches[0]['phone']='+43 000 00 00-123';
$cases['long']=[$long,$longBranches,10,0];
$many=[];
for($i=1;$i<=24;$i++) $many[]=['name'=>sprintf('Standort %02d',$i),'street'=>'Musterstraße '.$i,'zip'=>'1010','city'=>'Wien','country'=>'AT'];
$cases['many']=[$central,$many,10,0];
$cases['group-many']=[$central,$many,10,0];
$cases['group-page-end']=[$central,$branches,10,175];
$notes=$central;$notes['legal_notes']=str_repeat('Langer rechtlicher Hinweis bleibt vollständig erhalten. ',60);$notes['certifications']=str_repeat("Zertifikat für internationale Transporte\n",35);
$cases['long-notes']=[$notes,$branches,10,0];
file_put_contents($out.'/cases.json', json_encode($cases, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
$baseline=getenv('WECONNECT_COMPANY_LAYOUT_BASELINE');
foreach ($cases as $name=>[$c,$b,$size,$offset]) {
    $data=['central'=>$c,'branches'=>$b,'baseFontSize'=>$size]; $saved=$data;
    $html=OfferContactRenderer::companyPdfHtml($data);
    if($baseline){$central=$c;$branches=$b;$baseFont=$size.'pt';ob_start();require $baseline;$html=ob_get_clean();}
    if($saved!==$data)throw new RuntimeException('Renderer mutated data');
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    if($dom->getElementsByTagName('script')->length)throw new RuntimeException('Unescaped company value');
    if($name==='empty' && (str_contains($html,'Rechtliches')||str_contains($html,'Telefon')||str_contains($html,'Zertifizierungen')))throw new RuntimeException('Empty groups printed');
    if(!$baseline && $name==='standard' && $dom->getElementsByTagName('b')->length!==4)throw new RuntimeException('Missing company/branch hierarchy');
    $settings=['font_family'=>'Helvetica','font_size_base'=>$size,'font_size_heading'=>13,'margin_left'=>20,'margin_right'=>20,'margin_top'=>20,'margin_bottom'=>20];
    $pdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','default_font'=>'Helvetica','default_font_size'=>$size,'margin_left'=>20,'margin_right'=>20,'margin_top'=>20,'margin_bottom'=>20,'simpleTables'=>true,'packTableData'=>false,'useSubstitutions'=>false]);
    $pdf->shrink_tables_to_fit=1;$pdf->use_kwt=false;
    $pdf->WriteHTML(OfferPdfDocumentRenderer::styles($settings),Mpdf\HTMLParserMode::HEADER_CSS);
    $pdf->SetHTMLFooter('<div style="font-size:8pt">Synthetische Layoutprüfung <span style="float:right">{PAGENO}</span></div>');
    if($offset)$pdf->WriteHTML('<div style="height:'.$offset.'mm">Vorheriger Inhalt</div>');
    $body = str_starts_with($name, 'group-')
        ? (new App\Views\ViewRenderer())->render('offers/contact/group-pdf', ['renderedSections'=>[['title'=>'2.3 Unternehmen','html'=>$html]]])
        : '<h3 style="margin:0 0 3mm">2.3 Unternehmen</h3>'.$html;
    $pdf->WriteHTML($body.'<p>Nachfolgender Inhalt</p>');
    $pdf->Output($out.'/'.$name.'.pdf','F');
    file_put_contents($out.'/'.$name.'.html',$html);
}
echo "PASS: full/empty/long/large-font/page-end/multiple-page fixtures, escaped content, unchanged input.\n";
