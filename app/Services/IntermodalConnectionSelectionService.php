<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

/** Resolve terminal pairs against usable catalog routes and this offer's saved version. */
final class IntermodalConnectionSelectionService
{
    public static function choices(array $connections, array $data): array
    {
        $stored=$data['rail_connection'] ?? [];
        if (!empty($stored['id'])) {
            $connections=array_values(array_filter($connections,static fn($c)=>(int)$c['id']!==(int)$stored['id']));
            array_unshift($connections,['id'=>(int)$stored['id'],'name'=>$stored['name'].' (gespeichert)','terminals'=>$stored['terminals']]);
        } elseif (!empty($data['stops']['road_to_rail']['terminal_id']) && !empty($data['stops']['rail_to_road']['terminal_id'])) {
            array_unshift($connections,['id'=>0,'name'=>'Bestehende Terminals beibehalten · Schienenverlauf noch ungeprüft','terminals'=>[$data['stops']['road_to_rail'],$data['stops']['rail_to_road']]]);
        }
        return $connections;
    }

    public static function endpoints(array $choice): array
    {
        $terminals=$choice['terminals'] ?? [];
        return [(int)($terminals[0]['terminal_id'] ?? 0),(int)($terminals[count($terminals)-1]['terminal_id'] ?? 0)];
    }

    public static function resolve(array $choices, int $from, int $to, ?int $selected): int
    {
        if ($from<=0 || $to<=0 || $from===$to) { throw new DomainException('Bitte zwei unterschiedliche Start- und Zielterminals auswählen.'); }
        $matches=array_values(array_filter($choices,static fn($c)=>self::endpoints($c)===[$from,$to]));
        if (!$matches) { throw new DomainException('Für diese Start- und Zielterminals ist keine verwendbare Bahnverbindung hinterlegt.'); }
        if ($selected!==null) {
            foreach ($matches as $match) { if ((int)$match['id']===$selected) { return $selected; } }
            throw new DomainException('Die gewählte Bahnverbindung passt nicht zu Start- und Zielterminal.');
        }
        if (count($matches)!==1) { throw new DomainException('Mehrere Bahnverbindungen passen zu diesen Terminals. Bitte den gewünschten Verlauf auswählen.'); }
        return (int)$matches[0]['id'];
    }
}
