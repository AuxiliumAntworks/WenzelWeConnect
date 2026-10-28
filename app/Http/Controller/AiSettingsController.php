<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\AiSettingsService;
use App\Services\AiSettingsDataException;
use App\Services\AiRecognitionCatalog;
use App\Services\OpenAiCreditService;
use PDOException;
use RuntimeException;
use Throwable;

final class AiSettingsController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        header('Cache-Control: no-store');
        if (!Auth::isSuperadmin()) { http_response_code(403); return 'Die KI-Einstellungen sind ausschließlich für Superadmins verfügbar.'; }
        $error = ''; $available = true; $holidaySourceErrors = [];
        $service = new AiSettingsService(Database::optionalPdo());
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            try {
                $versionAction = isset($_POST['instruction_action']) ? $service->instructionVersion($_POST) : null;
                if ($versionAction === null) { $service->save($_POST); }
                // Record the effective processing region; it decides where recognition content is sent.
                try { Audit::log('settings.ai.updated', \current_user_id(), 'settings', 'contact_signature_ai', ['api_region'=>(string)($service->data()['api_region'] ?? '')]); }
                catch (Throwable) { error_log('KI-Einstellungen gespeichert; Audit-Eintrag nicht verfügbar.'); }
                $uiRecognition = $_POST['ui_recognition'] ?? '';
                $uiRecognition = is_string($uiRecognition) && isset(AiRecognitionCatalog::all()[$uiRecognition]) ? $uiRecognition : '';
                $recognition = $versionAction['recognition'] ?? $uiRecognition;
                $query = $versionAction === null ? http_build_query(['saved'=>1] + ($recognition !== '' ? ['recognition'=>$recognition] : [])) : http_build_query(['saved'=>1,'instruction_action'=>$versionAction['operation'],'recognition'=>$versionAction['recognition'],'version'=>$versionAction['version']]);
                $this->redirect('/system/settings/ai?'.$query.($recognition !== '' ? '#ai-recognition-'.$recognition : ''));
            } catch (\App\Services\EuropeanHolidaySourceValidationException $e) {
                $error = $e->getMessage(); $holidaySourceErrors = $e->errors;
            } catch (PDOException) {
                $error = 'Die KI-Einstellungen konnten nicht gespeichert werden. Bitte die Seite neu laden und die Datenbank prüfen.';
            } catch (RuntimeException $e) { $error = $e->getMessage(); }
            catch (Throwable) { $error = 'Die KI-Einstellungen konnten nicht gespeichert werden.'; }
        }
        try { $settings = $service->data(); }
        catch (AiSettingsDataException $e) {
            $available = false;
            $settings = [];
            $error = $e->getMessage();
        }
        catch (Throwable $e) {
            error_log('KI-Einstellungen laden fehlgeschlagen: '.get_class($e).' (Code '.$e->getCode().').');
            $available = false;
            $settings = [];
            $error = 'Die KI-Einstellungen konnten nicht geladen werden. Bitte die Einstellungsdatenbank prüfen.';
        }
        if ($available && $error !== '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $settings = AiSettingsService::formValues($settings, $_POST);
        }
        return $this->render('settings/ai', [
            'settings'=>$settings, 'available'=>$available, 'error'=>$error, 'holidaySourceErrors'=>$holidaySourceErrors,
            'credit'=>(new OpenAiCreditService())->balance(),
            'recognitionCatalog'=>AiRecognitionCatalog::all(),
            'recognitionInstructions'=>$available ? AiRecognitionCatalog::instructions($settings['recognitions']) : [],
        ]);
    }
}
