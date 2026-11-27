<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Detailwerte einer Translogica-Umsatzbuchung für die Buchungsdetailseite (Nutzerauftrag 20.11.2026: Kennzahlen als
 * Diagramm, Quelldaten gegliedert). Liest die gespeicherten Rohdaten eines Auftrags und rechnet mit denselben Regeln
 * wie der Import (TranslogicaRevenueRules); kein Zugriff auf Translogica.
 */
final class TranslogicaRevenueDetail
{
    /** Gliederung der Quelldaten (Schlüssel aus TranslogicaRevenueRules::derive()['raw']). */
    public const GROUPS = [
        'Auftrag' => ['Auftragsnummer', 'Auftraggeber', 'TL-Kundennummer', 'TL-Nr. Rechnungsempfänger', 'Auftragsdatum', 'Erstes Ladedatum', 'Abgerechnet', 'Team', 'Disponent'],
        'Leistung' => ['1. Ladeort', 'Letzter Entladeort', 'Sendungen', 'Menge', 'Gewicht kg', 'Lademeter', 'Last-km Sendungen', 'Last-km Tour (anteilig)', 'Leer-km Tour (anteilig)', 'Gesamt-km Tour (anteilig)'],
    ];

    /**
     * @return array{diesel:float,invoiced:float,km_total:float,km_full:float,weight_kg:float,raw:array<string,string>,documents:list<array{no:string,label:string,date:string,amount:float}>}|null
     */
    public static function forOrderNo(PDO $pdo, string $orderNo): ?array
    {
        $orderNo = trim($orderNo);
        if ($orderNo === '') {
            return null;
        }
        foreach (['translogica_orders', 'translogica_order_sendings', 'translogica_order_tours', 'translogica_order_prices', 'translogica_order_documents'] as $table) {
            if (!DatabaseSchema::tableExists($pdo, $table)) {
                return null;
            }
        }
        $stmt = $pdo->prepare('SELECT * FROM translogica_orders WHERE order_no = ? LIMIT 1');
        $stmt->execute([$orderNo]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            return null;
        }
        $parts = [];
        foreach (['translogica_order_sendings' => 'sendings', 'translogica_order_prices' => 'prices', 'translogica_order_documents' => 'documents'] as $table => $key) {
            $stmt = $pdo->prepare("SELECT * FROM $table WHERE order_id = ?");
            $stmt->execute([(string)$order['order_id']]);
            $parts[$key] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        $tourIds = array_values(array_unique(array_filter(array_map(static fn(array $s): string => (string)($s['tour_id'] ?? ''), $parts['sendings']))));
        $tours = [];
        if ($tourIds !== []) {
            $stmt = $pdo->prepare('SELECT * FROM translogica_order_tours WHERE tour_id IN ('.implode(',', array_fill(0, count($tourIds), '?')).')');
            $stmt->execute($tourIds);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $tour) {
                $tours[(string)$tour['tour_id']] = $tour;
            }
        }
        $r = TranslogicaRevenueRules::derive($order, $parts['sendings'], $tours, $parts['prices'], $parts['documents']);
        $documents = [];
        usort($parts['documents'], static fn(array $a, array $b): int => [(string)$a['document_date'], (string)$a['document_no']] <=> [(string)$b['document_date'], (string)$b['document_no']]);
        foreach ($parts['documents'] as $d) {
            $type = (int)$d['document_type'];
            $sign = TranslogicaRevenueRules::documentSign($type);
            $documents[] = [
                'no' => (string)$d['document_no'],
                'label' => TranslogicaRevenueRules::documentLabel($type),
                'date' => (string)($d['document_date'] ?? ''),
                'amount' => $sign === 0 ? (float)$d['amount_eur'] : $sign * (float)$d['amount_eur'],
                'counts' => $sign !== 0,
            ];
        }
        return ['diesel' => (float)$r['diesel'], 'invoiced' => (float)$r['invoiced'], 'km_total' => (float)$r['km_total'], 'km_full' => (float)$r['km_full'],
            'weight_kg' => (float)$r['weight_kg'], 'raw' => $r['raw'], 'documents' => $documents];
    }
}
