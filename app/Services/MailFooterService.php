<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use PDO;

final class MailFooterService
{
    public static function isSelection(string $key): bool { return str_ends_with($key, '_footer_choice'); }
    public static function fields(array $groups): array
    {
        foreach ($groups as &$group) {
            $fields = [];
            foreach ($group['fields'] as $key=>$meta) {
                $fields[$key] = $meta;
                if (str_ends_with($key, '_subject') && (isset($group['fields'][substr($key,0,-8).'_body']) || $key === 'public_request_internal_subject')) {
                    $fields[$key]['footer_pair'] = 'start';
                    $stem = preg_replace('/_(body|subject)$/', '', $key);
                    $fields[$stem.'_footer_choice'] = ['kind'=>'footer', 'footer_pair'=>'end', 'label'=>($key==='public_request_internal_subject'?'Internes Formular':preg_replace('/ · (Nachricht|Standardtext|Betreff)$/u', '', $meta['label'])).' · Fußzeile', 'default'=>'legacy'];
                }
            }
            $group['fields'] = $fields;
        }
        return $groups;
    }
    public static function variables(): array
    {
        return array_merge(MailCompanyVariableService::catalog(), MailAuthenticityVariableService::catalog());
    }
    /** Shared message-owner resolution; never the current browser workspace. */
    public static function values(PDO $pdo, ?int $tenant): array
    {
        $map = MailCompanyVariableService::values($pdo, [], $tenant);
        foreach ($map as &$value) {
            if (function_exists('editorjs_is_json') && \editorjs_is_json($value)) $value = \editorjs_plain_text($value);
        }
        unset($value);
        return $map;
    }
    public static function resolve(string $template, ?int $tenant = null, ?PDO $pdo = null): ?array
    {
        $pdo ??= Database::optionalPdo();
        if (!$pdo) return null;
        $choice = TenantMailTemplateStore::read($pdo, $template.'_footer_choice', 'legacy', $tenant);
        if ($choice === 'legacy' || $choice === '') return null;
        if ($choice === 'none') return ['html'=>'','plain'=>''];
        if (!preg_match('/^[1-9][0-9]{0,17}$/D', $choice)) throw new \DomainException('Ungültige Fußzeilenauswahl.');
        $catalog = new MailFooterCatalog($pdo);
        if (!$catalog->ready()) throw new \DomainException('Die Migration für globale Fußzeilen fehlt.');
        $row = $catalog->find((int)$choice);
        return self::render($row['body'], self::values($pdo, $tenant));
    }
    public static function render(string $body, array $values): array
    {
        $json = MailEditorService::applyMap(MailFooterCatalog::normalize($body), $values);
        $html = \App\Views\MailFooterRenderer::editorHtml($json);
        return \App\Views\MailFooterRenderer::content($html);
    }
    /** Snapshot the resolved content before queueing/logging; extraction never re-reads the catalog. */
    public static function attach(string $body, string $template, ?int $tenant = null, ?PDO $pdo = null): string
    {
        $footer = self::resolve($template, $tenant, $pdo);
        return $footer === null ? $body : '<!--wc-mail-footer:'.base64_encode(json_encode($footer, JSON_THROW_ON_ERROR)).'-->'.$body;
    }
    public static function extract(string &$body): ?array
    {
        $footer = null;
        $body = preg_replace_callback('/<!--wc-mail-footer:([A-Za-z0-9+\/=]+)-->/u', static function(array $m) use (&$footer): string {
            $data = json_decode(base64_decode($m[1], true) ?: '', true);
            if (is_array($data) && is_string($data['html'] ?? null) && is_string($data['plain'] ?? null)) $footer = $data;
            return '';
        }, $body);
        return $footer;
    }
}
