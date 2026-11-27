<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\{BudgetAccess,BudgetConflict,BudgetExcelImport,BudgetExportService,BudgetNotificationService,BudgetPlanCalculator,BudgetPlanService,BudgetSettingsService,BudgetValidation};
use DomainException;
use Throwable;

/** Budgetplanung (Nutzerauftrag 17.11.2026): overview, department entry, closing/reopening, export, settings. */
final class BudgetController extends AbstractController
{
    public function overview(): void
    {
        $access=$this->access();
        $pdo=Database::pdo();$service=new BudgetPlanService($pdo);
        $years=$service->years($access->tenant);
        $year=$this->year($years);
        // Bearbeiter einer Summen-Abteilung sehen deren Sub-Abteilungen lesend (Nutzerentscheidung 18.11.2026).
        $only=$access->canViewAll()?null:$access->visibleDepartments();
        $overview=$year?$service->overview($access->tenant,$year,$only):['departments'=>[],'totals'=>BudgetPlanCalculator::sum([]),'sums'=>[]];
        echo $this->render('budget/overview',['user'=>Auth::user(),'access'=>$access,'years'=>$years,'year'=>$year,'overview'=>$overview,'flash'=>$this->flash()]);
    }

    /** Bisherige Adressen (17.11.2026) unter /system/revenue/budget: nur GET-Weiterleitung auf den Bereich Controlling. */
    public function legacyRedirect(): void
    {
        $path=(string)(parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH)?:'');
        $target=$path==='/system/revenue/budget/department'?'/system/controlling/budget/department':'/system/controlling/budget';
        $query=array_intersect_key($_GET,['id'=>1,'year'=>1]);
        $query=array_map(static fn($v)=>is_scalar($v)?(string)(int)$v:'0',$query);
        header('Location: '.$target.($query?'?'.http_build_query($query):''),true,301);
    }

    public function department(): void
    {
        $access=$this->access();
        $id=(int)($_GET['id']??0);
        $this->renderDepartment($access,$id,(int)($_GET['year']??0));
    }

    public function save(): void
    {
        $this->post();
        $access=$this->access();
        $pdo=Database::pdo();
        $department=(int)($_POST['department_id']??0);$year=(int)($_POST['year']??0);
        if (!$access->canEditDepartment($department)) $this->deny();
        $close=($_POST['action']??'')==='close';
        [$lines,$errors]=BudgetPlanCalculator::fromPost($_POST['lines']??null);
        [$notes,$noteErrors]=BudgetPlanCalculator::notesFromPost($_POST['notes']??null);
        $errors+=$noteErrors;
        // Übernahme einer Excel-Vorschau (Nutzerauftrag 23.11.2026): Dateiname nur für Protokoll und erneute Anzeige.
        $importFile=is_string($_POST['import_file']??null)?mb_substr(trim((string)preg_replace('/[^\pL\pN._ ()-]+/u','_',$_POST['import_file'])),0,200):'';
        $import=$importFile!==''?['import'=>['filename'=>$importFile,'hints'=>[],'differences'=>null]]:[];
        if ($errors) { $this->renderDepartment($access,$department,$year,['lines'=>$lines,'notes'=>$notes,'errors'=>$errors,'message'=>'Bitte die markierten Felder prüfen. Es wurde nichts gespeichert.','revision'=>(int)($_POST['revision']??0)]+$import); return; }
        try {
            $result=(new BudgetPlanService($pdo))->save($access,$department,$year,$lines,$notes,(int)($_POST['revision']??0),$close,$importFile!==''?$importFile:null);
        } catch (BudgetConflict $e) {
            $this->renderDepartment($access,$department,$year,['lines'=>$lines,'notes'=>$notes,'errors'=>[],'message'=>$e->getMessage(),'conflict'=>true]+$import); return;
        } catch (DomainException $e) {
            $this->renderDepartment($access,$department,$year,['lines'=>$lines,'notes'=>$notes,'errors'=>[],'message'=>$e->getMessage(),'revision'=>(int)($_POST['revision']??0)]+$import); return;
        }
        if ($close && $result['missing']) {
            $this->renderDepartment($access,$department,$year,['lines'=>$lines,'notes'=>$notes,'errors'=>$result['missing'],'message'=>'Die Eingaben wurden gespeichert. Final abschließen ist erst möglich, wenn alle Aufwendungen für alle zwölf Monate erfasst sind (0 ist erlaubt).']); return;
        }
        if ($result['closed']) {
            $status=(new BudgetNotificationService($pdo))->closed($access->tenant,$department,$year,$access->actor);
            (new BudgetPlanService($pdo))->markLastEventMail($result['plan_id'],'closed',$status);
            $_SESSION['budget_flash']=['success'=>'Das Budget wurde final abgeschlossen.'.($status==='failed'?' Die Verständigung per Mail konnte nicht versendet werden.':'')];
        } else {
            $_SESSION['budget_flash']=['success'=>$result['changed']?'Budget gespeichert.':'Keine Änderungen.'];
        }
        $this->redirect(BudgetNotificationService::url($department,$year));
    }

    /**
     * Excel-Import (Nutzerauftrag 23.11.2026): liest die hochgeladene Budgetvorlage und zeigt die Erfassung mit den
     * importierten Werten als Vorschau samt Abweichungen. Nichts wird gespeichert; übernommen wird erst mit „Speichern“
     * (bestehende Revisions-, Rechte- und Abschlussprüfung). Notizen bleiben unverändert. Die Datei wird nicht abgelegt.
     */
    public function import(): void
    {
        $this->post();
        $access=$this->access();
        $pdo=Database::pdo();$service=new BudgetPlanService($pdo);
        $departmentId=(int)($_POST['department_id']??0);$year=(int)($_POST['year']??0);
        if (!$access->canEditDepartment($departmentId)) $this->deny();
        $department=$service->department($access->tenant,$departmentId);
        if (!$department) $this->deny(404);
        if (!isset($service->years($access->tenant)[$year])) { $this->renderDepartment($access,$departmentId,$year); return; }
        $current=$service->load($access->tenant,$departmentId,$year);
        if (($department['kind']??'entry')==='sum' || (int)$department['is_active']!==1 || ($current['plan']['status']??'')==='closed') {
            $this->renderDepartment($access,$departmentId,$year,['message'=>'Für dieses Budget ist kein Import möglich, weil es nicht bearbeitet werden kann.','errors'=>[]]); return;
        }
        try {
            $result=BudgetExcelImport::fromUpload(is_array($_FILES['budget_file']??null)?$_FILES['budget_file']:[],(string)$department['number'],$year);
        } catch (DomainException $e) {
            $this->renderDepartment($access,$departmentId,$year,['errors'=>['import_file'=>$e->getMessage()],'message'=>'']); return;
        }
        $differences=BudgetExcelImport::differences($current['lines'],$result['lines']);
        \App\Core\Audit::log('budget.import.preview',$access->actor,'budget_plan',$departmentId.':'.$year,['tenant'=>$access->tenant,'department'=>$department['number'],'year'=>$year,'file'=>$result['filename'],'sha256'=>$result['sha256'],'changed_lines'=>count($differences)]);
        $this->renderDepartment($access,$departmentId,$year,['lines'=>$result['lines'],'errors'=>$result['errors'],'message'=>'',
            'import'=>['filename'=>$result['filename'],'hints'=>$result['hints'],'differences'=>$differences]]);
    }

    public function reopen(): void
    {
        $this->post();
        $access=$this->access();
        if (!$access->canManage()) $this->deny();
        $pdo=Database::pdo();
        $department=(int)($_POST['department_id']??0);$year=(int)($_POST['year']??0);
        try {
            $planId=(new BudgetPlanService($pdo))->reopen($access,$department,$year,(int)($_POST['revision']??0),(string)($_POST['reason']??''));
            $status=(new BudgetNotificationService($pdo))->reopened($access->tenant,$department,$year,$access->actor,trim((string)($_POST['reason']??'')));
            (new BudgetPlanService($pdo))->markLastEventMail($planId,'reopened',$status);
            $_SESSION['budget_flash']=['success'=>'Das Budget wurde wieder geöffnet.'.($status==='failed'?' Die Verständigung per Mail konnte nicht versendet werden.':'')];
        } catch (DomainException $e) {
            $_SESSION['budget_flash']=['danger'=>$e->getMessage()];
        }
        $this->redirect(BudgetNotificationService::url($department,$year));
    }

    public function export(): void
    {
        $access=$this->access();
        $pdo=Database::pdo();$service=new BudgetPlanService($pdo);
        $year=(int)($_GET['year']??0);
        if (!isset($service->years($access->tenant)[$year])) { http_response_code(404); echo 'Planungsjahr nicht gefunden.'; return; }
        $department=(int)($_GET['department']??0);
        if ($department>0) {
            if (!$access->canViewDepartment($department)) $this->deny();
            $only=[$department];
        } else {
            if (!$access->canViewAll()) $this->deny();
            $only=null;
        }
        $overview=$service->overview($access->tenant,$year,$only);
        // Summen-Abteilungen werden nicht exportiert (Nutzerentscheidung 18.11.2026); ihre Sub-Abteilungen sind im Export enthalten.
        $entries=array_filter($overview['departments'],static fn(array $d): bool=>$d['kind']==='entry');
        if ($department>0 && !isset($entries[$department])) { http_response_code(404); echo 'Budget-Abteilung nicht gefunden.'; return; }
        $rows=[];
        foreach ($entries as $d) array_push($rows,...BudgetExportService::rows((string)$d['cost_center'],$d['totals']));
        $name=$department>0?'Budget_'.$year.'_'.preg_replace('/[^A-Za-z0-9_-]+/','_',(string)$overview['departments'][$department]['number']).'_Importdatei.xlsx':'Budget_'.$year.'_alle_Abteilungen_Importdatei.xlsx';
        $path=BudgetExportService::xlsx('Importdatei',$rows);
        try {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="'.$name.'"');
            header('Content-Length: '.(string)filesize($path));
            header('Cache-Control: private, no-store');
            readfile($path);
        } finally {
            @unlink($path);
        }
        \App\Core\Audit::log('budget.export',$access->actor,'budget_export',$access->tenant.':'.$year,['department'=>$department?:null,'rows'=>count($rows)]);
    }

    public function settings(): void
    {
        $access=$this->access();
        if (!$access->canManage()) $this->deny();
        $pdo=Database::pdo();$settings=new BudgetSettingsService($pdo);
        $state=['errors'=>[],'input'=>[],'form'=>'','message'=>''];
        if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
            \csrf_check();
            $action=(string)($_POST['action']??'');
            try {
                $anchor=match ($action) {
                    'save_settings'=>(function() use ($settings,$access) { $settings->saveSettings($access,$_POST,(int)($_POST['revision']??-1)); return 'budget-notifications'; })(),
                    'save_year'=>'budget-year-'.$settings->saveYear($access,$_POST),
                    'save_department'=>'budget-department-'.$settings->saveDepartment($access,$_POST),
                    default=>throw new DomainException('Unbekannte Aktion.'),
                };
                $_SESSION['budget_flash']=['success'=>'Gespeichert.'];
                $this->redirect('/system/settings/budget#'.$anchor);
            } catch (BudgetValidation $e) {
                $state=['errors'=>$e->errors,'input'=>$_POST,'form'=>$action,'message'=>$e->getMessage()];
                http_response_code(422);
            } catch (DomainException $e) {
                $state=['errors'=>[],'input'=>$_POST,'form'=>$action,'message'=>$e->getMessage()];
                http_response_code($e instanceof BudgetConflict?409:422);
            }
        }
        $editId=(int)($_GET['edit']??($state['form']==='save_department'?(int)($state['input']['id']??0):0));
        $departments=$settings->departments($access->tenant);
        echo $this->render('budget/settings',[
            'user'=>Auth::user(),'settings'=>$settings->settings($access->tenant),'years'=>(new BudgetPlanService($pdo))->years($access->tenant),
            'departments'=>$departments,'departmentList'=>BudgetSettingsService::listOrder($departments),'edit'=>$departments[$editId]??null,'editRequested'=>$editId>0||isset($_GET['new'])||$state['form']==='save_department',
            'candidates'=>$settings->candidateUsers($access->tenant),'state'=>$state,'flash'=>$this->flash(),
            // Nutzerauftrag 18.11.2026: Abschnitt „Hilfedokument“ (Stand des bearbeitbaren Hilfedokuments Budgetplanung).
            'help'=>\App\Help\BudgetHelpService::ready($pdo)?\App\Help\BudgetHelpService::forRequest()->load($access->tenant):null,
            'sumsReady'=>BudgetAccess::sumsReady($pdo),
        ]);
    }

    private function renderDepartment(BudgetAccess $access,int $id,int $year,array $posted=[]): void
    {
        $pdo=Database::pdo();$service=new BudgetPlanService($pdo);
        $department=$service->department($access->tenant,$id);
        if (!$department || !$access->canViewDepartment($id)) $this->deny(404);
        $years=$service->years($access->tenant);
        if (!isset($years[$year])) { http_response_code(404); echo $this->render('budget/missing',['user'=>Auth::user(),'message'=>'Das Planungsjahr ist nicht angelegt.']); return; }
        if (($department['kind']??'entry')==='sum') {
            // Summen-Abteilung (Nutzerauftrag 18.11.2026): nur lesende Summe der aktiven Sub-Abteilungen.
            if ($posted) http_response_code(422);
            echo $this->render('budget/sum',['user'=>Auth::user(),'access'=>$access,'department'=>$department,'year'=>$year,'deadline'=>$years[$year]['deadline'],
                'sumData'=>$service->loadSum($access->tenant,$id,$year),'message'=>$posted['message']??'','flash'=>$this->flash()]);
            return;
        }
        $data=$service->load($access->tenant,$id,$year);
        $plan=$data['plan'];
        $editable=$access->canEditDepartment($id) && (int)$department['is_active']===1 && ($plan===null || $plan['status']!=='closed');
        $lines=$posted['lines']??$data['lines'];
        $notes=$posted['notes']??$data['notes'];
        // Excel-Vorschau ohne Fehler ist eine normale Anzeige (200); sonst wie bisher 409/422.
        if ($posted && !(isset($posted['import']['differences']) && empty($posted['errors']))) http_response_code(!empty($posted['conflict'])?409:422);
        echo $this->render('budget/department',[
            'user'=>Auth::user(),'access'=>$access,'department'=>$department,'year'=>$year,'deadline'=>$years[$year]['deadline'],'plan'=>$plan,
            'lines'=>$lines,'notes'=>$notes,'totals'=>BudgetPlanCalculator::totals($lines),'editable'=>$editable,
            'revision'=>!empty($posted['conflict'])?(int)($plan['revision']??0):($posted['revision']??(int)($plan['revision']??0)),
            'errors'=>$posted['errors']??[],'message'=>$posted['message']??'','conflict'=>!empty($posted['conflict']),
            'events'=>$plan?$service->events((int)$plan['id']):[],'flash'=>$this->flash(),
            'import'=>$editable?($posted['import']??null):null,'savedLines'=>$data['lines'],
        ]);
    }

    private function access(): BudgetAccess
    {
        Auth::requireLogin();
        $access=BudgetAccess::current(Database::pdo());
        if ($access===null || !$access->canOpenModule()) $this->deny(404);
        return $access;
    }

    private function year(array $years): ?int
    {
        $requested=(int)($_GET['year']??0);
        if (isset($years[$requested])) return $requested;
        if (!$years) return null;
        $current=(int)date('Y');
        foreach ([$current+1,$current] as $candidate) if (isset($years[$candidate])) return $candidate;
        return (int)array_key_first($years);
    }

    private function flash(): array
    {
        $flash=is_array($_SESSION['budget_flash']??null)?$_SESSION['budget_flash']:[];
        unset($_SESSION['budget_flash']);
        return $flash;
    }

    private function post(): void
    {
        if (($_SERVER['REQUEST_METHOD']??'GET')!=='POST') { http_response_code(405); header('Allow: POST'); exit('Method Not Allowed'); }
        \csrf_check();
    }

    private function deny(int $status=403): never
    {
        http_response_code($status);
        exit($status===404?'Nicht gefunden.':'Zugriff verweigert.');
    }
}
