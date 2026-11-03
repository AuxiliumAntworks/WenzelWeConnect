<?php
// Read-only: compares server files with the local baseline (cc1759be) before upload. No writes.
$expected=[
  'app/Admin/SettingsNavigationCatalog.php'=>'e867cd814b4c7ff76d475017798a3260c232b1b2270e9bfe52159842829d3809',
  'app/Http/Router.php'=>'bb9f422e1a8c8fc3ad35410193220b663e2243266a71c26fd0cede6ba0363989',
  'app/Http/routes.php'=>'a1bacf533197e394f83b3e118e5d1d51e24434b78719aa4e3994da6aaf8fe710',
  'app/Services/LoginBranding.php'=>'057031fd88c8c5f3d2e605807d85116a0091c7a874ead0dad02922ff02bb49b9',
  'app/Services/TenderWriteService.php'=>'8e3d7d8ba66172310235a698f09e874a0d07191f4316891c2eb87778ca4f7a8c',
  'app/Tenancy/OfferReadMode.php'=>'b15d317a2e8c95919cd339d3c980375ca3b73e014d9a0a88b14d370e7e2710f4',
  'app/Tenancy/TenantDomain.php'=>'56e47bea2c4de3f72c4d42bb8b4f280c18eb5ce7c16af64443175d48fca8d8b4',
  'app/Tenancy/TenantLoginAccess.php'=>'6ec074d9b12b17230355aea1dc8da76b4d19a5d10739032ef36e29f2eb0b2ae4',
  'app/Tenancy/TenantTenderMode.php'=>'cbfac4ade12c5bd51a85f084b4810bb833abae517a451279b07c09ffb0624a32',
  'app/Tenancy/TenantWorkspace.php'=>'8feac5930046d3494d5fe23bbc77b01a783691c0eac23f7742d635ee63868cf3',
  'app/Views/tenancy/registry.php'=>'4d45df4e56c3791fccba2cdc19cc8f4b5f6a947334d82219a0a4649e13b90f66',
  'public/admin/_direct_bootstrap.php'=>'f98a2de2da118f1fa26c14b049aa6b8dcaac3600f3d78e0c7a07a529496c0757',
  'public/admin/bootstrap-test/index.php'=>'0486bc49f542020298b1a21725bafa141e19ae2389f041adff9cee22b237dbf8',
  'public/index.php'=>'68350970e926ff11ddc2903adf4ab5d43765730a0e580d62a72f30f5da95391a',
  'public/signatur/index.php'=>'7a36a27add54e86d8c3493a1ec5e7a485be8e2159548bcc2a2071abdb0cd0a4e',
  '_database/migrations/477_tenant_area_releases.sql'=>null,
  '_database/migrations/478_tenant_domains.sql'=>null,
  'app/Http/Controller/TenantAreaReleaseController.php'=>null,
  'app/Http/TenantAreaBoundary.php'=>null,
  'app/Tenancy/TenantAreaReleases.php'=>null,
  'app/Tenancy/TenantRequestContext.php'=>null,
  'app/Views/tenancy/area-blocked.php'=>null,
  'app/Views/tenancy/area-releases.php'=>null,
];
$root=getcwd();$out=[];
foreach($expected as $f=>$hash){$p=$root.'/'.$f;$actual=is_file($p)?hash_file('sha256',$p):null;
 $out[]=($hash===null?($actual===null?'fehlt wie erwartet ':'VORHANDEN (neu?)   '):($actual===$hash?'gleich             ':'ABWEICHEND         ')).$f;}
echo implode("\n",$out),"\n";
