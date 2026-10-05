<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';
require __DIR__.'/support/tenant_offer_pdf_list_fixture.php';
use App\Tenancy\TenantOfferPdfListIcon;
$listContent=json_encode(['blocks'=>[['type'=>'list','data'=>['items'=>['Synthetische Liste']]]]]);
$fixture=listIconTestFixture($stand,$listContent);extract($fixture,EXTR_PREFIX_ALL,'icon');
$service=new TenantOfferPdfListIcon();
$capture=static function(array $input)use($service,$icon_pdo,$icon_root):?array{$icon_pdo->beginTransaction();try{return $service->capture($icon_pdo,$input,$icon_root);}finally{$icon_pdo->rollBack();}};
$reject=static function(callable $call,string $message):void{try{$call();throw new RuntimeException($message);}catch(DomainException){}};
contactRoleAssert($stand['list_icon']['source']==='wenzel_main_icon','Active Wenzel image not captured');
$src=$service->source($stand);contactRoleAssert(str_starts_with($src,'data:image/svg+xml;base64,'),'List symbol is not frozen');
$before=$icon_pdo->queryCount;
$other['structure']=$stand['structure'];contactRoleAssert($capture($other)===null,'Other tenant inherited Wenzel image');
contactRoleAssert($icon_pdo->queryCount===$before,'Other tenant read global branding');
$other['list_icon']=$stand['list_icon'];$reject(fn()=>$service->source($other),'Foreign Wenzel symbol rendered');unset($other['list_icon']);
$other['design']['values']['color_primary']='#123456';
$html=(new App\Tenancy\TenantOfferPdfText())->render($listContent,$other);
contactRoleAssert(!str_contains($html,'<img')&&str_contains($html,'color:#123456'),'Other tenant lost own bullet color');
$none=$stand;$none['structure']=['blocks'=>[['content'=>'Plain text']]];
$before=$icon_pdo->queryCount;contactRoleAssert($capture($none)===null&&$before===$icon_pdo->queryCount,'Unneeded image dependency introduced');
$post=$none;$post['structure']['blocks'][0]['data_json']=json_encode(['post_content'=>$listContent]);contactRoleAssert($capture($post)===$stand['list_icon'],'Post-content symbol not captured');
foreach(['ordered','checklist','nested','empty'] as $type){
 $doc=['blocks'=>[['type'=>$type==='checklist'?'checklist':'list','data'=>['style'=>$type==='ordered'?'ordered':'unordered','items'=>$type==='empty'?[]:[['content'=>'Parent','items'=>['Child']]]]]]];
 contactRoleAssert(TenantOfferPdfListIcon::needed(json_encode($doc))===in_array($type,['checklist','nested'],true),'List detection mismatch: '.$type);
}
$icon_pdo->exec('UPDATE branding_assets SET is_active=0');
$fallback=$capture($stand);contactRoleAssert($fallback['source']==='wenzel_public_logo','Inactive main icon did not use existing public logo fallback');
$icon_pdo->exec('DELETE FROM branding_assets');contactRoleAssert($capture($stand)===$fallback,'No active record fallback differs');
$icon_pdo->exec("INSERT INTO branding_assets VALUES('main_icon','".$icon_path."',1)");
file_put_contents($icon_root.'/'.$icon_path,str_replace('#82bc21','#235789',$icon_raw));
contactRoleAssert($capture($stand)['sha256']!==$stand['list_icon']['sha256']&&$service->source($stand)===$src,'Live file drift changed captured image');
$before=$icon_pdo->queryCount;$service->source($stand);contactRoleAssert($before===$icon_pdo->queryCount,'Renderer queried live branding');
$bad=$stand;$bad['list_icon']['tenant_id']=9;$reject(fn()=>$service->source($bad),'Foreign tenant ID accepted');
$bad=$stand;unset($bad['list_icon']);$reject(fn()=>$service->source($bad),'Missing capture accepted');
$bad=$stand;$bad['list_icon']['sha256']=str_repeat('0',64);$reject(fn()=>$service->source($bad),'Damaged image accepted');
$bad=$stand;$bad['list_icon']['mime_type']='text/plain';$reject(fn()=>$service->source($bad),'Non-image accepted');
$q=$icon_pdo->prepare('UPDATE branding_assets SET file_path=?');
foreach(['storage/branding/logos/missing.svg','storage/contacts/photo/test.svg','storage/branding/../other.svg','https://example.test/icon.svg',''] as $path){$q->execute([$path]);$reject(fn()=>$capture($stand),'Invalid/missing registered asset used a silent fallback');}
symlink($icon_root.'/'.$icon_path,$icon_root.'/storage/branding/logos/link.svg');$q->execute(['storage/branding/logos/link.svg']);$reject(fn()=>$capture($stand),'Symlink accepted');
$q->execute([$icon_path]);file_put_contents($icon_root.'/'.$icon_path,'<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><image href="https://example.test/image.png"/></svg>');
$reject(fn()=>$capture($stand),'External SVG image accepted');
file_put_contents($icon_root.'/'.$icon_path,'not an svg');$reject(fn()=>$capture($stand),'Corrupt SVG accepted');
// Raster MIME, dimensions and content hash are validated on capture and render.
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aZ1cAAAAASUVORK5CYII=');
$pngPath='storage/branding/logos/test.png';file_put_contents($icon_root.'/'.$pngPath,$png);$q->execute([$pngPath]);
try{$raster=$stand;$raster['list_icon']=$capture($stand);contactRoleAssert(str_starts_with($service->source($raster),'data:image/png;base64,'),'Valid PNG rejected');file_put_contents($icon_root.'/'.$pngPath,$icon_raw);$reject(fn()=>$capture($stand),'MIME mismatch accepted');}finally{unlink($icon_root.'/'.$pngPath);}
// Wenzel authorization is independently checked in the same transaction.
$q->execute([$icon_path]);file_put_contents($icon_root.'/'.$icon_path,$icon_raw);$icon_pdo->exec("UPDATE app_tenants SET code='other' WHERE id=7");
$reject(fn()=>$capture($stand),'Forged Wenzel settings source accepted');
echo "PASS list image: Wenzel-only source/fallback, frozen bytes, own tenant color, no live renderer reads, main/post/nested/checklist detection, path/symlink/MIME/hash/SVG guards.\n";
