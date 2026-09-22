<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;

final class OfferTariffCountrySettingsService
{
    public function handle(): void
    {
        require_login();
        Auth::requirePermission('offers.tariffs');
        \App\Http\OfferModuleAccess::requireReady();
        \App\Http\OfferBlockPrerequisites::requireBlocks();
        \App\Services\FreightMatrixCatalogService::requireReady();
        $pdo = Database::pdo();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            csrf_check();
            $action = (string)($_POST['action'] ?? '');
            if ($action === 'save_country') {
                $id = (int)($_POST['id'] ?? 0);
                $code = strtoupper(trim((string)($_POST['country_code'] ?? '')));
                $name = trim((string)($_POST['name'] ?? ''));
                if ($code === '' || $name === '') {
                    redirect('/system/settings/tariff-countries?error=missing');
                }
                $data = [
                    ':country_code' => $code,
                    ':name' => $name,
                    ':description' => trim((string)($_POST['description'] ?? '')),
                    ':is_active' => isset($_POST['is_active']) ? 1 : 0,
                    ':sort_order' => (int)($_POST['sort_order'] ?? 100),
                ];
                $hasEuFlag = \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'freight_countries', 'is_eu');
                if ($hasEuFlag) {
                    $data[':is_eu'] = isset($_POST['is_eu']) ? 1 : 0;
                }
                if ($id > 0) {
                    $data[':id'] = $id;
                    $sql = $hasEuFlag
                        ? 'UPDATE freight_countries SET country_code=:country_code,name=:name,description=:description,is_eu=:is_eu,is_active=:is_active,sort_order=:sort_order,updated_at=NOW() WHERE id=:id'
                        : 'UPDATE freight_countries SET country_code=:country_code,name=:name,description=:description,is_active=:is_active,sort_order=:sort_order,updated_at=NOW() WHERE id=:id';
                    $pdo->prepare($sql)->execute($data);
                } else {
                    $sql = $hasEuFlag
                        ? 'INSERT INTO freight_countries (country_code,name,description,is_eu,is_active,sort_order,created_at,updated_at) VALUES (:country_code,:name,:description,:is_eu,:is_active,:sort_order,NOW(),NOW())'
                        : 'INSERT INTO freight_countries (country_code,name,description,is_active,sort_order,created_at,updated_at) VALUES (:country_code,:name,:description,:is_active,:sort_order,NOW(),NOW())';
                    $pdo->prepare($sql)->execute($data);
                }
                redirect('/system/settings/tariff-countries?saved=1');
            }
        }

        $editId = (int)($_GET['edit'] ?? 0);
        $edit = null;
        if ($editId > 0) {
            $statement = $pdo->prepare('SELECT * FROM freight_countries WHERE id=:id LIMIT 1');
            $statement->execute([':id' => $editId]);
            $edit = $statement->fetch() ?: null;
        }
        $hasCountryEuFlag = \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'freight_countries', 'is_eu');
        $form = $edit ?: ['id'=>0,'country_code'=>'','name'=>'','description'=>'','is_eu'=>1,'is_active'=>1,'sort_order'=>100];
        $countries = $pdo->query('SELECT * FROM freight_countries ORDER BY is_active DESC, sort_order, name')->fetchAll();

        echo (new \App\Views\ViewRenderer())->render('settings/tariff-countries', get_defined_vars());
    }
}
