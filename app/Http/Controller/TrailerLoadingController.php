<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\TrailerLoadingService;
use App\Services\TransportVehicleService;
use InvalidArgumentException;
use PDOException;

final class TrailerLoadingController extends AbstractController
{
    public function index(): string
    {
        $vehicles = $equipment = [];
        $catalogError = '';
        try {
            $catalog = new TransportVehicleService(Database::pdo());
            $vehicles = $catalog->all(true);
            $equipment = $catalog->loadEquipment();
        } catch (PDOException $exception) {
            error_log('Trailer catalog: '.$exception->getMessage());
            $catalogError = 'Stammdaten derzeit nicht verfügbar. Bitte die Transportverwaltung prüfen; manuelle Berechnung ist möglich.';
        }
        $form = [
            'vehicle_id'=>'', 'mode'=>'mix', 'entry'=>'rear', 'stack_mode'=>'assembled',
            'margin_cm'=>'0', 'gap_cm'=>'0', 'top_cm'=>'0',
            'vehicle'=>['length_cm'=>'1360','width_cm'=>'248','height_cm'=>'270','payload_kg'=>'24000','rear_height_cm'=>'265','rear_width_cm'=>'245','side_height_cm'=>'260','side_width_cm'=>'1300'],
            'items'=>[['name'=>'Europalette','length_cm'=>'120','width_cm'=>'80','height_cm'=>'120','weight_kg'=>'500','quantity'=>'33','rotate'=>'1','support'=>'0','topload_kg'=>'0']],
        ];
        $result = null; $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $form = $_POST;
            try { $result = (new TrailerLoadingService())->calculate($form); }
            catch (InvalidArgumentException $exception) { $error = $exception->getMessage(); http_response_code(422); }
        }
        $vehicleNote = 'Maße sind für diese Berechnung änderbar. Beispielwerte vor der Verwendung prüfen. Änderungen hier verändern keine Fahrzeugstammdaten.';
        foreach ($vehicles as $vehicle) {
            if (is_scalar($form['vehicle_id'] ?? null) && (string)$vehicle['id'] === (string)$form['vehicle_id']) {
                $vehicleNote = trim((string)$vehicle['notes']) ?: 'Gespeicherte Fahrzeugmaße übernommen. Änderungen gelten nur für diese Berechnung.';
                break;
            }
        }
        return $this->render('tools/trailer-loading', compact('form','result','error','vehicles','equipment','catalogError','vehicleNote') + ['canManage'=>Auth::can('transport.manage')]);
    }
}
