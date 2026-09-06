<?php
declare(strict_types=1);
namespace App\Services;

/** Planning checks, not a certificate or an EN 12195-1 lashing calculation. */
final class TrailerSecuringAssessmentService
{
    public function assess(array $plan, array $items, array $vehicle): array
    {
        $moments = [0.0,0.0,0.0]; $known = true; $rows = []; $gaps = []; $topHeavy = [];
        foreach ($plan['placements'] as $index=>$p) {
            $z = 0;
            foreach ($p['stack'] as $level=>$s) {
                $item = $items[$s['item']];
                $cg = $item['cg'] ?? [$item['length']/2,$item['width']/2,$item['height']/2];
                $known = $known && ($item['cg_known'] ?? false);
                if ($s['length'] !== $item['length'] || $s['width'] !== $item['width']) { $cg = [$item['width']-$cg[1],$cg[0],$cg[2]]; }
                $moments[0] += ($p['x']+$cg[0]) * $item['weight'];
                $moments[1] += ($p['y']+$cg[1]) * $item['weight'];
                $moments[2] += ($z+$cg[2]) * $item['weight'];
                $z += $item['height'];
                if ($level>0 && $item['weight'] > $items[$p['stack'][$level-1]['item']]['weight']) { $topHeavy[]=$index+1; }
            }
            $rows[$p['x']][] = $p;
        }
        $rowData=[]; $end=0.0;
        ksort($rows,SORT_NUMERIC);
        foreach ($rows as $x=>$row) {
            usort($row,static fn(array $a,array $b): int => $a['y'] <=> $b['y']);
            $xCm=$x/100; $depth=max(array_column($row,'length'))/100;
            if ($xCm>$end) { $gaps[]=['x'=>$end,'y'=>0,'length'=>$xCm-$end,'width'=>$vehicle['width_cm'],'kind'=>'Längslücke']; }
            $across=0.0; $freeWidth=0.0;
            foreach ($row as $p) {
                $y=$p['y']/100;
                if ($y>$across) { $gaps[]=['x'=>$xCm,'y'=>$across,'length'=>$depth,'width'=>$y-$across,'kind'=>'Querlücke']; $freeWidth+=$y-$across; }
                $across=($p['y']+$p['width'])/100;
            }
            if ($across<$vehicle['width_cm']) { $gaps[]=['x'=>$xCm,'y'=>$across,'length'=>$depth,'width'=>$vehicle['width_cm']-$across,'kind'=>'Seitliche Restfläche']; $freeWidth+=$vehicle['width_cm']-$across; }
            $rowData[]=['x_cm'=>$xCm,'depth_cm'=>$depth,'places'=>count($row),'free_width_cm'=>$freeWidth];
            $end=max($end,$xCm+$depth);
        }
        if ($end<$vehicle['length_cm']) { $gaps[]=['x'=>$end,'y'=>0,'length'=>$vehicle['length_cm']-$end,'width'=>$vehicle['width_cm'],'kind'=>'Freiraum zum Heck']; }
        $mass=$plan['weight']/100;
        $cg=$mass>0 ? array_map(static fn(float $m): float => $m/$plan['weight']/100,$moments) : null;
        $range=$mass>0 ? TrailerSecuringProfileService::permittedRange($vehicle,$mass) : null;
        $distribution='missing';
        if ($range !== null && $cg !== null) { $distribution=$cg[0] >= $range['min'] && $cg[0] <= $range['max'] ? 'within' : 'outside'; }
        $issues=[];
        if ($mass<=0) { $issues[]='Keine Ladung geplant; keine Sicherungsbewertung möglich.'; }
        if ($gaps) { $issues[]='Geometrische Lücken vorhanden: Formschluss ist nicht vollständig. Geeignete Blockierung, Füllmittel oder andere Sicherung dimensionieren.'; }
        else { $issues[]='Lückenfreie Bodenbelegung allein bestätigt keinen Formschlussnachweis: Tragfähigkeit von Ladung, Aufbau und Sicherungsmitteln prüfen.'; }
        if ($distribution==='outside') { $issues[]='Ladungsschwerpunkt außerhalb des hinterlegten Richtwertbereichs. Anordnung oder Ladungsbeginn prüfen.'; }
        elseif ($distribution==='missing') { $issues[]='Kein passender Richtwertbereich hinterlegt; die Lastverteilung wird ohne Bereichsabgleich dargestellt.'; }
        if (!$known && $mass>0) { $issues[]='Schwerpunkt nur geschätzt: fehlende Einzelwerte werden in der geometrischen Mitte angenommen. Für belastbare Prüfung tatsächliche Schwerpunktdaten erfassen.'; }
        if (($vehicle['body_code'] ?? 'unknown')==='unknown' || trim($vehicle['body_certificate'] ?? '')==='') { $issues[]='Aufbaunachweis fehlt. Plane, Stirn-, Seiten- und Rückwand werden nicht als nachgewiesene Sicherung angerechnet.'; }
        else { $issues[]='Aufbauklasse '.$vehicle['body_code'].' erfasst: Nachweisbedingungen, Belastbarkeit und Eignung für diese Ladung separat prüfen; keine automatische Sicherungsfreigabe.'; }
        $issues[]='Sicherung gegen Rutschen und Kippen bleibt offen: Reibwerte der Kontaktflächen, Ladeeinheitenstabilität, Zurrpunkte und Sicherungsmittel einschließlich ihrer Kräfte und Winkel nachweisen.';
        if ($topHeavy) { $issues[]='Schwere Einheiten oberhalb leichterer Einheiten auf Platz '.implode(', ',array_unique($topHeavy)).' prüfen.'; }
        return [
            'status'=>$distribution==='outside' ? 'conflict' : 'incomplete', 'issues'=>$issues,
            'cg_cm'=>$cg, 'cg_known'=>$known && $mass>0, 'distribution'=>$distribution, 'range'=>$range,
            'rows'=>$rowData, 'gaps'=>$gaps, 'top_heavy'=>$topHeavy,
            'forces_dan'=>['forward'=>$mass*9.81*0.8/10,'sideways'=>$mass*9.81*0.5/10,'rearward'=>$mass*9.81*0.5/10],
        ];
    }
}
