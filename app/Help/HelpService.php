<?php
namespace App\Help;

use App\Auth\Auth;
use App\Core\Database;
use Throwable;

final class HelpService
{
    public const MODE_OFF = 'off';
    public const MODE_SYSADMIN = 'sysadmin';
    public const MODE_ALL = 'all';

    private static ?array $articles = null;
    private static ?string $visibilityMode = null;

    public static function mode(): string
    {
        if (self::$visibilityMode !== null) {
            return self::$visibilityMode;
        }
        try {
            $stmt = Database::pdo()->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:key AND is_active=1 LIMIT 1');
            $stmt->execute([':key' => 'help_visibility_mode']);
            $mode = strtolower(trim((string)$stmt->fetchColumn()));
        } catch (Throwable) {
            $mode = self::MODE_SYSADMIN;
        }
        self::$visibilityMode = in_array($mode, [self::MODE_OFF, self::MODE_SYSADMIN, self::MODE_ALL], true)
            ? $mode
            : self::MODE_SYSADMIN;
        return self::$visibilityMode;
    }

    public static function canView(?array $user = null): bool
    {
        $user ??= Auth::user();
        if (!$user) {
            return false;
        }
        return match (self::mode()) {
            self::MODE_ALL => true,
            self::MODE_SYSADMIN => Auth::isSysadmin((int)($user['id'] ?? 0)),
            default => false,
        };
    }

    /**
     * Nutzerentscheidung 18.11.2026: das Hilfedokument Budgetplanung ist für alle mit Budgetzugriff sichtbar,
     * unabhängig vom globalen Hilfemodus. Das Hilfe-Center öffnet sich dann mit diesem einen Artikel.
     */
    public static function canOpenCenter(?array $user = null): bool
    {
        return self::canView($user) || BudgetHelpService::visible();
    }

    /** Context help button and drawer on the current page. */
    public static function canShowContext(string $requestUri, ?array $user = null): bool
    {
        return self::canView($user) || (BudgetHelpService::isBudgetPath($requestUri) && BudgetHelpService::visible());
    }

    public static function saveMode(string $mode): void
    {
        if (!in_array($mode, [self::MODE_OFF, self::MODE_SYSADMIN, self::MODE_ALL], true)) {
            throw new \InvalidArgumentException('Ungültiger Hilfe-Sichtbarkeitsmodus.');
        }
        Database::pdo()->prepare('INSERT INTO offer_settings
            (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
            VALUES (:key,:value,"text","Sichtbarkeit Hilfesystem","Steuert, ob das Hilfesystem deaktiviert, nur für Sysadmins oder für alle angemeldeten Benutzer sichtbar ist.",1,NOW(),NOW())
            ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), setting_type="text", label=VALUES(label), description=VALUES(description), is_active=1, updated_at=NOW()')
            ->execute([':key' => 'help_visibility_mode', ':value' => $mode]);
        self::$visibilityMode = $mode;
    }

    /** @return array<string,array<string,mixed>> */
    public static function articles(): array
    {
        if (self::$articles !== null) {
            return self::$articles;
        }
        self::$articles = [];
        $base = self::articleBasePath();
        if (!is_dir($base)) {
            return self::$articles;
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'md') {
                continue;
            }
            $article = self::parseArticle((string)$file->getPathname());
            $slug = (string)($article['slug'] ?? '');
            if ($slug !== '' && preg_match('#^[a-z0-9/_-]+$#', $slug)) {
                self::$articles[$slug] = $article;
            }
        }
        uasort(self::$articles, static fn(array $a, array $b): int => strcmp((string)($a['title'] ?? ''), (string)($b['title'] ?? '')));
        return self::$articles;
    }

    public static function article(string $slug): ?array
    {
        $slug = trim($slug, '/');
        return self::articles()[$slug] ?? null;
    }

    /** @return list<array<string,mixed>> */
    public static function search(string $query, int $limit = 30): array
    {
        $query = mb_strtolower(trim($query));
        $terms = array_values(array_filter(preg_split('/\s+/u', $query) ?: []));
        $ranked = [];
        foreach (self::articles() as $article) {
            if (!self::articleAllowed($article)) {
                continue;
            }
            $haystack = mb_strtolower(implode(' ', [
                (string)($article['title'] ?? ''),
                (string)($article['summary'] ?? ''),
                implode(' ', (array)($article['keywords'] ?? [])),
                strip_tags((string)($article['body'] ?? '')),
            ]));
            $score = 0;
            foreach ($terms as $term) {
                if (!str_contains($haystack, $term)) {
                    $score = -1;
                    break;
                }
                $score += str_contains(mb_strtolower((string)($article['title'] ?? '')), $term) ? 10 : 1;
            }
            if ($query === '' || $score >= 0) {
                $article['_score'] = $score;
                $ranked[] = $article;
            }
        }
        usort($ranked, static fn(array $a, array $b): int => (($b['_score'] ?? 0) <=> ($a['_score'] ?? 0)) ?: strcmp((string)$a['title'], (string)$b['title']));
        return array_slice($ranked, 0, max(1, $limit));
    }

    public static function contextSlug(string $requestUri): string
    {
        $path = (string)(parse_url($requestUri, PHP_URL_PATH) ?: '/system');
        $path = $path !== '/' ? rtrim($path, '/') : $path;
        $exact = [
            '/system' => 'getting-started/navigation',
            '/system/customers' => 'customers/overview',
            '/system/customers/create' => 'customers/create-edit',
            '/system/customers/edit' => 'customers/create-edit',
            '/system/customers/show' => 'customers/detail',
            '/system/customer-contacts' => 'customers/contacts',
            '/system/customer-contact/edit' => 'customers/contact-edit',
            '/system/customer-addresses' => 'customers/overview',
            '/system/customer-address/edit' => 'customers/address-edit',
            '/system/leads' => 'leads/overview',
            '/system/leads/create' => 'leads/create-edit',
            '/system/leads/edit' => 'leads/create-edit',
            '/system/leads/show' => 'leads/detail-activities',
            '/system/leads/calendar' => 'leads/calendar-followup',
            '/system/leads/mail-inbox' => 'leads/email-import',
            '/system/leads/email-import' => 'leads/email-import',
            '/system/leads/outlook-inbox' => 'leads/outlook-import',
            '/system/leads/outlook-inbox/edit' => 'leads/outlook-import',
            '/system/leads/mail-accounts' => 'leads/mail-accounts',
            '/system/offers' => 'offers/overview',
            '/system/offers/edit' => 'offers/edit',
            '/system/offers/show' => 'offers/detail',
            '/system/offers/create' => 'offers/create',
            '/system/offers/pdf' => 'offers/pdf-validation',
            '/system/offers/approval' => 'offers/approval',
            '/system/offers/send-mail' => 'offers/send',
            '/system/offers/send-link-mail' => 'offers/send',
            '/system/offers/send-internal-mail' => 'offers/send',
            '/system/offers/price-requests' => 'price-requests/overview',
            '/system/offers/price-requests/create' => 'price-requests/create',
            '/system/offers/price-requests/edit' => 'price-requests/create',
            '/system/offers/price-requests/show' => 'price-requests/respond',
            '/system/offers/price-requests/respond' => 'price-requests/respond',
            '/system/offers/price-requests/apply-to-spot-block' => 'price-requests/apply',
            '/system/tenders' => 'tenders/overview',
            '/system/tenders/create' => 'tenders/create-edit',
            '/system/tenders/edit' => 'tenders/create-edit',
            '/system/tenders/show' => 'tenders/detail-approval',
            '/system/tools/fuel-table' => 'tools/fuel-table',
            '/system/settings/trusted-networks' => 'administration/security',
            '/system/networks' => 'administration/security',
            '/system/settings/help' => 'administration/help-system',
        ];
        if (isset($exact[$path])) {
            return $exact[$path];
        }
        if ($path === '/system/offers/block-edit') {
            $query = [];
            parse_str((string)(parse_url($requestUri, PHP_URL_QUERY) ?: ''), $query);
            $instanceId = (int)($query['id'] ?? 0);
            if ($instanceId > 0) {
                try {
                    $stmt = Database::pdo()->prepare('SELECT b.code, b.name FROM offer_block_instances obi JOIN offer_blocks b ON b.id=obi.block_id WHERE obi.id=:id LIMIT 1');
                    $stmt->execute([':id'=>$instanceId]);
                    $block = $stmt->fetch() ?: [];
                    $code = strtolower(trim((string)($block['code'] ?? '')));
                    $name = mb_strtolower(trim((string)($block['name'] ?? '')));
                    if (str_contains($code, 'spot') || str_contains($code, 'daily')) {
                        return 'offers/spot-price';
                    }
                    if (str_contains($code, 'additional_services') || str_contains($code, 'zusatzleistung') || str_contains($name, 'zusatzleistung')) {
                        return 'offers/additional-services';
                    }
                    if ($code === 'terms.conditions' || str_contains($code, 'condition') || str_contains($name, 'offert-') || str_contains($name, 'übernahmebeding')) {
                        return 'offers/conditions';
                    }
                    if ((str_contains($code, 'ltl') || str_contains($code, 'ftl')) && !str_contains($code, 'spot')) {
                        return 'offers/ltl-ftl';
                    }
                } catch (Throwable) {
                    // Die Hilfe fällt bei unvollständigem Schema auf den allgemeinen Artikel zurück.
                }
            }
            return 'offers/blocks';
        }
        foreach ([
            '/system/customers' => 'customers/overview',
            '/system/leads' => 'leads/overview',
            '/system/offers/price-requests' => 'price-requests/overview',
            '/system/offers' => 'offers/overview',
            '/system/tenders' => 'tenders/overview',
            '/system/settings' => 'administration/help-system',
        ] as $prefix => $slug) {
            if ($path === $prefix || str_starts_with($path . '/', $prefix . '/')) {
                return $slug;
            }
        }
        return 'getting-started/navigation';
    }

    public static function contextArticle(string $requestUri): ?array
    {
        $article = self::article(self::contextSlug($requestUri));
        return $article && self::articleAllowed($article) ? $article : null;
    }

    public static function renderMarkdown(string $markdown): string
    {
        $lines = preg_split('/\R/u', str_replace(["\r\n", "\r"], "\n", $markdown)) ?: [];
        $html = '';
        $paragraph = [];
        $listType = null;
        $inCode = false;
        $code = [];
        $flushParagraph = static function () use (&$html, &$paragraph): void {
            if ($paragraph) {
                $html .= '<p>' . HelpService::inline(implode(' ', $paragraph)) . '</p>';
                $paragraph = [];
            }
        };
        $closeList = static function () use (&$html, &$listType): void {
            if ($listType !== null) {
                $html .= '</' . $listType . '>';
                $listType = null;
            }
        };
        foreach ($lines as $line) {
            if (str_starts_with(trim($line), '```')) {
                $flushParagraph();
                $closeList();
                if ($inCode) {
                    $html .= '<pre><code>' . htmlspecialchars(implode("\n", $code), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code></pre>';
                    $code = [];
                }
                $inCode = !$inCode;
                continue;
            }
            if ($inCode) {
                $code[] = $line;
                continue;
            }
            if (trim($line) === '') {
                $flushParagraph();
                $closeList();
                continue;
            }
            if (preg_match('/^!\[([^\]]+)\]\(helpdesk:([a-z0-9._-]+)\)$/iu', trim($line), $m)) {
                $flushParagraph();
                $closeList();
                $assetUrl = '/system/help/asset?file=' . rawurlencode((string)$m[2]);
                $alt = htmlspecialchars((string)$m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $html .= '<figure class="w-help-figure"><button class="w-help-image-trigger" type="button" data-help-image-open data-help-image-src="' . $assetUrl . '" data-help-image-alt="' . $alt . '" aria-label="Bild vergrößern: ' . $alt . '" aria-haspopup="dialog"><img src="' . $assetUrl . '" alt="' . $alt . '" loading="lazy"><span class="w-help-image-trigger__hint" aria-hidden="true">Vergrößern</span></button><figcaption>' . $alt . '</figcaption></figure>';
                continue;
            }
            if (preg_match('/^(#{1,4})\s+(.+)$/u', $line, $m)) {
                $flushParagraph();
                $closeList();
                $level = min(4, strlen($m[1]) + 1);
                $id = self::anchor((string)$m[2]);
                $html .= '<h' . $level . ' id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '">' . self::inline((string)$m[2]) . '</h' . $level . '>';
                continue;
            }
            if (preg_match('/^[-*]\s+(.+)$/u', $line, $m) || preg_match('/^\d+[.)]\s+(.+)$/u', $line, $m)) {
                $flushParagraph();
                $wanted = preg_match('/^\d/u', $line) ? 'ol' : 'ul';
                if ($listType !== $wanted) {
                    $closeList();
                    $listType = $wanted;
                    $html .= '<' . $wanted . '>';
                }
                $html .= '<li>' . self::inline((string)$m[1]) . '</li>';
                continue;
            }
            if (str_starts_with($line, '> ')) {
                $flushParagraph();
                $closeList();
                $html .= '<blockquote>' . self::inline(substr($line, 2)) . '</blockquote>';
                continue;
            }
            $paragraph[] = trim($line);
        }
        $flushParagraph();
        $closeList();
        if ($inCode && $code) {
            $html .= '<pre><code>' . htmlspecialchars(implode("\n", $code), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code></pre>';
        }
        return $html;
    }

    public static function articleAllowed(array $article): bool
    {
        if (!self::canView()) {
            return false;
        }
        $sysadminOnly = filter_var($article['sysadmin_only'] ?? false, FILTER_VALIDATE_BOOL);
        $user = Auth::user();
        if ($sysadminOnly && (!$user || !Auth::isSysadmin((int)($user['id'] ?? 0)))) {
            return false;
        }
        foreach ((array)($article['permissions'] ?? []) as $permission) {
            $permission = trim((string)$permission);
            if ($permission !== '' && !Auth::can($permission)) {
                return false;
            }
        }
        return true;
    }

    private static function articleBasePath(): string
    {
        return dirname(__DIR__, 2) . '/docs/helpdesk/articles';
    }

    private static function parseArticle(string $path): array
    {
        $raw = (string)file_get_contents($path);
        $meta = [];
        $body = $raw;
        if (preg_match('/\A---\s*\R(.*?)\R---\s*\R(.*)\z/su', $raw, $m)) {
            $meta = self::parseFrontmatter((string)$m[1]);
            $body = (string)$m[2];
        }
        $meta['body'] = $body;
        // Der Seitentitel wird bereits durch Layout beziehungsweise Hilfe-Drawer
        // ausgegeben. Die erste identische Markdown-H1 daher nicht duplizieren.
        $renderBody = preg_replace('/\A\s*#\s+[^\r\n]+\R+/u', '', $body, 1) ?? $body;
        $meta['html'] = self::renderMarkdown($renderBody);
        $meta['path'] = $path;
        $meta['keywords'] = is_array($meta['keywords'] ?? null) ? $meta['keywords'] : [];
        return $meta;
    }

    private static function parseFrontmatter(string $frontmatter): array
    {
        $meta = [];
        $currentList = null;
        foreach (preg_split('/\R/u', $frontmatter) ?: [] as $line) {
            if (preg_match('/^([a-z_]+):\s*(.*)$/', $line, $m)) {
                $key = (string)$m[1];
                $value = trim((string)$m[2]);
                $meta[$key] = $value;
                $currentList = $value === '' ? $key : null;
            } elseif ($currentList !== null && preg_match('/^\s+-\s+(.+)$/u', $line, $m)) {
                if (!is_array($meta[$currentList])) {
                    $meta[$currentList] = [];
                }
                $meta[$currentList][] = trim((string)$m[1]);
            }
        }
        return $meta;
    }

    private static function inline(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escaped = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $escaped) ?? $escaped;
        $escaped = preg_replace('/\*\*([^*]+)\*\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/\[([^\]]+)\]\((\/system\/help\/article\?slug=[a-z0-9%\/_-]+|#[a-z0-9_-]+)\)/iu', '<a href="$2">$1</a>', $escaped) ?? $escaped;
        return $escaped;
    }

    private static function anchor(string $title): string
    {
        $value = mb_strtolower(strip_tags($title));
        $value = strtr($value, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
        return trim($value, '-') ?: 'abschnitt';
    }
}
