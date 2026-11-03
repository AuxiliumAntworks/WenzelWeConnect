<?php
// Read-only post-upload check for Mandantenfreigaben A1-A3. No writes, no secrets in output.
$expected=
array (
  'app/Http/Controller/TenantAreaReleaseController.php' => '12990ae1b6fdc8cccd4eea27f6a92af288c4a0c741dfc86768aac34737b07b9c',
  'app/Http/TenantAreaBoundary.php' => '5814b8a68d8e1f94c0c11d723f2de01a0f38c8a6271d367a58cc6ec39a12fb6b',
  'app/Tenancy/TenantAreaReleases.php' => '75a1a8c654e83c677a6f5b6f80832ecb73f1ab962d2773028dc0ba021e0d4333',
  'app/Tenancy/TenantRequestContext.php' => 'd7a03213030fdd2dcaf2e894f0b9d9e06c327fb641bd39b1bfe46248f1717b46',
  'app/Views/tenancy/area-blocked.php' => '87845242fe07d48513c01c48cc15e0bc00076692e9debc7d99abed55cbee9f8e',
  'app/Views/tenancy/area-releases.php' => '91e93eed9cfa97294b6517584a746012e72580eed5775f5ca8b11c6fbec46672',
  'app/Admin/SettingsNavigationCatalog.php' => '446c847b95a31f962afa1bd8420ba9c89ebc351c99e283fb4bcbad8cd4ba09dc',
  'app/Http/Router.php' => '86e49fab7b32b1caf94679b1cf10e60d03b7a7bafcae33feef7c7769482ff6b0',
  'app/Http/routes.php' => '9a3b2a07f27aef87c200babc37ddf390aeae55bc2f9bb622a881cd7e513cf3b7',
  'app/Services/LoginBranding.php' => '3e2fc7d34ddb77ce827b8e45d2284b3268c1fa0dd53a625ecf57997f4907375e',
  'app/Services/TenderWriteService.php' => '3d380a7052dccd0c20872ae520e3385c86ff731c87debcb654e12b4b146c09f9',
  'app/Tenancy/OfferReadMode.php' => 'd469c6603c7cba19974305724be3208adc523febf46982fcb08080c9493b8ca0',
  'app/Tenancy/TenantDomain.php' => '8a4d3cd4b30ea45b77a39ba5f997144cd81fe6aed702df9f5e3744ac57aebc5c',
  'app/Tenancy/TenantLoginAccess.php' => '7ab4d387d065ceb54fb5d165b383039d66dab1825045a435d5e42048df3e07fa',
  'app/Tenancy/TenantTenderMode.php' => 'c4ff66b04f26513f8967333f25dc8cc52f2f40e61c658e8555bf46de2da65367',
  'app/Tenancy/TenantWorkspace.php' => '6d121cd50d93db617f8cd6268d6529a69a7a91d10fe36c8c55dd5fa820136436',
  'app/Views/tenancy/registry.php' => 'aa940bc651a66778fc68bcdb5b67e0ce14644b31406e0adca8b51df2d3a474f3',
  'public/admin/_direct_bootstrap.php' => 'ade5d6700abf04d3a948c232be8d3cc93698d362b7bada716024eb1863a1bb1c',
  'public/admin/bootstrap-test/index.php' => 'f1909f6465f74605ba3b4e404c648f0bf59e773af3cd97113bed647c4397ebc3',
  'public/index.php' => '0b73e09d912772d5b15f54f70c0751b1c8df64ecd793c02ac4fec8b9ce0f0838',
  'public/signatur/index.php' => '29bd525b3c288af96223537303e2a3063385218f74722a05139cc4937c632fb2',
);
$root=getcwd();
foreach($expected as $f=>$h){$a=is_file("$root/$f")?hash_file('sha256',"$root/$f"):null;echo ($a===$h?'gleich     ':($a===null?'FEHLT      ':'ABWEICHEND ')).$f."\n";}
$env=[];foreach(file($root.'/.env',FILE_IGNORE_NEW_LINES)?:[] as $l){if(preg_match('/^\s*(DB_[A-Z]+)\s*=\s*(.*)$/',$l,$m))$env[$m[1]]=trim($m[2]," \t\"'");}
$pdo=new PDO('mysql:host='.($env['DB_HOST']??'localhost').';port='.($env['DB_PORT']??'3306').';dbname='.($env['DB_DATABASE']??'').';charset=utf8mb4',$env['DB_USERNAME']??'',$env['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);unset($env);
$pdo->exec('SET SESSION TRANSACTION READ ONLY');$pdo->beginTransaction();
$q=function($sql)use($pdo){try{return $pdo->query($sql)->fetchAll();}catch(Throwable $e){return 'FEHLER: '.$e->getMessage();}};
$out=[
 'area_releases'=>$q('SELECT tenant_id,area,is_released,revision FROM tenant_area_releases ORDER BY tenant_id,area'),
 'area_audit'=>$q('SELECT tenant_id,area,actor_id,action,occurred_at FROM tenant_area_release_audit ORDER BY id'),
 'domains'=>$q('SELECT domain,tenant_id,is_exclusive,requires_workspace,login_branding FROM tenant_domains ORDER BY domain'),
 'tenants'=>$q('SELECT id,code,access_enabled,entry_domain FROM app_tenants ORDER BY id'),
 'workspace_releases'=>$q('SELECT tenant_id,is_ready FROM tenant_workspace_releases ORDER BY tenant_id'),
 'tenders_without_tenant'=>$q('SELECT COUNT(*) n FROM tenders WHERE tenant_id IS NULL'),
 'tender_196'=>$q('SELECT id,tenant_id,updated_at FROM tenders WHERE id=196'),
 'tender_196_audit'=>$q('SELECT tenant_id,tender_id,actor_id,operation,occurred_at FROM tenant_tender_write_audit WHERE tender_id=196'),
];
$pdo->rollBack();
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),"\n";
