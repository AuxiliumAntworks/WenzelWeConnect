<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$customerLeads=[['id'=>1,'subject'=>'<script>alert(1)</script>','status_code'=>'open','activity_at'=>'2026-09-21 12:00:00']];
$offerContext=['tenant'=>1];
$customerLeadCount=101;$leadStatusLabels=['open'=>'Offen'];
ob_start();require dirname(__DIR__).'/app/Views/customers/tenant-leads.php';$html=ob_get_clean();
if(getenv('RENDER_LEAD_FIXTURE')==='1'){echo $html;exit;}
foreach(['&lt;script&gt;alert(1)&lt;/script&gt;','1 von 101','Offen','data-tenant-lead-search','data-tenant-lead-row'] as $expected)if(!str_contains($html,$expected))throw new RuntimeException('View output missing: '.$expected);
if(str_contains($html,'<script>alert(1)</script>')||!str_contains($html,'/system/leads/show?id=1&amp;tenant=1'))throw new RuntimeException('Unsafe content/action');
echo "Tenant lead view: escaping, totals, translated status and search hooks passed.\n";
