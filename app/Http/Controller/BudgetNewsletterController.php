<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\BudgetAccess;
use App\Services\NewsletterService;
use Throwable;

/**
 * Nutzerauftrag 18.11.2026: "Mail an Bearbeiter" aus der Budgetplanung. Benutzer mit budget.manage öffnen den
 * bestehenden Kampagnen-Editor des Newsletter-Systems, fest auf Info-Mail und die dynamische Liste
 * „Budget-Bearbeiter“ (Budget-Modus, geprüft in NewsletterController::authorize()).
 * Ein vorhandener Entwurf an diese Liste wird weiterbearbeitet, sonst beginnt ein neuer Entwurf.
 */
final class BudgetNewsletterController extends AbstractController
{
    public function start(): never
    {
        Auth::requireLogin();
        $pdo=Database::pdo();
        $access=BudgetAccess::current($pdo);
        if ($access===null || !$access->canManage()) { http_response_code(403); exit('Zugriff verweigert.'); }
        try {
            $service=NewsletterService::forRequest($pdo);
            $list=$service->budgetEditorList($access->actor) ?? throw new \RuntimeException('Die Liste „Budget-Bearbeiter“ ist für diesen Mandanten nicht verfügbar.');
            $draft=$service->latestBudgetEditorDraft((int)$list['id']);
        } catch (\DomainException $e) {
            $_SESSION['budget_flash']=['danger'=>'Der Mailversand an die Budget-Bearbeiter ist für diesen Mandanten im Newsletter-System noch nicht freigegeben.'];
            $this->redirect('/system/controlling/budget');
        } catch (Throwable $e) {
            $_SESSION['budget_flash']=['danger'=>$e->getMessage()];
            $this->redirect('/system/controlling/budget');
        }
        Audit::log('budget.newsletter_opened',$access->actor,'newsletter_recipient_list',(string)$list['id'],['tenant_id'=>$access->tenant,'recipient_count'=>(int)$list['recipient_count'],'draft_id'=>$draft?(int)$draft['id']:null]);
        $this->redirect($draft ? '/system/newsletters/campaigns/edit?id='.(int)$draft['id'] : '/system/newsletters/campaigns/edit?list_id='.(int)$list['id']);
    }
}
