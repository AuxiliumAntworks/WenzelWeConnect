<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\OfferAddressScheduleService as S;
function same($actual, $expected): void { if ($actual !== $expected) throw new RuntimeException(var_export([$actual,$expected],true)); }
same(S::summary([]), '');
same(S::summary(['default_loading_schedule_json'=>'broken']), '');
same(S::summary(['default_loading_schedule_json'=>json_encode(['tue'=>[['from'=>'13:00','to'=>'16:00'],['from'=>'06:00','to'=>'09:00']], 'mon'=>[['from'=>'18:00','to'=>'08:00']]])]), 'Dienstag: 06:00–09:00, 13:00–16:00 Uhr');
$legacy=S::summary(['default_loading_time_from'=>'08:00:00','default_loading_time_to'=>'17:00:00']);
same(substr_count($legacy,'08:00–17:00 Uhr'),5);
same(S::summary(['default_loading_schedule_json'=>'{"fri":[{"from":"10:00","to":"12:00"}]}','default_loading_time_from'=>'08:00','default_loading_time_to'=>'17:00']), 'Freitag: 10:00–12:00 Uhr');
echo "offer address schedule test passed\n";
