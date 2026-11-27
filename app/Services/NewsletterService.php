<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;
use App\Tenancy\NewsletterTenantScope;

final class NewsletterService
{
    private const MAX_IMPORT_ROWS = 50000;
    private const BLOCK_TYPES = ['heading', 'text', 'button', 'image', 'two_column', 'divider', 'signature'];
    private const SIGNATURE_VARIABLES = ['name','position','email','phone','mobile','office','company','website','url','logo_url','extra','photo_url'];
    private array $attachmentCache = [];
    private ?bool $attachmentLinkSchemaAvailable = null;
    private ?bool $campaignFeedbackSchemaAvailable = null;
    private ?bool $campaignTemplateSchemaAvailable = null;
    private ?bool $feedbackCustomerSchemaAvailable = null;
    private ?bool $systemRecipientLinkSchemaAvailable = null;
    private ?bool $campaignCopyRecipientSchemaAvailable = null;
    private ?bool $campaignDeletionSchemaAvailable = null;
    private ?bool $globalAttachmentSchemaAvailable = null;
    private ?bool $attachmentCategorySchemaAvailable = null;
    private bool $queueWorker = false;
    /** Additional live check inside the queue transaction (budget mode of the campaign editor). */
    private ?\Closure $queueGuard = null;
    private ?array $activeQueueFilter = null;

    private const FEEDBACK_OPTIONS = [
        'positive' => 'Interesse / positive Rückmeldung',
        'appointment' => 'Gespräch / Termin vereinbart',
        'follow_up' => 'Wiedervorlage / später kontaktieren',
        'information_requested' => 'Weitere Informationen gewünscht',
        'no_interest' => 'Kein Interesse',
        'wrong_contact' => 'Falscher Ansprechpartner',
        'out_of_office' => 'Abwesend / automatische Antwort',
        'other' => 'Sonstige Rückmeldung',
    ];

    private readonly PDO $pdo;
    private readonly ?\App\Tenancy\LeadRecordAccess $leadContext;
    private ?NewsletterTenantScope $newsletterScope;

    public function __construct(PDO $pdo, NewsletterTenantScope|\App\Tenancy\LeadRecordAccess|null $context=null,private readonly ?\Closure $transportFactory=null)
    {
        $this->pdo=$pdo;
        $this->leadContext=$context instanceof \App\Tenancy\LeadRecordAccess?$context:null;
        $this->newsletterScope=$context instanceof NewsletterTenantScope?$context:null;
    }

    /** A signed Lead form may retain its tenant while another browser tab switches workspace. */
    public static function forRequest(PDO $pdo): self
    {
        if(!\App\Tenancy\LeadTenantMode::enabled())return new self($pdo);
        $post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
        $bound=isset($_GET['tenant']) || isset($_POST['_lead_context']) || isset($_POST['_lead_signature']);
        $leadPath=str_starts_with((string)parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH),'/system/leads/');
        $legacyPost=$post && !isset($_POST['newsletter_context']) && !isset($_POST['newsletter_signature']);
        if($bound || $leadPath || $legacyPost){
            try{return new self($pdo,\App\Tenancy\LeadRequestContext::access($pdo));}
            catch(RuntimeException $e){if($bound || $leadPath || $e->getCode()!==403)throw $e;}
        }
        return new self($pdo);
    }

    private bool $scopeResolved = false;
    private int $writeDepth = 0;
    private bool $globalWorker = false;
    public function tenantScope(): ?NewsletterTenantScope
    {
        if (!$this->scopeResolved && !$this->globalWorker) {
            if(!$this->newsletterScope && $this->leadContext){
                $binding=NewsletterTenantScope::binding($this->pdo);
                if($binding && (int)$binding['is_active']){
                    $this->newsletterScope=new NewsletterTenantScope($this->pdo,$this->leadContext->tenant,$this->leadContext->actor,(int)$binding['legacy_tenant_id']);
                    $this->newsletterScope->guard();
                }
            }
            $this->newsletterScope ??= NewsletterTenantScope::request($this->pdo);
            $this->scopeResolved = true;
        }
        return $this->newsletterScope;
    }
    public function dispatchTypes(): array { return $this->tenantScope()?->types() ?? array_keys(\App\Tenancy\TenantNewsletterPolicy::TYPES); }
    private function scopeSql(string $alias = '', bool $campaign = false): string
    {
        $scope=$this->tenantScope();
        return $scope ? ($campaign ? $scope->campaigns($alias ?: 'newsletter_campaigns') : $scope->where($alias)) : '1=1';
    }
    private function tenantInsertColumns(): string { return $this->tenantScope() ? 'tenant_id,' : ''; }
    private function tenantInsertValues(): string { $s=$this->tenantScope(); return $s ? ($s->legacy() ? 'NULL,' : $s->tenant.',') : ''; }
    private function beginWrite(): void
    {
        if ($this->writeDepth++ === 0) { try { $this->pdo->beginTransaction(); $this->tenantScope()?->guard(true); } catch(Throwable $e) { $this->rollbackWrite(); throw $e; } }
    }
    private function commitWrite(): void { if (--$this->writeDepth === 0) $this->pdo->commit(); }
    private function rollbackWrite(): void { $this->writeDepth=0; if($this->pdo->inTransaction())$this->pdo->rollBack(); }



    public function requestContext(): ?\App\Tenancy\LeadRecordAccess
    {
        $access=$this->leadAccess(false);
        return $access && $access->allowed(true)?$access:null;
    }

    private function leadAccess(bool $required=true,?int $actor=null): ?\App\Tenancy\LeadRecordAccess
    {
        if(!\App\Tenancy\LeadTenantMode::enabled())return null;
        try {
            $scope=$this->tenantScope();
            $access=$this->leadContext ?? ($scope?new \App\Tenancy\LeadRecordAccess($this->pdo,$scope->actor,$scope->tenant):\App\Tenancy\LeadRequestContext::access($this->pdo));
            if($scope && ($scope->tenant!==$access->tenant || $scope->actor!==$access->actor))throw new RuntimeException('Lead und Newsletter haben unterschiedliche Mandantenbezüge.',403);
            if($actor!==null && $access->actor!==$actor)throw new RuntimeException('Ungültiger Benutzerbezug.',403);
            return $access;
        }catch(RuntimeException $e){
            // Ordinary newsletter templates remain available to newsletter-only users.
            // A malformed signed form is not treated as an absent lead permission.
            if(!$required && $e->getCode()===403)return null;
            throw $e;
        }
    }

    /** Only database mutations run here; no token lookup or mail transport. */
    private function databaseWrite(callable $write): mixed
    {
        if(!\App\Tenancy\LeadTenantMode::enabled() || $this->pdo->inTransaction())return $write();
        $this->pdo->beginTransaction();
        try{$result=$write();$this->pdo->commit();return $result;}
        catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    private function templateWriteOwner(int $id,string $category,int $actor,?array $campaign=null): ?\App\Tenancy\LeadRecordAccess
    {
        if(!\App\Tenancy\LeadTenantMode::enabled())return null;
        $policy=new LeadNewsletterContext($this->pdo);
        $owner=null;
        if($id>0){
            $s=$this->pdo->prepare('SELECT * FROM newsletter_campaign_templates WHERE id=? FOR UPDATE');$s->execute([$id]);
            $template=$s->fetch(PDO::FETCH_ASSOC)?:throw new RuntimeException('Vorlage nicht gefunden.');
            $owner=$policy->templateTenant($template);
        }
        if($campaign){
            $s=$this->pdo->prepare('SELECT * FROM newsletter_campaigns WHERE id=? FOR UPDATE');$s->execute([(int)$campaign['id']]);
            $campaign=$s->fetch(PDO::FETCH_ASSOC)?:throw new RuntimeException('Kampagne nicht gefunden.');
            $owner=$policy->tenant($campaign)??$owner;
        }
        if($owner===null && $category!=='presentation')return null;
        $access=$this->leadAccess(true,$actor);
        if($owner!==null && $owner!==$access->tenant)throw new RuntimeException('Vorlage und Vorgang müssen zum gewählten Mandanten gehören.',403);
        $access->requireCreate();
        if(isset($template))$policy->authorizeTemplate($template,$access,true);
        if($campaign)$policy->authorize($campaign,$actor,true);
        if($id>0)$policy->bindTemplate($id,$access);
        return $access;
    }

    private function campaignAccess(array $campaign,bool $write=false): ?\App\Tenancy\LeadRecordAccess
    {
        $policy=new LeadNewsletterContext($this->pdo);
        $tenant=$policy->tenant($campaign);
        if($tenant===null)return null;
        if($this->queueWorker)return $policy->authorize($campaign,$policy->deliveryActor($campaign),$write);
        $access=$this->leadAccess();
        if($access->tenant!==$tenant)throw new RuntimeException('Die Kampagne gehört nicht zum gewählten Mandanten.',403);
        return $policy->authorize($campaign,$access->actor,$write);
    }

    private function requireCampaignAccess(int $id,bool $write=false): array
    {
        $s=$this->pdo->prepare('SELECT * FROM newsletter_campaigns WHERE id=?'.($write && $this->pdo->inTransaction()?' FOR UPDATE':''));
        $s->execute([$id]);$campaign=$s->fetch(PDO::FETCH_ASSOC)?:throw new RuntimeException('Kampagne nicht gefunden.');
        $this->campaignAccess($campaign,$write);
        return $campaign;
    }

    private function campaignWriteAccess(int $id,int $actor): ?\App\Tenancy\LeadRecordAccess
    {
        $campaign=$this->requireCampaignAccess($id,true);
        $access=$this->campaignAccess($campaign,true);
        if($access && $access->actor!==$actor)throw new RuntimeException('Ungültiger Benutzerbezug.',403);
        return $access;
    }

    /** A live read gate for file preparation and dispatch; never holds a delivery transaction. */
    private function campaignWriteGate(array $campaign): void
    {
        $access=$this->campaignAccess($campaign);
        if(!$access)return;
        if(!$access->allowed(true))throw new RuntimeException('Kein Schreibrecht für diese Leadkampagne.',403);
        if((int)($campaign['system_lead_id']??0)>0)LeadMailWriteScope::authorize($this->pdo,(int)$campaign['system_lead_id'],$access);
    }

    public function dashboard(): array
    {
        $activeListWhere=' WHERE '.$this->scopeSql('l').(\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_recipient_lists','archived_at') ? ' AND l.archived_at IS NULL' : '');
        $access=$this->leadAccess(false);
        $filter=(new LeadNewsletterContext($this->pdo))->filter($access?->actor??0,$access?->tenant??0);
        $filter['where']='('.$filter['where'].') AND '.$this->scopeSql('c',true);
        $statement=$this->pdo->prepare('SELECT l.*,COUNT(DISTINCT c.id) campaign_count FROM newsletter_recipient_lists l LEFT JOIN newsletter_campaigns c ON c.list_id=l.id AND '.$filter['where'].$activeListWhere.' GROUP BY l.id ORDER BY l.id DESC LIMIT 50');
        $statement->execute($filter['params']);$lists=$statement->fetchAll()?:[];
        $campaignDeleteWhere=$this->campaignDeletionSchemaReady() ? ' AND c.deleted_at IS NULL' : '';
        $statement=$this->pdo->prepare('SELECT c.*,l.name list_name FROM newsletter_campaigns c LEFT JOIN newsletter_recipient_lists l ON l.id=c.list_id WHERE '.$filter['where'].$campaignDeleteWhere.' ORDER BY c.id DESC LIMIT 50');
        $statement->execute($filter['params']);$campaigns=$statement->fetchAll() ?: [];
        return ['lists' => $this->tenantScope() && !$this->tenantScope()->general()?[]:$lists, 'campaigns' => $campaigns];
    }

    public function settings(): array
    {
        $twoColumnBackgroundColor=strtoupper((string)$this->setting('newsletter_two_column_background_color','#F2F4F6'));
        if (!preg_match('/^#[0-9A-F]{6}$/',$twoColumnBackgroundColor)) { $twoColumnBackgroundColor='#F2F4F6'; }
        $twoColumnRatioOptions=$this->twoColumnRatioOptionsFromString((string)$this->setting('newsletter_two_column_ratios','30/70, 40/60, 50/50, 60/40, 70/30'));
        if ($twoColumnRatioOptions===[]) { $twoColumnRatioOptions=$this->twoColumnRatioOptionsFromString('30/70, 40/60, 50/50, 60/40, 70/30'); }
        return [
            'hourly_limit' => max(1, min(10000, (int)$this->setting('newsletter_send_limit_per_hour', '100'))),
            'batch_size' => max(1, min(100, (int)$this->setting('newsletter_send_batch_size', '10'))),
            'mail_width' => max(480, min(800, (int)$this->setting('newsletter_mail_width', '640'))),
            'column_gap' => max(0, min(60, (int)$this->setting('newsletter_column_gap', '20'))),
            'two_column_background_color' => $twoColumnBackgroundColor,
            'two_column_ratios' => implode(', ',array_column($twoColumnRatioOptions,'label')),
            'two_column_ratio_options' => $twoColumnRatioOptions,
            'two_column_text_padding_top' => max(0,min(80,(int)$this->setting('newsletter_two_column_text_padding_top','20'))),
            'two_column_text_padding_bottom' => max(0,min(80,(int)$this->setting('newsletter_two_column_text_padding_bottom','20'))),
            'two_column_text_padding_outer' => max(0,min(80,(int)$this->setting('newsletter_two_column_text_padding_outer','20'))),
            'status_recipient_email' => $this->normalizeEmail($this->setting('newsletter_queue_status_recipient_email','weconnect@wenzel-logistics.com')),
            'show_logo' => $this->setting('newsletter_show_logo', '1') === '1',
            'header_title' => $this->setting('newsletter_header_title', 'Wenzel Logistics'),
            'header_text' => $this->setting('newsletter_header_text', ''),
            'footer_text' => $this->setting('newsletter_footer_text', 'Wenzel Logistics · Transport und Logistik'),
            'info_header_text' => $this->setting('newsletter_info_header_text', ''),
            'info_footer_text' => $this->setting('newsletter_info_footer_text', ''),
            'company_presentation_subject' => $this->setting('newsletter_company_presentation_subject', 'Unternehmensvorstellung Wenzel Logistics'),
            'company_presentation_body' => $this->setting('newsletter_company_presentation_body', '<p>Guten Tag {vorname} {nachname},</p><p>gerne möchten wir Ihnen Wenzel Logistics kurz vorstellen.</p><p>Wenzel Logistics unterstützt Unternehmen mit professionellen Logistiklösungen in den Bereichen Stückgut, Teil- und Komplettladungen sowie individuellen Transportkonzepten. Unser Ziel ist eine verlässliche, transparente und praxisnahe Betreuung Ihrer Transportanforderungen.</p><p>Wir freuen uns, wenn wir bei Gelegenheit über mögliche Anforderungen und Optimierungspotenziale in Ihrer Logistik sprechen.</p>'),
        ];
    }

    public static function infoMailFrameHtml(string $contentHtml, string $preview = '', ?int $mailWidth = null, string $footerHtml = ''): string
    {
        $mailWidth ??= (int)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'newsletter_mail_width', '640');
        $mailWidth = max(480, min(800, $mailWidth));

        return '<!doctype html><html><head><meta name="viewport" content="width=device-width"><style>@media(max-width:600px){.wc-newsletter-column{display:block!important;width:100%!important;padding:0 0 8px!important}.wc-newsletter-column:last-child{padding-bottom:0!important}}</style></head><body style="margin:0;background:#fff;font-family:Arial,sans-serif"><div style="display:none;max-height:0;overflow:hidden">'.htmlspecialchars($preview, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div><table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;background:#fff"><tr><td align="center" style="padding:28px 12px"><table role="presentation" width="'.$mailWidth.'" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:'.$mailWidth.'px;background:#fff"><tr><td style="padding:8px 0;font-family:Arial,sans-serif;font-size:16px;line-height:1.65;color:#252a35;text-align:left">'.$contentHtml.'</td></tr>'.\App\Views\MailFooterRenderer::row($footerHtml).'</table></td></tr></table></body></html>';
    }

    public function saveSettings(array $input): array
    {
        $scope=$this->tenantScope();
        if(!$scope){ return $this->saveSettingsScoped($input); }
        $this->beginWrite();
        try { $result=$this->saveSettingsScoped($input); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function saveSettingsScoped(array $input): array
    {
        if($this->tenantScope()&&!$this->tenantScope()->legacy())$input=array_replace($this->settings(),$input);
        $hourlyLimit = max(1, min(10000, (int)($input['hourly_limit'] ?? 100)));
        $batchSize = max(1, min(100, (int)($input['batch_size'] ?? 10)));
        $mailWidth=max(480,min(800,(int)($input['mail_width'] ?? 640)));
        $columnGap=max(0,min(60,(int)($input['column_gap'] ?? 20)));
        $twoColumnBackgroundColor=strtoupper(trim((string)($input['two_column_background_color'] ?? '#F2F4F6')));
        if (!preg_match('/^#[0-9A-F]{6}$/',$twoColumnBackgroundColor)) { throw new RuntimeException('Bitte eine gültige Hintergrundfarbe für den 2-Spalten-Baustein wählen.'); }
        $twoColumnRatioOptions=$this->twoColumnRatioOptionsFromString((string)($input['two_column_ratios'] ?? ''));
        if ($twoColumnRatioOptions===[]) { throw new RuntimeException('Bitte mindestens eine gültige Spaltenverteilung eingeben, zum Beispiel 30/70.'); }
        $twoColumnRatios=implode(', ',array_column($twoColumnRatioOptions,'label'));
        $twoColumnTextPaddingTop=max(0,min(80,(int)($input['two_column_text_padding_top'] ?? 20)));
        $twoColumnTextPaddingBottom=max(0,min(80,(int)($input['two_column_text_padding_bottom'] ?? 20)));
        $twoColumnTextPaddingOuter=max(0,min(80,(int)($input['two_column_text_padding_outer'] ?? 20)));
        $statusRecipientEmail=$this->normalizeEmail($input['status_recipient_email'] ?? '');
        if ($statusRecipientEmail === '') { throw new RuntimeException('Bitte eine gültige Empfängeradresse für die Newsletter-Statusmail eingeben.'); }
        $showLogo = !empty($input['show_logo']);
        $headerTitle = mb_substr(trim((string)($input['header_title'] ?? '')), 0, 190);
        $headerText = mb_substr(trim((string)($input['header_text'] ?? '')), 0, 1000);
        $footerText = mb_substr(trim((string)($input['footer_text'] ?? '')), 0, 2000);
        $infoHeaderText = mb_substr(trim((string)($input['info_header_text'] ?? '')), 0, 1000);
        $infoFooterText = mb_substr(trim((string)($input['info_footer_text'] ?? '')), 0, 2000);
        $companyPresentationSubject=mb_substr(trim((string)($input['company_presentation_subject'] ?? '')),0,255);
        $companyPresentationBody=$this->sanitizeRichText((string)($input['company_presentation_body'] ?? ''));
        if ($companyPresentationSubject==='' || trim(strip_tags($companyPresentationBody))==='') { throw new RuntimeException('Bitte Betreff und Inhalt der Unternehmensvorstellung vollständig ausfüllen.'); }
        $this->saveSetting('newsletter_send_limit_per_hour', (string)$hourlyLimit, 'number', 'Newsletter-Mails pro Stunde', 'Globales Versandlimit innerhalb eines rollierenden 60-Minuten-Fensters.');
        $this->saveSetting('newsletter_send_batch_size', (string)$batchSize, 'number', 'Newsletter-Batchgröße', 'Maximale Anzahl E-Mails pro Queue-Lauf.');
        $this->saveSetting('newsletter_mail_width',(string)$mailWidth,'number','Breite der Newsletter-Mail','Maximale Inhaltsbreite von Newsletter und Info-Mail in Pixel.');
        $this->saveSetting('newsletter_column_gap',(string)$columnGap,'number','Spaltenabstand im Newsletter','Horizontaler Abstand zwischen den beiden Inhalten eines 2-Spalten-Bausteins in Pixel.');
        $this->saveSetting('newsletter_two_column_background_color',$twoColumnBackgroundColor,'color','Hintergrundfarbe des 2-Spalten-Bausteins','Wird verwendet, wenn im Baustein „Hellgrauer Hintergrund“ gewählt ist.');
        $this->saveSetting('newsletter_two_column_ratios',$twoColumnRatios,'text','Verteilungen des 2-Spalten-Bausteins','Kommagetrennte Auswahlwerte; beide Anteile müssen zusammen 100 ergeben.');
        $this->saveSetting('newsletter_two_column_text_padding_top',(string)$twoColumnTextPaddingTop,'number','Textabstand oben im 2-Spalten-Baustein','Innenabstand oben bei aktiviertem Hintergrund.');
        $this->saveSetting('newsletter_two_column_text_padding_bottom',(string)$twoColumnTextPaddingBottom,'number','Textabstand unten im 2-Spalten-Baustein','Innenabstand unten bei aktiviertem Hintergrund.');
        $this->saveSetting('newsletter_two_column_text_padding_outer',(string)$twoColumnTextPaddingOuter,'number','Äußerer Textabstand im 2-Spalten-Baustein','Rechts bei rechter Textspalte, links bei linker Textspalte; an der inneren Spaltenkante gilt 0 Pixel.');
        $this->saveSetting('newsletter_queue_status_recipient_email',$statusRecipientEmail,'text','Empfänger der Newsletter-Statusmail','Erhält nach Abschluss oder Abbruch einer Newsletter-Queue eine einmalige Zusammenfassung.');
        $this->saveSetting('newsletter_show_logo', $showLogo ? '1' : '0', 'bool', 'Logo im Newsletter-Header', 'Zeigt das zentral gepflegte Logo im Newsletter-Header.');
        $this->saveSetting('newsletter_header_title', $headerTitle, 'text', 'Newsletter-Header Titel', 'Grundtitel für klassische und kompakte Newsletter.');
        $this->saveSetting('newsletter_header_text', $headerText, 'text', 'Newsletter-Header Zusatztext', 'Optionaler Zusatztext im Newsletter-Header.');
        $this->saveSetting('newsletter_footer_text', $footerText, 'text', 'Newsletter-Footer', 'Text oberhalb des technisch verpflichtenden Abmeldelinks.');
        $this->saveSetting('newsletter_info_header_text', $infoHeaderText, 'text', 'Info-Mail Header', 'Optionaler schlichter Kopftext für Info-Mails.');
        $this->saveSetting('newsletter_info_footer_text', $infoFooterText, 'text', 'Info-Mail Footer', 'Optionaler zentraler Zusatz unterhalb des kampagnenbezogenen Signaturbausteins.');
        $this->saveSetting('newsletter_company_presentation_subject',$companyPresentationSubject,'text','Unternehmensvorstellung Betreff','Zentraler Betreff für den Versand einer Unternehmensvorstellung aus einem Lead.');
        $this->saveSetting('newsletter_company_presentation_body',$companyPresentationBody,'html','Unternehmensvorstellung Inhalt','Zentraler Rich-Text-Inhalt für den Versand einer Unternehmensvorstellung aus einem Lead.');
        return ['hourly_limit'=>$hourlyLimit,'batch_size'=>$batchSize,'mail_width'=>$mailWidth,'column_gap'=>$columnGap,'two_column_background_color'=>$twoColumnBackgroundColor,'two_column_ratios'=>$twoColumnRatios,'two_column_ratio_options'=>$twoColumnRatioOptions,'two_column_text_padding_top'=>$twoColumnTextPaddingTop,'two_column_text_padding_bottom'=>$twoColumnTextPaddingBottom,'two_column_text_padding_outer'=>$twoColumnTextPaddingOuter,'status_recipient_email'=>$statusRecipientEmail,'show_logo'=>$showLogo];
    }

    public function queueOverview(): array
    {
        $settings = $this->settings();
        $filter=$this->queueFilter();
        $scalar=function(string $sql)use($filter):mixed{$s=$this->pdo->prepare($sql.' AND '.$filter['where']);$s->execute($filter['params']);return $s->fetchColumn();};
        $globalSent = (int)($this->pdo->query("SELECT COUNT(*) FROM newsletter_deliveries WHERE status='sent' AND sent_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)")->fetchColumn() ?: 0);
        $sent=(int)$scalar("SELECT COUNT(*) FROM newsletter_deliveries d JOIN newsletter_campaigns c ON c.id=d.campaign_id WHERE d.status='sent' AND d.sent_at>=DATE_SUB(NOW(),INTERVAL 1 HOUR)");
        $pending = (int)$scalar("SELECT COUNT(*) FROM newsletter_deliveries d JOIN newsletter_campaigns c ON c.id=d.campaign_id WHERE d.status IN ('pending','sending')");
        $ready=$pending; $scheduledCampaigns=0; $nextScheduledAt=null;
        if ($this->campaignScheduleSchemaReady()) {
            $ready=(int)$scalar("SELECT COUNT(*) FROM newsletter_deliveries d INNER JOIN newsletter_campaigns c ON c.id=d.campaign_id WHERE d.status IN ('pending','sending') AND c.status IN ('queued','sending') AND (c.scheduled_at IS NULL OR c.scheduled_at<=NOW())");
            $scheduledCampaigns=(int)$scalar("SELECT COUNT(*) FROM newsletter_campaigns c WHERE status='queued' AND scheduled_at>NOW()");
            $nextScheduledAt=$scalar("SELECT MIN(scheduled_at) FROM newsletter_campaigns c WHERE status='queued' AND scheduled_at>NOW()") ?: null;
        }
        return ['hourly_limit'=>(int)$settings['hourly_limit'],'batch_size'=>(int)$settings['batch_size'],'sent_last_hour'=>$sent,'remaining_this_hour'=>max(0,(int)$settings['hourly_limit']-$globalSent),'pending'=>$pending,'ready'=>$ready,'scheduled_campaigns'=>$scheduledCampaigns,'next_scheduled_at'=>$nextScheduledAt];
    }

    private function queueFilter(): array
    {
        if($this->activeQueueFilter!==null)return $this->activeQueueFilter;
        $access=$this->leadAccess(false);
        $filter=(new LeadNewsletterContext($this->pdo))->filter($access?->actor??0,$access?->tenant??0);
        $filter['where']='('.$filter['where'].') AND '.$this->scopeSql('c',true);
        return $filter;
    }

    public function processQueue(bool $background=false): array
    {
        $policy=new LeadNewsletterContext($this->pdo);$scope=$policy->workerFilter();
        if(!$background && !$this->globalWorker){$request=$this->queueFilter();$scope=['where'=>'('.$scope['where'].') AND ('.$request['where'].')','params'=>$scope['params']+$request['params']];}
        $before=$this->queueWorker;$beforeFilter=$this->activeQueueFilter;
        $this->queueWorker=true;$this->activeQueueFilter=$scope;
        try{return $this->runQueue();}finally{$this->queueWorker=$before;$this->activeQueueFilter=$beforeFilter;}
    }

    private function runQueue(): array
    {
        $binding=NewsletterTenantScope::binding($this->pdo);
        if($binding && (int)$binding['is_active'])return $this->processTenantQueue();
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        $lock = $this->pdo->query("SELECT GET_LOCK('weconnect_newsletter_queue',0)");
        if (!$lock || (int)$lock->fetchColumn() !== 1) {
            return $this->queueOverview() + ['processed'=>0,'rate_limited'=>false,'busy'=>true];
        }
        try {
            $filter=$this->queueFilter();
            $reset=$this->pdo->prepare("UPDATE newsletter_deliveries d JOIN newsletter_campaigns c ON c.id=d.campaign_id SET d.status='pending',d.updated_at=NOW() WHERE d.status='sending' AND d.updated_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE) AND ".$filter['where']);
            $reset->execute($filter['params']);
            $this->processCompletionNotifications(5);
            $queue = $this->queueOverview();
            $available = min((int)$queue['batch_size'], (int)$queue['remaining_this_hour']);
            if ($available < 1) { return $queue + ['processed'=>0,'rate_limited'=>true,'busy'=>false]; }
            $scheduleClause=$this->campaignScheduleSchemaReady() ? " AND (scheduled_at IS NULL OR scheduled_at<=NOW()) ORDER BY COALESCE(scheduled_at,queued_at),queued_at,id" : ' ORDER BY queued_at,id';
            $next=$this->pdo->prepare("SELECT id FROM newsletter_campaigns c WHERE status IN ('queued','sending') AND ".$filter['where'].$scheduleClause." LIMIT 1");
            $next->execute($filter['params']);$campaign=$next->fetch();
            if (!$campaign) { return $queue + ['processed'=>0,'rate_limited'=>false,'busy'=>false]; }
            $before = $this->progress((int)$campaign['id']);
            $progress = $this->processBatch((int)$campaign['id'], $available, false);
            $this->notifyCampaignCompletion((int)$campaign['id']);
            return $this->queueOverview() + [
                'processed'=>max(0,(int)$progress['sent']+(int)$progress['failed']-(int)$before['sent']-(int)$before['failed']),
                'campaign_id'=>(int)$campaign['id'],
                'campaign_progress'=>$progress,
                'rate_limited'=>false,
                'busy'=>false,
            ];
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('weconnect_newsletter_queue')");
        }
    }

    public function processCronQueue():array
    {
        $worker=new self($this->pdo,null,$this->transportFactory);$worker->globalWorker=true;return $worker->processQueue(true);
    }
    private function processTenantQueue():array
    {
        $scope=$this->globalWorker?null:$this->tenantScope();
        $lock=$this->pdo->query("SELECT GET_LOCK('weconnect_newsletter_queue',0)");
        if((int)$lock->fetchColumn()!==1)return $this->queueOverview()+['processed'=>0,'rate_limited'=>false,'busy'=>true];
        try{
            $leadFilter=$this->queueFilter();
            $filter='('.$leadFilter['where'].') AND '.($scope?$scope->campaigns('c'):'1=1');
            $query=function(string $sql)use($leadFilter):\PDOStatement{$q=$this->pdo->prepare($sql);$q->execute($leadFilter['params']);return $q;};
            $query("UPDATE newsletter_deliveries d JOIN newsletter_campaigns c ON c.id=d.campaign_id SET d.status='pending',d.updated_at=NOW() WHERE ".$filter." AND d.status='sending' AND d.updated_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
            $rows=$query("SELECT c.* FROM newsletter_campaigns c WHERE ".$filter." AND c.status IN ('queued','sending') AND (c.scheduled_at IS NULL OR c.scheduled_at<=NOW()) ORDER BY COALESCE(c.scheduled_at,c.queued_at),c.id")->fetchAll();
            $stats=$this->queueOverview();$available=min($stats['batch_size'],$stats['remaining_this_hour']);$processed=0;$blocked=0;
            foreach($rows as $row){
                if($available<1)break;
                try{
                    $worker=new self($this->pdo,NewsletterTenantScope::worker($this->pdo,$row),$this->transportFactory);$worker->queueWorker=true;
                    $worker->tenantScope()->assertCampaign($row);
                    $before=$worker->progress((int)$row['id']);$after=$worker->processBatch((int)$row['id'],$available,false);
                    $count=max(0,$after['sent']+$after['failed']-$before['sent']-$before['failed']);$available-=$count;$processed+=$count;
                    $worker->notifyCampaignCompletion((int)$row['id']);
                }catch(\DomainException|RuntimeException $e){
                    if($e instanceof RuntimeException && $e->getCode()!==403)throw $e;
                    $blocked++;
                }
            }
            if($this->completionNotificationSchemaReady()){
                $rows=$query("SELECT c.* FROM newsletter_campaigns c WHERE ".$filter." AND c.status IN ('sent','failed','cancelled') AND c.completion_notified_at IS NULL ORDER BY c.id")->fetchAll();
                $attempted=0;
                foreach($rows as $row){try{$worker=new self($this->pdo,NewsletterTenantScope::worker($this->pdo,$row),$this->transportFactory);$worker->queueWorker=true;$worker->tenantScope()->assertCampaign($row);$worker->notifyCampaignCompletion((int)$row['id']);if(++$attempted>=5)break;}catch(\DomainException|RuntimeException $e){if($e instanceof RuntimeException && $e->getCode()!==403)throw $e;}}
            }
            return $this->queueOverview()+['processed'=>$processed,'blocked'=>$blocked,'rate_limited'=>$available<1,'busy'=>false];
        }finally{$this->pdo->query("SELECT RELEASE_LOCK('weconnect_newsletter_queue')");}
    }

    public function filterOptions(): array
    {
        if($this->tenantScope() && !$this->tenantScope()->general())throw new RuntimeException('Dieser Bereich ist nicht verfügbar.');
        $countries = $this->pdo->query("SELECT DISTINCT country_code FROM customers WHERE TRIM(COALESCE(country_code,''))<>'' ORDER BY country_code")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $languages = $this->pdo->query("SELECT DISTINCT language_code FROM customers WHERE TRIM(COALESCE(language_code,''))<>'' ORDER BY language_code")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $departments = $this->pdo->query("SELECT DISTINCT department FROM customer_contacts WHERE TRIM(COALESCE(department,''))<>'' ORDER BY department")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $tags = [];
        if (\App\Core\DatabaseSchema::cachedTableExists($this->pdo, 'customer_tags')) {
            $tags = $this->pdo->query('SELECT id,name FROM customer_tags WHERE is_active=1 ORDER BY sort_order,name')->fetchAll() ?: [];
        }
        return compact('countries', 'languages', 'departments', 'tags');
    }

    public function createCustomerList(array $input, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->createCustomerListScoped($input, $userId); }
        $this->beginWrite();
        try { $result=$this->createCustomerListScoped($input, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function createCustomerListScoped(array $input, int $userId): array
    {
        if($this->tenantScope() && !$this->tenantScope()->general())throw new RuntimeException('Dieser Bereich ist nicht verfügbar.');
        $name = $this->required($input['name'] ?? '', 'Bitte eine Bezeichnung für die Empfängerliste eingeben.', 190);
        $filters = [
            'customer_status' => $this->allowed($input['customer_status'] ?? 'active', ['active', 'inactive', 'blocked', 'archived', ''], 'active'),
            'customer_type' => $this->allowed($input['customer_type'] ?? '', ['customer', 'prospect', 'partner', 'other', ''], ''),
            'country_code' => strtoupper(mb_substr(trim((string)($input['country_code'] ?? '')), 0, 8)),
            'language_code' => strtolower(mb_substr(trim((string)($input['language_code'] ?? '')), 0, 8)),
            'department' => mb_substr(trim((string)($input['department'] ?? '')), 0, 150),
            'tag_id' => max(0, (int)($input['tag_id'] ?? 0)),
            'primary_only' => !empty($input['primary_only']),
            'include_company_email' => !empty($input['include_company_email']),
        ];
        $recipients = $this->customerRecipients($filters);
        return $this->storeList($name, 'customers', $filters, null, $recipients, $userId);
    }

    public function createExcelList(array $file, string $name, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->createExcelListScoped($file, $name, $userId); }
        $this->beginWrite();
        try { $result=$this->createExcelListScoped($file, $name, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function createExcelListScoped(array $file, string $name, int $userId): array
    {
        if($this->tenantScope() && !$this->tenantScope()->general())throw new RuntimeException('Dieser Bereich ist nicht verfügbar.');
        $name = $this->required($name, 'Bitte eine Bezeichnung für die Empfängerliste eingeben.', 190);
        $import=$this->excelImport($file);
        return $this->storeList($name, 'excel', $import['filters'], $import['filename'], $import['recipients'], $userId);
    }

    public function updateExcelList(int $id, string $name, array $file): array
    {
        $scope=$this->tenantScope();
        if(!$scope){ return $this->updateExcelListScoped($id, $name, $file); }
        $this->beginWrite();
        try { $result=$this->updateExcelListScoped($id, $name, $file); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function updateExcelListScoped(int $id, string $name, array $file): array
    {
        $this->assertListManagementSchema();
        $list=$this->findList($id) ?? throw new RuntimeException('Die Empfängerliste wurde nicht gefunden.');
        if ((string)$list['source_type'] !== 'excel') { throw new RuntimeException('Nur importierte Excel-Listen können hier bearbeitet werden.'); }
        $name=$this->required($name,'Bitte eine Bezeichnung für die Empfängerliste eingeben.',190);
        $hasWorkbook=(int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$hasWorkbook) {
            $statement=$this->pdo->prepare('UPDATE newsletter_recipient_lists SET name=:name,updated_at=NOW() WHERE id=:id');
            $statement->execute([':name'=>$name,':id'=>$id]);
            return $this->findList($id,true) ?? throw new RuntimeException('Die Empfängerliste konnte nicht gespeichert werden.');
        }

        $import=$this->excelImport($file);
        $recipients=$this->deduplicateRecipients($import['recipients']);
        $this->beginWrite();
        try {
            $update=$this->pdo->prepare('UPDATE newsletter_recipient_lists SET name=:name,filter_json=:filters,source_filename=:filename,recipient_count=:count,updated_at=NOW() WHERE id=:id');
            $update->execute([':name'=>$name,':filters'=>$this->json($import['filters']),':filename'=>$import['filename'],':count'=>count($recipients),':id'=>$id]);
            $this->pdo->prepare('DELETE FROM newsletter_recipients WHERE list_id=:id')->execute([':id'=>$id]);
            $this->insertListRecipients($id,$recipients);
            $this->commitWrite();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->rollbackWrite(); }
            throw $exception;
        }
        return $this->findList($id,true) ?? throw new RuntimeException('Die Empfängerliste konnte nicht gespeichert werden.');
    }

    public function deleteExcelList(int $id): array
    {
        $scope=$this->tenantScope();
        if(!$scope){ return $this->deleteExcelListScoped($id); }
        $this->beginWrite();
        try { $result=$this->deleteExcelListScoped($id); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function deleteExcelListScoped(int $id): array
    {
        $this->assertListManagementSchema();
        $list=$this->findList($id) ?? throw new RuntimeException('Die Empfängerliste wurde nicht gefunden.');
        if ((string)$list['source_type'] !== 'excel') { throw new RuntimeException('Nur importierte Excel-Listen können gelöscht werden.'); }
        $campaigns=$this->pdo->prepare('SELECT COUNT(*) FROM newsletter_campaigns WHERE '.$this->scopeSql('', true).' AND list_id=:id');
        $campaigns->execute([':id'=>$id]);
        $campaignCount=(int)$campaigns->fetchColumn();
        if ($campaignCount > 0) {
            $this->pdo->prepare('UPDATE newsletter_recipient_lists SET archived_at=NOW(),updated_at=NOW() WHERE id=:id')->execute([':id'=>$id]);
            return ['id'=>$id,'name'=>(string)$list['name'],'campaign_count'=>$campaignCount,'archived'=>true];
        }
        $this->pdo->prepare('DELETE FROM newsletter_recipient_lists WHERE '.$this->scopeSql().' AND id=:id')->execute([':id'=>$id]);
        return ['id'=>$id,'name'=>(string)$list['name'],'campaign_count'=>0,'archived'=>false];
    }

    public function lists(?int $includeArchivedId = null): array
    {
        if($this->tenantScope() && !$this->tenantScope()->general())return [];
        if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_recipient_lists','archived_at')) {
            $statement=$this->pdo->prepare('SELECT * FROM newsletter_recipient_lists WHERE '.$this->scopeSql().' AND (archived_at IS NULL'.($includeArchivedId ? ' OR id=:include_id' : '').') ORDER BY name,id');
            $statement->execute($includeArchivedId ? [':include_id'=>$includeArchivedId] : []);
            $lists=$statement->fetchAll() ?: [];
        } else {
            $lists=$this->pdo->query('SELECT * FROM newsletter_recipient_lists WHERE '.$this->scopeSql().' ORDER BY name,id')->fetchAll() ?: [];
        }
        $supported=['email','first_name','last_name','company_name','country_code','language_code','department'];
        $samples=[];
        if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_recipients','custom_fields_json')) {
            $sampleRows=$this->pdo->query('SELECT r.list_id,r.email,r.first_name,r.last_name,r.company_name,r.country_code,r.language_code,r.department,r.custom_fields_json FROM newsletter_recipients r INNER JOIN (SELECT list_id,MIN(id) id FROM newsletter_recipients WHERE status<>"invalid" GROUP BY list_id) first_recipient ON first_recipient.id=r.id JOIN newsletter_recipient_lists scoped_list ON scoped_list.id=r.list_id WHERE '.$this->scopeSql('scoped_list'))->fetchAll() ?: [];
            foreach ($sampleRows as $sample) {
                $sample['custom_fields']=json_decode((string)($sample['custom_fields_json'] ?? ''),true) ?: [];
                unset($sample['custom_fields_json']);
                $samples[(int)$sample['list_id']]=$sample;
            }
        }
        foreach ($lists as &$list) {
            $fields=['email'];
            $source=[];
            if ((string)($list['source_type'] ?? '') === 'customers') {
                $fields=$supported;
            } else {
                $source=json_decode((string)($list['filter_json'] ?? ''),true);
                $mapping=is_array($source['mapping'] ?? null) ? $source['mapping'] : [];
                foreach ($supported as $field) {
                    if ($field !== 'email' && array_key_exists($field,$mapping)) { $fields[]=$field; }
                }
            }
            $list['personalization_fields']=$fields;
            $list['personalization_custom_fields']=is_array($source['source_fields'] ?? null) ? array_values($source['source_fields']) : [];
            $list['personalization_sample']=$samples[(int)$list['id']] ?? [];
        }
        unset($list);
        return $lists;
    }

    /**
     * Nutzerauftrag 18.11.2026: dynamic list "Budget-Bearbeiter" of the current tenant.
     * Created on first use and aligned with the current budget assignments (BudgetNewsletterRecipients);
     * queueCampaign() aligns it again inside the queue transaction, so a dispatch always uses the current state.
     * Returns null when the budget planning is not enabled for the tenant or lists are not available.
     */
    public function budgetEditorList(int $userId): ?array
    {
        $tenant=$this->budgetListTenant();
        if(!(new BudgetNewsletterRecipients($this->pdo))->available($tenant))return null;
        if($this->tenantScope() && !$this->tenantScope()->general())return null;
        $lock='weconnect_budget_newsletter_list_'.$tenant;
        if((int)$this->pdo->query('SELECT GET_LOCK('.$this->pdo->quote($lock).',10)')->fetchColumn()!==1)throw new RuntimeException('Die Liste „'.BudgetNewsletterRecipients::LIST_NAME.'“ wird gerade aktualisiert. Bitte erneut versuchen.');
        try{
            $this->beginWrite();
            try{
                $list=$this->findBudgetEditorList($tenant,true);
                if(!$list){
                    try{
                        $statement=$this->pdo->prepare('INSERT INTO newsletter_recipient_lists ('.$this->tenantInsertColumns().'name,source_type,filter_json,source_filename,recipient_count,created_by,created_at,updated_at) VALUES ('.$this->tenantInsertValues().':name,"budget_editors",:filters,NULL,0,:user,NOW(),NOW())');
                        $statement->execute([':name'=>BudgetNewsletterRecipients::LIST_NAME,':filters'=>$this->json($this->budgetListConfig($tenant)),':user'=>$userId ?: null]);
                    }catch(\PDOException $e){
                        throw new RuntimeException('Die Liste „'.BudgetNewsletterRecipients::LIST_NAME.'“ ist noch nicht installiert. Bitte Migration 512 ausführen.',0,$e);
                    }
                    $list=$this->findBudgetEditorList($tenant,true) ?? throw new RuntimeException('Die Liste „'.BudgetNewsletterRecipients::LIST_NAME.'“ konnte nicht angelegt werden.');
                }
                $this->refreshBudgetEditorList($list,$tenant);
                $this->commitWrite();
            }catch(Throwable $e){ if($this->pdo->inTransaction())$this->rollbackWrite(); throw $e; }
        }finally{ $this->pdo->query('SELECT RELEASE_LOCK('.$this->pdo->quote($lock).')'); }
        return $this->findList((int)$list['id']);
    }

    /** True for a campaign that sends an info mail to the budget list of the current tenant. */
    public function isBudgetEditorCampaign(array $campaign): bool
    {
        if((string)($campaign['design_style']??'')!=='info_mail' || (string)($campaign['recipient_mode']??'')!=='list')return false;
        $tenant=$this->budgetListTenant();
        if(!(new BudgetNewsletterRecipients($this->pdo))->available($tenant))return false;
        $list=$this->findBudgetEditorList($tenant);
        return $list!==null && (int)$list['id']===(int)($campaign['list_id']??0);
    }

    public function withQueueGuard(\Closure $guard): self
    {
        $this->queueGuard=$guard;
        return $this;
    }

    /** Most recent draft info mail to the budget list (re-opened by the budget button instead of a new draft). */
    public function latestBudgetEditorDraft(int $listId): ?array
    {
        $deleted=$this->campaignDeletionSchemaReady() ? ' AND c.deleted_at IS NULL' : '';
        $statement=$this->pdo->prepare('SELECT c.id FROM newsletter_campaigns c WHERE '.$this->scopeSql('c',true).' AND c.list_id=:list AND c.status="draft" AND c.design_style="info_mail" AND c.recipient_mode="list"'.$deleted.' ORDER BY c.updated_at DESC,c.id DESC LIMIT 1');
        $statement->execute([':list'=>$listId]);
        $id=(int)($statement->fetchColumn() ?: 0);
        return $id>0 ? $this->findCampaign($id) : null;
    }

    private function budgetListTenant(): int
    {
        $scope=$this->tenantScope();
        return $scope ? $scope->tenant : BudgetAccess::currentTenant($this->pdo);
    }

    private function budgetListConfig(int $tenant): array
    {
        return ['dynamic'=>'budget_editors','tenant_id'=>$tenant,'mapping'=>['first_name'=>'Vorname','last_name'=>'Nachname','department'=>'Budget-Abteilung'],'source_fields'=>[['key'=>BudgetNewsletterRecipients::LINK_KEY,'label'=>BudgetNewsletterRecipients::LINK_LABEL]]];
    }

    private function findBudgetEditorList(int $tenant,bool $lock=false): ?array
    {
        if($tenant<1)return null;
        $archived=\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(),'newsletter_recipient_lists','archived_at') ? ' AND archived_at IS NULL' : '';
        $statement=$this->pdo->prepare('SELECT * FROM newsletter_recipient_lists WHERE '.$this->scopeSql().' AND source_type="budget_editors"'.$archived.' ORDER BY id'.($lock && $this->pdo->inTransaction() ? ' FOR UPDATE' : ''));
        $statement->execute();
        foreach($statement->fetchAll() ?: [] as $list){
            $config=json_decode((string)($list['filter_json']??''),true);
            if(is_array($config) && (int)($config['tenant_id']??0)===$tenant)return $list;
        }
        return null;
    }

    /**
     * Aligns the stored recipients with the current budget assignments. Unchanged rows are not written.
     * Recipients that are no longer part of the list are deleted only without delivery history;
     * otherwise they are marked invalid, because deliveries reference them (ON DELETE CASCADE in production).
     */
    private function refreshBudgetEditorList(array $list,int $tenant): void
    {
        $source=new BudgetNewsletterRecipients($this->pdo);
        $link=$source->link($tenant,$this->absoluteMailUrl(BudgetNewsletterRecipients::OVERVIEW_PATH));
        $desired=[];
        foreach($source->recipients($tenant,$link) as $recipient)$desired[$recipient['email']]=$recipient;
        $listId=(int)$list['id'];
        $existing=$this->pdo->prepare('SELECT id,email,first_name,last_name,department,custom_fields_json,status FROM newsletter_recipients WHERE list_id=:list');
        $existing->execute([':list'=>$listId]);
        $stored=[];
        foreach($existing->fetchAll() ?: [] as $row)$stored[$this->normalizeEmail($row['email'])]=$row;
        $update=$this->pdo->prepare('UPDATE newsletter_recipients SET first_name=:first,last_name=:last,department=:department,custom_fields_json=:custom_fields,status=:status WHERE id=:id');
        $new=[];
        foreach($desired as $email=>$recipient){
            $row=$stored[$email]??null;
            if($row===null){$new[]=$recipient;continue;}
            $values=[':first'=>$recipient['first_name']?:null,':last'=>$recipient['last_name']?:null,':department'=>$recipient['department']?:null,':custom_fields'=>$this->json($recipient['custom_fields'])];
            $status=(string)$row['status']==='invalid'?'active':(string)$row['status'];
            if($row['first_name']!==$values[':first']||$row['last_name']!==$values[':last']||$row['department']!==$values[':department']||json_decode((string)$row['custom_fields_json'],true)!==$recipient['custom_fields']||$status!==(string)$row['status']){
                $update->execute($values+[':status'=>$status,':id'=>(int)$row['id']]);
            }
        }
        if($new!==[])$this->insertListRecipients($listId,$new);
        $used=$this->pdo->prepare('SELECT 1 FROM newsletter_deliveries WHERE recipient_id=:id LIMIT 1');
        foreach($stored as $email=>$row){
            if(isset($desired[$email]) || (string)$row['status']==='invalid')continue;
            $used->execute([':id'=>(int)$row['id']]);
            if($used->fetchColumn())$this->pdo->prepare('UPDATE newsletter_recipients SET status="invalid" WHERE id=:id')->execute([':id'=>(int)$row['id']]);
            else $this->pdo->prepare('DELETE FROM newsletter_recipients WHERE id=:id AND list_id=:list')->execute([':id'=>(int)$row['id'],':list'=>$listId]);
        }
        $config=$this->json($this->budgetListConfig($tenant));
        if((int)$list['recipient_count']!==count($desired) || (string)$list['filter_json']!==$config || (string)$list['name']!==BudgetNewsletterRecipients::LIST_NAME){
            $this->pdo->prepare('UPDATE newsletter_recipient_lists SET name=:name,filter_json=:filters,recipient_count=:count,updated_at=NOW() WHERE id=:id')->execute([':name'=>BudgetNewsletterRecipients::LIST_NAME,':filters'=>$config,':count'=>count($desired),':id'=>$listId]);
        }
    }

    public function customerContactPreset(int $contactId): array
    {
        $this->tenantScope()?->guard();
        $statement=$this->pdo->prepare('SELECT cc.*,c.name customer_name,c.main_customer_number,c.city customer_city,c.country_code customer_country_code,c.language_code customer_language_code FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id WHERE cc.id=:id LIMIT 1');
        $statement->execute([':id'=>$contactId]);
        $contact=$statement->fetch() ?: [];
        if (!$contact) { throw new RuntimeException('Kundenkontakt nicht gefunden.'); }
        $this->tenantScope()?->customer((int)$contact['customer_id']);
        $email=$this->normalizeEmail($contact['email'] ?? '');
        if ($email==='') { throw new RuntimeException('Beim Kundenkontakt ist keine gültige E-Mail-Adresse hinterlegt.'); }
        $name=trim((string)($contact['title'] ?? '').' '.(string)($contact['first_name'] ?? '').' '.(string)($contact['last_name'] ?? ''));
        $briefanrede=$this->customerContactFormalSalutation($contact);
        $customFields=[
            'briefanrede'=>$briefanrede,
            'anrede'=>$briefanrede,
            'titel'=>trim((string)($contact['title'] ?? '')),
            'position'=>trim((string)($contact['position'] ?? '')),
            'telefon'=>trim((string)($contact['phone'] ?? '')),
            'mobil'=>trim((string)($contact['mobile'] ?? '')),
            'kundennummer'=>trim((string)($contact['main_customer_number'] ?? '')),
            'kundenort'=>trim((string)($contact['customer_city'] ?? '')),
        ];
        $recipientContext=[
            'email'=>$email,
            'first_name'=>(string)($contact['first_name'] ?? ''),
            'last_name'=>(string)($contact['last_name'] ?? ''),
            'company_name'=>(string)($contact['customer_name'] ?? ''),
            'country_code'=>(string)($contact['customer_country_code'] ?? ''),
            'language_code'=>(string)($contact['customer_language_code'] ?? ''),
            'department'=>(string)($contact['department'] ?? ''),
            'custom_fields'=>$customFields,
        ];
        return [
            'contact'=>$contact,
            'recipient_line'=>$name!=='' ? $name.' <'.$email.'>' : $email,
            'salutation_formal'=>$briefanrede,
            'recipient_context'=>$recipientContext,
        ];
    }

    public function leadContactPreset(int $leadId): array
    {
        if($access=$this->leadAccess())$access->requireRecord($leadId);
        $this->tenantScope()?->lead($leadId);
        $statement=$this->pdo->prepare('SELECT l.id lead_id,l.subject lead_subject,l.customer_id,l.metadata_json,cc.id contact_id FROM leads l LEFT JOIN customer_contacts cc ON cc.id=l.customer_contact_id AND cc.customer_id=l.customer_id WHERE l.id=:id LIMIT 1');
        $statement->execute([':id'=>$leadId]);
        $lead=$statement->fetch() ?: [];
        if (!$lead) { throw new RuntimeException('Lead nicht gefunden.'); }
        if ((int)($lead['contact_id'] ?? 0)>0) { return $this->customerContactPreset((int)$lead['contact_id']) + ['lead'=>$lead]; }

        $metadata=json_decode((string)($lead['metadata_json'] ?? ''),true);
        return $this->companyEmailPreset((int)$lead['customer_id'], is_array($metadata) ? ($metadata['recipient_email'] ?? null) : null) + ['lead'=>$lead];
    }

    private function companyEmailPreset(int $customerId, ?string $recipientEmail = null): array
    {
        $this->tenantScope()?->customer($customerId);
        $customer=$this->pdo->prepare('SELECT id customer_id,name customer_name,main_customer_number,city customer_city,country_code customer_country_code,language_code customer_language_code,email FROM customers WHERE id=:id LIMIT 1');
        $customer->execute([':id'=>$customerId]);
        $contact=$customer->fetch() ?: [];
        if (!$contact) { throw new RuntimeException('Das Unternehmen des Leads wurde nicht gefunden.'); }
        $email=$this->normalizeEmail($recipientEmail ?? $contact['email'] ?? '');
        if ($email==='') { throw new RuntimeException('Beim Unternehmen ist keine gültige allgemeine E-Mail-Adresse hinterlegt.'); }
        $contact+=['id'=>0,'customer_id'=>$customerId,'salutation'=>'','title'=>'','first_name'=>'','last_name'=>'','position'=>'','department'=>'','phone'=>'','mobile'=>''];
        $contact['email']=$email;
        $briefanrede='Sehr geehrte Damen und Herren';
        $recipientContext=[
            'email'=>$email,'first_name'=>'','last_name'=>'','company_name'=>(string)$contact['customer_name'],
            'country_code'=>(string)($contact['customer_country_code'] ?? ''),'language_code'=>(string)($contact['customer_language_code'] ?? ''),'department'=>'',
            'custom_fields'=>['briefanrede'=>$briefanrede,'anrede'=>$briefanrede,'titel'=>'','position'=>'','telefon'=>'','mobil'=>'','kundennummer'=>(string)($contact['main_customer_number'] ?? ''),'kundenort'=>(string)($contact['customer_city'] ?? '')],
        ];
        return ['contact'=>$contact,'recipient_line'=>$email,'salutation_formal'=>$briefanrede,'recipient_context'=>$recipientContext];
    }

    public function companyPresentationRecipientPreset(int $customerId, int $contactId): array
    {
        if ($customerId < 1) { throw new RuntimeException('Das Unternehmen wurde nicht gefunden.'); }
        if ($contactId > 0) {
            $preset=$this->customerContactPreset($contactId);
            if ((int)$preset['contact']['customer_id'] !== $customerId) {
                throw new RuntimeException('Der gewählte Ansprechpartner gehört nicht zu diesem Unternehmen.');
            }
            return $preset;
        }
        return $this->companyEmailPreset($customerId);
    }

    /** Called only inside the successful queue transaction, using its immutable recipient snapshot. */
    private function createCompanyPresentationLead(array $campaign): int
    {
        if ((int)($campaign['system_lead_id'] ?? 0)>0 || !$this->isPendingCompanyPresentation($campaign)) { return 0; }
        $customerId=(int)($campaign['system_customer_id'] ?? 0);
        $contactId=(int)($campaign['system_customer_contact_id'] ?? 0);
        $userId=(int)($campaign['created_by'] ?? 0);
        if ($customerId < 1 || $userId < 1) { throw new RuntimeException('Unternehmen oder verantwortlicher Benutzer fehlt.'); }
        $recipient=$campaign['direct_recipients'][0];
        $email=$this->normalizeEmail($recipient['email'] ?? '');
        $custom=json_decode((string)($recipient['custom_fields_json'] ?? ''),true) ?: [];
        $contactName=trim((string)($custom['titel'] ?? '').' '.(string)($recipient['first_name'] ?? '').' '.(string)($recipient['last_name'] ?? ''));
        $subject='Unternehmensvorstellung · '.($contactName!=='' ? $contactName : (string)($recipient['company_name'] ?? ''));
        $sourceReference='company_presentation:'.bin2hex(random_bytes(16));
        $metadata=$this->json([
            'workflow'=>'company_presentation',
            'customer_id'=>$customerId,
            'customer_contact_id'=>$contactId ?: null,
            'recipient_email'=>$email,
            'recipient_kind'=>(string)($recipient['presentation_recipient_kind'] ?? ($contactId>0 ? 'customer_contact' : 'company_email')),
            'newsletter_campaign_id'=>(int)$campaign['id'],
        ]);
        $access=$this->campaignAccess($campaign,true);
        if($access){
            $access->validateReferences($customerId,$contactId,0,0,0);
            $leadTenantInsert=['column'=>',tenant_id','value'=>','.$access->tenant];
        }else{
            $scope=$this->tenantScope();
            $leadTenantInsert=$scope?['column'=>',tenant_id','value'=>','.$scope->tenant]:\App\Tenancy\LeadCreationTenant::parts($this->pdo, 'manual');
        }
        $insert=$this->pdo->prepare('INSERT INTO leads (customer_id'.$leadTenantInsert['column'].',customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,created_at,updated_at) VALUES (:customer_id'.$leadTenantInsert['value'].',:contact_id,NULL,:user_id,:created_by,:updated_by,"mail","open",:subject,:description,NULL,NOW(),NULL,NULL,NULL,"company_presentation",:source_reference,:metadata_json,NOW(),NOW())');
        $insert->execute([
            ':customer_id'=>$customerId,':contact_id'=>$contactId ?: null,':user_id'=>$userId,
            ':created_by'=>$userId,':updated_by'=>$userId,':subject'=>mb_substr($subject,0,255),
            ':description'=>'Unternehmensvorstellung an die Newsletter-Versandqueue übergeben.',
            ':source_reference'=>$sourceReference,':metadata_json'=>$metadata,
        ]);
        $resolve=$this->pdo->prepare('SELECT id FROM leads WHERE source="company_presentation" AND source_reference=:source_reference LIMIT 1');
        $resolve->execute([':source_reference'=>$sourceReference]);
        $leadId=(int)($resolve->fetchColumn() ?: 0);
        if ($leadId < 1) { throw new RuntimeException('Der Lead wurde gespeichert, konnte aber nicht verifiziert werden.'); }
        $entry=$this->pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NULL,NOW(),NOW())');
        $entry->execute([':lead_id'=>$leadId,':user_id'=>$userId,':entry_text'=>'Firmenvorstellung für '.($contactName!=='' ? $contactName.' <'.$email.'>' : (string)($recipient['company_name'] ?? '').' <'.$email.'>').' an die Versandqueue übergeben.']);
        $link=$this->pdo->prepare('UPDATE newsletter_campaigns SET system_lead_id=:lead_id WHERE id=:id');
        $link->execute([':lead_id'=>$leadId,':id'=>(int)$campaign['id']]);
        return $leadId;
    }

    private function isPendingCompanyPresentation(array $campaign): bool
    {
        return (string)($campaign['recipient_mode'] ?? '')==='system'
            && (string)($campaign['direct_recipients'][0]['workflow'] ?? '')==='company_presentation';
    }

    public function senderOptions(int $userId, array $campaign=[]): array
    {
        if($mail=$this->tenantMail($campaign))return $mail->options($userId);
        $user=['id'=>$userId,'name'=>'Angemeldeter Benutzer','email'=>'','signature_text'=>'','phone'=>'','mobile'=>''];
        $contacts=[];
        try {
            $userStatement=$this->pdo->prepare('SELECT u.id,u.name,u.email,COALESCE(NULLIF(u.signature_text,""),wc.signature_text) signature_text,wc.phone,wc.mobile FROM users u LEFT JOIN wenzel_contacts wc ON wc.id=u.wenzel_contact_id WHERE u.id=:id LIMIT 1');
            $userStatement->execute([':id'=>$userId]);
            $user=$userStatement->fetch() ?: $user;
        } catch (Throwable $exception) {
            error_log('Newsletter sender user options fallback: '.$exception->getMessage());
            try {
                $userStatement=$this->pdo->prepare('SELECT id,name,email FROM users WHERE id=:id LIMIT 1');
                $userStatement->execute([':id'=>$userId]);
                $user=array_merge($user,$userStatement->fetch() ?: []);
            } catch (Throwable) {}
        }
        try { $contacts=$this->pdo->query("SELECT id,name,role_title,email,phone,mobile,signature_text FROM wenzel_contacts WHERE is_active=1 ORDER BY sort_order,name,id")->fetchAll() ?: []; }
        catch (Throwable $exception) { error_log('Newsletter sender contact options fallback: '.$exception->getMessage()); }
        $user['signature_values']=$this->signatureValues($user,$userId);
        $user['signature_html']=$this->centralSignatureHtml($user['signature_values']);
        $user['signature_values']['signature_html']=$user['signature_html'];
        foreach ($contacts as &$contact) {
            $contact['signature_values']=$this->signatureValues($contact,$this->linkedUserIdForContact((int)$contact['id']));
            $contact['signature_html']=$this->centralSignatureHtml($contact['signature_values']);
            $contact['signature_values']['signature_html']=$contact['signature_html'];
        }
        unset($contact);
        $auto=null;
        try { $auto=\App\Services\M365SenderService::selection($this->pdo,$userId,0); }
        catch (Throwable $exception) { error_log('Newsletter automatic sender mailbox unavailable: '.$exception->getMessage()); }
        return ['senderUser'=>$user,'senderContacts'=>$contacts,'weconnectSender'=>$this->senderIdentity(['sender_mode'=>'weconnect']),
            'senderMailboxes'=>$this->mailboxChoices($this->senderMailboxOptions($userId,$campaign)),'senderMailboxAuto'=>(int)($auto['id'] ?? 0)];
    }

    /**
     * Nutzerauftrag 18.11.2026: send-capable Microsoft mailboxes of the acting user (own and shared mailboxes).
     * Legacy module: M365SenderService (own mailboxes); tenant-bound module: TenantM365SenderAccess incl. tenant grant.
     */
    private function senderMailboxOptions(int $userId, array $campaign=[]): array
    {
        try {
            if($mail=$this->tenantMail($campaign))return $mail->mailboxes($userId);
            return \App\Services\M365SenderService::options($this->pdo,$userId);
        }
        catch (Throwable $exception) { error_log('Newsletter sender mailboxes unavailable: '.$exception->getMessage()); return []; }
    }

    /** Only display data; no connection internals or tokens leave the service. */
    private function mailboxChoices(array $mailboxes): array
    {
        return array_map(static fn(array $m): array => ['id'=>(int)$m['id'],'address'=>(string)$m['mailbox_address'],'name'=>trim((string)($m['display_name'] ?? '')) ?: (string)$m['mailbox_address'],'shared'=>(string)($m['mailbox_type'] ?? 'personal')==='shared'],$mailboxes);
    }

    private function senderMailboxSchemaReady(): bool
    {
        return \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(),'newsletter_campaigns','sender_mailbox_id');
    }

    public function images(bool $activeOnly = true): array
    {
        if (!\App\Core\DatabaseSchema::cachedTableExists($this->pdo,'newsletter_images')) { return []; }
        $sql = 'SELECT * FROM newsletter_images WHERE '.$this->scopeSql().($activeOnly ? ' AND is_active=1' : '').' ORDER BY created_at DESC,id DESC';
        $images = $this->pdo->query($sql)->fetchAll() ?: [];
        foreach ($images as &$image) { $image['url'] = $this->imageUrl((string)$image['public_token']); }
        unset($image);
        return $images;
    }

    public function saveImage(array $file, string $altText, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->saveImageScoped($file, $altText, $userId); }
        $this->beginWrite();
        try { $result=$this->saveImageScoped($file, $altText, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function saveImageScoped(array $file, string $altText, int $userId): array
    {
        if (!\App\Core\DatabaseSchema::cachedTableExists($this->pdo,'newsletter_images')) { throw new RuntimeException('Die Newsletter-Bildverwaltung ist noch nicht installiert. Bitte Migration 277 ausführen.'); }
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file((string)($file['tmp_name'] ?? ''))) {
            throw new RuntimeException('Das Bild konnte nicht hochgeladen werden.');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size < 1 || $size > 8 * 1024 * 1024) { throw new RuntimeException('Bilder dürfen maximal 8 MB groß sein.'); }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']) ?: '';
        $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
        if (!isset($extensions[$mime])) { throw new RuntimeException('Erlaubt sind JPG-, PNG-, WEBP- und GIF-Bilder.'); }
        $dimensions = @getimagesize((string)$file['tmp_name']);
        if (!is_array($dimensions) || (int)($dimensions[0] ?? 0) < 1 || (int)($dimensions[1] ?? 0) < 1) {
            throw new RuntimeException('Die Bilddatei ist ungültig.');
        }
        $token = bin2hex(random_bytes(32));
        $relative = 'newsletters/images/'.$token.'.'.$extensions[$mime];
        $directory = dirname(__DIR__,2).'/storage/newsletters/images';
        if (!is_dir($directory) && !mkdir($directory,0770,true) && !is_dir($directory)) { throw new RuntimeException('Der Bildordner konnte nicht angelegt werden.'); }
        $target = dirname(__DIR__,2).'/storage/'.$relative;
        if (!move_uploaded_file((string)$file['tmp_name'],$target) && !copy((string)$file['tmp_name'],$target)) { throw new RuntimeException('Das Bild konnte nicht gespeichert werden.'); }
        try {
            $original = mb_substr(preg_replace('/[^\pL\pN._ -]+/u','_',basename((string)($file['name'] ?? 'Bild'))) ?: 'Bild',0,255);
            $statement = $this->pdo->prepare('INSERT INTO newsletter_images ('.$this->tenantInsertColumns().'public_token,original_name,storage_path,mime_type,size_bytes,width_px,height_px,alt_text,is_active,created_by,created_at,updated_at) VALUES ('.$this->tenantInsertValues().':token,:name,:path,:mime,:size,:width,:height,:alt,1,:user,NOW(),NOW())');
            $statement->execute([':token'=>$token,':name'=>$original,':path'=>$relative,':mime'=>$mime,':size'=>$size,':width'=>(int)$dimensions[0],':height'=>(int)$dimensions[1],':alt'=>mb_substr(trim($altText),0,255) ?: null,':user'=>$userId ?: null]);
            $id = $this->insertIdForTable('newsletter_images');
        } catch (Throwable $exception) {
            if (is_file($target)) { @unlink($target); }
            throw $exception;
        }
        $image = $this->findImage($id);
        if (!$image) { throw new RuntimeException('Das Bild konnte nicht registriert werden.'); }
        return $image;
    }

    public function globalAttachmentImages(): array
    {
        $images=[];
        foreach ($this->globalAttachments() as $attachment) {
            if (!in_array((string)($attachment['mime_type'] ?? ''),['image/jpeg','image/png'],true)) { continue; }
            if ((int)($attachment['size_bytes'] ?? 0)<1 || (int)$attachment['size_bytes']>8*1024*1024) { continue; }
            $attachment['preview_url']=\App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/newsletter/attachment-image?token='.rawurlencode((string)$attachment['public_token']));
            $images[]=$attachment;
        }
        return $images;
    }

    public function importGlobalAttachmentImage(int $attachmentId, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->importGlobalAttachmentImageScoped($attachmentId, $userId); }
        $this->beginWrite();
        try { $result=$this->importGlobalAttachmentImageScoped($attachmentId, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function importGlobalAttachmentImageScoped(int $attachmentId, int $userId): array
    {
        if (!\App\Core\DatabaseSchema::cachedTableExists($this->pdo,'newsletter_images')) { throw new RuntimeException('Die Newsletter-Bildverwaltung ist noch nicht installiert. Bitte Migration 277 ausführen.'); }
        if (!$this->globalAttachmentSchemaReady() || $attachmentId<1) { throw new RuntimeException('Der globale Anhang wurde nicht gefunden.'); }
        $statement=$this->pdo->prepare('SELECT * FROM newsletter_global_attachments WHERE '.$this->scopeSql().' AND id=:id AND archived_at IS NULL LIMIT 1');
        $statement->execute([':id'=>$attachmentId]);
        $attachment=$statement->fetch() ?: null;
        if (!$attachment || !in_array((string)($attachment['mime_type'] ?? ''),['image/jpeg','image/png'],true)) {
            throw new RuntimeException('Der globale Anhang ist kein verwendbares JPG- oder PNG-Bild.');
        }
        if ((int)$attachment['size_bytes']<1 || (int)$attachment['size_bytes']>8*1024*1024) { throw new RuntimeException('Bilder aus globalen Anhängen dürfen maximal 8 MB groß sein.'); }
        $token=(string)($attachment['public_token'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/',$token)) { throw new RuntimeException('Der globale Bildanhang besitzt keinen gültigen Zugriffsschlüssel.'); }
        $existing=$this->pdo->prepare('SELECT id FROM newsletter_images WHERE '.$this->scopeSql().' AND public_token=:token LIMIT 1');
        $existing->execute([':token'=>$token]);
        $existingId=(int)($existing->fetchColumn() ?: 0);
        if ($existingId>0) {
            $this->pdo->prepare('UPDATE newsletter_images SET is_active=1,updated_at=NOW() WHERE id=:id')->execute([':id'=>$existingId]);
            return $this->findImage($existingId) ?? throw new RuntimeException('Das übernommene Bild konnte nicht geladen werden.');
        }
        $source=$this->attachmentAbsolutePath((string)$attachment['storage_path']);
        if (!is_file($source) || (int)filesize($source)!==(int)$attachment['size_bytes']) { throw new RuntimeException('Die Datei des globalen Bildanhangs ist nicht verfügbar.'); }
        $dimensions=@getimagesize($source);
        if (!is_array($dimensions) || (int)($dimensions[0] ?? 0)<1 || (int)($dimensions[1] ?? 0)<1) { throw new RuntimeException('Der globale Bildanhang ist ungültig.'); }
        $extension=(string)$attachment['mime_type']==='image/png' ? 'png' : 'jpg';
        $relative='newsletters/images/'.$token.'.'.$extension;
        $directory=dirname(__DIR__,2).'/storage/newsletters/images';
        if (!is_dir($directory) && !mkdir($directory,0770,true) && !is_dir($directory)) { throw new RuntimeException('Der Bildordner konnte nicht angelegt werden.'); }
        $target=dirname(__DIR__,2).'/storage/'.$relative;
        $createdFile=false;
        if (!is_file($target)) {
            if (!copy($source,$target)) { throw new RuntimeException('Der globale Bildanhang konnte nicht übernommen werden.'); }
            $createdFile=true;
        }
        try {
            $insert=$this->pdo->prepare('INSERT INTO newsletter_images ('.$this->tenantInsertColumns().'public_token,original_name,storage_path,mime_type,size_bytes,width_px,height_px,alt_text,is_active,created_by,created_at,updated_at) VALUES ('.$this->tenantInsertValues().':token,:name,:path,:mime,:size,:width,:height,:alt,1,:user,NOW(),NOW())');
            $insert->execute([':token'=>$token,':name'=>(string)$attachment['original_name'],':path'=>$relative,':mime'=>(string)$attachment['mime_type'],':size'=>(int)$attachment['size_bytes'],':width'=>(int)$dimensions[0],':height'=>(int)$dimensions[1],':alt'=>mb_substr(trim((string)$attachment['display_name']),0,255) ?: null,':user'=>$userId ?: null]);
            $imageId=$this->insertIdForTable('newsletter_images');
        } catch (Throwable $exception) {
            $existing->execute([':token'=>$token]);
            $imageId=(int)($existing->fetchColumn() ?: 0);
            if ($imageId<1) { if ($createdFile) { @unlink($target); } throw $exception; }
        }
        return $this->findImage($imageId) ?? throw new RuntimeException('Das übernommene Bild konnte nicht geladen werden.');
    }

    public function archiveImage(int $id): void
    {
        $scope=$this->tenantScope();
        if(!$scope){ $this->archiveImageScoped($id); return; }
        $this->beginWrite();
        try { $result=$this->archiveImageScoped($id); $this->commitWrite(); }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function archiveImageScoped(int $id): void
    {
        $this->tenantScope()?->object('newsletter_images',$id);
        if (!\App\Core\DatabaseSchema::cachedTableExists($this->pdo,'newsletter_images')) { throw new RuntimeException('Die Newsletter-Bildverwaltung ist noch nicht installiert.'); }
        if ($id < 1) { throw new RuntimeException('Das Bild wurde nicht gefunden.'); }
        $statement = $this->pdo->prepare('UPDATE newsletter_images SET is_active=0,updated_at=NOW() WHERE id=:id AND is_active=1');
        $statement->execute([':id'=>$id]);
        if ($statement->rowCount() < 1) { throw new RuntimeException('Das Bild wurde nicht gefunden.'); }
    }

    public function publicImage(string $token): ?array
    {
        if (!\App\Core\DatabaseSchema::cachedTableExists($this->pdo,'newsletter_images')) { return null; }
        if (!preg_match('/^[a-f0-9]{64}$/',$token)) { return null; }
        $statement = $this->pdo->prepare('SELECT * FROM newsletter_images WHERE public_token=:token LIMIT 1');
        $statement->execute([':token'=>$token]);
        $image = $statement->fetch() ?: null;
        if (!$image) { return null; }
        try { $image['absolute_path'] = $this->imageAbsolutePath((string)$image['storage_path']); }
        catch (RuntimeException) { return null; }
        return is_file((string)$image['absolute_path']) ? $image : null;
    }

    public function publicAttachment(string $token): ?array
    {
        if (!$this->attachmentLinkSchemaReady() || !preg_match('/^[a-f0-9]{64}$/',$token)) { return null; }
        $statement=$this->pdo->prepare('SELECT * FROM newsletter_campaign_attachments WHERE public_token=:token LIMIT 1');
        $statement->execute([':token'=>$token]);
        $attachment=$statement->fetch() ?: null;
        if (!$attachment && $this->globalAttachmentSchemaReady()) {
            $statement=$this->pdo->prepare('SELECT * FROM newsletter_global_attachments WHERE public_token=:token LIMIT 1');
            $statement->execute([':token'=>$token]);
            $attachment=$statement->fetch() ?: null;
        }
        if (!$attachment) { return null; }
        try { $attachment['absolute_path']=$this->attachmentAbsolutePath((string)$attachment['storage_path']); }
        catch (RuntimeException) { return null; }
        $path=(string)$attachment['absolute_path'];
        return is_file($path) && (int)filesize($path)===(int)$attachment['size_bytes'] ? $attachment : null;
    }

    public function attachmentCategories(bool $includeInactive = false): array
    {
        if (!$this->attachmentCategorySchemaReady()) { throw new RuntimeException('Die Anhangskategorien sind noch nicht installiert. Bitte Migration 298 ausführen.'); }
        $where=' WHERE '.$this->scopeSql('category').($includeInactive ? '' : ' AND category.is_active=1 AND category.archived_at IS NULL');
        return $this->pdo->query('SELECT category.*,COUNT(attachment.id) attachment_count FROM newsletter_attachment_categories category LEFT JOIN newsletter_global_attachments attachment ON attachment.category_id=category.id'.$where.' GROUP BY category.id ORDER BY category.is_active DESC,category.sort_order,category.name,category.id')->fetchAll() ?: [];
    }

    public function saveAttachmentCategory(array $input, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->saveAttachmentCategoryScoped($input, $userId); }
        $this->beginWrite();
        try { $result=$this->saveAttachmentCategoryScoped($input, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function saveAttachmentCategoryScoped(array $input, int $userId): array
    {
        if((int)($input['id']??0)>0)$this->tenantScope()?->object('newsletter_attachment_categories',(int)$input['id']);
        if (!$this->attachmentCategorySchemaReady()) { throw new RuntimeException('Die Anhangskategorien sind noch nicht installiert. Bitte Migration 298 ausführen.'); }
        $id=max(0,(int)($input['id'] ?? 0));
        $name=mb_substr(trim((string)($input['name'] ?? '')),0,100);
        $sortOrder=max(0,min(9999,(int)($input['sort_order'] ?? 100)));
        if ($name==='') { throw new RuntimeException('Bitte einen Namen für die Anhangskategorie eingeben.'); }
        $duplicate=$this->pdo->prepare('SELECT id FROM newsletter_attachment_categories WHERE '.$this->scopeSql().' AND LOWER(name)=LOWER(:name) AND id<>:id LIMIT 1');
        $duplicate->execute([':name'=>$name,':id'=>$id]);
        if ($duplicate->fetchColumn()) { throw new RuntimeException('Eine Anhangskategorie mit diesem Namen besteht bereits.'); }
        if ($id>0) {
            $statement=$this->pdo->prepare('UPDATE newsletter_attachment_categories SET name=:name,sort_order=:sort_order,updated_by=:updated_by,updated_at=NOW() WHERE id=:id');
            $statement->execute([':name'=>$name,':sort_order'=>$sortOrder,':updated_by'=>$userId ?: null,':id'=>$id]);
            if ($statement->rowCount()<1) {
                $exists=$this->pdo->prepare('SELECT id FROM newsletter_attachment_categories WHERE '.$this->scopeSql().' AND id=:id'); $exists->execute([':id'=>$id]);
                if (!$exists->fetchColumn()) { throw new RuntimeException('Die Anhangskategorie wurde nicht gefunden.'); }
            }
        } else {
            $statement=$this->pdo->prepare('INSERT INTO newsletter_attachment_categories ('.$this->tenantInsertColumns().'name,sort_order,is_active,is_system,created_by,updated_by,created_at,updated_at) VALUES ('.$this->tenantInsertValues().':name,:sort_order,1,0,:created_by,:updated_by,NOW(),NOW())');
            $statement->execute([':name'=>$name,':sort_order'=>$sortOrder,':created_by'=>$userId ?: null,':updated_by'=>$userId ?: null]);
            $id=$this->insertIdForTable('newsletter_attachment_categories');
        }
        foreach ($this->attachmentCategories(true) as $category) { if ((int)$category['id']===$id) { return $category; } }
        throw new RuntimeException('Die Anhangskategorie konnte nicht geladen werden.');
    }

    public function archiveAttachmentCategory(int $id, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->archiveAttachmentCategoryScoped($id, $userId); }
        $this->beginWrite();
        try { $result=$this->archiveAttachmentCategoryScoped($id, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function archiveAttachmentCategoryScoped(int $id, int $userId): array
    {
        if (!$this->attachmentCategorySchemaReady()) { throw new RuntimeException('Die Anhangskategorien sind noch nicht installiert. Bitte Migration 298 ausführen.'); }
        $statement=$this->pdo->prepare('SELECT * FROM newsletter_attachment_categories WHERE '.$this->scopeSql().' AND id=:id LIMIT 1'); $statement->execute([':id'=>$id]);
        $category=$statement->fetch() ?: null;
        if (!$category) { throw new RuntimeException('Die Anhangskategorie wurde nicht gefunden.'); }
        if (!empty($category['is_system'])) { throw new RuntimeException('Die Systemkategorie „Allgemein“ kann nicht ausgeblendet werden.'); }
        $activeCount=(int)$this->pdo->query('SELECT COUNT(*) FROM newsletter_attachment_categories WHERE '.$this->scopeSql().' AND is_active=1 AND archived_at IS NULL')->fetchColumn();
        if ($activeCount<2) { throw new RuntimeException('Mindestens eine aktive Anhangskategorie muss erhalten bleiben.'); }
        $this->pdo->prepare('UPDATE newsletter_attachment_categories SET is_active=0,archived_at=COALESCE(archived_at,NOW()),archived_by=COALESCE(archived_by,:archived_by),updated_by=:updated_by,updated_at=NOW() WHERE id=:id')->execute([':archived_by'=>$userId ?: null,':updated_by'=>$userId ?: null,':id'=>$id]);
        return $category;
    }

    public function restoreAttachmentCategory(int $id, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->restoreAttachmentCategoryScoped($id, $userId); }
        $this->beginWrite();
        try { $result=$this->restoreAttachmentCategoryScoped($id, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function restoreAttachmentCategoryScoped(int $id, int $userId): array
    {
        $this->tenantScope()?->object('newsletter_attachment_categories',$id);
        if (!$this->attachmentCategorySchemaReady()) { throw new RuntimeException('Die Anhangskategorien sind noch nicht installiert. Bitte Migration 298 ausführen.'); }
        $statement=$this->pdo->prepare('UPDATE newsletter_attachment_categories SET is_active=1,archived_at=NULL,archived_by=NULL,updated_by=:updated_by,updated_at=NOW() WHERE id=:id');
        $statement->execute([':updated_by'=>$userId ?: null,':id'=>$id]);
        foreach ($this->attachmentCategories(true) as $category) { if ((int)$category['id']===$id) { return $category; } }
        throw new RuntimeException('Die Anhangskategorie wurde nicht gefunden.');
    }

    public function globalAttachments(?int $campaignId = null, bool $includeArchived = false): array
    {
        if (!$this->globalAttachmentSchemaReady()) { throw new RuntimeException('Die zentrale Anhangsbibliothek ist noch nicht installiert. Bitte Migration 295 ausführen.'); }
        if (!$this->attachmentCategorySchemaReady()) { throw new RuntimeException('Die Anhangskategorien sind noch nicht installiert. Bitte Migration 298 ausführen.'); }
        $campaignId=max(0,(int)$campaignId);
        if($campaignId>0 && \App\Tenancy\LeadTenantMode::enabled())$this->requireCampaignAccess($campaignId);
        $where=' WHERE '.$this->scopeSql('a').($includeArchived ? '' : ' AND a.archived_at IS NULL');
        if ($campaignId>0) {
            $this->tenantScope()?->object('newsletter_campaigns',$campaignId);
            $where=' WHERE '.$this->scopeSql('a').' AND (a.archived_at IS NULL OR selection.campaign_id IS NOT NULL)';
            $statement=$this->pdo->prepare('SELECT a.*,category.name category_name,category.sort_order category_sort_order,IF(selection.campaign_id IS NULL,0,1) selected FROM newsletter_global_attachments a JOIN newsletter_attachment_categories category ON category.id=a.category_id LEFT JOIN newsletter_campaign_global_attachments selection ON selection.attachment_id=a.id AND selection.campaign_id=:campaign_id'.$where.' ORDER BY a.archived_at IS NOT NULL,category.sort_order,category.name,a.display_name,a.id');
            $statement->execute([':campaign_id'=>$campaignId]);
            return $statement->fetchAll() ?: [];
        }
        return $this->pdo->query('SELECT a.*,category.name category_name,category.sort_order category_sort_order,0 selected FROM newsletter_global_attachments a JOIN newsletter_attachment_categories category ON category.id=a.category_id'.$where.' ORDER BY a.archived_at IS NOT NULL,category.sort_order,category.name,a.display_name,a.id')->fetchAll() ?: [];
    }

    public function saveGlobalAttachment(array $file, string $displayName, int $categoryId, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->saveGlobalAttachmentScoped($file, $displayName, $categoryId, $userId); }
        $this->beginWrite();
        try { $result=$this->saveGlobalAttachmentScoped($file, $displayName, $categoryId, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function saveGlobalAttachmentScoped(array $file, string $displayName, int $categoryId, int $userId): array
    {
        if (!$this->globalAttachmentSchemaReady()) { throw new RuntimeException('Die zentrale Anhangsbibliothek ist noch nicht installiert. Bitte Migration 295 ausführen.'); }
        if (!$this->attachmentCategorySchemaReady()) { throw new RuntimeException('Die Anhangskategorien sind noch nicht installiert. Bitte Migration 298 ausführen.'); }
        $category=$this->pdo->prepare('SELECT id FROM newsletter_attachment_categories WHERE '.$this->scopeSql().' AND id=:id AND is_active=1 AND archived_at IS NULL LIMIT 1'); $category->execute([':id'=>$categoryId]);
        if (!$category->fetchColumn()) { throw new RuntimeException('Bitte eine aktive Anhangskategorie auswählen.'); }
        $upload=$this->normalizeUploads($file)[0] ?? null;
        if (!$upload || (int)$upload['error']!==UPLOAD_ERR_OK || !is_file((string)$upload['tmp_name'])) { throw new RuntimeException('Bitte eine gültige Datei auswählen.'); }
        $size=(int)$upload['size'];
        if ($size<1 || $size>15*1024*1024) { throw new RuntimeException('Ein zentraler Anhang darf maximal 15 MB groß sein.'); }
        $original=UploadFilename::normalize((string)$upload['name'], 'Anhang');
        $displayName=mb_substr(trim($displayName),0,190) ?: pathinfo($original,PATHINFO_FILENAME);
        $extension=strtolower(pathinfo($original,PATHINFO_EXTENSION));
        $allowed=['pdf'=>['application/pdf'],'jpg'=>['image/jpeg'],'jpeg'=>['image/jpeg'],'png'=>['image/png'],'doc'=>['application/msword','application/octet-stream'],'xls'=>['application/vnd.ms-excel','application/octet-stream'],'ppt'=>['application/vnd.ms-powerpoint','application/octet-stream'],'docx'=>['application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/zip','application/octet-stream'],'xlsx'=>['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/zip','application/octet-stream'],'pptx'=>['application/vnd.openxmlformats-officedocument.presentationml.presentation','application/zip','application/octet-stream']];
        if (!isset($allowed[$extension])) { throw new RuntimeException('Nicht unterstützter Anhangstyp: '.$extension); }
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file((string)$upload['tmp_name']) ?: 'application/octet-stream';
        if (!in_array($mime,$allowed[$extension],true)) { throw new RuntimeException('Dateiinhalt und Dateiendung des Anhangs stimmen nicht überein.'); }
        $directory=dirname(__DIR__,2).'/storage/newsletters/library';
        if (!is_dir($directory) && !mkdir($directory,0770,true) && !is_dir($directory)) { throw new RuntimeException('Der zentrale Anhangsordner konnte nicht angelegt werden.'); }
        $stored=bin2hex(random_bytes(16)).'.'.$extension; $target=$directory.'/'.$stored;
        if (!move_uploaded_file((string)$upload['tmp_name'],$target) && !copy((string)$upload['tmp_name'],$target)) { throw new RuntimeException('Der zentrale Anhang konnte nicht gespeichert werden.'); }
        try {
            $statement=$this->pdo->prepare('INSERT INTO newsletter_global_attachments ('.$this->tenantInsertColumns().'category_id,display_name,original_name,storage_path,public_token,mime_type,size_bytes,is_active,created_by,updated_by,created_at,updated_at) VALUES ('.$this->tenantInsertValues().':category_id,:display_name,:original_name,:storage_path,:public_token,:mime_type,:size_bytes,1,:created_by,:updated_by,NOW(),NOW())');
            $statement->execute([':category_id'=>$categoryId,':display_name'=>$displayName,':original_name'=>$original,':storage_path'=>'newsletters/library/'.$stored,':public_token'=>bin2hex(random_bytes(32)),':mime_type'=>$mime,':size_bytes'=>$size,':created_by'=>$userId?:null,':updated_by'=>$userId?:null]);
        } catch (Throwable $exception) { @unlink($target); throw $exception; }
        $id=$this->insertIdForTable('newsletter_global_attachments');
        foreach ($this->globalAttachments(null,true) as $attachment) { if ((int)$attachment['id']===$id) { return $attachment; } }
        throw new RuntimeException('Der zentrale Anhang konnte nicht geladen werden.');
    }

    public function archiveGlobalAttachment(int $id, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->archiveGlobalAttachmentScoped($id, $userId); }
        $this->beginWrite();
        try { $result=$this->archiveGlobalAttachmentScoped($id, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function archiveGlobalAttachmentScoped(int $id, int $userId): array
    {
        if (!$this->globalAttachmentSchemaReady()) { throw new RuntimeException('Die zentrale Anhangsbibliothek ist noch nicht installiert. Bitte Migration 295 ausführen.'); }
        $statement=$this->pdo->prepare('SELECT * FROM newsletter_global_attachments WHERE '.$this->scopeSql().' AND id=:id LIMIT 1'); $statement->execute([':id'=>$id]);
        $attachment=$statement->fetch() ?: null;
        if (!$attachment) { throw new RuntimeException('Der zentrale Anhang wurde nicht gefunden.'); }
        $this->pdo->prepare('UPDATE newsletter_global_attachments SET is_active=0,archived_at=COALESCE(archived_at,NOW()),archived_by=COALESCE(archived_by,:archived_by),updated_by=:updated_by,updated_at=NOW() WHERE id=:id')->execute([':archived_by'=>$userId?:null,':updated_by'=>$userId?:null,':id'=>$id]);
        return $attachment;
    }

    public function syncCampaignGlobalAttachments(int $campaignId, array $attachmentIds, int $userId): void
    {
        if (!$this->globalAttachmentSchemaReady()) { return; }
        $campaign=$this->findCampaign($campaignId) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if ((string)$campaign['status']!=='draft') { throw new RuntimeException('Anhänge können nur bei Entwürfen geändert werden.'); }
        $ids=array_values(array_unique(array_filter(array_map('intval',$attachmentIds),static fn(int $id): bool=>$id>0)));
        if (count($ids)>5) { throw new RuntimeException('Pro Kampagne sind maximal fünf zentrale Anhänge möglich.'); }
        if ($ids!==[]) {
            $placeholders=implode(',',array_fill(0,count($ids),'?'));
            $statement=$this->pdo->prepare('SELECT DISTINCT a.id FROM newsletter_global_attachments a LEFT JOIN newsletter_campaign_global_attachments selection ON selection.attachment_id=a.id AND selection.campaign_id=? WHERE '.$this->scopeSql('a').' AND (a.archived_at IS NULL OR selection.campaign_id IS NOT NULL) AND a.id IN ('.$placeholders.')');
            $statement->execute(array_merge([$campaignId],$ids)); $valid=array_map('intval',$statement->fetchAll(PDO::FETCH_COLUMN) ?: []);
            if (count($valid)!==count($ids)) { throw new RuntimeException('Mindestens ein ausgewählter zentraler Anhang ist nicht mehr verfügbar.'); }
        }
        $this->beginWrite();
        try {
            $current=$this->requireCampaignAccess($campaignId,true);
            if((string)$current['status']!=='draft')throw new RuntimeException('Anhänge können nur bei Entwürfen geändert werden.');
            $this->campaignWriteAccess($campaignId,$userId);
            if($scope=$this->tenantScope()){$locked=$scope->object('newsletter_campaigns',$campaignId);if($locked['status']!=='draft')throw new RuntimeException('Anhänge können nur bei Entwürfen geändert werden.');}
            $this->pdo->prepare('DELETE FROM newsletter_campaign_global_attachments WHERE campaign_id=:campaign_id')->execute([':campaign_id'=>$campaignId]);
            $insert=$this->pdo->prepare('INSERT INTO newsletter_campaign_global_attachments (campaign_id,attachment_id,created_by,created_at) VALUES (:campaign_id,:attachment_id,:created_by,NOW())');
            foreach ($ids as $id) { $insert->execute([':campaign_id'=>$campaignId,':attachment_id'=>$id,':created_by'=>$userId?:null]); }
            $this->commitWrite();
        } catch (Throwable $exception) { if ($this->pdo->inTransaction()) { $this->rollbackWrite(); } throw $exception; }
        unset($this->attachmentCache[$campaignId]);
    }

    public function findList(int $id, bool $withRecipients = false): ?array
    {
        if($this->tenantScope() && !$this->tenantScope()->general())return null;
        $statement = $this->pdo->prepare('SELECT * FROM newsletter_recipient_lists WHERE '.$this->scopeSql().' AND id=:id LIMIT 1');
        $statement->execute([':id' => $id]);
        $list = $statement->fetch() ?: null;
        if ($list && $withRecipients) {
            $rows = $this->pdo->prepare('SELECT * FROM newsletter_recipients WHERE list_id=:id ORDER BY status,email LIMIT 500');
            $rows->execute([':id' => $id]);
            $list['recipients'] = $rows->fetchAll() ?: [];
        }
        return $list;
    }

    public static function campaignTemplateCategoryOptions(): array
    {
        return [
            'general'=>'Allgemein',
            'newsletter'=>'Newsletter',
            'presentation'=>'Vorstellung',
            'information'=>'Information',
        ];
    }

    private function normalizeCampaignTemplateCategory(mixed $value): string
    {
        $category=trim((string)$value);
        return array_key_exists($category,self::campaignTemplateCategoryOptions()) ? $category : 'general';
    }

    private function campaignTemplateCategory(array $template): string
    {
        if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaign_templates','category')) {
            return $this->normalizeCampaignTemplateCategory($template['category'] ?? 'general');
        }
        return (string)($template['name'] ?? '') === 'Firmenvorstellung' ? 'presentation' : 'general';
    }

    public function campaignTemplateFilterForCampaign(array $campaign): ?string
    {
        if ($this->isPendingCompanyPresentation($campaign)) { return 'presentation'; }
        $leadId=(int)($campaign['system_lead_id'] ?? 0);
        if ($leadId < 1 || !\App\Core\DatabaseSchema::cachedTableExists($this->pdo,'leads')) { return null; }
        $statement=$this->pdo->prepare('SELECT source FROM leads WHERE id=:id LIMIT 1');
        $statement->execute([':id'=>$leadId]);
        return (string)($statement->fetchColumn() ?: '') === 'company_presentation' ? 'presentation' : null;
    }

    public function campaignTemplates(?string $category = null): array
    {
        $scope=$this->tenantScope();
        if($scope && !$scope->general()) { if($category!==null && $category!=='presentation')return []; $category='presentation'; }
        if (!$this->campaignTemplateSchemaReady()) { throw new RuntimeException('Newsletter-Vorlagen sind noch nicht installiert. Bitte Migration 288 ausführen.'); }
        $categoryColumn=\App\Core\DatabaseSchema::hasColumn($this->pdo,'newsletter_campaign_templates','category');
        $filter=(new LeadNewsletterContext($this->pdo))->templateFilter($this->leadAccess(false),$categoryColumn);
        if ($category !== null) {
            $category=$this->normalizeCampaignTemplateCategory($category);
            if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaign_templates','category')) {
                $statement=$this->pdo->prepare('SELECT t.* FROM newsletter_campaign_templates t WHERE category=:category AND '.'('.$filter['where'].') AND '.$this->scopeSql('t').' ORDER BY is_system DESC,name,id');
                $statement->execute([':category'=>$category]+$filter['params']);
                return $this->visibleTemplates($statement->fetchAll() ?: []);
            }
            if ($category === 'presentation') {
                $statement=$this->pdo->prepare("SELECT t.* FROM newsletter_campaign_templates t WHERE name='Firmenvorstellung' AND ".'('.$filter['where'].') AND '.$this->scopeSql('t').' ORDER BY is_system DESC,name,id');
                $statement->execute($filter['params']);
                return $statement ? $this->visibleTemplates($statement->fetchAll() ?: []) : [];
            }
            return [];
        }
        $statement=$this->pdo->prepare('SELECT t.* FROM newsletter_campaign_templates t WHERE '.'('.$filter['where'].') AND '.$this->scopeSql('t').' ORDER BY is_system DESC,name,id');
        $statement->execute($filter['params']);
        return $this->visibleTemplates($statement->fetchAll() ?: []);
    }

    public function findCampaignTemplate(int $id): ?array
    {
        if (!$this->campaignTemplateSchemaReady() || $id < 1) { return null; }
        $statement=$this->pdo->prepare('SELECT * FROM newsletter_campaign_templates WHERE '.$this->scopeSql().' AND id=:id LIMIT 1');
        $statement->execute([':id'=>$id]);
        $template=$statement->fetch() ?: null;
        if ($template && !$this->visibleTemplates([$template]))return null;
        if ($template) {
            $policy=new LeadNewsletterContext($this->pdo);
            if($policy->templateTenant($template)!==null)$policy->authorizeTemplate($template,$this->leadAccess());
            $template['blocks']=json_decode((string)$template['content_json'],true) ?: [];
        }
        return $template;
    }

    public function campaignTemplatePreset(int $id): array
    {
        $template=$this->findCampaignTemplate($id) ?? throw new RuntimeException('Die Newsletter-Vorlage wurde nicht gefunden.');
        return [
            'template_id'=>(int)$template['id'],
            'template_name'=>(string)$template['name'],
            'title'=>(string)$template['name'].' · '.date('d.m.Y'),
            'subject'=>(string)$template['subject'],
            'preview_text'=>(string)($template['preview_text'] ?? ''),
            'design_style'=>(string)$template['design_style'],
            'blocks'=>(array)$template['blocks'],
        ];
    }

    public function companyPresentationTemplatePreset(array $contact = [], int $templateId = 0): array
    {
        $this->tenantScope()?->requireType('presentation');
        $preset=[];
        if ($this->campaignTemplateSchemaReady()) {
            if ($templateId > 0) {
                $template=$this->findCampaignTemplate($templateId) ?? throw new RuntimeException('Die gewählte Vorstellungsvorlage wurde nicht gefunden.');
                $category=$this->campaignTemplateCategory($template);
                if ($category !== 'presentation') { throw new RuntimeException('Für eine Vorstellung kann nur eine Vorlage der Kategorie „Vorstellung“ verwendet werden.'); }
                $preset=$this->campaignTemplatePreset($templateId);
            } else {
                $templates=$this->campaignTemplates('presentation');
                $defaultTemplate=$templates[0] ?? null;
                if ($defaultTemplate) { $preset=$this->campaignTemplatePreset((int)$defaultTemplate['id']); }
            }
        }
        if (!$preset) {
            $settings=$this->settings();
            if($this->tenantScope() && !$this->tenantScope()->legacy() && (trim($settings['company_presentation_subject'])===''||trim(strip_tags($settings['company_presentation_body']))===''))throw new RuntimeException('Bitte zuerst eine eigene Vorstellungsvorlage anlegen.');
            $preset=[
                'title'=>'Firmenvorstellung · '.date('d.m.Y'),
                'subject'=>(string)$settings['company_presentation_subject'],
                'preview_text'=>'',
                'design_style'=>'info_mail',
                'blocks'=>[['type'=>'text','text'=>(string)$settings['company_presentation_body'],'url'=>'']],
            ];
        }
        if ($contact) {
            $briefanrede=$this->customerContactFormalSalutation($contact);
            foreach ($preset['blocks'] as &$block) {
                $text=(string)($block['text'] ?? '');
                $text=str_replace(['{briefanrede}','{anrede}','{contact.salutation_formal}'],$briefanrede,$text);
                $text=preg_replace('/Guten\s+Tag\s+\{vorname\}\s+\{nachname\}\s*,?/iu',$briefanrede.',',$text) ?? $text;
                $block['text']=$text;
            }
            unset($block);
            $preset['briefanrede']=$briefanrede;
        }
        return $preset;
    }

    public function saveCampaignAsTemplate(int $campaignId, string $name, string $description, string $category, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->saveCampaignAsTemplateScoped($campaignId, $name, $description, $category, $userId); }
        $this->beginWrite();
        try { $result=$this->saveCampaignAsTemplateScoped($campaignId, $name, $description, $category, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function saveCampaignAsTemplateScoped(int $campaignId, string $name, string $description, string $category, int $userId): array
    {
        if (!$this->campaignTemplateSchemaReady()) { throw new RuntimeException('Newsletter-Vorlagen sind noch nicht installiert. Bitte Migration 288 ausführen.'); }
        if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaign_templates','category')) { throw new RuntimeException('Vorlagenkategorien sind noch nicht installiert. Bitte Migration 297 ausführen.'); }
        $campaign=$this->findCampaign($campaignId) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        $name=$this->required($name,'Bitte einen Namen für die Vorlage eingeben.',190);
        $description=mb_substr(trim($description),0,500);
        $category=$this->normalizeCampaignTemplateCategory($category);
        return $this->databaseWrite(function()use($campaign,$name,$description,$category,$userId):array {
        $access=$this->templateWriteOwner(0,$category,$userId,$campaign);
        $this->validateTemplateType($category,(string)$campaign['design_style']);
        $duplicate=$this->pdo->prepare('SELECT id FROM newsletter_campaign_templates WHERE '.$this->scopeSql().' AND name=:name LIMIT 1');
        $duplicate->execute([':name'=>$name]);
        if ($duplicate->fetchColumn()) { throw new RuntimeException('Eine Newsletter-Vorlage mit diesem Namen besteht bereits.'); }
        $statement=$this->pdo->prepare('INSERT INTO newsletter_campaign_templates ('.$this->tenantInsertColumns().'name,description,category,design_style,subject,preview_text,content_json,is_system,created_by,updated_by,created_at,updated_at) VALUES ('.$this->tenantInsertValues().':name,:description,:category,:design,:subject,:preview,:content,0,:created_by,:updated_by,NOW(),NOW())');
        $statement->execute([':name'=>$name,':description'=>$description ?: null,':category'=>$category,':design'=>(string)$campaign['design_style'],':subject'=>(string)$campaign['subject'],':preview'=>$campaign['preview_text'] ?: null,':content'=>(string)$campaign['content_json'],':created_by'=>$userId ?: null,':updated_by'=>$userId ?: null]);
        $id=$this->insertIdForTable('newsletter_campaign_templates');
        if($access)(new LeadNewsletterContext($this->pdo))->bindTemplate($id,$access,true);
        return $this->findCampaignTemplate($id) ?? throw new RuntimeException('Die Newsletter-Vorlage konnte nicht gespeichert werden.');
        });
    }

    public function createCampaignTemplate(array $input, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->createCampaignTemplateScoped($input, $userId); }
        $this->beginWrite();
        try { $result=$this->createCampaignTemplateScoped($input, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function createCampaignTemplateScoped(array $input, int $userId): array
    {
        if (!$this->campaignTemplateSchemaReady()) { throw new RuntimeException('Newsletter-Vorlagen sind noch nicht installiert. Bitte Migration 288 ausführen.'); }
        if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaign_templates','category')) { throw new RuntimeException('Vorlagenkategorien sind noch nicht installiert. Bitte Migration 297 ausführen.'); }
        $name=$this->required($input['name'] ?? '','Bitte einen Namen für die Vorlage eingeben.',190);
        $description=mb_substr(trim((string)($input['description'] ?? '')),0,500);
        $category=$this->normalizeCampaignTemplateCategory($input['category'] ?? 'general');
        $design=$this->allowed($input['design_style'] ?? 'newsletter_classic',['newsletter_classic','newsletter_compact','info_mail'],'newsletter_classic');
        $this->validateTemplateType($category,$design);
        $subject=$this->required($input['subject'] ?? '','Bitte einen Betreff eingeben.',255);
        $preview=mb_substr(trim((string)($input['preview_text'] ?? '')),0,255);
        $blocks=$this->normalizeBlocks((string)($input['content_json'] ?? ''));
        return $this->databaseWrite(function()use($name,$description,$category,$design,$subject,$preview,$blocks,$userId):array {
        $access=$this->templateWriteOwner(0,$category,$userId);
        $duplicate=$this->pdo->prepare('SELECT id FROM newsletter_campaign_templates WHERE '.$this->scopeSql().' AND name=:name LIMIT 1');
        $duplicate->execute([':name'=>$name]);
        if ($duplicate->fetchColumn()) { throw new RuntimeException('Eine Newsletter-Vorlage mit diesem Namen besteht bereits.'); }
        $statement=$this->pdo->prepare('INSERT INTO newsletter_campaign_templates ('.$this->tenantInsertColumns().'name,description,category,design_style,subject,preview_text,content_json,is_system,created_by,updated_by,created_at,updated_at) VALUES ('.$this->tenantInsertValues().':name,:description,:category,:design,:subject,:preview,:content,0,:created_by,:updated_by,NOW(),NOW())');
        $statement->execute([':name'=>$name,':description'=>$description ?: null,':category'=>$category,':design'=>$design,':subject'=>$subject,':preview'=>$preview ?: null,':content'=>$this->json($blocks),':created_by'=>$userId ?: null,':updated_by'=>$userId ?: null]);
        $id=$this->insertIdForTable('newsletter_campaign_templates');
        if($access)(new LeadNewsletterContext($this->pdo))->bindTemplate($id,$access,true);
        return $this->findCampaignTemplate($id) ?? throw new RuntimeException('Die Newsletter-Vorlage konnte nicht gespeichert werden.');
        });
    }

    public function updateCampaignTemplate(int $id, array $input, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->updateCampaignTemplateScoped($id, $input, $userId); }
        $this->beginWrite();
        try { $result=$this->updateCampaignTemplateScoped($id, $input, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function updateCampaignTemplateScoped(int $id, array $input, int $userId): array
    {
        if (!$this->campaignTemplateSchemaReady()) { throw new RuntimeException('Newsletter-Vorlagen sind noch nicht installiert. Bitte Migration 288 ausführen.'); }
        if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaign_templates','category')) { throw new RuntimeException('Vorlagenkategorien sind noch nicht installiert. Bitte Migration 297 ausführen.'); }
        if (!$this->findCampaignTemplate($id)) { throw new RuntimeException('Die Newsletter-Vorlage wurde nicht gefunden.'); }
        $name=$this->required($input['name'] ?? '','Bitte einen Namen für die Vorlage eingeben.',190);
        $description=mb_substr(trim((string)($input['description'] ?? '')),0,500);
        $category=$this->normalizeCampaignTemplateCategory($input['category'] ?? 'general');
        $design=$this->allowed($input['design_style'] ?? 'newsletter_classic',['newsletter_classic','newsletter_compact','info_mail'],'newsletter_classic');
        $this->validateTemplateType($category,$design);
        $subject=$this->required($input['subject'] ?? '','Bitte einen Betreff eingeben.',255);
        $preview=mb_substr(trim((string)($input['preview_text'] ?? '')),0,255);
        $blocks=$this->normalizeBlocks((string)($input['content_json'] ?? ''));
        return $this->databaseWrite(function()use($id,$name,$description,$category,$design,$subject,$preview,$blocks,$userId):array {
        $this->templateWriteOwner($id,$category,$userId);
        $duplicate=$this->pdo->prepare('SELECT id FROM newsletter_campaign_templates WHERE '.$this->scopeSql().' AND name=:name AND id<>:id LIMIT 1');
        $duplicate->execute([':name'=>$name,':id'=>$id]);
        if ($duplicate->fetchColumn()) { throw new RuntimeException('Eine Newsletter-Vorlage mit diesem Namen besteht bereits.'); }
        $statement=$this->pdo->prepare('UPDATE newsletter_campaign_templates SET name=:name,description=:description,category=:category,design_style=:design,subject=:subject,preview_text=:preview,content_json=:content,updated_by=:updated_by,updated_at=NOW() WHERE id=:id');
        $statement->execute([':name'=>$name,':description'=>$description ?: null,':category'=>$category,':design'=>$design,':subject'=>$subject,':preview'=>$preview ?: null,':content'=>$this->json($blocks),':updated_by'=>$userId ?: null,':id'=>$id]);
        return $this->findCampaignTemplate($id) ?? throw new RuntimeException('Die Newsletter-Vorlage konnte nicht gespeichert werden.');
        });
    }

    public function deleteCampaignTemplate(int $id): array
    {
        $scope=$this->tenantScope();
        if(!$scope){ return $this->deleteCampaignTemplateScoped($id); }
        $this->beginWrite();
        try { $result=$this->deleteCampaignTemplateScoped($id); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function deleteCampaignTemplateScoped(int $id): array
    {
        if (!$this->campaignTemplateSchemaReady()) { throw new RuntimeException('Newsletter-Vorlagen sind noch nicht installiert. Bitte Migration 288 ausführen.'); }
        $template=$this->findCampaignTemplate($id) ?? throw new RuntimeException('Die Newsletter-Vorlage wurde nicht gefunden.');
        if (!empty($template['is_system'])) { throw new RuntimeException('Systemvorlagen können nicht gelöscht werden.'); }
        return $this->databaseWrite(function()use($id,$template):array {
        if(\App\Tenancy\LeadTenantMode::enabled()){
            $policy=new LeadNewsletterContext($this->pdo);
            $s=$this->pdo->prepare('SELECT * FROM newsletter_campaign_templates WHERE id=? FOR UPDATE');$s->execute([$id]);
            $current=$s->fetch(PDO::FETCH_ASSOC)?:throw new RuntimeException('Vorlage nicht gefunden.');
            if($policy->templateTenant($current)!==null)$policy->authorizeTemplate($current,$this->leadAccess(),true);
        }
        $statement=$this->pdo->prepare('DELETE FROM newsletter_campaign_templates WHERE '.$this->scopeSql().' AND id=:id AND is_system=0');
        $statement->execute([':id'=>$id]);
        return $template;
        });
    }

    public function applyCampaignTemplate(int $campaignId, int $templateId, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->applyCampaignTemplateScoped($campaignId, $templateId, $userId); }
        $this->beginWrite();
        try { $result=$this->applyCampaignTemplateScoped($campaignId, $templateId, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function applyCampaignTemplateScoped(int $campaignId, int $templateId, int $userId): array
    {
        $campaign=$this->findCampaign($campaignId) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if ((string)($campaign['status'] ?? '') !== 'draft') { throw new RuntimeException('Vorlagen können nur auf Kampagnenentwürfe angewendet werden.'); }
        $template=$this->findCampaignTemplate($templateId) ?? throw new RuntimeException('Die Newsletter-Vorlage wurde nicht gefunden.');
        $requiredCategory=$this->campaignTemplateFilterForCampaign($campaign);
        if ($requiredCategory !== null && $this->campaignTemplateCategory($template) !== $requiredCategory) {
            throw new RuntimeException('Für diese Firmenvorstellung kann nur eine Vorlage der Kategorie „Vorstellung“ verwendet werden.');
        }
        return $this->databaseWrite(function()use($campaignId,$templateId,$userId,$template,$campaign):array {
        $current=$this->requireCampaignAccess($campaignId,true);
        if((string)$current['status']!=='draft')throw new RuntimeException('Vorlagen können nur auf Kampagnenentwürfe angewendet werden.');
        $policy=new LeadNewsletterContext($this->pdo);
        $templateOwner=$policy->templateTenant($template);
        $campaignOwner=$policy->tenant($current);
        if($templateOwner!==null && $campaignOwner!==null && $templateOwner!==$campaignOwner)throw new RuntimeException('Vorlage und Kampagne müssen demselben Mandanten angehören.');
        if($templateOwner!==null)$policy->authorizeTemplate($template,$this->leadAccess(true,$userId));
        if($templateOwner!==null && $campaignOwner===null)$policy->bind($campaignId,$this->leadAccess(true,$userId));
        $statement=$this->pdo->prepare('UPDATE newsletter_campaigns SET design_style=:design,subject=:subject,preview_text=:preview,content_json=:content,updated_by=:updated_by,updated_at=NOW() WHERE id=:id AND status="draft"');
        $statement->execute([
            ':design'=>(string)$template['design_style'],
            ':subject'=>(string)$template['subject'],
            ':preview'=>$template['preview_text'] ?: null,
            ':content'=>(string)$template['content_json'],
            ':updated_by'=>$userId ?: null,
            ':id'=>$campaignId,
        ]);
        return ['campaign'=>$this->findCampaign($campaignId) ?? $campaign,'template'=>$template];
        });
    }

    public function saveCampaign(array $input, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->saveCampaignScoped($input, $userId); }
        $this->beginWrite();
        try { $result=$this->saveCampaignScoped($input, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function saveCampaignScoped(array $input, int $userId): array
    {
        if (!$this->campaignSenderSchemaReady()) { throw new RuntimeException('Die Newsletter-Absendersteuerung ist noch nicht installiert. Bitte Migration 278 ausführen.'); }
        if (!$this->campaignCopyRecipientSchemaReady()) { throw new RuntimeException('CC- und BCC-Empfänger sind noch nicht installiert. Bitte Migration 292 ausführen.'); }
        $id = max(0, (int)($input['id'] ?? 0));
        $existing=$id>0 ? $this->findCampaign($id) : null;
        if ($id>0 && !$existing) { throw new RuntimeException('Die Kampagne wurde nicht gefunden.'); }
        if ($existing && (string)$existing['status']!=='draft') { throw new RuntimeException('Nur Entwürfe können bearbeitet werden.'); }
        $title = $this->required($input['title'] ?? '', 'Bitte einen internen Kampagnennamen eingeben.', 190);
        $subject = $this->required($input['subject'] ?? '', 'Bitte einen Betreff eingeben.', 255);
        $designStyle = $this->allowed($input['design_style'] ?? 'newsletter_classic', ['newsletter_classic','newsletter_compact','info_mail'], 'newsletter_classic');
        $recipientMode = $this->allowed($input['recipient_mode'] ?? ($existing['recipient_mode'] ?? 'list'), ['list','direct','system'], 'list');
        $listId = max(0, (int)($input['list_id'] ?? 0));
        $systemLinkSchema=$this->systemRecipientLinkSchemaReady();
        $systemCustomerId=$systemLinkSchema ? max(0,(int)($input['system_customer_id'] ?? 0)) : 0;
        $systemContactId=$systemLinkSchema ? max(0,(int)($input['system_customer_contact_id'] ?? 0)) : 0;
        $systemLeadId=$systemLinkSchema ? max(0,(int)($input['system_lead_id'] ?? 0)) : 0;
        $directRecipients = [];
        if (in_array($recipientMode,['direct','system'],true)) {
            $listId = 0;
            $recipientLine=(string)($input['direct_recipients'] ?? '');
            $recipientContextJson='';
            if ($recipientMode==='system') {
                if (!$systemLinkSchema) { throw new RuntimeException('Systemempfänger sind noch nicht vollständig installiert. Bitte Migration 291 ausführen.'); }
                $storedSystemRecipients=$existing && (string)($existing['recipient_mode'] ?? '')==='system'
                    ? $this->storedSystemRecipients($existing)
                    : [];
                if ($existing && (string)($existing['recipient_mode'] ?? '')==='system' && $storedSystemRecipients!==[]) {
                    $directRecipients=$storedSystemRecipients;
                    $systemCustomerId=max(0,(int)($existing['system_customer_id'] ?? 0));
                    $systemContactId=max(0,(int)($existing['system_customer_contact_id'] ?? 0));
                    $systemLeadId=max(0,(int)($existing['system_lead_id'] ?? 0));
                } else {
                    if ($existing && (string)($existing['recipient_mode'] ?? '')==='system' && $systemContactId<1 && $systemLeadId<1) { throw new RuntimeException('Der gespeicherte Systemempfänger dieser Kampagne ist unvollständig. Bitte einen System-Kontakt auswählen.'); }
                    $systemPreset=$systemLeadId>0 ? $this->leadContactPreset($systemLeadId) : $this->companyPresentationRecipientPreset($systemCustomerId,$systemContactId);
                    $systemContact=(array)$systemPreset['contact'];
                    if ($systemCustomerId<1 || (int)($systemContact['customer_id'] ?? 0)!==$systemCustomerId) { throw new RuntimeException('Der verknüpfte Systemempfänger gehört nicht zum angegebenen Unternehmen.'); }
                    if ($systemLeadId>0) {
                        $contactClause=$systemContactId>0 ? 'customer_contact_id=:contact_id' : 'customer_contact_id IS NULL';
                        $leadCheck=$this->pdo->prepare('SELECT id FROM leads WHERE id=:lead_id AND customer_id=:customer_id AND '.$contactClause.' LIMIT 1');
                        $leadParameters=[':lead_id'=>$systemLeadId,':customer_id'=>$systemCustomerId];
                        if ($systemContactId>0) { $leadParameters[':contact_id']=$systemContactId; }
                        $leadCheck->execute($leadParameters);
                        if (!$leadCheck->fetchColumn()) { throw new RuntimeException('Der verknüpfte Ausgangslead passt nicht zum Systemempfänger.'); }
                    }
                    $recipientLine=(string)$systemPreset['recipient_line'];
                    $recipientContextJson=$this->json([(array)$systemPreset['recipient_context']]);
                    $directRecipients=$this->directRecipients($recipientLine,$recipientContextJson);
                }
                if ($systemLeadId>0) {
                    $linkedCampaign=$this->campaignForSystemLead($systemLeadId);
                    if ($linkedCampaign && (int)$linkedCampaign['id']!==$id) { throw new RuntimeException('Für diesen Lead besteht bereits die Kampagne „'.(string)$linkedCampaign['title'].'“. Bitte diese Kampagne öffnen oder für eine weitere Unternehmensvorstellung einen neuen Lead anlegen.'); }
                }
            }
            if ($recipientMode==='direct') { $directRecipients=$this->directRecipients($recipientLine,$recipientContextJson); }
            if ($directRecipients === []) { throw new RuntimeException('Bitte mindestens eine gültige Empfängeradresse eingeben.'); }
            if ($recipientMode==='system') {
                $hasSystemContext=false;
                foreach ($directRecipients as $directRecipient) {
                    $custom=json_decode((string)($directRecipient['custom_fields_json'] ?? ''),true);
                    if (is_array($custom) && array_key_exists('briefanrede',$custom)) { $hasSystemContext=true; break; }
                }
                if (!$hasSystemContext) { throw new RuntimeException('Für die Empfängerquelle „System“ fehlt der gebundene Systemdatensatz.'); }
            }
        } elseif (!$this->findList($listId)) {
            throw new RuntimeException('Bitte eine gültige Empfängerliste auswählen.');
        }
        if ($recipientMode==='system' && (($existing && $this->isPendingCompanyPresentation($existing)) || (!$existing && (string)($input['preset'] ?? '')==='company_presentation'))) {
            if (!$existing) { $this->companyPresentationTemplatePreset([], max(0,(int)($input['presentation_template_id'] ?? 0))); }
            $directRecipients[0]['workflow']='company_presentation';
            $directRecipients[0]['presentation_recipient_kind'] ??= $systemContactId>0 ? 'customer_contact' : 'company_email';
        }
        $scope=$this->tenantScope();
        $dispatchKind=$existing['dispatch_kind']??null;
        if($scope){
            $presentation=$existing ? ($dispatchKind==='presentation'||$this->campaignTemplateFilterForCampaign($existing)==='presentation') : ((string)($input['preset']??'')==='company_presentation');
            if($presentation && ($recipientMode!=='system'||($designStyle!=='info_mail'&&!in_array($designStyle,$scope->types(),true))))throw new RuntimeException('Eine Firmenvorstellung benötigt den gebundenen Systemempfänger.');
            $dispatchKind=$presentation?'presentation':$designStyle;
            $scope->requireType($dispatchKind);
            if($recipientMode==='system')$scope->customer($systemCustomerId);
            if($systemLeadId>0)$scope->lead($systemLeadId);
        }
        $blocks = $this->normalizeBlocks((string)($input['content_json'] ?? ''));
        $previewText = mb_substr(trim((string)($input['preview_text'] ?? '')), 0, 255);
        $senderName = mb_substr(trim((string)($input['sender_name'] ?? '')), 0, 190);
        $replyTo = $this->normalizeEmail($input['reply_to'] ?? '');
        $ccRecipients=$this->normalizeCopyRecipients((string)($input['cc_recipients'] ?? ''),'CC');
        $bccRecipients=$this->normalizeCopyRecipients((string)($input['bcc_recipients'] ?? ''),'BCC');
        $copyOverlap=array_values(array_intersect($ccRecipients,$bccRecipients));
        if ($copyOverlap!==[]) { throw new RuntimeException('Eine Adresse darf nicht gleichzeitig als CC und BCC eingetragen sein: '.$copyOverlap[0]); }
        $ccRecipientsText=implode(', ',$ccRecipients);
        $bccRecipientsText=implode(', ',$bccRecipients);
        $senderMode=$this->allowed($input['sender_mode'] ?? 'user',['user','contact','weconnect'],'user');
        $senderUserId=$senderMode==='user' ? $userId : 0;
        $senderContactId=$senderMode==='contact' ? max(0,(int)($input['sender_contact_id'] ?? 0)) : 0;
        $attachmentsAsLinks=!empty($input['attachments_as_links']);
        if ($attachmentsAsLinks && !$this->attachmentLinkSchemaReady()) { throw new RuntimeException('Anhang-Links sind noch nicht installiert. Bitte Migration 286 ausführen.'); }
        if ($senderMode==='contact' && !$this->senderContact($senderContactId)) { throw new RuntimeException('Bitte einen gültigen Wenzel-Ansprechpartner als Absender auswählen.'); }
        // Explicitly chosen own mailbox (Nutzerauftrag 18.11.2026); empty keeps the automatic choice.
        $senderMailboxId=0;
        if ($senderMode==='user' && $this->senderMailboxSchemaReady() && (int)($input['sender_mailbox_id'] ?? 0)>0) {
            $senderMailboxId=(int)$input['sender_mailbox_id'];
            $allowedMailboxes=array_map(static fn(array $mailbox): int => (int)$mailbox['id'],$this->senderMailboxOptions($userId,$existing ?? []));
            if (!in_array($senderMailboxId,$allowedMailboxes,true)) { throw new RuntimeException('Das gewählte Postfach ist für Sie nicht zum Versand freigegeben.'); }
        }
        if (trim((string)($input['reply_to'] ?? '')) !== '' && $replyTo === '') { throw new RuntimeException('Die Reply-To-Adresse ist ungültig.'); }

        if ($recipientMode!=='system') { $systemCustomerId=0; $systemContactId=0; $systemLeadId=0; }
        $systemUpdateSql=$systemLinkSchema ? ',system_customer_id=:system_customer_id,system_customer_contact_id=:system_contact_id,system_lead_id=:system_lead_id' : '';
        $systemInsertColumns=$systemLinkSchema ? ',system_customer_id,system_customer_contact_id,system_lead_id' : '';
        $systemInsertValues=$systemLinkSchema ? ',:system_customer_id,:system_contact_id,:system_lead_id' : '';
        $systemParameters=$systemLinkSchema ? [':system_customer_id'=>$systemCustomerId?:null,':system_contact_id'=>$systemContactId?:null,':system_lead_id'=>$systemLeadId?:null] : [];
        $sourceTemplateId=max(0,(int)($input['source_template_id']??0));
        $sourceTemplate=$sourceTemplateId>0?$this->findCampaignTemplate($sourceTemplateId):null;
        if($sourceTemplateId>0 && !$sourceTemplate)throw new RuntimeException('Die ursprüngliche Vorlage ist nicht mehr verfügbar.');

        return $this->databaseWrite(function()use($id,$title,$subject,$previewText,$listId,$recipientMode,$designStyle,$directRecipients,$blocks,$senderName,$replyTo,$ccRecipientsText,$bccRecipientsText,$senderMode,$senderUserId,$senderContactId,$userId,$systemUpdateSql,$systemInsertColumns,$systemInsertValues,$systemParameters,$systemLeadId,$systemCustomerId,$systemContactId,$attachmentsAsLinks,$sourceTemplate,$scope,$dispatchKind,$senderMailboxId):array {
        $new=$id===0;$access=null;
        if(\App\Tenancy\LeadTenantMode::enabled()){
            if(!$new){
                $current=$this->requireCampaignAccess($id,true);
                if((string)$current['status']!=='draft')throw new RuntimeException('Nur Entwürfe können bearbeitet werden.');
                $access=$this->campaignAccess($current,true);
            }
            $sourceOwner=$sourceTemplate?(new LeadNewsletterContext($this->pdo))->templateTenant($sourceTemplate):null;
            if($access || $sourceOwner!==null || $systemLeadId>0 || ($directRecipients[0]['workflow']??'')==='company_presentation'){
                $access=$this->leadAccess(true,$userId);$access->requireCreate();
                if($sourceTemplate)(new LeadNewsletterContext($this->pdo))->authorizeTemplate($sourceTemplate,$access);
                if($systemLeadId>0)$access->requireRecord($systemLeadId,true);
                if($recipientMode==='system')$access->validateReferences($systemCustomerId,$systemContactId,0,0,0);
                if(!$new)(new LeadNewsletterContext($this->pdo))->bind($id,$access);
            }
        }
        if ($id > 0) {
            $statement = $this->pdo->prepare('UPDATE newsletter_campaigns SET title=:title,subject=:subject,preview_text=:preview,list_id=:list_id,recipient_mode=:mode,design_style=:design,direct_recipients_json=:direct'.$systemUpdateSql.',content_json=:content,sender_name=:sender,reply_to=:reply,cc_recipients=:cc_recipients,bcc_recipients=:bcc_recipients,sender_mode=:sender_mode,sender_user_id=:sender_user,sender_contact_id=:sender_contact,sender_snapshot_json=NULL,updated_by=:user,updated_at=NOW() WHERE id=:id');
            $statement->execute([':title'=>$title,':subject'=>$subject,':preview'=>$previewText ?: null,':list_id'=>$listId ?: null,':mode'=>$recipientMode,':design'=>$designStyle,':direct'=>$directRecipients ? $this->json($directRecipients) : null,':content'=>$this->json($blocks),':sender'=>$senderName ?: null,':reply'=>$replyTo ?: null,':cc_recipients'=>$ccRecipientsText ?: null,':bcc_recipients'=>$bccRecipientsText ?: null,':sender_mode'=>$senderMode,':sender_user'=>$senderUserId ?: null,':sender_contact'=>$senderContactId ?: null,':user'=>$userId ?: null,':id'=>$id]+$systemParameters);
        } else {
            $statement = $this->pdo->prepare('INSERT INTO newsletter_campaigns ('.$this->tenantInsertColumns().'title,subject,preview_text,list_id,recipient_mode,design_style,direct_recipients_json'.$systemInsertColumns.',content_json,sender_name,reply_to,cc_recipients,bcc_recipients,sender_mode,sender_user_id,sender_contact_id,status,created_by,updated_by,created_at,updated_at) VALUES ('.$this->tenantInsertValues().':title,:subject,:preview,:list_id,:mode,:design,:direct'.$systemInsertValues.',:content,:sender,:reply,:cc_recipients,:bcc_recipients,:sender_mode,:sender_user,:sender_contact,"draft",:created_by,:updated_by,NOW(),NOW())');
            $statement->execute([':title'=>$title,':subject'=>$subject,':preview'=>$previewText ?: null,':list_id'=>$listId ?: null,':mode'=>$recipientMode,':design'=>$designStyle,':direct'=>$directRecipients ? $this->json($directRecipients) : null,':content'=>$this->json($blocks),':sender'=>$senderName ?: null,':reply'=>$replyTo ?: null,':cc_recipients'=>$ccRecipientsText ?: null,':bcc_recipients'=>$bccRecipientsText ?: null,':sender_mode'=>$senderMode,':sender_user'=>$senderUserId ?: null,':sender_contact'=>$senderContactId ?: null,':created_by'=>$userId ?: null,':updated_by'=>$userId ?: null]+$systemParameters);
            $id = $this->insertIdForTable('newsletter_campaigns');
        }
        if($new && $access)(new LeadNewsletterContext($this->pdo))->bind($id,$access,false,true);
        if($scope)$this->pdo->prepare('UPDATE newsletter_campaigns SET dispatch_kind=? WHERE id=?')->execute([$dispatchKind,$id]);
        if($this->senderMailboxSchemaReady())$this->pdo->prepare('UPDATE newsletter_campaigns SET sender_mailbox_id=? WHERE id=?')->execute([$senderMailboxId ?: null,$id]);
        if ($this->attachmentLinkSchemaReady()) {
            $statement=$this->pdo->prepare('UPDATE newsletter_campaigns SET attachments_as_links=:enabled WHERE id=:id');
            $statement->execute([':enabled'=>$attachmentsAsLinks ? 1 : 0,':id'=>$id]);
        }
        if ($recipientMode==='system' && $systemLeadId>0) {
            $leadMetadata=$this->pdo->prepare('UPDATE leads SET metadata_json=JSON_SET(CASE WHEN JSON_VALID(metadata_json) THEN metadata_json ELSE "{}" END,"$.newsletter_campaign_id",:campaign_id),updated_at=NOW() WHERE id=:lead_id');
            $leadMetadata->execute([':campaign_id'=>$id,':lead_id'=>$systemLeadId]);
        }
        return $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne konnte nicht gespeichert werden.');
        });
    }

    private function storedSystemRecipients(array $campaign): array
    {
        $recipients=[];
        foreach ((array)($campaign['direct_recipients'] ?? []) as $storedRecipient) {
            if (!is_array($storedRecipient)) { continue; }
            $email=$this->normalizeEmail($storedRecipient['email'] ?? '');
            if ($email==='') { continue; }
            $storedRecipient['email']=$email;
            $custom=is_array($storedRecipient['custom_fields'] ?? null)
                ? $storedRecipient['custom_fields']
                : json_decode((string)($storedRecipient['custom_fields_json'] ?? ''),true);
            $custom=is_array($custom) ? $custom : [];
            if (!array_key_exists('briefanrede',$custom)) {
                $recipientName=trim((string)($storedRecipient['first_name'] ?? '').' '.(string)($storedRecipient['last_name'] ?? ''));
                $custom['briefanrede']=$recipientName!=='' ? 'Guten Tag '.$recipientName.',' : 'Sehr geehrte Damen und Herren,';
                $custom['anrede']=$custom['briefanrede'];
            }
            $storedRecipient['custom_fields_json']=$this->json($custom);
            unset($storedRecipient['custom_fields']);
            $recipients[]=$storedRecipient;
        }
        if ($recipients!==[]) { return $recipients; }

        $leadId=max(0,(int)($campaign['system_lead_id'] ?? 0));
        if ($leadId<1) { return []; }
        $statement=$this->pdo->prepare('SELECT l.metadata_json,c.name company_name FROM leads l LEFT JOIN customers c ON c.id=l.customer_id WHERE l.id=:lead_id LIMIT 1');
        $statement->execute([':lead_id'=>$leadId]);
        $lead=$statement->fetch() ?: [];
        $metadata=json_decode((string)($lead['metadata_json'] ?? ''),true);
        $metadata=is_array($metadata) ? $metadata : [];
        $email=$this->normalizeEmail($metadata['recipient_email'] ?? '');
        if ($email==='') { return []; }
        $custom=['briefanrede'=>'Sehr geehrte Damen und Herren,','anrede'=>'Sehr geehrte Damen und Herren,'];
        return [[
            'email'=>$email,
            'first_name'=>'',
            'last_name'=>'',
            'company_name'=>(string)($lead['company_name'] ?? ''),
            'country_code'=>'',
            'language_code'=>'',
            'department'=>'',
            'custom_fields_json'=>$this->json($custom),
        ]];
    }

    public function findCampaign(int $id): ?array
    {
        $deletedWhere=$this->campaignDeletionSchemaReady() ? ' AND c.deleted_at IS NULL' : '';
        $statement = $this->pdo->prepare('SELECT c.*,l.name list_name,l.recipient_count list_recipient_count FROM newsletter_campaigns c LEFT JOIN newsletter_recipient_lists l ON l.id=c.list_id WHERE '.$this->scopeSql('c',true).' AND c.id=:id'.$deletedWhere.' LIMIT 1'.($this->tenantScope()&&$this->pdo->inTransaction()?' FOR UPDATE':''));
        $statement->execute([':id'=>$id]);
        $campaign = $statement->fetch() ?: null;
        if ($campaign) {
            $this->campaignAccess($campaign);
            $campaign['blocks'] = json_decode((string)$campaign['content_json'], true) ?: [];
            $campaign['direct_recipients'] = json_decode((string)($campaign['direct_recipients_json'] ?? ''), true) ?: [];
            foreach ($campaign['direct_recipients'] as &$directRecipient) {
                if (!is_array($directRecipient)) { $directRecipient=[]; continue; }
                $directRecipient['custom_fields']=json_decode((string)($directRecipient['custom_fields_json'] ?? ''),true) ?: [];
            }
            unset($directRecipient);
            $attachments = $this->pdo->prepare('SELECT * FROM newsletter_campaign_attachments WHERE campaign_id=:id ORDER BY id');
            $attachments->execute([':id'=>$id]);
            $campaign['attachments'] = $attachments->fetchAll() ?: [];
            $campaign['global_attachments'] = $this->globalAttachmentSchemaReady() ? array_values(array_filter($this->globalAttachments($id),static fn(array $attachment): bool=>(int)($attachment['selected'] ?? 0)===1)) : [];
        }
        return $campaign;
    }

    public function deleteDraftCampaign(int $id, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->deleteDraftCampaignScoped($id, $userId); }
        $this->beginWrite();
        try { $result=$this->deleteDraftCampaignScoped($id, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function deleteDraftCampaignScoped(int $id, int $userId): array
    {
        $this->tenantScope()?->object('newsletter_campaigns',$id);
        if (!$this->campaignDeletionSchemaReady()) { throw new RuntimeException('Das Löschen von Kampagnen ist noch nicht installiert. Bitte Migration 294 ausführen.'); }
        return $this->databaseWrite(function()use($id,$userId):array {
        $this->campaignWriteAccess($id,$userId);
        $statement=$this->pdo->prepare('SELECT id,title,status,system_lead_id FROM newsletter_campaigns WHERE '.$this->scopeSql('', true).' AND id=:id AND deleted_at IS NULL LIMIT 1');
        $statement->execute([':id'=>$id]);
        $campaign=$statement->fetch() ?: null;
        if (!$campaign) { throw new RuntimeException('Die Kampagne wurde nicht gefunden oder bereits gelöscht.'); }
        if ((string)$campaign['status']!=='draft') { throw new RuntimeException('Nur Kampagnen im Status „Entwurf“ können gelöscht werden. Versand- und Queuehistorien bleiben unveränderbar.'); }
        if ((int)($campaign['system_lead_id'] ?? 0)>0) { throw new RuntimeException('Diese Kampagne ist fest mit einem Lead verbunden und bleibt als Vorgangsnachweis erhalten. Für eine weitere Unternehmensvorstellung bitte einen neuen Lead anlegen.'); }
        $delete=$this->pdo->prepare('UPDATE newsletter_campaigns SET deleted_at=NOW(),deleted_by=:user_id,updated_at=NOW() WHERE id=:id AND status="draft" AND deleted_at IS NULL');
        $delete->execute([':user_id'=>$userId ?: null,':id'=>$id]);
        if ($delete->rowCount()!==1) { throw new RuntimeException('Die Kampagne konnte nicht gelöscht werden.'); }
        return $campaign;
        });
    }

    public function campaignForSystemLead(int $leadId): ?array
    {
        if($access=$this->leadAccess())$access->requireRecord($leadId);
        $this->tenantScope()?->lead($leadId);
        if ($leadId<1 || !$this->systemRecipientLinkSchemaReady()) { return null; }
        $scope=(new LeadNewsletterContext($this->pdo))->filter($access?->actor??0,$access?->tenant??0);
        $activeCampaignWhere=$this->campaignDeletionSchemaReady() ? ' AND deleted_at IS NULL' : '';
        $statement=$this->pdo->prepare('SELECT id,title,status,system_customer_id,system_customer_contact_id,system_lead_id,created_at,updated_at FROM newsletter_campaigns c WHERE system_lead_id=:lead_id'.$activeCampaignWhere.' AND '.$this->scopeSql('c',true).' AND '.$scope['where'].' ORDER BY CASE status WHEN "draft" THEN 1 WHEN "queued" THEN 2 WHEN "sending" THEN 3 WHEN "sent" THEN 4 WHEN "failed" THEN 5 WHEN "cancelled" THEN 6 ELSE 7 END,id DESC LIMIT 1');
        $statement->execute([':lead_id'=>$leadId]+$scope['params']);
        $campaign=$statement->fetch() ?: null;
        if ($campaign) { return $campaign; }

        $leadStatement=$this->pdo->prepare('SELECT id,customer_id,customer_contact_id,source,metadata_json,created_at FROM leads WHERE id=:lead_id LIMIT 1');
        $leadStatement->execute([':lead_id'=>$leadId]);
        $lead=$leadStatement->fetch() ?: null;
        if (!$lead || (string)($lead['source'] ?? '')!=='company_presentation') { return null; }
        $metadata=json_decode((string)($lead['metadata_json'] ?? ''),true);
        $metadata=is_array($metadata) ? $metadata : [];
        $metadataCampaignId=max(0,(int)($metadata['newsletter_campaign_id'] ?? 0));
        if ($metadataCampaignId>0) {
            $sourceLinkWhere='';
            if($access){
                $sourceLinkWhere=' AND COALESCE(c.system_lead_id,0) IN (0,'.(int)$leadId.')';
                if($access->tenant!==(new \App\Tenancy\LeadTenantOwnership($this->pdo))->legacyTenant()){
                    $canonicalOwner=$this->tenantScope()?' OR c.tenant_id='.(int)$access->tenant:'';
                    $sourceLinkWhere.=' AND (c.system_lead_id='.(int)$leadId.' OR EXISTS(SELECT 1 FROM tenant_lead_newsletter_campaigns source_owner WHERE source_owner.campaign_id=c.id AND source_owner.tenant_id='.(int)$access->tenant.')'.$canonicalOwner.')';
                }
            }
            $metadataCampaign=$this->pdo->prepare('SELECT id,title,status,system_customer_id,system_customer_contact_id,system_lead_id,created_at,updated_at FROM newsletter_campaigns c WHERE id=:campaign_id'.$activeCampaignWhere.' AND '.$this->scopeSql('c',true).' AND '.$scope['where'].$sourceLinkWhere.' LIMIT 1');
            $metadataCampaign->execute([':campaign_id'=>$metadataCampaignId]+$scope['params']);
            $campaign=$metadataCampaign->fetch() ?: null;
            if ($campaign) { return $campaign; }
        }
        $recipientEmail=$this->normalizeEmail($metadata['recipient_email'] ?? '');
        if ($recipientEmail==='') { return null; }

        $sourceTenant=$access?->tenant??$this->tenantScope()?->tenant;
        $sameTenant=$sourceTenant?' AND tenant_id='.(int)$sourceTenant:'';
        $nextLeadStatement=$this->pdo->prepare('SELECT MIN(created_at) FROM leads WHERE source="company_presentation" AND id<>:lead_id AND created_at>:created_at AND LOWER(CASE WHEN JSON_VALID(metadata_json) THEN JSON_UNQUOTE(JSON_EXTRACT(metadata_json,"$.recipient_email")) ELSE "" END)=:recipient_email'.$sameTenant);
        $nextLeadStatement->execute([':lead_id'=>$leadId,':created_at'=>(string)$lead['created_at'],':recipient_email'=>$recipientEmail]);
        $nextLeadAt=(string)($nextLeadStatement->fetchColumn() ?: '');
        $legacySql='SELECT id,title,status,system_customer_id,system_customer_contact_id,system_lead_id,created_at,updated_at FROM newsletter_campaigns c WHERE system_lead_id IS NULL'.$activeCampaignWhere.' AND '.$this->scopeSql('c',true).' AND '.$scope['where'].' AND recipient_mode IN ("system","direct") AND LOWER(CASE WHEN JSON_VALID(direct_recipients_json) THEN JSON_UNQUOTE(JSON_EXTRACT(direct_recipients_json,"$[0].email")) ELSE "" END)=:recipient_email AND created_at>=:created_at AND (system_customer_id IS NULL OR system_customer_id=:customer_id)';
        $legacyParameters=[':recipient_email'=>$recipientEmail,':created_at'=>(string)$lead['created_at'],':customer_id'=>(int)$lead['customer_id']]+$scope['params'];
        if($access && $access->tenant!==(new \App\Tenancy\LeadTenantOwnership($this->pdo))->legacyTenant())$legacySql.=' AND EXISTS(SELECT 1 FROM tenant_lead_newsletter_campaigns source_owner WHERE source_owner.campaign_id=c.id AND source_owner.tenant_id='.(int)$access->tenant.')';
        if ($nextLeadAt!=='') { $legacySql.=' AND created_at<:next_lead_at'; $legacyParameters[':next_lead_at']=$nextLeadAt; }
        $legacySql.=' ORDER BY CASE status WHEN "draft" THEN 1 WHEN "queued" THEN 2 WHEN "sending" THEN 3 WHEN "sent" THEN 4 WHEN "failed" THEN 5 WHEN "cancelled" THEN 6 ELSE 7 END,id DESC LIMIT 1';
        $legacyStatement=$this->pdo->prepare($legacySql);
        $legacyStatement->execute($legacyParameters);
        return $legacyStatement->fetch() ?: null;
    }

    public function duplicateCancelledCampaign(int $id, int $userId): array
    {
        $campaign = $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if ((string)$campaign['status'] !== 'cancelled') { throw new RuntimeException('Nur eine abgebrochene Kampagne kann als neuer Entwurf weiterbearbeitet werden.'); }
        if ((int)($campaign['system_lead_id'] ?? 0)>0) { return $this->reopenCancelledSystemCampaign($campaign,$userId); }
        $systemLinkColumns=$this->systemRecipientLinkSchemaReady() ? ',system_customer_id,system_customer_contact_id,system_lead_id' : '';
        $copyRecipientColumns=$this->campaignCopyRecipientSchemaReady() ? ',cc_recipients,bcc_recipients' : '';
        $this->beginWrite();
        try {
            $access=$this->campaignWriteAccess($id,$userId);
            $insert = $this->pdo->prepare('INSERT INTO newsletter_campaigns ('.$this->tenantInsertColumns().'title,subject,preview_text,list_id,recipient_mode,design_style,direct_recipients_json'.$systemLinkColumns.',content_json,sender_name,reply_to'.$copyRecipientColumns.',sender_mode,sender_user_id,sender_contact_id,status,created_by,updated_by,created_at,updated_at) SELECT '.$this->tenantInsertValues().'CONCAT(title," – Entwurf"),subject,preview_text,list_id,recipient_mode,design_style,direct_recipients_json'.$systemLinkColumns.',content_json,sender_name,reply_to'.$copyRecipientColumns.',sender_mode,sender_user_id,sender_contact_id,"draft",:created_by,:updated_by,NOW(),NOW() FROM newsletter_campaigns WHERE '.$this->scopeSql('', true).' AND id=:id AND status="cancelled"');
            $insert->execute([':created_by'=>$userId ?: null,':updated_by'=>$userId ?: null,':id'=>$id]);
            if ($insert->rowCount() !== 1) { throw new RuntimeException('Die abgebrochene Kampagne konnte nicht übernommen werden.'); }
            $draftId = $this->insertIdForTable('newsletter_campaigns');
            if($this->tenantScope())$this->pdo->prepare('UPDATE newsletter_campaigns SET dispatch_kind=? WHERE id=?')->execute([$campaign['dispatch_kind']??($this->campaignTemplateFilterForCampaign($campaign)==='presentation'?'presentation':$campaign['design_style']),$draftId]);
            if($access)(new LeadNewsletterContext($this->pdo))->bind($draftId,$access,false,true);
            if ($this->attachmentLinkSchemaReady()) {
                $this->pdo->prepare('UPDATE newsletter_campaigns target JOIN newsletter_campaigns source ON source.id=:source_id SET target.attachments_as_links=source.attachments_as_links WHERE target.id=:draft_id')->execute([':source_id'=>$id,':draft_id'=>$draftId]);
                $attachments = $this->pdo->prepare('INSERT INTO newsletter_campaign_attachments (campaign_id,original_name,storage_path,public_token,mime_type,size_bytes,created_by,created_at) SELECT :draft_id,original_name,storage_path,SHA2(CONCAT(UUID(),":",id,":",RAND()),256),mime_type,size_bytes,:created_by,NOW() FROM newsletter_campaign_attachments WHERE campaign_id=:source_id');
            } else {
                $attachments = $this->pdo->prepare('INSERT INTO newsletter_campaign_attachments (campaign_id,original_name,storage_path,mime_type,size_bytes,created_by,created_at) SELECT :draft_id,original_name,storage_path,mime_type,size_bytes,:created_by,NOW() FROM newsletter_campaign_attachments WHERE campaign_id=:source_id');
            }
            $attachments->execute([':draft_id'=>$draftId,':created_by'=>$userId ?: null,':source_id'=>$id]);
            if ($this->globalAttachmentSchemaReady()) {
                $globalAttachments=$this->pdo->prepare('INSERT INTO newsletter_campaign_global_attachments (campaign_id,attachment_id,created_by,created_at) SELECT :draft_id,attachment_id,:created_by,NOW() FROM newsletter_campaign_global_attachments WHERE campaign_id=:source_id');
                $globalAttachments->execute([':draft_id'=>$draftId,':created_by'=>$userId?:null,':source_id'=>$id]);
            }
            $this->commitWrite();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->rollbackWrite(); }
            throw $exception;
        }
        return $this->findCampaign($draftId) ?? throw new RuntimeException('Der neue Kampagnenentwurf wurde nicht gefunden.');
    }

    public function duplicateCampaignForAnotherSystemContact(int $id, int $userId): array
    {
        $campaign=$this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if ((string)($campaign['recipient_mode'] ?? '')!=='system') { throw new RuntimeException('Nur eine Kampagne mit Empfängerquelle „System“ kann an einen anderen System-Kontakt erneut versendet werden.'); }
        if (!in_array((string)($campaign['status'] ?? ''),['sent','failed','cancelled'],true)) { throw new RuntimeException('Die Kampagne kann erst nach Abschluss oder Abbruch des bisherigen Versands erneut versendet werden.'); }
        if (!$this->systemRecipientLinkSchemaReady()) { throw new RuntimeException('Systemempfänger sind noch nicht vollständig installiert. Bitte Migration 291 ausführen.'); }
        $copyRecipientColumns=$this->campaignCopyRecipientSchemaReady() ? ',cc_recipients,bcc_recipients' : '';
        $presentationCopy=$this->campaignTemplateFilterForCampaign($campaign)==='presentation';
        $this->beginWrite();
        try {
            $access=$this->campaignWriteAccess($id,$userId);
            $insert=$this->pdo->prepare('INSERT INTO newsletter_campaigns ('.$this->tenantInsertColumns().'title,subject,preview_text,list_id,recipient_mode,design_style,direct_recipients_json,system_customer_id,system_customer_contact_id,system_lead_id,content_json,sender_name,reply_to'.$copyRecipientColumns.',sender_mode,sender_user_id,sender_contact_id,status,created_by,updated_by,created_at,updated_at) SELECT '.$this->tenantInsertValues().'CONCAT(LEFT(title,165)," – Erneuter Versand"),subject,preview_text,NULL,"system",design_style,NULL,NULL,NULL,NULL,content_json,sender_name,reply_to'.$copyRecipientColumns.',sender_mode,sender_user_id,sender_contact_id,"draft",:created_by,:updated_by,NOW(),NOW() FROM newsletter_campaigns WHERE '.$this->scopeSql('', true).' AND id=:id AND recipient_mode="system" AND status IN ("sent","failed","cancelled")');
            $insert->execute([':created_by'=>$userId?:null,':updated_by'=>$userId?:null,':id'=>$id]);
            if ($insert->rowCount()!==1) { throw new RuntimeException('Der neue Kampagnenentwurf konnte nicht erstellt werden.'); }
            $draftId=$this->insertIdForTable('newsletter_campaigns');
            if($this->tenantScope())$this->pdo->prepare('UPDATE newsletter_campaigns SET dispatch_kind=? WHERE id=?')->execute([$presentationCopy?'presentation':$campaign['design_style'],$draftId]);
            if($access)(new LeadNewsletterContext($this->pdo))->bind($draftId,$access,false,true);
            if ($presentationCopy) {
                // Keep the workflow while the new recipient is still unselected.
                $this->pdo->prepare('UPDATE newsletter_campaigns SET direct_recipients_json=:context WHERE id=:id')->execute([
                    ':context'=>$this->json([['email'=>'','workflow'=>'company_presentation']]),':id'=>$draftId,
                ]);
            }
            if ($this->attachmentLinkSchemaReady()) {
                $this->pdo->prepare('UPDATE newsletter_campaigns target JOIN newsletter_campaigns source ON source.id=:source_id SET target.attachments_as_links=source.attachments_as_links WHERE target.id=:draft_id')->execute([':source_id'=>$id,':draft_id'=>$draftId]);
                $attachments=$this->pdo->prepare('INSERT INTO newsletter_campaign_attachments (campaign_id,original_name,storage_path,public_token,mime_type,size_bytes,created_by,created_at) SELECT :draft_id,original_name,storage_path,SHA2(CONCAT(UUID(),":",id,":",RAND()),256),mime_type,size_bytes,:created_by,NOW() FROM newsletter_campaign_attachments WHERE campaign_id=:source_id');
            } else {
                $attachments=$this->pdo->prepare('INSERT INTO newsletter_campaign_attachments (campaign_id,original_name,storage_path,mime_type,size_bytes,created_by,created_at) SELECT :draft_id,original_name,storage_path,mime_type,size_bytes,:created_by,NOW() FROM newsletter_campaign_attachments WHERE campaign_id=:source_id');
            }
            $attachments->execute([':draft_id'=>$draftId,':created_by'=>$userId?:null,':source_id'=>$id]);
            if ($this->globalAttachmentSchemaReady()) {
                $globalAttachments=$this->pdo->prepare('INSERT INTO newsletter_campaign_global_attachments (campaign_id,attachment_id,created_by,created_at) SELECT :draft_id,attachment_id,:created_by,NOW() FROM newsletter_campaign_global_attachments WHERE campaign_id=:source_id');
                $globalAttachments->execute([':draft_id'=>$draftId,':created_by'=>$userId?:null,':source_id'=>$id]);
            }
            $this->commitWrite();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->rollbackWrite(); }
            throw $exception;
        }
        return $this->findCampaign($draftId) ?? throw new RuntimeException('Der neue Kampagnenentwurf wurde nicht gefunden.');
    }

    private function reopenCancelledSystemCampaign(array $campaign, int $userId): array
    {
        $id=(int)($campaign['id'] ?? 0);
        if ($id<1) { throw new RuntimeException('Die Kampagne wurde nicht gefunden.'); }
        $this->beginWrite();
        try {
            $this->campaignWriteAccess($id,$userId);
            $lock=$this->pdo->prepare('SELECT status FROM newsletter_campaigns WHERE '.$this->scopeSql('', true).' AND id=:id FOR UPDATE');
            $lock->execute([':id'=>$id]);
            if ((string)($lock->fetchColumn() ?: '')!=='cancelled') { throw new RuntimeException('Die Kampagne ist nicht mehr abgebrochen.'); }
            $feedbackSql=$this->campaignFeedbackSchemaReady() ? ' OR feedback_status IS NOT NULL OR TRIM(COALESCE(feedback_note,""))<>""' : '';
            $history=$this->pdo->prepare('SELECT COUNT(*) total,SUM(status IN ("sent","failed") OR attempt_count>0'.$feedbackSql.') protected FROM newsletter_deliveries WHERE campaign_id=:id');
            $history->execute([':id'=>$id]);
            $historyRow=(array)($history->fetch() ?: []);
            if ((int)($historyRow['protected'] ?? 0)>0) { throw new RuntimeException('Diese Kampagne besitzt bereits Versandversuche oder Rückmeldungen und kann deshalb nicht auf Entwurf zurückgestellt werden.'); }
            $this->pdo->prepare('DELETE FROM newsletter_deliveries WHERE campaign_id=:id')->execute([':id'=>$id]);
            $notificationReset=$this->completionNotificationSchemaReady() ? ',completion_notification_claimed_at=NULL,completion_notified_at=NULL,completion_notification_error=NULL' : '';
            $reset=$this->pdo->prepare('UPDATE newsletter_campaigns SET status="draft",recipient_count=0,sent_count=0,failed_count=0,sender_snapshot_json=NULL,queued_at=NULL,scheduled_at=NULL,sent_at=NULL,cancelled_at=NULL,cancelled_by=NULL'.$notificationReset.',updated_by=:user,updated_at=NOW() WHERE id=:id AND status="cancelled"');
            $reset->execute([':user'=>$userId ?: null,':id'=>$id]);
            if ($reset->rowCount()!==1) { throw new RuntimeException('Die Kampagne konnte nicht auf Entwurf zurückgestellt werden.'); }
            $this->commitWrite();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->rollbackWrite(); }
            throw $exception;
        }
        $draft=$this->findCampaign($id) ?? throw new RuntimeException('Der wiederhergestellte Kampagnenentwurf wurde nicht gefunden.');
        $draft['_reopened_cancelled_campaign']=true;
        return $draft;
    }

    public function testCampaign(int $id, string $email): void
    {
        $campaign = $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        $email = $this->normalizeEmail($email);
        if ($email === '') { throw new RuntimeException('Bitte eine gültige Test-E-Mail-Adresse eingeben.'); }
        $recipient = $this->sampleRecipientForCampaign($campaign);
        $recipient['email']=$email;
        $recipient['unsubscribe_token']='test';
        $this->sendMail($campaign, $recipient, true);
    }

    public function queueCampaign(int $id, string $scheduledAtInput = ''): array
    {
        if (!$this->campaignSenderSchemaReady()) { throw new RuntimeException('Die Newsletter-Absendersteuerung ist noch nicht installiert. Bitte Migration 278 ausführen.'); }
        if (!$this->campaignScheduleSchemaReady()) { throw new RuntimeException('Die zeitgesteuerte Newsletter-Queue ist noch nicht installiert. Bitte Migration 279 ausführen.'); }
        if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_deliveries','custom_fields_json')) { throw new RuntimeException('Die vollständigen Newsletter-Datenquellen sind noch nicht installiert. Bitte Migration 282 ausführen.'); }
        $this->assertListManagementSchema();
        $scheduledAt=$this->normalizeScheduledAt($scheduledAtInput);
        $campaign = $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if ((string)$campaign['status'] !== 'draft') { throw new RuntimeException('Diese Kampagne wurde bereits zum Versand übergeben.'); }
        // Die Signatur-/Absenderauflösung verwendet bestehende Schema-Kompatibilitätshelfer.
        // Deren DDL-Prüfungen dürfen wegen impliziter MySQL-Commits nie in der Queue-Transaktion laufen.
        $senderSnapshot=$this->senderIdentity($campaign);
        $deliveryCustomerSchema=$this->feedbackCustomerSchemaReady();
        $createdLeadId=0;
        $this->beginWrite();
        try {
            $current=$this->requireCampaignAccess($id,true);
            if($this->queueGuard)($this->queueGuard)($current);
            // The sender is prepared before the transaction. Compare the complete
            // persisted draft, including same-second edits, before using that snapshot.
            foreach($current as $field=>$value){
                if(!array_key_exists($field,$campaign) || $campaign[$field]!==$value){
                    throw new RuntimeException('Der Entwurf wurde inzwischen geändert. Bitte neu laden und erneut zur Queue übergeben.');
                }
            }
            if($access=$this->campaignAccess($current,true))(new LeadNewsletterContext($this->pdo))->bind($id,$access,true);
            if($scope=$this->tenantScope()){
                $scope->object('newsletter_campaigns',$id);$scope->assertCampaign($campaign);
                $view=\App\Auth\Auth::isViewAsActive();$impersonation=\App\Auth\Auth::isImpersonating();
                $this->pdo->prepare('UPDATE newsletter_campaigns SET dispatch_actor_id=?,dispatch_restricted_view=?,dispatch_view_role_id=? WHERE id=?')->execute([$scope->actor,(int)($view||$impersonation),$view?\App\Auth\Auth::viewAsRoleId():null,$id]);
            }
            $claim=$this->pdo->prepare('UPDATE newsletter_campaigns SET status="queued" WHERE id=:id AND status="draft"');
            $claim->execute([':id'=>$id]);
            if ($claim->rowCount()!==1) { throw new RuntimeException('Diese Kampagne wurde bereits zum Versand übergeben.'); }
            $infoMail = (string)($campaign['design_style'] ?? '') === 'info_mail';
            if (in_array((string)($campaign['recipient_mode'] ?? 'list'),['direct','system'],true)) {
                $customerColumn=$deliveryCustomerSchema ? ',customer_id' : '';
                $customerValue=$deliveryCustomerSchema ? ',:customer_id' : '';
                $insert = $this->pdo->prepare('INSERT IGNORE INTO newsletter_deliveries (campaign_id,recipient_id,email,first_name,last_name,company_name,country_code,language_code,department,custom_fields_json'.$customerColumn.',unsubscribe_token,status,created_at,updated_at) VALUES (:campaign,NULL,:email,:first,:last,:company,:country,:language,:department,:custom_fields'.$customerValue.',:token,:status,NOW(),NOW())');
                $suppression = $this->pdo->prepare('SELECT 1 FROM '.$this->suppressionSource().' ns WHERE email=:email LIMIT 1');
                foreach ((array)$campaign['direct_recipients'] as $recipient) {
                    if ($this->normalizeEmail($recipient['email'] ?? '')==='') { continue; }
                    $suppression->execute([':email'=>$recipient['email']]);
                    $deliveryParameters=[':campaign'=>$id,':email'=>$recipient['email'],':first'=>$recipient['first_name'] ?: null,':last'=>$recipient['last_name'] ?: null,':company'=>$recipient['company_name'] ?: null,':country'=>$recipient['country_code'] ?: null,':language'=>$recipient['language_code'] ?: null,':department'=>$recipient['department'] ?: null,':custom_fields'=>$recipient['custom_fields_json'] ?: null,':token'=>$infoMail ? null : bin2hex(random_bytes(32)),':status'=>(!$infoMail && $suppression->fetchColumn()) ? 'suppressed' : 'pending'];
                    if ($deliveryCustomerSchema) { $deliveryParameters[':customer_id']=(string)($campaign['recipient_mode'] ?? '')==='system' ? ((int)($campaign['system_customer_id'] ?? 0) ?: null) : null; }
                    $insert->execute($deliveryParameters);
                }
            } else {
                // Dynamic list "Budget-Bearbeiter": align with the current budget assignments in this transaction;
                // recipients no longer assigned stay out of the dispatch.
                $budgetList=null;
                $listRow=$this->pdo->prepare('SELECT * FROM newsletter_recipient_lists WHERE id=:id FOR UPDATE');
                $listRow->execute([':id'=>(int)$campaign['list_id']]);
                $listRow=$listRow->fetch() ?: null;
                if($listRow && (string)$listRow['source_type']==='budget_editors'){
                    $budgetList=$this->findBudgetEditorList($this->budgetListTenant(),true);
                    if(!$budgetList || (int)$budgetList['id']!==(int)$listRow['id'])throw new RuntimeException('Die Liste „'.BudgetNewsletterRecipients::LIST_NAME.'“ gehört nicht zum gewählten Mandanten.');
                    $this->refreshBudgetEditorList($budgetList,$this->budgetListTenant());
                }
                $statusSql = $infoMail ? 'CASE WHEN r.status<>"invalid" THEN "pending" ELSE "suppressed" END' : 'CASE WHEN s.id IS NULL AND r.status="active" THEN "pending" ELSE "suppressed" END';
                $insert = $this->pdo->prepare('INSERT IGNORE INTO newsletter_deliveries (campaign_id,recipient_id,email,first_name,last_name,company_name,country_code,language_code,department,custom_fields_json,unsubscribe_token,status,created_at,updated_at) SELECT :campaign,r.id,r.email,r.first_name,r.last_name,r.company_name,r.country_code,r.language_code,r.department,r.custom_fields_json,IF(:info=1,NULL,r.unsubscribe_token),'.$statusSql.',NOW(),NOW() FROM newsletter_recipients r LEFT JOIN '.$this->suppressionSource().' s ON s.email=LOWER(TRIM(r.email)) WHERE r.list_id=:list_id'.($budgetList ? ' AND r.status<>"invalid"' : ''));
                $insert->execute([':campaign'=>$id,':info'=>$infoMail ? 1 : 0,':list_id'=>(int)$campaign['list_id']]);
            }
            $count = $this->pdo->prepare('SELECT COUNT(*) FROM newsletter_deliveries WHERE campaign_id=:id AND status="pending"');
            $count->execute([':id'=>$id]);
            $recipientCount = (int)$count->fetchColumn();
            if ($recipientCount < 1) { throw new RuntimeException('Die Kampagne enthält keine versandfähigen Empfänger.'); }
            $update = $this->pdo->prepare('UPDATE newsletter_campaigns SET status="queued",recipient_count=:count,sender_snapshot_json=:sender_snapshot,queued_at=NOW(),scheduled_at=:scheduled_at,updated_at=NOW() WHERE id=:id');
            $update->execute([':count'=>$recipientCount,':sender_snapshot'=>$this->json($senderSnapshot),':scheduled_at'=>$scheduledAt,':id'=>$id]);
            $createdLeadId=$this->createCompanyPresentationLead($campaign);
            $this->commitWrite();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->rollbackWrite(); }
            throw $exception;
        }
        if ($createdLeadId>0) {
            $scope=$this->tenantScope();
            if($scope&&!$scope->legacy())\App\Tenancy\TenantNewsletterLeadNotification::notify($scope,$createdLeadId);
            else CustomerActivityNotificationService::notify($this->pdo,'customer_lead_created',$createdLeadId,(int)$campaign['created_by']);
        }
        return $this->findCampaign($id) ?? $campaign;
    }

    public function cancelCampaignQueue(int $id, int $userId): array
    {
        $this->tenantScope()?->object('newsletter_campaigns',$id);
        if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','cancelled_at') || !\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','cancelled_by')) { throw new RuntimeException('Das Abbrechen der Newsletter-Queue ist noch nicht installiert. Bitte Migration 284 ausführen.'); }
        $this->beginWrite();
        try {
            $this->campaignWriteAccess($id,$userId);
            $this->tenantScope()?->object('newsletter_campaigns',$id);
            $lock=$this->pdo->prepare('SELECT status FROM newsletter_campaigns WHERE '.$this->scopeSql('', true).' AND id=:id FOR UPDATE');
            $lock->execute([':id'=>$id]);
            $status=(string)($lock->fetchColumn() ?: '');
            if ($status === '') { throw new RuntimeException('Die Kampagne wurde nicht gefunden.'); }
            if (!in_array($status,['queued','sending'],true)) { throw new RuntimeException('Nur eine geplante oder laufende Versandqueue kann abgebrochen werden.'); }
            $cancelled=$this->pdo->prepare('UPDATE newsletter_deliveries SET status="cancelled",updated_at=NOW() WHERE campaign_id=:id AND status IN ("pending","sending")');
            $cancelled->execute([':id'=>$id]);
            $campaign=$this->pdo->prepare('UPDATE newsletter_campaigns SET status="cancelled",scheduled_at=NULL,cancelled_at=NOW(),cancelled_by=:user,updated_at=NOW() WHERE id=:id AND status IN ("queued","sending")');
            $campaign->execute([':user'=>$userId ?: null,':id'=>$id]);
            $this->commitWrite();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->rollbackWrite(); }
            throw $exception;
        }
        $result=['campaign'=>$this->findCampaign($id),'cancelled_deliveries'=>$cancelled->rowCount()];
        $this->notifyCampaignCompletion($id);
        return $result;
    }

    public function processBatch(int $id, int $limit = 10, bool $applyRateLimit = true): array
    {
        $campaign = $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if (!in_array((string)$campaign['status'], ['queued','sending'], true)) { return $this->progress($id); }
        if ($this->campaignScheduleSchemaReady() && trim((string)($campaign['scheduled_at'] ?? '')) !== '' && strtotime((string)$campaign['scheduled_at']) > time()) {
            return $this->progress($id) + ['scheduled'=>true,'scheduled_at'=>(string)$campaign['scheduled_at']];
        }
        if ($applyRateLimit) {
            $queue = $this->queueOverview();
            $limit = min($limit, (int)$queue['batch_size'], (int)$queue['remaining_this_hour']);
            if ($limit < 1) { return $this->progress($id) + ['rate_limited'=>true]; }
        }
        if ((string)($campaign['design_style'] ?? '') !== 'info_mail') {
            $this->pdo->prepare('UPDATE newsletter_deliveries d JOIN newsletter_recipients r ON r.id=d.recipient_id LEFT JOIN '.$this->suppressionSource().' s ON s.email=LOWER(TRIM(d.email)) SET d.status="suppressed",d.updated_at=NOW() WHERE d.campaign_id=:id AND d.status="pending" AND (s.id IS NOT NULL OR r.status<>"active")')->execute([':id'=>$id]);
        }
        $claimCampaign=$this->pdo->prepare('UPDATE newsletter_campaigns SET status="sending",updated_at=NOW() WHERE id=:id AND status IN ("queued","sending")');
        $claimCampaign->execute([':id'=>$id]);
        if ($claimCampaign->rowCount() < 1) {
            $currentStatus=$this->pdo->prepare('SELECT status FROM newsletter_campaigns WHERE '.$this->scopeSql('', true).' AND id=:id');
            $currentStatus->execute([':id'=>$id]);
            if ((string)$currentStatus->fetchColumn() !== 'sending') { return $this->progress($id); }
        }
        $suppressionClause = (string)($campaign['design_style'] ?? '') === 'info_mail' ? '' : ' AND s.id IS NULL';
        $statement = $this->pdo->prepare('SELECT d.id delivery_id,d.email,d.first_name,d.last_name,d.company_name,COALESCE(d.country_code,r.country_code) country_code,COALESCE(d.language_code,r.language_code) language_code,COALESCE(d.department,r.department) department,COALESCE(d.custom_fields_json,r.custom_fields_json) custom_fields_json,COALESCE(d.unsubscribe_token,r.unsubscribe_token) unsubscribe_token FROM newsletter_deliveries d LEFT JOIN newsletter_recipients r ON r.id=d.recipient_id LEFT JOIN '.$this->suppressionSource().' s ON s.email=LOWER(TRIM(d.email)) WHERE d.campaign_id=:id AND d.status="pending"'.$suppressionClause.' ORDER BY d.id LIMIT '.max(1, min(100, $limit)));
        $statement->execute([':id'=>$id]);
        foreach ($statement->fetchAll() ?: [] as $recipient) {
            $this->tenantScope()?->assertCampaign($campaign);
            $deliveryId = (int)$recipient['delivery_id'];
            $claimDelivery=$this->pdo->prepare('UPDATE newsletter_deliveries SET status="sending",attempt_count=attempt_count+1,updated_at=NOW() WHERE id=:id AND status="pending"');
            $claimDelivery->execute([':id'=>$deliveryId]);
            if ($claimDelivery->rowCount() < 1) { continue; }
            try {
                $this->sendMail($campaign, $recipient);
                $this->pdo->prepare('UPDATE newsletter_deliveries SET status="sent",sent_at=NOW(),error_message=NULL,updated_at=NOW() WHERE id=:id')->execute([':id'=>$deliveryId]);
            } catch (Throwable $exception) {
                $this->pdo->prepare('UPDATE newsletter_deliveries SET status="failed",error_message=:error,updated_at=NOW() WHERE id=:id')->execute([':error'=>mb_substr($exception->getMessage(),0,4000),':id'=>$deliveryId]);
            }
        }
        $progress = $this->progress($id);
        if ((int)$progress['pending'] === 0) {
            $status = (int)$progress['sent'] > 0 ? 'sent' : 'failed';
            $finish=$this->pdo->prepare('UPDATE newsletter_campaigns SET status=:status,sent_count=:sent,failed_count=:failed,sent_at=NOW(),updated_at=NOW() WHERE id=:id AND status="sending"');
            $finish->execute([':status'=>$status,':sent'=>(int)$progress['sent'],':failed'=>(int)$progress['failed'],':id'=>$id]);
            $progress=$this->progress($id);
        }
        return $progress;
    }

    public function progress(int $id): array
    {
        if(\App\Tenancy\LeadTenantMode::enabled())$this->requireCampaignAccess($id);
        $this->tenantScope()?->object('newsletter_campaigns',$id);
        $statement = $this->pdo->prepare('SELECT c.status,COUNT(d.id) total,SUM(d.status="pending" OR d.status="sending") pending,SUM(d.status="sent") sent,SUM(d.status="failed") failed,SUM(d.status="suppressed") suppressed,SUM(d.status="cancelled") cancelled FROM newsletter_campaigns c LEFT JOIN newsletter_deliveries d ON d.campaign_id=c.id WHERE '.$this->scopeSql('c',true).' AND c.id=:id GROUP BY c.id');
        $statement->execute([':id'=>$id]);
        $row = $statement->fetch() ?: ['status'=>'draft','total'=>0,'pending'=>0,'sent'=>0,'failed'=>0,'suppressed'=>0];
        foreach (['total','pending','sent','failed','suppressed','cancelled'] as $key) { $row[$key] = (int)($row[$key] ?? 0); }
        return $row;
    }

    public function feedbackOptions(): array
    {
        return self::FEEDBACK_OPTIONS;
    }

    public function campaignDeliveries(int $campaignId, string $search = '', int $limit = 200): array
    {
        $this->tenantScope()?->object('newsletter_campaigns',$campaignId);
        if (!$this->campaignFeedbackSchemaReady()) { throw new RuntimeException('Kampagnen-Rückmeldungen sind noch nicht installiert. Bitte Migration 287 ausführen.'); }
        if (!$this->findCampaign($campaignId)) { throw new RuntimeException('Die Kampagne wurde nicht gefunden.'); }
        $search=mb_substr(trim($search),0,190);
        $where='campaign_id=:campaign';
        $params=[':campaign'=>$campaignId];
        if ($search !== '') {
            $where.=' AND (email LIKE :search_email OR first_name LIKE :search_first OR last_name LIKE :search_last OR company_name LIKE :search_company OR feedback_note LIKE :search_note)';
            foreach ([':search_email',':search_first',':search_last',':search_company',':search_note'] as $parameter) { $params[$parameter]='%'.$search.'%'; }
        }
        $count=$this->pdo->prepare('SELECT COUNT(*) total,SUM(feedback_status IS NOT NULL OR TRIM(COALESCE(feedback_note,""))<>"") documented FROM newsletter_deliveries WHERE '.$where);
        $count->execute($params);
        $summary=$count->fetch() ?: ['total'=>0,'documented'=>0];
        $customerFields=$this->feedbackCustomerSchemaReady() ? ',customer_id,customer_linked_at,customer_linked_by' : ',NULL customer_id,NULL customer_linked_at,NULL customer_linked_by';
        $statement=$this->pdo->prepare('SELECT id,email,first_name,last_name,company_name,status,sent_at,error_message,custom_fields_json,feedback_status,feedback_note,feedback_updated_at,feedback_updated_by'.$customerFields.' FROM newsletter_deliveries WHERE '.$where.' ORDER BY (feedback_status IS NOT NULL OR TRIM(COALESCE(feedback_note,""))<>"") DESC,COALESCE(feedback_updated_at,sent_at,created_at) DESC,id DESC LIMIT '.max(1,min(200,$limit)));
        $statement->execute($params);
        return ['rows'=>$statement->fetchAll() ?: [],'total'=>(int)$summary['total'],'documented'=>(int)$summary['documented'],'search'=>$search];
    }

    public function saveDeliveryFeedback(int $campaignId, int $deliveryId, string $status, string $note, int $userId): array
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ return $this->saveDeliveryFeedbackScoped($campaignId, $deliveryId, $status, $note, $userId); }
        $this->beginWrite();
        try { $result=$this->saveDeliveryFeedbackScoped($campaignId, $deliveryId, $status, $note, $userId); $this->commitWrite(); return $result; }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function saveDeliveryFeedbackScoped(int $campaignId, int $deliveryId, string $status, string $note, int $userId): array
    {
        $this->tenantScope()?->object('newsletter_campaigns',$campaignId);
        if (!$this->campaignFeedbackSchemaReady()) { throw new RuntimeException('Kampagnen-Rückmeldungen sind noch nicht installiert. Bitte Migration 287 ausführen.'); }
        $status=trim($status);
        if ($status !== '' && !isset(self::FEEDBACK_OPTIONS[$status])) { throw new RuntimeException('Bitte eine gültige Rückmeldung auswählen.'); }
        $note=mb_substr(trim($note),0,2000);
        return $this->databaseWrite(function()use($campaignId,$deliveryId,$status,$note,$userId):array {
        $this->campaignWriteAccess($campaignId,$userId);
        $statement=$this->pdo->prepare('UPDATE newsletter_deliveries SET feedback_status=:status,feedback_note=:note,feedback_updated_at=:feedback_at,feedback_updated_by=:feedback_by,updated_at=NOW() WHERE id=:id AND campaign_id=:campaign');
        $hasFeedback=$status !== '' || $note !== '';
        $statement->execute([':status'=>$status ?: null,':note'=>$note ?: null,':feedback_at'=>$hasFeedback ? date('Y-m-d H:i:s') : null,':feedback_by'=>$hasFeedback && $userId > 0 ? $userId : null,':id'=>$deliveryId,':campaign'=>$campaignId]);
        $delivery=$this->pdo->prepare('SELECT id,email,feedback_status,feedback_note,feedback_updated_at FROM newsletter_deliveries WHERE id=:id AND campaign_id=:campaign LIMIT 1');
        $delivery->execute([':id'=>$deliveryId,':campaign'=>$campaignId]);
        return $delivery->fetch() ?: throw new RuntimeException('Der Kampagnen-Empfänger wurde nicht gefunden.');
        });
    }

    public function customerPrefillForDelivery(int $campaignId, int $deliveryId, int $userId): array
    {
        $scope=$this->tenantScope();
        if(!$scope)return $this->customerPrefillForDeliveryScoped($campaignId,$deliveryId,$userId);
        if($scope->actor!==$userId)throw new \DomainException('Benutzerbezug ungültig.');
        $this->beginWrite();
        try{$result=$this->customerPrefillForDeliveryScoped($campaignId,$deliveryId,$userId);$this->commitWrite();return $result;}
        catch(Throwable $e){$this->rollbackWrite();throw $e;}
    }
    private function customerPrefillForDeliveryScoped(int $campaignId, int $deliveryId, int $userId): array
    {
        $this->tenantScope()?->object('newsletter_campaigns',$campaignId);
        if (!$this->feedbackCustomerSchemaReady()) { throw new RuntimeException('Die Unternehmensanlage aus Rückmeldungen ist noch nicht installiert. Bitte Migration 289 ausführen.'); }
        return $this->databaseWrite(function()use($campaignId,$deliveryId,$userId):array {
        $this->campaignWriteAccess($campaignId,$userId);
        $statement=$this->pdo->prepare('SELECT d.*,c.title campaign_title,r.customer_id source_customer_id FROM newsletter_deliveries d JOIN newsletter_campaigns c ON c.id=d.campaign_id LEFT JOIN newsletter_recipients r ON r.id=d.recipient_id WHERE d.id=:id AND d.campaign_id=:campaign LIMIT 1');
        $statement->execute([':id'=>$deliveryId,':campaign'=>$campaignId]);
        $delivery=$statement->fetch() ?: throw new RuntimeException('Der Kampagnen-Empfänger wurde nicht gefunden.');
        if ((int)($delivery['customer_id'] ?? 0)>0) { $this->tenantScope()?->customer((int)$delivery['customer_id']); return ['customer_id'=>(int)$delivery['customer_id'],'delivery'=>$delivery,'customer'=>[]]; }
        if ((int)($delivery['source_customer_id'] ?? 0)>0) {
            $sourceCustomerId=(int)$delivery['source_customer_id'];
            $this->tenantScope()?->customer($sourceCustomerId);
            $this->pdo->prepare('UPDATE newsletter_deliveries SET customer_id=:customer,customer_linked_at=NOW(),customer_linked_by=:user,updated_at=NOW() WHERE id=:delivery AND campaign_id=:campaign AND customer_id IS NULL')->execute([':customer'=>$sourceCustomerId,':user'=>$userId ?: null,':delivery'=>$deliveryId,':campaign'=>$campaignId]);
            return ['customer_id'=>$sourceCustomerId,'delivery'=>$delivery,'customer'=>[]];
        }
        $custom=json_decode((string)($delivery['custom_fields_json'] ?? ''),true) ?: [];
        $value=static function(array $keys) use ($custom): string { foreach($keys as $key){$candidate=trim((string)($custom[$key]??''));if($candidate!==''){return $candidate;}} return ''; };
        $name=trim((string)($delivery['company_name'] ?? '')) ?: $value(['ausstellername','firmenname','unternehmen','firma','company_name','name']);
        if ($name === '') { throw new RuntimeException('Im Rückmeldungsdatensatz fehlt ein Unternehmensname. Bitte diesen zuerst in der Datenquelle ergänzen oder das Unternehmen manuell anlegen.'); }
        $duplicate=$this->pdo->prepare('SELECT id,name FROM customers WHERE LOWER(TRIM(name))=LOWER(TRIM(:name)) ORDER BY id LIMIT 1');
        $duplicate->execute([':name'=>$name]);
        if ($existing=$duplicate->fetch()) {
            $this->tenantScope()?->customer((int)$existing['id']);
            $this->pdo->prepare('UPDATE newsletter_deliveries SET customer_id=:customer,customer_linked_at=NOW(),customer_linked_by=:user,updated_at=NOW() WHERE id=:delivery AND campaign_id=:campaign AND customer_id IS NULL')->execute([':customer'=>(int)$existing['id'],':user'=>$userId ?: null,':delivery'=>$deliveryId,':campaign'=>$campaignId]);
            return ['customer_id'=>(int)$existing['id'],'delivery'=>$delivery,'customer'=>[],'existing_name'=>(string)$existing['name']];
        }
        $country=strtoupper($value(['laendercode','landercode','country_code','country']));
        $countryNames=['ÖSTERREICH'=>'AT','OESTERREICH'=>'AT','AUSTRIA'=>'AT','DEUTSCHLAND'=>'DE','GERMANY'=>'DE','SCHWEIZ'=>'CH','SWITZERLAND'=>'CH','ITALIEN'=>'IT','ITALY'=>'IT','SLOWENIEN'=>'SI','SLOVENIA'=>'SI'];
        $country=$countryNames[$country] ?? $country;
        if (strlen($country)!==2) { $country='AT'; }
        $feedback=trim((string)($delivery['feedback_note'] ?? ''));
        $sourceNote='Quelle: Newsletter-Kampagne „'.trim((string)$delivery['campaign_title']).'“ · '.trim((string)$delivery['email']);
        return ['customer_id'=>0,'delivery'=>$delivery,'customer'=>[
            'name'=>$name,'street'=>$value(['strasse','straße','street']),'zip'=>$value(['plz','zip','postal_code']),
            'city'=>$value(['ort','city']),'country_code'=>$country,'email'=>trim((string)$delivery['email']),
            'phone'=>$value(['telefon','phone','mobil','mobile']),'website'=>$value(['website','webseite','url']),
            'industry'=>$value(['warengruppen','branche','industry']),'general_info'=>$feedback !== '' ? $feedback : '',
            'internal_note'=>$sourceNote,
        ]];
        });
    }

    private function processCompletionNotifications(int $limit): void
    {
        if (!$this->completionNotificationSchemaReady()) { return; }
        $filter=$this->queueFilter();
        $statement=$this->pdo->prepare('SELECT id FROM newsletter_campaigns c WHERE status IN ("sent","failed","cancelled") AND completion_notified_at IS NULL AND (completion_notification_claimed_at IS NULL OR completion_notification_claimed_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE)) AND '.$filter['where'].' ORDER BY COALESCE(cancelled_at,sent_at,updated_at),id LIMIT '.max(1,min(20,$limit)));
        $statement->execute($filter['params']);
        foreach ($statement->fetchAll() ?: [] as $campaign) { $this->notifyCampaignCompletion((int)$campaign['id']); }
    }

    private function notifyCampaignCompletion(int $id): void
    {
        $this->tenantScope()?->object('newsletter_campaigns',$id);
        if (!$this->completionNotificationSchemaReady()) { return; }
        $claim=$this->pdo->prepare('UPDATE newsletter_campaigns SET completion_notification_claimed_at=NOW(),completion_notification_error=NULL WHERE id=:id AND status IN ("sent","failed","cancelled") AND completion_notified_at IS NULL AND (completion_notification_claimed_at IS NULL OR completion_notification_claimed_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE))');
        $claim->execute([':id'=>$id]);
        if ($claim->rowCount() < 1) { return; }
        try {
            $campaign=$this->findCampaign($id) ?? throw new RuntimeException('Kampagne für Statusmail nicht gefunden.');
            $progress=$this->progress($id);
            $status=(string)$campaign['status'];
            $statusLabel=['sent'=>'Versendet','failed'=>'Fehlgeschlagen','cancelled'=>'Abgebrochen'][$status] ?? $status;
            $settings=$this->settings();
            $recipient=(string)$settings['status_recipient_email'];
            $tenantMail=$this->tenantMail($campaign);$own=$tenantMail!==null;
            if(!filter_var($recipient,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Empfänger für Versandstatus ist nicht eingerichtet.');
            [$fromEmail,$fromName,$replyTo]=$own?['','','']: \App\Services\MailSenderService::context([]);
            $campaignUrl=$this->absoluteMailUrl('/system/newsletters/campaigns/edit?id='.$id);
            $subject='Newsletter-Queue '.$statusLabel.': '.trim((string)$campaign['title']);
            $rows=[
                'Status'=>$statusLabel,'Kampagne'=>(string)$campaign['title'],'Betreff'=>(string)$campaign['subject'],
                'Empfänger gesamt'=>number_format((int)$progress['total'],0,',','.'),'Versendet'=>number_format((int)$progress['sent'],0,',','.'),
                'Fehlgeschlagen'=>number_format((int)$progress['failed'],0,',','.'),'Unterdrückt'=>number_format((int)$progress['suppressed'],0,',','.'),
                'Abgebrochen'=>number_format((int)$progress['cancelled'],0,',','.'),
            ];
            $details='';
            foreach ($rows as $label=>$value) { $details.='<tr><th align="left" style="padding:7px 14px 7px 0;color:#697080;font-weight:400">'.htmlspecialchars($label,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'</th><td style="padding:7px 0"><strong>'.htmlspecialchars($value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'</strong></td></tr>'; }
            $html='<!doctype html><html><body style="font-family:Arial,sans-serif;color:#252a35"><div style="max-width:680px"><h2 style="color:#111429">Newsletter-Queue '.htmlspecialchars($statusLabel,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'</h2><table role="presentation" cellspacing="0" cellpadding="0">'.$details.'</table><p style="margin-top:24px"><a href="'.htmlspecialchars($campaignUrl,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'" style="display:inline-block;padding:11px 18px;background:#82bc21;color:#111429;text-decoration:none;font-weight:700;border-radius:4px">Kampagne öffnen</a></p></div></body></html>';
            if (!UserNotificationPreferenceService::allowsEmail($this->pdo,$recipient,'newsletter_status')) {
                $this->pdo->prepare('UPDATE newsletter_campaigns SET completion_notified_at=NOW(),completion_notification_claimed_at=NULL,completion_notification_error=:error WHERE id=:id')->execute([':error'=>'E-Mail vom Empfänger deaktiviert.',':id'=>$id]);
                return;
            }
            if (!($own ? $tenantMail->status(new MailMessage($recipient,$subject,$html,'','','','','',true),$campaign) : \App\Services\MailDeliveryService::text($recipient,$subject,$html,$fromEmail,$fromName,$replyTo,'','',true))) { throw new RuntimeException('Die Queue-Statusmail konnte nicht an den Mailserver übergeben werden.'); }
            $done=$this->pdo->prepare('UPDATE newsletter_campaigns SET completion_notified_at=NOW(),completion_notification_claimed_at=NULL,completion_notification_error=NULL WHERE id=:id');
            $done->execute([':id'=>$id]);
        } catch (Throwable $exception) {
            $failed=$this->pdo->prepare('UPDATE newsletter_campaigns SET completion_notification_claimed_at=NULL,completion_notification_error=:error WHERE id=:id AND completion_notified_at IS NULL');
            $failed->execute([':error'=>mb_substr($exception->getMessage(),0,4000),':id'=>$id]);
            error_log('Newsletter queue completion notification failed: '.$exception->getMessage());
        }
    }

    private function completionNotificationSchemaReady(): bool
    {
        return \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','completion_notification_claimed_at')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','completion_notified_at')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','completion_notification_error');
    }

    public function previewHtml(array $campaign, ?array $recipient = null): string
    {
        $recipient ??= $this->sampleRecipientForCampaign($campaign);
        $identity=$this->senderIdentity($campaign);
        $senderName = trim((string)($campaign['sender_name'] ?? '')) ?: (string)$identity['name'];
        $variables = $recipient + ['sender_name'=>$senderName,'sender_email'=>$identity['email'],'sender_phone'=>$identity['phone'],'sender_signature'=>$identity['signature'],'sender_signature_html'=>$identity['signature_html'] ?? '','signature_values'=>$identity['signature_values'] ?? []];
        $parts = [];
        $design = $this->settings();
        $columnGap=(int)$design['column_gap'];
        $twoColumnBackgroundColor=(string)$design['two_column_background_color'];
        $twoColumnTextPaddingTop=(int)$design['two_column_text_padding_top'];
        $twoColumnTextPaddingBottom=(int)$design['two_column_text_padding_bottom'];
        $twoColumnTextPaddingOuter=(int)$design['two_column_text_padding_outer'];
        $leftColumnPadding=intdiv($columnGap,2);
        $rightColumnPadding=$columnGap-$leftColumnPadding;
        $attachmentLinks=$this->attachmentLinksHtml($campaign);
        $attachmentLinksAdded=false;
        foreach ((array)($campaign['blocks'] ?? json_decode((string)($campaign['content_json'] ?? '[]'), true)) as $block) {
            $type = (string)($block['type'] ?? 'text');
            $rawText = (string)($block['text'] ?? '');
            $text = $this->replaceVariables($rawText, $variables);
            if ($type === 'heading') { $parts[] = '<h2 style="margin:0 0 16px;font-size:24px;line-height:1.25;color:#111429">'.htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</h2>'; }
            elseif ($type === 'button') {
                $url = $this->safeUrl($this->replaceVariables((string)($block['url'] ?? ''),$variables));
                if ($url !== '') { $parts[] = '<p style="margin:20px 0"><a href="'.htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" style="display:inline-block;padding:12px 20px;background:#82BC21;color:#111429;text-decoration:none;font-weight:700;border-radius:4px">'.htmlspecialchars($text ?: 'Mehr erfahren', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</a></p>'; }
            } elseif ($type === 'image') {
                $image = $this->findImage((int)($block['image_id'] ?? 0));
                if ($image) {
                    $source = htmlspecialchars((string)$image['url'],ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
                    $alt = htmlspecialchars($this->replaceVariables((string)($block['alt'] ?? $image['alt_text'] ?? ''),$variables),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
                    $imageHtml = '<img src="'.$source.'" alt="'.$alt.'" width="'.(int)$image['width_px'].'" style="display:block;width:100%;max-width:100%;height:auto;border:0">';
                    $link = $this->safeUrl($this->replaceVariables((string)($block['url'] ?? ''),$variables));
                    if ($link !== '') { $imageHtml = '<a href="'.htmlspecialchars($link,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'" style="display:block;text-decoration:none">'.$imageHtml.'</a>'; }
                    $parts[] = '<div style="margin:0 0 20px">'.$imageHtml.'</div>';
                }
            } elseif ($type === 'two_column') {
                $columnHtml=[];
                $useBackground=(string)($block['background'] ?? 'none')==='light_gray';
                $columnRatio=$this->twoColumnRatioFromKey((string)($block['ratio'] ?? '50_50'));
                $backgroundAttributes=$useBackground ? ' bgcolor="'.htmlspecialchars($twoColumnBackgroundColor,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'"' : '';
                foreach (array_slice((array)($block['columns'] ?? []),0,2) as $columnIndex=>$column) {
                    $content='';
                    $columnText=(string)($column['text'] ?? '');
                    $decodedColumnText=html_entity_decode(strip_tags(str_ireplace(['<br>','<br/>','<br />'],'',$columnText)),ENT_QUOTES | ENT_HTML5,'UTF-8');
                    $visibleColumnText=trim(preg_replace('/\x{00A0}/u',' ',$decodedColumnText) ?? '');
                    $image=$this->findImage((int)($column['image_id'] ?? 0));
                    if ($image) {
                        $source=htmlspecialchars((string)$image['url'],ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
                        $alt=htmlspecialchars($this->replaceVariables((string)($column['alt'] ?? $image['alt_text'] ?? ''),$variables),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
                        $content.='<img src="'.$source.'" alt="'.$alt.'" width="'.(int)$image['width_px'].'" style="display:block;width:100%;max-width:100%;height:auto;margin:0;border:0">';
                    }
                    if ($visibleColumnText !== '') {
                        $textPadding=$useBackground
                            ? ($columnIndex===0 ? $twoColumnTextPaddingTop.'px 0 '.$twoColumnTextPaddingBottom.'px '.$twoColumnTextPaddingOuter.'px' : $twoColumnTextPaddingTop.'px '.$twoColumnTextPaddingOuter.'px '.$twoColumnTextPaddingBottom.'px 0')
                            : '20px';
                        $renderedColumnText=$this->removeRichTextOuterParagraphMargins($this->renderRichText($columnText,$variables));
                        $content.='<div style="padding:'.$textPadding.';line-height:1.6;color:#252a35">'.$renderedColumnText.'</div>';
                    }
                    $columnHtml[]=$content;
                }
                if (count($columnHtml)===2) { $parts[]='<table role="presentation" width="100%" cellspacing="0" cellpadding="0"'.($useBackground ? ' bgcolor="'.htmlspecialchars($twoColumnBackgroundColor,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'"' : '').' style="width:100%;margin:0 0 8px'.($useBackground ? ';background:'.htmlspecialchars($twoColumnBackgroundColor,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8') : '').'"><tr><td class="wc-newsletter-column" width="'.$columnRatio[0].'%" valign="top"'.$backgroundAttributes.' style="width:'.$columnRatio[0].'%;padding:0 '.$rightColumnPadding.'px 0 0'.($useBackground ? ';background:'.htmlspecialchars($twoColumnBackgroundColor,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8') : '').'">'.$columnHtml[0].'</td><td class="wc-newsletter-column" width="'.$columnRatio[1].'%" valign="top"'.$backgroundAttributes.' style="width:'.$columnRatio[1].'%;padding:0 0 0 '.$leftColumnPadding.'px'.($useBackground ? ';background:'.htmlspecialchars($twoColumnBackgroundColor,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8') : '').'">'.$columnHtml[1].'</td></tr></table>'; }
            } elseif ($type === 'divider') { $parts[] = '<hr style="border:0;border-top:1px solid #d9dde3;margin:24px 0">'; }
            elseif ($type === 'signature') {
                if ($attachmentLinks !== '' && !$attachmentLinksAdded) { $parts[]=$attachmentLinks; $attachmentLinksAdded=true; }
                $parts[] = '<div style="margin:28px 0 0;line-height:1.55;color:#252a35">'.$this->renderRichText($rawText,$variables,true).'</div>';
            }
            else { $parts[] = '<div style="margin:0 0 16px;line-height:1.65;color:#252a35">'.$this->renderRichText($rawText,$variables).'</div>'; }
        }
        if ($attachmentLinks !== '' && !$attachmentLinksAdded) { $parts[]=$attachmentLinks; }
        $designStyle = (string)($campaign['design_style'] ?? 'newsletter_classic');
        $mailWidth=(int)$design['mail_width'];
        $unsubscribeUrl = '#';
        if ($designStyle !== 'info_mail' && preg_match('/^[a-f0-9]{64}$/', (string)($recipient['unsubscribe_token'] ?? ''))) { $unsubscribeUrl = $this->absoluteMailUrl('/newsletter/unsubscribe?token='.rawurlencode((string)$recipient['unsubscribe_token']).'&campaign='.(int)($campaign['id'] ?? 0)); }
        $preview = $this->replaceVariables(trim((string)($campaign['preview_text'] ?? '')),$variables);
        if ($designStyle === 'info_mail') {
            $infoHeader = $this->designText((string)$design['info_header_text'], $variables, '0 0 20px');
            $infoFooter = $this->designText((string)$design['info_footer_text'], $variables, '28px 0 0');
            return self::infoMailFrameHtml($infoHeader.implode('', $parts).$infoFooter, $preview, $mailWidth);
        }
        $logo = !empty($design['show_logo']) ? '<img src="'.htmlspecialchars($this->absoluteMailUrl('/asset/public-logo-dark'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" alt="" style="display:block;max-width:180px;max-height:52px;margin:0 0 16px">' : '';
        $headerTitle = htmlspecialchars($this->replaceVariables((string)$design['header_title'], $variables), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $headerText = $this->designText((string)$design['header_text'], $variables, '8px 0 0');
        $header = '<div style="margin:0 0 28px">'.$logo.($headerTitle !== '' ? '<div style="font-size:20px;font-weight:700;color:#111429">'.$headerTitle.'</div>' : '').$headerText.'</div>';
        $footerText = $this->designText((string)$design['footer_text'], $variables, '0 0 12px');
        $innerPadding = $designStyle === 'newsletter_compact' ? '20px' : '32px';
        return \App\Views\NewsletterMailRenderer::html($preview, $mailWidth, $innerPadding, $header.implode('', $parts), $footerText, $unsubscribeUrl);
    }

    public function unsubscribe(string $token, ?int $campaignId = null): bool
    {
        $binding=NewsletterTenantScope::binding($this->pdo);
        if($binding&&(int)$binding['is_active'])return \App\Tenancy\TenantNewsletterUnsubscribe::apply($this->pdo,$token,(int)$binding['legacy_tenant_id']);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) { return false; }
        $statement = $this->pdo->prepare('SELECT email FROM newsletter_recipients WHERE unsubscribe_token=:token LIMIT 1');
        $statement->execute([':token'=>$token]);
        $email = $statement->fetchColumn();
        if (!$email) {
            $statement = $this->pdo->prepare('SELECT email FROM newsletter_deliveries WHERE unsubscribe_token=:token LIMIT 1');
            $statement->execute([':token'=>$token]);
            $email = $statement->fetchColumn();
        }
        if (!$email) { return false; }
        $normalized = strtolower(trim((string)$email));
        $this->pdo->prepare('INSERT INTO newsletter_suppressions (email,reason,source_campaign_id,created_at) VALUES (:email,"unsubscribe",:campaign,NOW()) ON DUPLICATE KEY UPDATE reason="unsubscribe"')->execute([':email'=>$normalized,':campaign'=>$campaignId ?: null]);
        $this->pdo->prepare('UPDATE newsletter_recipients SET status="suppressed" WHERE LOWER(TRIM(email))=:email')->execute([':email'=>$normalized]);
        $this->pdo->prepare('UPDATE newsletter_deliveries d JOIN newsletter_campaigns c ON c.id=d.campaign_id SET d.status="suppressed",d.updated_at=NOW() WHERE LOWER(TRIM(d.email))=:email AND d.status="pending" AND c.design_style<>"info_mail"')->execute([':email'=>$normalized]);
        return true;
    }

    public function saveAttachments(int $campaignId, array $files, array $removeIds, int $userId): void
    {
        $scope=$this->tenantScope();
        if($scope && $scope->actor!==$userId)throw new RuntimeException('Ungültiger Benutzerbezug.');
        if(!$scope){ $this->saveAttachmentsScoped($campaignId, $files, $removeIds, $userId); return; }
        $this->beginWrite();
        try { $result=$this->saveAttachmentsScoped($campaignId, $files, $removeIds, $userId); $this->commitWrite(); }
        catch(Throwable $e){ $this->rollbackWrite(); throw $e; }
    }

    private function saveAttachmentsScoped(int $campaignId, array $files, array $removeIds, int $userId): void
    {
        $campaign = $this->findCampaign($campaignId) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if ((string)$campaign['status'] !== 'draft') { throw new RuntimeException('Anhänge können nur bei Entwürfen geändert werden.'); }
        $this->campaignWriteGate($campaign);
        $removeIds = array_values(array_unique(array_filter(array_map('intval', $removeIds), static fn(int $id): bool => $id > 0)));
        foreach ($removeIds as $attachmentId) {
            $unusedPath=$this->databaseWrite(function()use($campaignId,$attachmentId,$userId):?string {
            $current=$this->requireCampaignAccess($campaignId,true);
            if((string)$current['status']!=='draft')throw new RuntimeException('Anhänge können nur bei Entwürfen geändert werden.');
            $this->campaignWriteAccess($campaignId,$userId);
            $statement = $this->pdo->prepare('SELECT storage_path FROM newsletter_campaign_attachments WHERE id=:id AND campaign_id=:campaign LIMIT 1');
            $statement->execute([':id'=>$attachmentId,':campaign'=>$campaignId]);
            $path = $statement->fetchColumn();
            if (!$path) { return null; }
            $this->pdo->prepare('DELETE FROM newsletter_campaign_attachments WHERE id=:id AND campaign_id=:campaign')->execute([':id'=>$attachmentId,':campaign'=>$campaignId]);
            $absolute = $this->attachmentAbsolutePath((string)$path);
            $references=$this->pdo->prepare('SELECT COUNT(*) FROM newsletter_campaign_attachments WHERE storage_path=:path');
            $references->execute([':path'=>(string)$path]);
            return (int)$references->fetchColumn()===0?$absolute:null;
            });
            if($unusedPath!==null && is_file($unusedPath))@unlink($unusedPath);
        }

        unset($this->attachmentCache[$campaignId]);
        $normalized = $this->normalizeUploads($files);
        if ($normalized === []) { return; }
        $existing = $this->pdo->prepare('SELECT COUNT(*),COALESCE(SUM(size_bytes),0) FROM newsletter_campaign_attachments WHERE campaign_id=:id');
        $existing->execute([':id'=>$campaignId]);
        [$existingCount,$existingSize] = array_map('intval', $existing->fetch(PDO::FETCH_NUM) ?: [0,0]);
        if ($existingCount + count($normalized) > 5) { throw new RuntimeException('Pro Kampagne sind maximal fünf Anhänge möglich.'); }

        $allowedExtensions = ['pdf','doc','docx','xls','xlsx','ppt','pptx','jpg','jpeg','png'];
        $allowedMimes = [
            'pdf'=>['application/pdf'], 'jpg'=>['image/jpeg'], 'jpeg'=>['image/jpeg'], 'png'=>['image/png'],
            'doc'=>['application/msword','application/octet-stream'], 'xls'=>['application/vnd.ms-excel','application/octet-stream'],
            'ppt'=>['application/vnd.ms-powerpoint','application/octet-stream'],
            'docx'=>['application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/zip','application/octet-stream'],
            'xlsx'=>['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/zip','application/octet-stream'],
            'pptx'=>['application/vnd.openxmlformats-officedocument.presentationml.presentation','application/zip','application/octet-stream'],
        ];
        $directory = dirname(__DIR__,2).'/storage/newsletters/'.$campaignId;
        if (!is_dir($directory) && !mkdir($directory,0770,true) && !is_dir($directory)) { throw new RuntimeException('Der Anhangsordner konnte nicht angelegt werden.'); }
        $totalSize = $existingSize;
        foreach ($normalized as $file) {
            if ((int)$file['error'] !== UPLOAD_ERR_OK || !is_file((string)$file['tmp_name'])) { throw new RuntimeException('Ein Anhang konnte nicht hochgeladen werden.'); }
            $size = (int)$file['size']; $totalSize += $size;
            if ($size < 1 || $size > 15*1024*1024 || $totalSize > 30*1024*1024) { throw new RuntimeException('Anhänge dürfen einzeln 15 MB und gemeinsam 30 MB nicht überschreiten.'); }
            $original = UploadFilename::normalize((string)$file['name'], 'Anhang');
            $extension = strtolower(pathinfo($original,PATHINFO_EXTENSION));
            if (!in_array($extension,$allowedExtensions,true)) { throw new RuntimeException('Nicht unterstützter Anhangstyp: '.$extension); }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']) ?: 'application/octet-stream';
            if (!in_array($mime,$allowedMimes[$extension] ?? [],true)) { throw new RuntimeException('Dateiinhalt und Dateiendung des Anhangs stimmen nicht überein.'); }
            $stored = bin2hex(random_bytes(16)).'.'.$extension;
            $target = $directory.'/'.$stored;
            if (!move_uploaded_file((string)$file['tmp_name'],$target) && !copy((string)$file['tmp_name'],$target)) { throw new RuntimeException('Ein Anhang konnte nicht gespeichert werden.'); }
            $relative = 'newsletters/'.$campaignId.'/'.$stored;
            try{$this->databaseWrite(function()use($campaignId,$userId,$original,$relative,$mime,$size):void {
            $current=$this->requireCampaignAccess($campaignId,true);
            if((string)$current['status']!=='draft')throw new RuntimeException('Anhänge können nur bei Entwürfen geändert werden.');
            $this->campaignWriteAccess($campaignId,$userId);
            if ($this->attachmentLinkSchemaReady()) {
                $insert = $this->pdo->prepare('INSERT INTO newsletter_campaign_attachments (campaign_id,original_name,storage_path,public_token,mime_type,size_bytes,created_by,created_at) VALUES (:campaign,:name,:path,:token,:mime,:size,:user,NOW())');
                $insert->execute([':campaign'=>$campaignId,':name'=>$original,':path'=>$relative,':token'=>bin2hex(random_bytes(32)),':mime'=>$mime,':size'=>$size,':user'=>$userId ?: null]);
            } else {
                $insert = $this->pdo->prepare('INSERT INTO newsletter_campaign_attachments (campaign_id,original_name,storage_path,mime_type,size_bytes,created_by,created_at) VALUES (:campaign,:name,:path,:mime,:size,:user,NOW())');
                $insert->execute([':campaign'=>$campaignId,':name'=>$original,':path'=>$relative,':mime'=>$mime,':size'=>$size,':user'=>$userId ?: null]);
            }
            });}catch(Throwable $e){@unlink($target);throw $e;}
        }
        unset($this->attachmentCache[$campaignId]);
    }

    private function customerRecipients(array $filters): array
    {
        $where = ["TRIM(COALESCE(cc.email,''))<>''", "cc.status='active'"];
        $params = [];
        if($scope=$this->tenantScope()){$where[]="NOT EXISTS(SELECT 1 FROM customer_tenant_relations nr WHERE nr.customer_id=c.id AND nr.tenant_id=:newsletter_tenant AND nr.status IN ('archived','blocked'))";$params[':newsletter_tenant']=$scope->tenant;}
        foreach (['customer_status'=>'c.status','customer_type'=>'c.customer_type','country_code'=>'c.country_code','language_code'=>'c.language_code','department'=>'cc.department'] as $key=>$column) {
            if (($filters[$key] ?? '') !== '') { $where[] = $column.'=:'.$key; $params[':'.$key] = $filters[$key]; }
        }
        if (!empty($filters['primary_only'])) { $where[] = 'cc.is_primary=1'; }
        if ((int)($filters['tag_id'] ?? 0) > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM customer_tag_assignments cta WHERE cta.customer_id=c.id AND cta.tag_id=:tag_id)';
            $params[':tag_id'] = (int)$filters['tag_id'];
        }
        $sql = 'SELECT LOWER(TRIM(cc.email)) email,cc.first_name,cc.last_name,c.name company_name,c.country_code,c.language_code,cc.department,"customer_contact" source,c.id customer_id,cc.id customer_contact_id FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id WHERE '.implode(' AND ', $where);
        $statement = $this->pdo->prepare($sql); $statement->execute($params);
        $rows = $statement->fetchAll() ?: [];
        if (!empty($filters['include_company_email'])) {
            $companyWhere = array_values(array_filter($where, static fn(string $clause): bool => !str_contains($clause, 'cc.') && !str_contains($clause, 'customer_tag_assignments') || str_contains($clause, 'customer_tag_assignments')));
            $companyWhere[] = "TRIM(COALESCE(c.email,''))<>''";
            $companyParams = array_filter($params, static fn(string $key): bool => $key !== ':department', ARRAY_FILTER_USE_KEY);
            if ((int)($filters['tag_id'] ?? 0) > 0 && !in_array('EXISTS (SELECT 1 FROM customer_tag_assignments cta WHERE cta.customer_id=c.id AND cta.tag_id=:tag_id)', $companyWhere, true)) { $companyWhere[] = 'EXISTS (SELECT 1 FROM customer_tag_assignments cta WHERE cta.customer_id=c.id AND cta.tag_id=:tag_id)'; }
            $company = $this->pdo->prepare('SELECT LOWER(TRIM(c.email)) email,"" first_name,"" last_name,c.name company_name,c.country_code,c.language_code,"" department,"customer" source,c.id customer_id,NULL customer_contact_id FROM customers c WHERE '.implode(' AND ', $companyWhere));
            $company->execute($companyParams); $rows = array_merge($rows, $company->fetchAll() ?: []);
        }
        return $rows;
    }

    private function storeList(string $name, string $sourceType, array $filters, ?string $filename, array $recipients, int $userId): array
    {
        if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_recipients','custom_fields_json')) { throw new RuntimeException('Die vollständigen Newsletter-Datenquellen sind noch nicht installiert. Bitte Migration 282 ausführen.'); }
        $deduplicated=$this->deduplicateRecipients($recipients);
        $this->beginWrite();
        try {
            $statement = $this->pdo->prepare('INSERT INTO newsletter_recipient_lists ('.$this->tenantInsertColumns().'name,source_type,filter_json,source_filename,recipient_count,created_by,created_at,updated_at) VALUES ('.$this->tenantInsertValues().':name,:source,:filters,:filename,:count,:user,NOW(),NOW())');
            $statement->execute([':name'=>$name,':source'=>$sourceType,':filters'=>$this->json($filters),':filename'=>$filename,':count'=>count($deduplicated),':user'=>$userId ?: null]);
            $listId = $this->insertIdForTable('newsletter_recipient_lists');
            $this->insertListRecipients($listId,$deduplicated);
            $this->commitWrite();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->rollbackWrite(); }
            throw $exception;
        }
        return $this->findList($listId) ?? throw new RuntimeException('Die Empfängerliste konnte nicht gespeichert werden.');
    }

    private function deduplicateRecipients(array $recipients): array
    {
        $deduplicated=[];
        foreach ($recipients as $recipient) {
            $email=$this->normalizeEmail($recipient['email'] ?? '');
            if ($email === '' || isset($deduplicated[$email])) { continue; }
            $recipient['email']=$email;
            $deduplicated[$email]=$recipient;
        }
        if ($deduplicated === []) { throw new RuntimeException('Mit diesen Angaben wurden keine gültigen Empfänger gefunden.'); }
        return $deduplicated;
    }

    private function insertListRecipients(int $listId, array $recipients): void
    {
        $suppressed=$this->pdo->prepare('SELECT 1 FROM '.$this->suppressionSource().' ns WHERE email=:email LIMIT 1');
        $insert=$this->pdo->prepare('INSERT INTO newsletter_recipients (list_id,customer_id,customer_contact_id,email,first_name,last_name,company_name,country_code,language_code,department,custom_fields_json,source,status,unsubscribe_token,created_at) VALUES (:list,:customer,:contact,:email,:first,:last,:company,:country,:language,:department,:custom_fields,:source,:status,:token,NOW())');
        foreach ($recipients as $recipient) {
            $suppressed->execute([':email'=>$recipient['email']]);
            $insert->execute([
                ':list'=>$listId,':customer'=>($recipient['customer_id'] ?? 0) ?: null,':contact'=>($recipient['customer_contact_id'] ?? 0) ?: null,
                ':email'=>$recipient['email'],':first'=>mb_substr(trim((string)($recipient['first_name'] ?? '')),0,120) ?: null,
                ':last'=>mb_substr(trim((string)($recipient['last_name'] ?? '')),0,120) ?: null,':company'=>mb_substr(trim((string)($recipient['company_name'] ?? '')),0,255) ?: null,
                ':country'=>mb_substr(trim((string)($recipient['country_code'] ?? '')),0,8) ?: null,':language'=>mb_substr(trim((string)($recipient['language_code'] ?? '')),0,8) ?: null,
                ':department'=>mb_substr(trim((string)($recipient['department'] ?? '')),0,150) ?: null,':custom_fields'=>!empty($recipient['custom_fields']) ? $this->json((array)$recipient['custom_fields']) : null,':source'=>$recipient['source'] ?? 'excel',
                ':status'=>$suppressed->fetchColumn() ? 'suppressed' : 'active',':token'=>bin2hex(random_bytes(32)),
            ]);
        }
    }

    private function insertIdForTable(string $table): int
    {
        // AuditedPDO erzeugt nach einem INSERT einen change_logs-Datensatz. Die normale
        // lastInsertId() kann deshalb bereits dessen ID statt der fachlichen ID liefern.
        $id = method_exists($this->pdo, 'lastInsertIdForTable')
            ? (int)$this->pdo->lastInsertIdForTable($table)
            : (int)$this->pdo->lastInsertId();
        if ($id <= 0) {
            throw new RuntimeException('Der neu angelegte Newsletter-Datensatz konnte nicht eindeutig bestimmt werden.');
        }
        return $id;
    }

    private function campaignSenderSchemaReady(): bool
    {
        if (!\App\Core\DatabaseSchema::cachedTableExists($this->pdo,'newsletter_campaigns')) { return false; }
        $required=['sender_mode','sender_user_id','sender_contact_id','sender_snapshot_json'];
        $columns=[];
        try { foreach ($this->pdo->query('SHOW COLUMNS FROM newsletter_campaigns')->fetchAll() ?: [] as $column) { $columns[(string)$column['Field']]=true; } }
        catch (Throwable) { return false; }
        return array_diff($required,array_keys($columns)) === [];
    }

    private function campaignScheduleSchemaReady(): bool
    {
        if (!\App\Core\DatabaseSchema::cachedTableExists($this->pdo,'newsletter_campaigns')) { return false; }
        try {
            foreach ($this->pdo->query('SHOW COLUMNS FROM newsletter_campaigns')->fetchAll() ?: [] as $column) {
                if ((string)($column['Field'] ?? '') === 'scheduled_at') { return true; }
            }
        } catch (Throwable) {}
        return false;
    }

    private function normalizeScheduledAt(string $value): ?string
    {
        $value=trim($value);
        if ($value === '') { return null; }
        $timezone=new \DateTimeZone(date_default_timezone_get() ?: 'Europe/Vienna');
        $scheduledAt=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,$timezone);
        $errors=\DateTimeImmutable::getLastErrors();
        if (!$scheduledAt || (is_array($errors) && ((int)$errors['warning_count']>0 || (int)$errors['error_count']>0)) || $scheduledAt->format('Y-m-d\TH:i') !== $value) {
            throw new RuntimeException('Bitte ein gültiges Versanddatum mit Uhrzeit eingeben.');
        }
        $now=new \DateTimeImmutable('now',$timezone);
        if ($scheduledAt < $now->modify('-1 minute')) {
            throw new RuntimeException('Das geplante Versanddatum darf nicht in der Vergangenheit liegen. Für sofortigen Versand das Feld leer lassen.');
        }
        return $scheduledAt->format('Y-m-d H:i:00');
    }

    private function sendMail(array $campaign, array $recipient, bool $test = false): void
    {
        $this->campaignWriteGate($campaign);
        $scope=$this->tenantScope();
        if($scope)$scope->assertCampaign($campaign);
        if($mail=$this->tenantMail($campaign)) {
            $identity=$mail->identity($campaign);
            $variables=$recipient+['sender_name'=>$identity['name'],'sender_email'=>$identity['email'],'sender_phone'=>$identity['phone'],'sender_signature'=>$identity['signature'],'sender_signature_html'=>$identity['signature_html'],'signature_values'=>$identity['signature_values']];
            $subject=($test?'[TEST] ':'').$this->replaceVariables((string)$campaign['subject'],$variables);
            $attachments=!empty($campaign['attachments_as_links'])?[]:$this->mailAttachments((int)$campaign['id']);
            $mail->send($campaign,new MailMessage((string)$recipient['email'],$subject,$this->previewHtml($campaign,$variables),'','',((string)($campaign['reply_to']??'')?:$identity['mail_reply_to']),$test?'':(string)($campaign['cc_recipients']??''),$test?'':(string)($campaign['bcc_recipients']??''),true,$attachments,$attachments?'attachments':'text',$scope->tenant),!$test);
            return;
        }

        $identity=$this->senderIdentity($campaign);
        $mailContext=$this->deliveryMailSenderContext($campaign,$identity);
        $centralEmail=trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_email','angebote@wenzel-logistics.com'));
        $identityEmail=$this->normalizeEmail($identity['email'] ?? '');
        $fromEmail=$this->normalizeEmail($mailContext['mail_from_email'] ?? '') ?: $centralEmail;
        $fromName=trim((string)($campaign['sender_name'] ?? '')) ?: (trim((string)($mailContext['mail_from_name'] ?? '')) ?: (string)$identity['name']);
        $replyTo=trim((string)($campaign['reply_to'] ?? '')) ?: ($this->normalizeEmail($mailContext['mail_reply_to'] ?? '') ?: ($identityEmail ?: trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_reply_to_email',$fromEmail))));
        $m365Sender=is_array($mailContext['m365_sender'] ?? null) ? $mailContext['m365_sender'] : null;
        $variables = $recipient + ['sender_name'=>$fromName,'sender_email'=>$identity['email'],'sender_phone'=>$identity['phone'],'sender_signature'=>$identity['signature'],'sender_signature_html'=>$identity['signature_html'] ?? '','signature_values'=>$identity['signature_values'] ?? []];
        $subject = $this->replaceVariables((string)$campaign['subject'], $variables);
        $html = $this->previewHtml($campaign, $variables);
        if ($test) { $subject = '[TEST] '.$subject; }
        $cc=$test ? '' : (string)($campaign['cc_recipients'] ?? '');
        $bcc=$test ? '' : (string)($campaign['bcc_recipients'] ?? '');
        $attachments = !empty($campaign['attachments_as_links']) ? [] : $this->mailAttachments((int)$campaign['id']);
        $this->campaignWriteGate($campaign);
        $sent = $attachments
            ? \App\Services\MailDeliveryService::attachments((string)$recipient['email'], $subject, $html, $fromEmail, $fromName, $replyTo, $attachments, $cc, $bcc, true, $m365Sender)
            : \App\Services\MailDeliveryService::text((string)$recipient['email'], $subject, $html, $fromEmail, $fromName, $replyTo, $cc, $bcc, true, $m365Sender);
        if (!$sent) {
            throw new RuntimeException('Die E-Mail konnte nicht an den Mailserver übergeben werden.');
        }
    }

    private function sampleRecipientForCampaign(array $campaign): array
    {
        $fallback=['email'=>'max@beispiel.at','first_name'=>'Max','last_name'=>'Mustermann','company_name'=>'Musterfirma','country_code'=>'AT','language_code'=>'de','department'=>'Einkauf','custom_fields_json'=>null,'unsubscribe_token'=>'preview'];
        if (in_array((string)($campaign['recipient_mode'] ?? 'list'),['direct','system'],true)) {
            $recipient=(array)($campaign['direct_recipients'][0] ?? []);
            return $recipient ? array_merge($fallback,$recipient) : $fallback;
        }
        if ((int)($campaign['list_id'] ?? 0) <= 0) { return $fallback; }
        try {
            $this->tenantScope()?->object('newsletter_recipient_lists',(int)$campaign['list_id']);
            $statement=$this->pdo->prepare('SELECT email,first_name,last_name,company_name,country_code,language_code,department,custom_fields_json,unsubscribe_token FROM newsletter_recipients WHERE list_id=:list AND status<>"invalid" ORDER BY id LIMIT 1');
            $statement->execute([':list'=>(int)$campaign['list_id']]);
            $sample=$statement->fetch();
            return $sample ? array_merge($fallback,$sample) : $fallback;
        } catch (Throwable $exception) {
            error_log('Newsletter personalization sample fallback: '.$exception->getMessage());
            return $fallback;
        }
    }

    private function directRecipients(string $value, string $contextJson = ''): array
    {
        $contexts=json_decode($contextJson,true);
        $contextByEmail=[];
        foreach (is_array($contexts) ? $contexts : [] as $context) {
            if (!is_array($context)) { continue; }
            $contextEmail=$this->normalizeEmail($context['email'] ?? '');
            if ($contextEmail!=='') { $contextByEmail[$contextEmail]=$context; }
        }
        $recipients = [];
        foreach (preg_split('/[;,\r\n]+/', $value) ?: [] as $entry) {
            $entry = trim($entry); if ($entry === '') { continue; }
            $name = ''; $emailCandidate = $entry;
            if (preg_match('/^(.*?)<([^>]+)>$/', $entry, $matches)) { $name=trim($matches[1]," \t\n\r\0\x0B\""); $emailCandidate=trim($matches[2]); }
            $email = $this->normalizeEmail($emailCandidate); if ($email === '') { continue; }
            $nameParts = preg_split('/\s+/', $name, 2) ?: [];
            $recipient=['email'=>$email,'first_name'=>(string)($nameParts[0] ?? ''),'last_name'=>(string)($nameParts[1] ?? ''),'company_name'=>'','country_code'=>'','language_code'=>'','department'=>'','custom_fields_json'=>null];
            $context=$contextByEmail[$email] ?? [];
            foreach (['first_name'=>120,'last_name'=>120,'company_name'=>190,'country_code'=>10,'language_code'=>10,'department'=>120] as $field=>$length) {
                if (isset($context[$field]) && !is_array($context[$field]) && !is_object($context[$field])) { $recipient[$field]=mb_substr(trim((string)$context[$field]),0,$length); }
            }
            $custom=is_array($context['custom_fields'] ?? null) ? $context['custom_fields'] : json_decode((string)($context['custom_fields_json'] ?? ''),true);
            $safeCustom=[];
            foreach (is_array($custom) ? $custom : [] as $key=>$customValue) {
                $key=(string)$key;
                if (preg_match('/^[a-z][a-z0-9_]{0,79}$/',$key)!==1 || is_array($customValue) || is_object($customValue)) { continue; }
                $safeCustom[$key]=mb_substr((string)$customValue,0,2000);
            }
            $recipient['custom_fields_json']=$safeCustom ? $this->json($safeCustom) : null;
            $recipients[$email]=$recipient;
        }
        return array_values($recipients);
    }

    private function senderContact(int $id, bool $activeOnly = true): ?array
    {
        if ($id < 1) { return null; }
        $statement=$this->pdo->prepare('SELECT id,name,role_title,email,phone,mobile,signature_text FROM wenzel_contacts WHERE id=:id'.($activeOnly?' AND is_active=1':'').' LIMIT 1');
        $statement->execute([':id'=>$id]);
        return $statement->fetch() ?: null;
    }

    private function tenantMail(array $campaign): ?\App\Tenancy\TenantNewsletterMail
    {
        $scope=$this->tenantScope();
        if(!$scope)return null;
        if(!$scope->legacy() || (\App\Tenancy\LeadTenantMode::enabled() && (new LeadNewsletterContext($this->pdo))->tenant($campaign)!==null))return new \App\Tenancy\TenantNewsletterMail($scope,$this->transportFactory);
        return null;
    }

    private function senderIdentity(array $campaign): array
    {
        $mail=$this->tenantMail($campaign);if($mail)return $mail->identity($campaign);
        $snapshot=json_decode((string)($campaign['sender_snapshot_json'] ?? ''),true);
        if (is_array($snapshot) && isset($snapshot['name'],$snapshot['email'],$snapshot['phone'],$snapshot['signature'])) {
            $snapshot['signature_values']=is_array($snapshot['signature_values'] ?? null) ? $snapshot['signature_values'] : $this->signatureValues($snapshot);
            $snapshot['signature_html']=trim((string)($snapshot['signature_html'] ?? '')) ?: $this->centralSignatureHtml($snapshot['signature_values']);
            $snapshot['signature_values']['signature_html']=$snapshot['signature_html'];
            if (trim((string)($snapshot['mail_from_email'] ?? '')) === '') {
                $mailContext=$this->configuredMailSenderContext($snapshot,0);
                $snapshot=array_merge($snapshot,$mailContext);
            }
            return $snapshot;
        }
        $mode=$this->allowed($campaign['sender_mode'] ?? 'weconnect',['user','contact','weconnect'],'weconnect');
        $identity=null;
        $signatureUserId=0;
        if ($mode==='contact') {
            $contactId=(int)($campaign['sender_contact_id'] ?? 0);
            $identity=$this->senderContact($contactId,false);
            $signatureUserId=$this->linkedUserIdForContact($contactId);
        }
        elseif ($mode==='user' && (int)($campaign['sender_user_id'] ?? $campaign['created_by'] ?? 0)>0) {
            $signatureUserId=(int)($campaign['sender_user_id'] ?? $campaign['created_by']);
            $statement=$this->pdo->prepare('SELECT u.name,u.email,COALESCE(NULLIF(u.signature_text,""),wc.signature_text) signature_text,wc.role_title,wc.phone,wc.mobile FROM users u LEFT JOIN wenzel_contacts wc ON wc.id=u.wenzel_contact_id WHERE u.id=:id LIMIT 1');
            $statement->execute([':id'=>$signatureUserId]);
            $identity=$statement->fetch() ?: null;
        }
        if (!$identity) {
            $identity=['name'=>trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_name','WeConnect')) ?: 'WeConnect','email'=>trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_email','angebote@wenzel-logistics.com')),'phone'=>'','mobile'=>'','role_title'=>'','signature_text'=>trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_signature_text',''))];
        }
        $signatureValues=$this->signatureValues($identity,$signatureUserId);
        $signatureHtml=$this->centralSignatureHtml($signatureValues);
        $signatureValues['signature_html']=$signatureHtml;
        return array_merge([
            'name'=>trim((string)($identity['name'] ?? '')) ?: 'Wenzel Logistics',
            'email'=>$this->normalizeEmail($identity['email'] ?? ''),
            'phone'=>trim((string)($identity['mobile'] ?? '')) ?: trim((string)($identity['phone'] ?? '')),
            'signature'=>trim((string)($identity['signature_text'] ?? '')),
            'signature_values'=>$signatureValues,
            'signature_html'=>$signatureHtml,
        ],$this->configuredMailSenderContext($identity,$signatureUserId));
    }

    private function configuredMailSenderContext(array $identity, int $userId): array
    {
        $user=$identity;
        if ($userId > 0 && \App\Core\DatabaseSchema::cachedTableExists($this->pdo,'users')) {
            try {
                $columns=\App\Core\DatabaseSchema::cachedColumns($this->pdo,'users');
                $select=array_values(array_filter(['id','name','email','send_as_email','send_as_name','reply_to_email'],static fn(string $column): bool => isset($columns[$column])));
                if ($select) {
                    $statement=$this->pdo->prepare('SELECT '.implode(',',$select).' FROM users WHERE id=:id LIMIT 1');
                    $statement->execute([':id'=>$userId]);
                    $user=array_merge($user,$statement->fetch() ?: []);
                }
            } catch (Throwable $exception) { error_log('Newsletter configured sender context fallback: '.$exception->getMessage()); }
        }
        if (is_callable([\App\Services\MailSenderService::class, 'context'])) {
            try {
                [$email,$name,$replyTo]=\App\Services\MailSenderService::context($user);
                return ['mail_from_email'=>$this->normalizeEmail($email),'mail_from_name'=>trim((string)$name),'mail_reply_to'=>$this->normalizeEmail($replyTo)];
            } catch (Throwable $exception) { error_log('Newsletter shared mail sender context failed: '.$exception->getMessage()); }
        }
        $email=$this->normalizeEmail(\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_email','angebote@wenzel-logistics.com'));
        return ['mail_from_email'=>$email,'mail_from_name'=>trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_name','Wenzel Logistics')),'mail_reply_to'=>$this->normalizeEmail($identity['email'] ?? '')];
    }

    private function deliveryMailSenderContext(array $campaign, array $identity): array
    {
        $fallback=[
            'mail_from_email'=>$this->normalizeEmail($identity['mail_from_email'] ?? ''),
            'mail_from_name'=>trim((string)($identity['mail_from_name'] ?? '')),
            'mail_reply_to'=>$this->normalizeEmail($identity['mail_reply_to'] ?? ''),
            'm365_sender'=>null,
        ];
        $mode=$this->allowed($campaign['sender_mode'] ?? 'weconnect',['user','contact','weconnect'],'weconnect');
        $userId=0;
        if ($mode === 'user') {
            $userId=(int)($campaign['sender_user_id'] ?? $campaign['created_by'] ?? 0);
        } elseif ($mode === 'contact') {
            $userId=$this->linkedUserIdForContact((int)($campaign['sender_contact_id'] ?? 0));
        }
        if ($userId < 1 || !is_callable([\App\Services\M365SenderService::class, 'context'])) { return $fallback; }
        try {
            // An explicitly chosen mailbox is used unchanged; an unavailable one fails instead of falling back.
            $mailboxId=$mode==='user' ? max(0,(int)($campaign['sender_mailbox_id'] ?? 0)) : 0;
            [$email,$name,$replyTo,$m365Sender]=\App\Services\M365SenderService::context($this->pdo,$userId,$mailboxId,$identity);
            if (is_array($m365Sender)) {
                return [
                    'mail_from_email'=>$this->normalizeEmail($email),
                    'mail_from_name'=>trim((string)$name),
                    'mail_reply_to'=>$this->normalizeEmail($replyTo),
                    'm365_sender'=>$m365Sender,
                ];
            }
        } catch (Throwable $exception) {
            error_log('Newsletter Microsoft sender resolution failed: '.$exception->getMessage());
            throw new RuntimeException('Das Microsoft-Postfach des gewählten Newsletter-Absenders ist nicht versandbereit: '.$exception->getMessage(),0,$exception);
        }
        return $fallback;
    }

    private function linkedUserIdForContact(int $contactId): int
    {
        if ($contactId < 1 || !\App\Core\DatabaseSchema::cachedTableExists($this->pdo,'users') || !\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users','wenzel_contact_id')) { return 0; }
        try {
            $statement=$this->pdo->prepare("SELECT id FROM users WHERE wenzel_contact_id=:contact_id ORDER BY FIELD(status,'active','invited','locked','disabled'),id LIMIT 1");
            $statement->execute([':contact_id'=>$contactId]);
            return (int)($statement->fetchColumn() ?: 0);
        } catch (Throwable $exception) {
            error_log('Newsletter signature linked user lookup failed: '.$exception->getMessage());
            return 0;
        }
    }

    private function signatureValues(array $identity, int $userId = 0): array
    {
        $values=[];
        if ($userId > 0 && is_callable('\App\Services\UserSignatureService::effectiveValues')) {
            try { $values=(array)\App\Services\UserSignatureService::effectiveValues($this->pdo,$userId); }
            catch (Throwable $exception) { error_log('Newsletter signature variables fallback: '.$exception->getMessage()); }
        }
        $websiteValues=is_callable('\App\Services\SignatureTemplateService::websiteValues')
            ? (array)\App\Services\SignatureTemplateService::websiteValues(\App\Core\Database::pdo())
            : ['website'=>'wenzel-logistics.com','url'=>'https://wenzel-logistics.com'];
        $fallback=[
            'name'=>trim((string)($identity['name'] ?? '')),
            'position'=>trim((string)($identity['role_title'] ?? '')),
            'email'=>$this->normalizeEmail($identity['email'] ?? ''),
            'phone'=>trim((string)($identity['phone'] ?? '')),
            'mobile'=>trim((string)($identity['mobile'] ?? '')),
            'office'=>'',
            'company'=>trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'signature_company_name',\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_name','Wenzel Logistics'))),
            'website'=>trim((string)($websiteValues['website'] ?? 'wenzel-logistics.com')),
            'url'=>trim((string)($websiteValues['url'] ?? 'https://wenzel-logistics.com')),
            'logo_url'=>trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'signature_logo_url','/asset/public-logo')),
            'extra'=>'',
            'photo_url'=>trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'signature_default_photo_url','')),
        ];
        foreach (self::SIGNATURE_VARIABLES as $key) {
            if (!isset($values[$key]) || trim((string)$values[$key]) === '') { $values[$key]=$fallback[$key] ?? ''; }
        }
        // Grundmandant GM-3a (decision GM3-1, 26.11.2026): in a further tenant's newsletter company, website and logo come
        // from the tenant's own company contact data (as TenantCompanyContacts::signatureValues for offer mails), never from
        // the legacy owner's signature defaults; empty where nothing is maintained. Legacy owner unchanged.
        $scope=$this->tenantScope();
        if($scope!==null&&!$scope->legacy()){
            $contacts=new \App\Tenancy\TenantCompanyContacts($this->pdo);
            $central=$contacts->ready()?$contacts->load($scope->tenant)['central']:[];
            $url=trim((string)($central['website']??''));
            $values['company']=trim((string)($central['company_name']??''));
            $values['url']=$url;$values['website']=(string)preg_replace('~^https?://~i','',$url);
            $values['logo_url']='';
        }
        return array_intersect_key($values,array_fill_keys(self::SIGNATURE_VARIABLES,true));
    }

    private function centralSignatureHtml(array $values): string
    {
        if (!is_callable('\App\Services\SignatureTemplateService::renderHtml')) { return ''; }
        try { $html=(string)\App\Services\SignatureTemplateService::renderHtml(\App\Core\Database::pdo(), $values); }
        catch (Throwable $exception) {
            error_log('Newsletter central signature render failed: '.$exception->getMessage());
            return '';
        }
        $html=preg_replace_callback('/\b(src|href)=("|\')(.*?)\2/isu',function(array $match): string {
            $url=trim(html_entity_decode((string)$match[3],ENT_QUOTES | ENT_HTML5,'UTF-8'));
            if (str_starts_with($url,'/')) { $url=$this->absoluteMailUrl($url); }
            return (string)$match[1].'='.$match[2].htmlspecialchars($url,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').$match[2];
        },$html) ?? $html;
        return preg_replace_callback('/<img\b([^>]*)>/isu',static function(array $match): string {
            $attributes=(string)$match[1];
            if (preg_match('/\sstyle=("|\')(.*?)\1/isu',$attributes,$styleMatch) === 1) {
                $style=rtrim(trim((string)$styleMatch[2]),';').';margin:0;padding:0;';
                $attributes=str_replace((string)$styleMatch[0],' style='.$styleMatch[1].$style.$styleMatch[1],$attributes);
            } else {
                $attributes.=' style="display:block;margin:0;padding:0;border:0"';
            }
            return '<img'.$attributes.'>';
        },$html) ?? $html;
    }

    private function absoluteMailUrl(string $path): string
    {
        $scope=$this->tenantScope(); if($scope&&!$scope->legacy())return (new \App\Tenancy\TenantNewsletterMail($scope))->url($path);
        $path = \App\Http\SystemUrl::canonical($path);
        if (str_starts_with($path,'/system/asset')) {
            $query=[];
            parse_str((string)(parse_url($path,PHP_URL_QUERY) ?? ''),$query);
            $fallback=trim((string)($query['fallback'] ?? ''));
            if (str_starts_with($fallback,'/asset/')) { $path=$fallback; }
            else { $path=(string)($query['key'] ?? '') === 'main_logo_dark' ? '/asset/public-logo-dark' : '/asset/public-logo'; }
        }
        if (in_array((string)(parse_url($path,PHP_URL_PATH) ?? ''),['/asset/public-logo','/asset/public-logo-dark'],true)) {
            $path='/assets/branding/wenzel-logo-mail-v2.png';
        }
        $baseUrl=rtrim(trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'app_base_url','https://weconnect.wenzel-logistics.com')),'/');
        if (!filter_var($baseUrl,FILTER_VALIDATE_URL) || !str_starts_with(strtolower($baseUrl),'https://')) { $baseUrl='https://weconnect.wenzel-logistics.com'; }
        return $baseUrl.'/'.ltrim($path,'/');
    }

    private function normalizeUploads(array $files): array
    {
        if (!isset($files['name'])) { return []; }
        if (!is_array($files['name'])) { return (int)($files['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$files]; }
        $normalized = [];
        foreach ($files['name'] as $index=>$name) {
            $error = (int)($files['error'][$index] ?? UPLOAD_ERR_NO_FILE); if ($error === UPLOAD_ERR_NO_FILE) { continue; }
            $normalized[] = ['name'=>$name,'type'=>$files['type'][$index] ?? '', 'tmp_name'=>$files['tmp_name'][$index] ?? '', 'error'=>$error, 'size'=>$files['size'][$index] ?? 0];
        }
        return $normalized;
    }

    private function mailAttachments(int $campaignId): array
    {
        if (isset($this->attachmentCache[$campaignId])) { return $this->attachmentCache[$campaignId]; }
        $statement = $this->pdo->prepare('SELECT original_name,storage_path,mime_type,size_bytes FROM newsletter_campaign_attachments WHERE campaign_id=:id ORDER BY id');
        $statement->execute([':id'=>$campaignId]); $attachments=[];
        $rows=$statement->fetchAll() ?: [];
        if ($this->globalAttachmentSchemaReady()) {
            $global=$this->pdo->prepare('SELECT a.original_name,a.storage_path,a.mime_type,a.size_bytes FROM newsletter_campaign_global_attachments selection INNER JOIN newsletter_global_attachments a ON a.id=selection.attachment_id WHERE '.$this->scopeSql('a').' AND selection.campaign_id=:id ORDER BY a.display_name,a.id');
            $global->execute([':id'=>$campaignId]); $rows=array_merge($rows,$global->fetchAll() ?: []);
        }
        foreach ($rows as $row) {
            $absolute=$this->attachmentAbsolutePath((string)$row['storage_path']);
            if (!is_file($absolute) || (int)filesize($absolute) !== (int)$row['size_bytes']) { throw new RuntimeException('Ein Kampagnenanhang fehlt oder wurde verändert.'); }
            $content=file_get_contents($absolute); if ($content===false) { throw new RuntimeException('Ein Kampagnenanhang konnte nicht gelesen werden.'); }
            $attachments[]=['name'=>(string)$row['original_name'],'mime'=>(string)$row['mime_type'],'content'=>$content];
        }
        return $this->attachmentCache[$campaignId]=$attachments;
    }

    private function attachmentLinksHtml(array $campaign): string
    {
        if (empty($campaign['attachments_as_links']) || !$this->attachmentLinkSchemaReady()) { return ''; }
        $attachments=(array)($campaign['attachments'] ?? []);
        if ($attachments === [] && (int)($campaign['id'] ?? 0) > 0) {
            $statement=$this->pdo->prepare('SELECT * FROM newsletter_campaign_attachments WHERE campaign_id=:id ORDER BY id');
            $statement->execute([':id'=>(int)$campaign['id']]);
            $attachments=$statement->fetchAll() ?: [];
        }
        $globalAttachments=(array)($campaign['global_attachments'] ?? []);
        if ($globalAttachments===[] && (int)($campaign['id'] ?? 0)>0 && $this->globalAttachmentSchemaReady()) {
            $statement=$this->pdo->prepare('SELECT a.*,a.display_name original_name FROM newsletter_campaign_global_attachments selection INNER JOIN newsletter_global_attachments a ON a.id=selection.attachment_id WHERE '.$this->scopeSql('a').' AND selection.campaign_id=:id ORDER BY a.display_name,a.id');
            $statement->execute([':id'=>(int)$campaign['id']]); $globalAttachments=$statement->fetchAll() ?: [];
        }
        $attachments=array_merge($attachments,$globalAttachments);
        $links=[];
        foreach ($attachments as $attachment) {
            $token=(string)($attachment['public_token'] ?? '');
            if (!preg_match('/^[a-f0-9]{64}$/',$token)) { continue; }
            $name=htmlspecialchars((string)$attachment['original_name'],ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
            $url=htmlspecialchars($this->attachmentUrl($token),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
            $links[]='<tr><td style="padding:0 0 8px"><a href="'.$url.'" style="display:inline-block;padding:11px 16px;background:#f1f4f6;color:#111429;text-decoration:none;font-weight:700;border-radius:4px">&#8595;&nbsp; '.$name.'</a></td></tr>';
        }
        return $links === [] ? '' : '<div style="margin:24px 0"><div style="margin:0 0 10px;font-weight:700;color:#111429">Dokumente zum Download</div><table role="presentation" cellspacing="0" cellpadding="0">'.implode('',$links).'</table></div>';
    }

    private function attachmentUrl(string $token): string
    {
        return $this->absoluteMailUrl('/newsletter/attachment?token='.rawurlencode($token));
    }

    private function attachmentLinkSchemaReady(): bool
    {
        return $this->attachmentLinkSchemaAvailable ??= \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','attachments_as_links')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaign_attachments','public_token');
    }

    private function globalAttachmentSchemaReady(): bool
    {
        return $this->globalAttachmentSchemaAvailable ??= \App\Core\DatabaseSchema::cachedTableExists($this->pdo,'newsletter_global_attachments')
            && \App\Core\DatabaseSchema::cachedTableExists($this->pdo,'newsletter_campaign_global_attachments');
    }

    private function attachmentCategorySchemaReady(): bool
    {
        return $this->attachmentCategorySchemaAvailable ??= \App\Core\DatabaseSchema::cachedTableExists($this->pdo,'newsletter_attachment_categories')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_global_attachments','category_id');
    }

    private function campaignFeedbackSchemaReady(): bool
    {
        return $this->campaignFeedbackSchemaAvailable ??= \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_deliveries','feedback_status')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_deliveries','feedback_note')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_deliveries','feedback_updated_at')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_deliveries','feedback_updated_by');
    }

    private function campaignTemplateSchemaReady(): bool
    {
        return $this->campaignTemplateSchemaAvailable ??= \App\Core\DatabaseSchema::cachedTableExists($this->pdo,'newsletter_campaign_templates');
    }

    private function feedbackCustomerSchemaReady(): bool
    {
        return $this->feedbackCustomerSchemaAvailable ??= \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_deliveries','customer_id')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_deliveries','customer_linked_at')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_deliveries','customer_linked_by');
    }

    private function systemRecipientLinkSchemaReady(): bool
    {
        return $this->systemRecipientLinkSchemaAvailable ??= \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','system_customer_id')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','system_customer_contact_id')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','system_lead_id');
    }

    private function campaignCopyRecipientSchemaReady(): bool
    {
        return $this->campaignCopyRecipientSchemaAvailable ??= \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','cc_recipients')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','bcc_recipients');
    }

    private function campaignDeletionSchemaReady(): bool
    {
        return $this->campaignDeletionSchemaAvailable ??= \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','deleted_at')
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','deleted_by');
    }

    private function attachmentAbsolutePath(string $relative): string
    {
        $relative=ltrim(str_replace('\\','/',$relative),'/');
        if (!preg_match('#^newsletters/(?:[0-9]+|library)/[a-f0-9]{32}\.[a-z0-9]+$#',$relative)) { throw new RuntimeException('Ungültiger Anhangspfad.'); }
        return dirname(__DIR__,2).'/storage/'.$relative;
    }

    private function findImage(int $id): ?array
    {
        if ($id < 1) { return null; }
        $statement = $this->pdo->prepare('SELECT * FROM newsletter_images WHERE '.$this->scopeSql().' AND id=:id LIMIT 1');
        $statement->execute([':id'=>$id]);
        $image = $statement->fetch() ?: null;
        if ($image) { $image['url'] = $this->imageUrl((string)$image['public_token']); }
        return $image;
    }

    private function imageUrl(string $token): string
    {
        return $this->absoluteMailUrl('/newsletter/image?token='.rawurlencode($token));
    }

    private function imageAbsolutePath(string $relative): string
    {
        $relative=ltrim(str_replace('\\','/',$relative),'/');
        if (!preg_match('#^newsletters/images/[a-f0-9]{64}\.(jpg|png|webp|gif)$#',$relative)) { throw new RuntimeException('Ungültiger Newsletter-Bildpfad.'); }
        return dirname(__DIR__,2).'/storage/'.$relative;
    }

    private function normalizeBlocks(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) { throw new RuntimeException('Der Newsletter-Inhalt ist ungültig.'); }
        $blocks = [];
        $signature = null;
        foreach (array_slice($decoded, 0, 100) as $block) {
            if (!is_array($block)) { continue; }
            $type = $this->allowed($block['type'] ?? 'text', self::BLOCK_TYPES, 'text');
            if ($type === 'two_column') {
                $columns=[];
                foreach (array_slice((array)($block['columns'] ?? []),0,2) as $column) {
                    if (!is_array($column)) { $column=[]; }
                    $columnText=$this->sanitizeRichText(mb_substr(trim((string)($column['text'] ?? '')),0,30000));
                    $columnImageId=max(0,(int)($column['image_id'] ?? 0));
                    $columnImage=$columnImageId>0 ? $this->findImage($columnImageId) : null;
                    if ($columnImageId>0 && !$columnImage) { throw new RuntimeException('Mindestens ein Bild im 2-Spalten-Baustein ist nicht mehr verfügbar.'); }
                    if (trim(strip_tags($columnText))==='' && !$columnImage) { throw new RuntimeException('Beide Bereiche des 2-Spalten-Bausteins benötigen Text oder ein Bild.'); }
                    $columns[]=['text'=>$columnText,'image_id'=>$columnImageId,'alt'=>mb_substr(trim((string)($column['alt'] ?? $columnImage['alt_text'] ?? '')),0,255)];
                }
                if (count($columns)!==2) { throw new RuntimeException('Der 2-Spalten-Baustein benötigt genau zwei Bereiche.'); }
                $ratioParts=$this->twoColumnRatioFromKey((string)($block['ratio'] ?? '50_50'));
                $ratio=$ratioParts[0].'_'.$ratioParts[1];
                $blocks[]=['type'=>'two_column','background'=>(string)($block['background'] ?? 'none')==='light_gray' ? 'light_gray' : 'none','ratio'=>$ratio,'columns'=>$columns];
                continue;
            }
            $text = in_array($type,['text','signature'],true)
                ? $this->sanitizeRichText(mb_substr(trim((string)($block['text'] ?? '')),0,50000))
                : mb_substr(trim((string)($block['text'] ?? '')), 0, 10000);
            $url = in_array($type,['button','image'],true) ? $this->normalizeTemplateUrl((string)($block['url'] ?? '')) : '';
            $imageId = $type === 'image' ? max(0,(int)($block['image_id'] ?? 0)) : 0;
            if ($type === 'image') {
                $image = $this->findImage($imageId);
                if (!$image) { throw new RuntimeException('Bitte für jeden Bildblock ein Bild aus der Bildverwaltung auswählen.'); }
                $blocks[] = ['type'=>'image','text'=>'','url'=>$url,'image_id'=>$imageId,'alt'=>mb_substr(trim((string)($block['alt'] ?? $image['alt_text'] ?? '')),0,255)];
                continue;
            }
            if ($type !== 'divider' && trim(strip_tags($text)) === '') { continue; }
            if ($type === 'button' && $url === '') { throw new RuntimeException('Ein Button benötigt eine gültige https://-Adresse.'); }
            if ($type === 'signature') { $signature=['type'=>'signature','text'=>$text,'url'=>'']; continue; }
            $blocks[] = ['type'=>$type,'text'=>$text,'url'=>$url];
        }
        if ($blocks === []) { throw new RuntimeException('Bitte mindestens einen Inhaltsblock anlegen.'); }
        $blocks[] = $signature ?? ['type'=>'signature','text'=>'<p>Freundliche Grüße</p><p><strong>{absender}</strong><br>{absender_email}<br>{absender_telefon}</p>','url'=>''];
        return $blocks;
    }

    private function twoColumnRatioOptionsFromString(string $value): array
    {
        $options=[];
        foreach (array_slice(preg_split('/[,;\r\n]+/',$value) ?: [],0,10) as $entry) {
            if (preg_match('~^\s*(\d{1,2})\s*[/_:-]\s*(\d{1,2})\s*$~',(string)$entry,$match)!==1) { continue; }
            $left=(int)$match[1]; $right=(int)$match[2];
            if ($left<10 || $right<10 || $left+$right!==100) { continue; }
            $key=$left.'_'.$right;
            $options[$key]=['key'=>$key,'label'=>$left.' / '.$right,'left'=>$left,'right'=>$right];
        }
        return array_values($options);
    }

    private function twoColumnRatioFromKey(string $key): array
    {
        if (preg_match('/^(\d{1,2})_(\d{1,2})$/',$key,$match)===1) {
            $left=(int)$match[1]; $right=(int)$match[2];
            if ($left>=10 && $right>=10 && $left+$right===100) { return [$left,$right]; }
        }
        return [50,50];
    }

    private function removeRichTextOuterParagraphMargins(string $html): string
    {
        if (preg_match_all('/<p\b([^>]*)>/iu',$html,$matches,PREG_OFFSET_CAPTURE)===0) { return $html; }
        $paragraphs=$matches[0];
        $firstIndex=0; $lastIndex=count($paragraphs)-1;
        $indexes=$firstIndex===$lastIndex ? [$firstIndex] : [$lastIndex,$firstIndex];
        foreach ($indexes as $index) {
            $tag=(string)$paragraphs[$index][0];
            $declaration=$index===$firstIndex ? 'margin-top:0' : 'margin-bottom:0';
            if ($firstIndex===$lastIndex) { $declaration='margin-top:0;margin-bottom:0'; }
            if (preg_match('/\sstyle="([^"]*)"/iu',$tag,$styleMatch)===1) {
                $style=rtrim(trim((string)$styleMatch[1]),';').';'.$declaration;
                $replacement=preg_replace('/\sstyle="[^"]*"/iu',' style="'.$style.'"',$tag,1) ?? $tag;
            } else {
                $replacement=substr($tag,0,-1).' style="'.$declaration.'">';
            }
            $html=substr_replace($html,$replacement,(int)$paragraphs[$index][1],strlen($tag));
        }
        return $html;
    }

    private function sanitizeRichText(string $html): string
    {
        if ($html === '') { return ''; }
        if (!str_contains($html,'<')) { return htmlspecialchars($html,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); }
        $html = strip_tags($html,'<p><br><strong><b><em><i><u><s><ul><ol><li><blockquote><a><h3><h4>');
        $html = preg_replace('/\s+on[a-z]+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/isu','',$html) ?? $html;
        $html = preg_replace_callback('/<a\b([^>]*)>/isu',function(array $match): string {
            $href = '';
            if (preg_match('/href\s*=\s*(["\'])(.*?)\1/isu',(string)$match[1],$hrefMatch) === 1) {
                $candidate = trim(html_entity_decode((string)$hrefMatch[2],ENT_QUOTES | ENT_HTML5,'UTF-8'));
                $href=EditorLinkService::safeTarget($candidate, true);
            }
            return $href === '' ? '<a>' : '<a href="'.htmlspecialchars($href,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'" target="_blank" rel="noopener noreferrer">';
        },$html) ?? $html;
        $html = preg_replace_callback('/<(p|br|strong|b|em|i|u|s|ul|ol|li|blockquote|h3|h4)\b([^>]*)>/isu',static function(array $match): string {
            $tag=strtolower((string)$match[1]);
            $alignment='';
            if (in_array($tag,['p','ul','ol','li','blockquote','h3','h4'],true)
                && preg_match('/style\s*=\s*(["\'])(.*?)\1/isu',(string)$match[2],$styleMatch)===1
                && preg_match('/(?:^|;)\s*text-align\s*:\s*(left|center|right|justify)\s*(?:;|$)/iu',(string)$styleMatch[2],$alignmentMatch)===1) {
                $alignment=strtolower((string)$alignmentMatch[1]);
            }
            return '<'.$tag.($alignment !== '' ? ' style="text-align:'.$alignment.'"' : '').'>';
        },$html) ?? $html;
        return trim($html);
    }

    private function renderRichText(string $html, array $variables, bool $signatureContext = false): string
    {
        $html = PhoneClearLineService::prepare($html, UserPhoneVariableService::fromValues($variables['signature_values'] ?? []));
        if (!preg_match('/<[a-z][^>]*>/i',$html)) {
            if ($signatureContext) { $html=strtr($html,$this->signatureVariableMap($variables,false)); }
            $rendered=nl2br(htmlspecialchars($this->replaceVariables($html,$variables),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'));
            return $signatureContext ? $this->replaceSignatureContentTokens($this->replaceSignatureLogoTokens($rendered,$variables),$variables) : $rendered;
        }
        $safe = $this->sanitizeRichText($html);
        $replacements=$this->recipientVariableMap($variables,true)+array_map(static fn(string $value): string => htmlspecialchars($value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'), UserPhoneVariableService::fromValues($variables['signature_values'] ?? []))+[
            '{jahr}'=>date('Y'),
            '{absender}'=>htmlspecialchars((string)($variables['sender_name'] ?? ''),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'),
            '{absender_email}'=>htmlspecialchars((string)($variables['sender_email'] ?? ''),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'),
            '{absender_telefon}'=>htmlspecialchars((string)($variables['sender_phone'] ?? ''),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'),
            '{absender_signatur}'=>nl2br(htmlspecialchars((string)($variables['sender_signature'] ?? ''),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8')),
        ];
        $replacements += $this->companyWebsiteVariableMap($variables,true);
        if ($signatureContext) { $replacements=$this->signatureVariableMap($variables,true)+$replacements; }
        $safe=EditorLinkService::resolve($safe,array_map(static fn(string $value): string => html_entity_decode($value, ENT_QUOTES | ENT_HTML5,'UTF-8'),$replacements));
        $rendered=strtr($safe,$replacements);
        return $signatureContext ? $this->replaceSignatureContentTokens($this->replaceSignatureLogoTokens($rendered,$variables),$variables) : $rendered;
    }

    private function companyWebsiteVariableMap(array $variables, bool $escape): array
    {
        $map=[];
        foreach (['website','url'] as $key) {
            $value=(string)($variables['signature_values'][$key] ?? '');
            $map['{company.'.$key.'}']=$map['{{company.'.$key.'}}']=$escape ? htmlspecialchars($value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8') : $value;
        }
        return $map;
    }

    private function signatureVariableMap(array $variables, bool $escape): array
    {
        $values=is_array($variables['signature_values'] ?? null) ? $variables['signature_values'] : [];
        if (trim((string)($variables['sender_name'] ?? '')) !== '') { $values['name']=(string)$variables['sender_name']; }
        $map=[];
        foreach (self::SIGNATURE_VARIABLES as $key) {
            $value=(string)($values[$key] ?? '');
            $map['{'.$key.'}']=$escape ? htmlspecialchars($value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8') : $value;
        }
        return $map;
    }

    private function replaceSignatureLogoTokens(string $html, array $variables): string
    {
        $values=is_array($variables['signature_values'] ?? null) ? $variables['signature_values'] : [];
        $logoUrl=trim((string)($values['logo_url'] ?? ''));
        if (str_starts_with($logoUrl,'/')) {
            $logoUrl=$this->absoluteMailUrl($logoUrl);
        }
        $validLogoUrl=filter_var($logoUrl,FILTER_VALIDATE_URL) && str_starts_with(strtolower($logoUrl),'https://') ? $logoUrl : '';
        return preg_replace_callback('/\{logo:(\d{1,3})\}/i',static function(array $match) use ($validLogoUrl): string {
            if ($validLogoUrl === '') { return ''; }
            $height=max(10,min(300,(int)$match[1]));
            return '<img src="'.htmlspecialchars($validLogoUrl,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'" alt="" height="'.$height.'" style="display:block;height:'.$height.'px;width:auto;max-width:100%;margin:0;padding:0;border:0">';
        },$html) ?? $html;
    }

    private function replaceSignatureContentTokens(string $html, array $variables): string
    {
        $signatureHtml=trim((string)($variables['sender_signature_html'] ?? ''));
        return str_ireplace('{signatur}',$signatureHtml,$html);
    }

    private function excelImport(array $file): array
    {
        if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_recipients','custom_fields_json')) { throw new RuntimeException('Die freien Excel-Personalisierungsfelder sind noch nicht installiert. Bitte Migration 282 ausführen.'); }
        $error=(int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        $size=(int)($file['size'] ?? 0);
        $filename=mb_substr(basename((string)($file['name'] ?? 'Import.xlsx')),0,255);
        $path=(string)($file['tmp_name'] ?? '');
        if ($error !== UPLOAD_ERR_OK || $path === '' || !is_file($path)) { throw new RuntimeException('Die Excel-Datei konnte nicht hochgeladen werden.'); }
        if ($size < 1 || $size > SpreadsheetWorkbookService::MAX_FILE_SIZE || strtolower(pathinfo($filename,PATHINFO_EXTENSION)) !== 'xlsx') { throw new RuntimeException('Bitte eine .xlsx-Datei mit maximal 20 MB hochladen.'); }

        $inspection=(new SpreadsheetWorkbookService())->inspect($path);
        $headerRow=(int)$inspection['header_row'];
        $rows=(array)$inspection['rows'];
        $headers=(array)($rows[$headerRow] ?? []);
        $mapping=$this->importColumnMapping($headers);
        $sourceFields=$this->importSourceFields($headers);
        if (!isset($mapping['email'])) { throw new RuntimeException('Keine E-Mail-Spalte erkannt. Verwenden Sie eine Überschrift wie „E-Mail“ oder „Email“.'); }
        $recipients=[];
        foreach ($rows as $rowNumber=>$row) {
            if ((int)$rowNumber <= $headerRow) { continue; }
            if (count($recipients) >= self::MAX_IMPORT_ROWS) { throw new RuntimeException('Die Excel-Liste darf höchstens '.number_format(self::MAX_IMPORT_ROWS,0,',','.').' Empfänger enthalten.'); }
            $email=$this->normalizeEmail($row[$mapping['email']] ?? '');
            if ($email === '') { continue; }
            $customFields=[];
            foreach ($sourceFields as $field) { $customFields[(string)$field['key']]=mb_substr(trim((string)($row[(int)$field['column']] ?? '')),0,32767); }
            $recipients[]=[
                'email'=>$email,'first_name'=>$this->cell($row,$mapping,'first_name',120),'last_name'=>$this->cell($row,$mapping,'last_name',120),
                'company_name'=>$this->cell($row,$mapping,'company_name',255),'country_code'=>strtoupper($this->cell($row,$mapping,'country_code',8)),
                'language_code'=>strtolower($this->cell($row,$mapping,'language_code',8)),'department'=>$this->cell($row,$mapping,'department',150),
                'custom_fields'=>$customFields,'source'=>'excel',
            ];
        }
        if ($recipients === []) { throw new RuntimeException('Die Excel-Datei enthält keine gültigen E-Mail-Adressen.'); }
        return ['filename'=>$filename,'filters'=>['header_row'=>$headerRow,'mapping'=>$mapping,'source_fields'=>$sourceFields],'recipients'=>$recipients];
    }

    private function assertListManagementSchema(): void
    {
        if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_recipient_lists','archived_at')) { throw new RuntimeException('Die Bearbeitung von Newsletter-Empfängerlisten ist noch nicht installiert. Bitte Migration 283 ausführen.'); }
        foreach (['country_code','language_code','department'] as $column) {
            if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_deliveries',$column)) { throw new RuntimeException('Die Bearbeitung von Newsletter-Empfängerlisten ist noch nicht installiert. Bitte Migration 283 ausführen.'); }
        }
    }

    private function importColumnMapping(array $headers): array
    {
        $aliases = [
            'email'=>['email','e-mail','mail','emailadresse','e-mail-adresse'], 'first_name'=>['vorname','firstname','first name'],
            'last_name'=>['nachname','lastname','last name','familienname'], 'company_name'=>['firma','firmenname','ausstellername','unternehmen','company','company name'],
            'country_code'=>['land','ländercode','laendercode','country','country code'], 'language_code'=>['sprache','sprachcode','language','language code'],
            'department'=>['abteilung','department'],
        ];
        $mapping = [];
        foreach ($headers as $column=>$header) {
            $normalized = mb_strtolower(trim((string)$header));
            foreach ($aliases as $field=>$names) { if (in_array($normalized, $names, true) && !isset($mapping[$field])) { $mapping[$field] = (int)$column; } }
        }
        return $mapping;
    }

    private function importSourceFields(array $headers): array
    {
        $fields=[];
        $used=[];
        foreach ($headers as $column=>$header) {
            $label=trim((string)$header);
            if ($label === '') { continue; }
            $base=$this->personalizationKey($label);
            if ($base === '') { $base='spalte_'.((int)$column+1); }
            $key=$base;
            $suffix=2;
            while (isset($used[$key])) { $key=$base.'_'.$suffix++; }
            $used[$key]=true;
            $fields[]=['column'=>(int)$column,'key'=>$key,'label'=>mb_substr($label,0,190)];
        }
        return $fields;
    }

    private function personalizationKey(string $label): string
    {
        $key=mb_strtolower(trim($label));
        $key=strtr($key,['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $key=preg_replace('/[^a-z0-9]+/u','_',$key) ?? '';
        $key=trim($key,'_');
        if ($key !== '' && ctype_digit($key[0])) { $key='feld_'.$key; }
        if (in_array($key,['jahr','absender','absender_email','absender_telefon','absender_signatur'],true)) { $key='daten_'.$key; }
        return mb_substr($key,0,80);
    }

    private function cell(array $row, array $mapping, string $field, int $length): string
    {
        return isset($mapping[$field]) ? mb_substr(trim((string)($row[$mapping[$field]] ?? '')), 0, $length) : '';
    }

    private function replaceVariables(string $text, array $recipient): string
    {
        return PhoneClearLineService::replace($text, $this->recipientVariableMap($recipient)+UserPhoneVariableService::fromValues($recipient['signature_values'] ?? [])+$this->companyWebsiteVariableMap($recipient,false)+[
            '{jahr}'=>date('Y'), '{absender}'=>(string)($recipient['sender_name'] ?? ''),
            '{absender_email}'=>(string)($recipient['sender_email'] ?? ''), '{absender_telefon}'=>(string)($recipient['sender_phone'] ?? ''),
            '{absender_signatur}'=>(string)($recipient['sender_signature'] ?? ''),
        ]);
    }

    private function recipientVariableMap(array $recipient, bool $escape = false): array
    {
        $map = [
            '{vorname}'=>(string)($recipient['first_name'] ?? ''), '{nachname}'=>(string)($recipient['last_name'] ?? ''),
            '{firma}'=>(string)($recipient['company_name'] ?? ''), '{email}'=>(string)($recipient['email'] ?? ''),
            '{land}'=>(string)($recipient['country_code'] ?? ''), '{sprache}'=>(string)($recipient['language_code'] ?? ''),
            '{abteilung}'=>(string)($recipient['department'] ?? ''),
        ];
        $custom=is_array($recipient['custom_fields'] ?? null) ? $recipient['custom_fields'] : json_decode((string)($recipient['custom_fields_json'] ?? ''),true);
        if (is_array($custom)) {
            foreach ($custom as $key=>$value) {
                $key=(string)$key;
                if (preg_match('/^[a-z][a-z0-9_]{0,79}$/',$key) !== 1 || is_array($value) || is_object($value)) { continue; }
                $map['{'.$key.'}']=(string)$value;
            }
        }
        if ($escape) {
            foreach ($map as $key=>$value) { $map[$key]=htmlspecialchars($value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); }
        }
        return $map;
    }

    private function customerContactFormalSalutation(array $contact): string
    {
        $salutation=mb_strtolower(trim((string)($contact['salutation'] ?? '')),'UTF-8');
        $salutation=str_replace(['ä','ö','ü','ß'],['ae','oe','ue','ss'],$salutation);
        $title=trim((string)($contact['title'] ?? ''));
        $firstName=trim((string)($contact['first_name'] ?? ''));
        $lastName=trim((string)($contact['last_name'] ?? ''));
        $lastNameWithTitle=trim(($title!=='' ? $title.' ' : '').$lastName);
        if (in_array($salutation,['frau','female','mrs','ms'],true) && $lastNameWithTitle!=='') { return 'Sehr geehrte Frau '.$lastNameWithTitle; }
        if (in_array($salutation,['herr','male','mr'],true) && $lastNameWithTitle!=='') { return 'Sehr geehrter Herr '.$lastNameWithTitle; }
        $fullName=trim(($title!=='' ? $title.' ' : '').$firstName.' '.$lastName);
        return $fullName!=='' ? 'Guten Tag '.$fullName : 'Sehr geehrte Damen und Herren';
    }

    private function designText(string $text, array $variables, string $margin): string
    {
        $text = $this->replaceVariables(trim($text), $variables);
        return $text === '' ? '' : '<div style="margin:'.$margin.';line-height:1.55">'.nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</div>';
    }

    private function safeUrl(string $url): string
    {
        $url = trim($url);
        return filter_var($url, FILTER_VALIDATE_URL) && str_starts_with(strtolower($url), 'https://') ? mb_substr($url,0,2000) : '';
    }

    private function normalizeTemplateUrl(string $url): string
    {
        $url=mb_substr(trim($url),0,2000);
        if ($url === '') { return ''; }
        if (preg_match('/^\{[a-z][a-z0-9_]{0,79}\}$/',$url) === 1) { return $url; }
        $probe=preg_replace('/\{[a-z][a-z0-9_]{0,79}\}/','wert',$url) ?? '';
        return $this->safeUrl($probe) !== '' ? $url : '';
    }

    private function normalizeEmail(mixed $email): string
    {
        $email = strtolower(trim((string)$email));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? mb_substr($email,0,320) : '';
    }

    private function normalizeCopyRecipients(string $value, string $label): array
    {
        $recipients=[];
        foreach (preg_split('/[;,\r\n]+/',$value) ?: [] as $entry) {
            $entry=trim($entry);
            if ($entry==='') { continue; }
            $emailCandidate=$entry;
            if (preg_match('/^.*?<([^>]+)>$/',$entry,$matches)===1) { $emailCandidate=trim($matches[1]); }
            $email=$this->normalizeEmail($emailCandidate);
            if ($email==='') { throw new RuntimeException('Ungültige '.$label.'-Adresse: '.$entry); }
            $recipients[$email]=$email;
            if (count($recipients)>50) { throw new RuntimeException($label.' unterstützt maximal 50 eindeutige Adressen.'); }
        }
        return array_values($recipients);
    }

    private function required(mixed $value, string $message, int $length): string
    {
        $value = mb_substr(trim((string)$value), 0, $length);
        if ($value === '') { throw new RuntimeException($message); }
        return $value;
    }

    private function allowed(mixed $value, array $allowed, string $fallback): string
    {
        $value = (string)$value;
        return in_array($value, $allowed, true) ? $value : $fallback;
    }

    private function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
    private function visibleTemplates(array $rows): array
    {
        $scope=$this->tenantScope();if(!$scope)return $rows;
        $types=$scope->types();
        return array_values(array_filter($rows,static fn($r)=>in_array(($r['category']??'')==='presentation'?'presentation':$r['design_style'],$types,true)&&(($r['category']??'')!=='presentation'||$r['design_style']==='info_mail'||in_array($r['design_style'],$types,true))));
    }
    private function validateTemplateType(string $category,string $design):void
    {
        $scope=$this->tenantScope();if(!$scope)return;
        if($category==='presentation' && $design!=='info_mail'&&!in_array($design,$scope->types(),true))throw new RuntimeException('Ungültige Vorstellungsvorlage.');
        $scope->requireType($category==='presentation'?'presentation':$design);
    }

    private function setting(string $key,string $fallback=''):string
    {
        $scope=$this->tenantScope();
        if(!$scope || $scope->legacy() || in_array($key,['newsletter_send_limit_per_hour','newsletter_send_batch_size'],true))return (string)SettingsReader::offer($this->pdo,$key,$fallback);
        $scope->guard();
        $empty=['newsletter_queue_status_recipient_email','newsletter_header_title','newsletter_header_text','newsletter_footer_text','newsletter_info_header_text','newsletter_info_footer_text','newsletter_company_presentation_subject','newsletter_company_presentation_body'];
        if(in_array($key,$empty,true))$fallback='';
        if($key==='newsletter_show_logo')$fallback='0';
        $q=$this->pdo->prepare('SELECT setting_value FROM tenant_newsletter_settings WHERE tenant_id=? AND setting_key=?');$q->execute([$scope->tenant,$key]);$v=$q->fetchColumn();
        return $v===false?$fallback:(string)$v;
    }
    private function saveSetting(string $key,string $value,string $type,string $title,string $description):void
    {
        $scope=$this->tenantScope();
        if(!$scope || $scope->legacy()){OfferSettingStore::save($this->pdo,$key,$value,$type,$title,$description);return;}
        if(in_array($key,['newsletter_send_limit_per_hour','newsletter_send_batch_size'],true))return;
        $q=$this->pdo->prepare('INSERT INTO tenant_newsletter_settings(tenant_id,setting_key,setting_value) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');$q->execute([$scope->tenant,$key,$value]);
    }

    private function suppressionSource():string
    {
        $scope=$this->tenantScope();
        return !$scope||$scope->legacy()?'newsletter_suppressions':'(SELECT id,email FROM tenant_newsletter_suppressions WHERE tenant_id='.$scope->tenant.')';
    }

}
