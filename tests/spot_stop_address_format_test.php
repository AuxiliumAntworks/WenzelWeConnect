<?php
declare(strict_types=1);
/*
 * Adressformat für Abhol-/Zieladressen (Nutzerauftrag 26.11.2026, alle Mandanten, überall):
 * „Name, Straße, PLZ Ort, Land“ statt „…, Land PLZ Ort“; ohne Name/Straße/PLZ nur „Ort, Land“.
 */
require __DIR__.'/../app/bootstrap.php';
use App\Services\SpotPriceRequestService as Spot;

function ok(bool $value,string $message): void { if(!$value) throw new RuntimeException('FEHLER: '.$message); }
$countries=['AT'=>'Österreich','BE'=>'Belgien','DE'=>'Deutschland'];
$full=['name'=>'CF Austria GmbH','street'=>'Tragösser Straße 109','zip'=>'8600','city'=>'Bruck an der Mur','country'=>'AT'];
ok(Spot::stopLabel($full,$countries)==='CF Austria GmbH, Tragösser Straße 109, 8600 Bruck an der Mur, Österreich','Vollständige Adresse: PLZ Ort, Land');
ok(Spot::stopLabel(['city'=>'Beerse','country'=>'BE'],$countries)==='Beerse, Belgien','Nur Ort und Land');
ok(Spot::stopLabel(['zip'=>'2340','city'=>'Beerse','country'=>'BE'],$countries)==='2340 Beerse, Belgien','PLZ Ort, Land');
ok(Spot::stopLabel(['name'=>'Werk','city'=>'Linz'],$countries)==='Werk, Linz, Österreich','Ohne Land: bestehende Vorgabe AT bleibt');
ok(Spot::stopLabel(['country'=>'DE'],$countries)==='Deutschland','Nur Land');
ok(Spot::stopsFullLabel([$full,['city'=>'Beerse','country'=>'BE']],"\n",$countries)==="1. CF Austria GmbH, Tragösser Straße 109, 8600 Bruck an der Mur, Österreich\n2. Beerse, Belgien",'Mehrere Stopps nummeriert');
ok(Spot::stopsCompactLabel([$full,['city'=>'Beerse','country'=>'BE']],$countries)==='CF Austria GmbH, Tragösser Straße 109, 8600 Bruck an der Mur, Österreich +1','Kurzform');
echo "spot stop address format test passed\n";
