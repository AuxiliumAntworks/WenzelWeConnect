<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;

final class OfferSvsInsuranceSettingsService
{
    public function handle(): void
    {
        require_login();
        Auth::requirePermission('offers.blocks');
        \App\Http\OfferModuleAccess::requireReady();
        \App\Http\OfferBlockPrerequisites::requireBlocks();
        $pdo = Database::pdo();

        if (!\App\Services\OfferModuleReadinessService::insuranceScale(\App\Core\Database::pdo())) {
            echo (new \App\Views\ViewRenderer())->render('settings/svs-insurance', [
                'migrationMissing' => true,
            ]);
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            csrf_check();
            $ids = $_POST['id'] ?? [];
            $from = $_POST['goods_value_from'] ?? [];
            $to = $_POST['goods_value_to'] ?? [];
            $price = $_POST['price_per_shipment'] ?? [];
            $label = $_POST['label'] ?? [];
            $note = $_POST['note'] ?? [];
            $request = $_POST['requires_request'] ?? [];

            if (is_array($ids)) {
                foreach ($ids as $i => $idRaw) {
                    $id = (int)$idRaw;
                    $normalize = static function ($value): ?float {
                        $raw = trim((string)$value);
                        if ($raw === '') {
                            return null;
                        }
                        $raw = str_replace([' ', '.'], ['', ''], $raw);
                        $raw = str_replace(',', '.', $raw);
                        return round((float)$raw, 2);
                    };
                    $data = [
                        ':id' => $id,
                        ':goods_value_from' => $normalize($from[$i] ?? 0) ?? 0,
                        ':goods_value_to' => $normalize($to[$i] ?? ''),
                        ':price_per_shipment' => $normalize($price[$i] ?? ''),
                        ':label' => trim((string)($label[$i] ?? '')),
                        ':note' => trim((string)($note[$i] ?? '')),
                        ':requires_request' => isset($request[$id]) ? 1 : 0,
                    ];
                    $pdo->prepare('UPDATE offer_svs_insurance_scale SET goods_value_from=:goods_value_from, goods_value_to=:goods_value_to, price_per_shipment=:price_per_shipment, label=:label, note=:note, requires_request=:requires_request, updated_at=NOW() WHERE id=:id')->execute($data);
                }
            }
            redirect('/system/offers/svs-insurance?saved=1');
        }

        $rows = $pdo->query('SELECT * FROM offer_svs_insurance_scale WHERE is_active=1 ORDER BY sort_order,id')->fetchAll();
        echo (new \App\Views\ViewRenderer())->render('settings/svs-insurance', [
            'migrationMissing' => false,
            'rows' => $rows,
        ]);
    }
}
