<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Freigabeanforderung einer Ausschreibung (Nutzerauftrag 27.11.2026): pflegbare
 * Mailvorlage je Mandant, Link als Button „Freigabe prüfen“ im gemeinsamen Mailstil.
 */
final class TenderApprovalMessage
{
    public const SUBJECT_KEY = 'tender_approval_request_subject';
    public const BODY_KEY = 'tender_approval_request_body';
    public const FOOTER_TEMPLATE = 'tender_approval_request';
    public const BUTTON_LABEL = 'Freigabe prüfen';
    public const DEFAULT_SUBJECT = 'Freigabe erforderlich: Ausschreibung {tender.title}';
    public const DEFAULT_BODY = "Hallo {approval.recipient.name},\n\nfür die Ausschreibung {tender.title} ist Ihre Freigabe erforderlich.\n\nKunde: {customer.name}\nAbgabefrist: {tender.deadline}\nFreigaberegel: {approval.rule}\nAngefordert von: {approval.requester.name}\n\n{approval.url}\n\nFreundliche Grüße\n{mandant.name}";

    public static function ruleLabel(string $mode): string
    {
        return $mode === 'all' ? 'X von X – alle ausgewählten Prüfer' : '1 von X – eine Zustimmung genügt';
    }

    /** @return array<string,string> */
    public static function values(array $tender, array $customer, array $recipient, array $requester, string $mode, string $url, ?\PDO $pdo = null): array
    {
        $deadline = strtotime((string)($tender['submission_deadline'] ?? ''));
        $values = [
            'tender.id'=>(string)($tender['id'] ?? ''),
            'tender.title'=>(string)($tender['title'] ?? ''),
            'tender.name'=>(string)($tender['title'] ?? ''),
            'tender.deadline'=>$deadline === false ? '–' : date('d.m.Y H:i', $deadline),
            'customer.name'=>(string)($customer['name'] ?? ''),
            'approval.url'=>$url,
            'approval.rule'=>self::ruleLabel($mode),
            'approval.recipient.name'=>trim((string)($recipient['name'] ?? '')),
            'approval.recipient.email'=>trim((string)($recipient['email'] ?? '')),
            'approval.requester.name'=>trim((string)($requester['name'] ?? '')),
            'approval.requester.email'=>trim((string)($requester['email'] ?? '')),
        ];
        $map = [];
        foreach ($values as $key=>$value) {
            $map['{'.$key.'}'] = $value;
            $map['{{'.$key.'}}'] = $value;
        }
        return $map + MailCompanyVariableService::values($pdo ?? \App\Core\Database::optionalPdo(), $tender);
    }

    /** @return array{subject:string,body:string,html:bool} */
    public static function render(int $tenant, array $values, \PDO $pdo): array
    {
        return TenantMailTemplateStore::within($pdo, $tenant, static function () use ($tenant, $values, $pdo): array {
            $subject = TenantMailTemplateStore::read($pdo, self::SUBJECT_KEY, self::DEFAULT_SUBJECT, $tenant);
            $body = TenantMailTemplateStore::read($pdo, self::BODY_KEY, self::DEFAULT_BODY, $tenant);
            if (trim($subject) === '') $subject = self::DEFAULT_SUBJECT;
            if (trim($body) === '') $body = self::DEFAULT_BODY;
            $subject = trim(preg_replace('/\s+/u', ' ', MailEditorService::plainWithMap($subject, $values)) ?? '');
            if ($subject === '' || preg_match('/[\x00-\x1f\x7f]/u', $subject)) {
                throw new \InvalidArgumentException('Betreff der Freigabemail ist nach Variablenauflösung ungültig.');
            }
            if (mb_strlen($subject) > 255) $subject = mb_substr($subject, 0, 254).'…';
            $url = (string)($values['{approval.url}'] ?? '');
            $rich = \editorjs_is_json($body);
            $body = MailEditorService::applyMap($body, $values);
            $body = $rich ? \editorjs_html($body, ['unordered_list_icon_src'=>'']) : SystemMailTemplateService::plainToHtml($body);
            $body = \App\Views\SystemMailRenderer::withLinkButton($body, $url, self::BUTTON_LABEL, SystemMailTemplateService::primary());
            $body = MailFooterService::attach($body, self::FOOTER_TEMPLATE, $tenant, $pdo);
            [$body, $html] = SystemMailTemplateService::prepare($subject, $body, true);
            return ['subject'=>$subject, 'body'=>$body, 'html'=>$html];
        });
    }
}
