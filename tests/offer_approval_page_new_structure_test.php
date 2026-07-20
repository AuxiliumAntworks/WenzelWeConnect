<?php
declare(strict_types=1);
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');$legacy=file_get_contents($root.'/public/index.php');$service=file_get_contents($root.'/app/Services/OfferApprovalPageService.php');$view=file_get_contents($root.'/app/Views/offers/approval.php');
foreach([$controller,$legacy,$service,$view] as $source){if(!is_string($source)){throw new RuntimeException('offer approval page structure source unavailable');}}
if(str_contains($legacy,'function wenzel_offer_approval_page_dispatch')){throw new RuntimeException('legacy approval page dispatcher remains');}
if(!str_contains($controller,'new OfferApprovalPageService()')||!str_contains($service,"render('offers/approval'")||!str_contains($view,'Freigabeprotokoll')||!str_contains($view,'Versand-/Abstimmungsprotokoll')){throw new RuntimeException('approval page service/view integration incomplete');}
foreach(["\\redirect('/admin/offers/show?id='.\$offerId.'&approval_approved=1'","\\redirect('/admin/offers/show?id='.\$offerId.'&approval_rejected=1'"] as $needle){if(!str_contains($controller,$needle)){throw new RuntimeException('approval decision detail redirect missing: '.$needle);}}
echo "offer approval page new structure test passed\n";
