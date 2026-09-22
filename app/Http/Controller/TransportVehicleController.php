<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Database;
use App\Services\TrailerInputService;
use App\Services\TransportVehicleService;
use InvalidArgumentException;
use PDOException;

final class TransportVehicleController extends AbstractController
{
    public function index(): string
    {
        $form = ['id'=>'0','name'=>'','vehicle_type'=>'trailer','length_cm'=>'','width_cm'=>'','height_cm'=>'','payload_kg'=>'','rear_height_cm'=>'','rear_width_cm'=>'','side_height_cm'=>'','side_width_cm'=>'','notes'=>'','is_active'=>'1'];
        $error = ''; $rows = []; $unavailable = false; $defaultTrailerId = 0;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { \csrf_check(); }
        try {
            $service = new TransportVehicleService(Database::pdo());
            $rows = $service->all();
            $defaultTrailerId = (int)($service->defaultTrailer()['id'] ?? 0);
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                if (($_POST['action'] ?? '') === 'save_default_trailer') {
                    $service->saveDefaultTrailer($_POST['default_trailer_id'] ?? 0);
                    $this->redirect('/system/tools/transport-vehicles?default_saved=1', 303);
                }
                $form = $_POST;
                $id = $service->save($form);
                $this->redirect('/system/tools/transport-vehicles?edit='.$id.'&saved=1', 303);
            }
            $id = (int)TrailerInputService::number($_GET['edit'] ?? 0, 'Fahrzeug-ID', 0, 2147483647, true);
            if ($id > 0) {
                $form = $service->find($id) ?? throw new InvalidArgumentException('Fahrzeug nicht gefunden.');
            }
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage(); http_response_code(422);
        } catch (PDOException $exception) {
            error_log('Transport vehicles: '.$exception->getMessage());
            $unavailable = true;
            $error = 'Transportverwaltung derzeit nicht verfügbar. Bitte Datenbankverbindung und Migrationen 308_transport_vehicles.sql und 309_transport_securing_profile.sql prüfen.';
            http_response_code(503);
        }
        return $this->render('tools/transport-vehicles', compact('form','rows','error','unavailable','defaultTrailerId'));
    }
}
