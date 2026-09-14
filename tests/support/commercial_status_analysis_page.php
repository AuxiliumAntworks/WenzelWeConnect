<?php
require __DIR__.'/commercial_status_analysis_bootstrap.php';
parse_str($argv[1] ?? '',$_GET);
$kind=$_GET['kind'] ?? 'offers';
$_GET+=['from'=>'2026-09-01','to'=>'2026-09-30'];
echo (new App\Http\Controller\CommercialStatusAnalysisController())->$kind();
