<?php
declare(strict_types=1);
namespace App\Help;

use App\Auth\Auth;
use App\Core\Database;
use App\Core\DatabaseSchema;
use App\Services\{BudgetAccess,BudgetConflict,BudgetPlanService,BudgetSettingsService};
use PDO;

/**
 * Bearbeitbares Hilfedokument für den Budgetbereich (Nutzerauftrag 18.11.2026).
 * Entscheidungen 18.11.2026: ein Dokument je Mandant für Übersicht, Abteilungsplanung und Budget-Einstellungen;
 * bearbeiten mit budget.manage (BudgetAccess::canManage, inkl. Superadmin/Sysadmin); lesen für alle mit Budgetzugriff
 * unabhängig vom globalen Hilfemodus; Editor Jodit mit Bildern und den Variablen {budget.year}, {budget.deadline},
 * {user.name}, {budget.notify_email}; Startinhalt leer.
 */
final class BudgetHelpService
{
    public const SLUG = 'controlling/budget';
    public const TITLE = 'Budgetplanung';
    public const CATEGORY = 'Controlling';
    public const SUMMARY = 'Hilfe zur Budgetplanung im Bereich Controlling.';
    public const EMPTY_TEXT = 'Für die Budgetplanung ist noch keine Hilfe hinterlegt.';
    public const MAX_IMAGES = 30;
    public const MAX_IMAGE_BYTES = 8388608;

    /** @var array<int,?BudgetAccess> per request and user only */
    private static array $access = [];

    public function __construct(private readonly PDO $pdo, private readonly string $root) {}

    public static function forRequest(): self
    {
        return new self(Database::pdo(), dirname(__DIR__, 2).'/storage/budget-help-images');
    }

    public static function ready(PDO $pdo): bool
    {
        return BudgetAccess::ready($pdo) && DatabaseSchema::cachedTableExists($pdo, 'budget_help_documents') && DatabaseSchema::cachedTableExists($pdo, 'budget_help_images');
    }

    /** Budget access of the logged-in user when the help document is available, otherwise null (cached per request). */
    public static function access(): ?BudgetAccess
    {
        $user = (int)($_SESSION['user_id'] ?? 0);
        if ($user <= 0) return null;
        if (array_key_exists($user, self::$access)) return self::$access[$user];
        try {
            $pdo = Database::optionalPdo();
            $access = $pdo !== null && self::ready($pdo) ? BudgetAccess::current($pdo) : null;
            return self::$access[$user] = $access !== null && $access->canOpenModule() ? $access : null;
        } catch (\Throwable) {
            return self::$access[$user] = null;
        }
    }

    /** Cheap check for every page: reuses the per-request navigation result of the budget module. */
    public static function visible(): bool
    {
        try {
            if (!BudgetAccess::menuVisible()) return false;
            $pdo = Database::optionalPdo();
            return $pdo !== null && self::ready($pdo);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function canEdit(): bool { return self::access()?->canManage() ?? false; }

    /** Tests: forget the per-request result. */
    public static function reset(): void { self::$access = []; BudgetAccess::reset(); }

    /** Budget pages whose context help opens this document. */
    public static function isBudgetPath(string $requestUri): bool
    {
        $path = (string)(parse_url($requestUri, PHP_URL_PATH) ?: '');
        $path = $path !== '/' ? rtrim($path, '/') : $path;
        return $path === '/system/controlling/budget' || str_starts_with($path, '/system/controlling/budget/') || $path === '/system/settings/budget';
    }

    /** Article in the structure of the file-based help articles; null when the reader has no budget access. */
    public static function article(): ?array
    {
        $access = self::access();
        if ($access === null) return null;
        $service = self::forRequest();
        $document = $service->load($access->tenant);
        $html = $document['body_html'] !== '' ? $service->render($document['body_html'], $service->values($access)) : '';
        return [
            'slug' => self::SLUG, 'title' => self::TITLE, 'summary' => self::SUMMARY, 'category' => self::CATEGORY,
            'keywords' => ['Budget', 'Controlling', 'Budgetplanung'], 'related' => [],
            'html' => $html !== '' ? $html : '<p>'.self::EMPTY_TEXT.'</p>',
            'body' => html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'empty' => $html === '', 'budget_help' => true,
            'edit_url' => $access->canManage() ? '/system/controlling/budget/help/edit' : '',
        ];
    }

    /** Same term rule as HelpService::search(): every term must occur; null = no match. */
    public static function score(array $article, string $query): ?int
    {
        $query = mb_strtolower(trim($query));
        if ($query === '') return 0;
        $title = mb_strtolower((string)$article['title']);
        $haystack = mb_strtolower(implode(' ', [(string)$article['title'], (string)$article['summary'], implode(' ', (array)$article['keywords']), (string)$article['body']]));
        $score = 0;
        foreach (array_filter(preg_split('/\s+/u', $query) ?: []) as $term) {
            if (!str_contains($haystack, $term)) return null;
            $score += str_contains($title, $term) ? 10 : 1;
        }
        return $score;
    }

    /** @return array{body_html:string,revision:int,updated_at:?string,updated_by_name:string} */
    public function load(int $tenant): array
    {
        $s = $this->pdo->prepare('SELECT d.body_html,d.revision,d.updated_at,u.name AS updated_by_name FROM budget_help_documents d LEFT JOIN users u ON u.id=d.updated_by WHERE d.tenant_id=?');
        $s->execute([$tenant]);
        $row = $s->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['body_html' => (string)($row['body_html'] ?? ''), 'revision' => (int)($row['revision'] ?? 0), 'updated_at' => $row['updated_at'] ?? null, 'updated_by_name' => (string)($row['updated_by_name'] ?? '')];
    }

    /**
     * Saves the document of the access tenant. Account, budget.manage and tenant switch are rechecked inside the transaction.
     * @return array{changed:bool,revision:int}
     */
    public function save(BudgetAccess $access, string $html, int $revision, string $draft): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $draft) || $revision < 0) throw new \InvalidArgumentException('Ungültiger Formularbezug. Bitte die Seite neu laden.');
        if (strlen($html) > 2000000 || !mb_check_encoding($html, 'UTF-8')) throw new \InvalidArgumentException('Der Hilfetext ist zu groß oder ungültig.');
        $this->pdo->beginTransaction();
        try {
            $access->recheck('manage');
            $this->pdo->prepare("INSERT IGNORE INTO budget_help_documents (tenant_id,body_html,revision,created_at,updated_at) VALUES (?,'',0,NOW(),NOW())")->execute([$access->tenant]);
            $s = $this->pdo->prepare('SELECT body_html,revision FROM budget_help_documents WHERE tenant_id=? FOR UPDATE');
            $s->execute([$access->tenant]);
            $current = $s->fetch(PDO::FETCH_ASSOC);
            $s = $this->pdo->prepare('SELECT id FROM budget_help_images WHERE tenant_id=? AND (attached_at IS NOT NULL OR (uploaded_by=? AND draft_key=?))');
            $s->execute([$access->tenant, $access->actor, $draft]);
            $allowed = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
            if (array_diff(self::imageIds($html), $allowed)) throw new \InvalidArgumentException('Ein Bild gehört nicht zu diesem Hilfedokument. Bitte das Bild erneut einfügen.');
            $body = self::clean($html, $allowed);
            if (!self::hasContent($body)) $body = '';
            $used = self::imageIds($body);
            if (count($used) > self::MAX_IMAGES) throw new \InvalidArgumentException('Maximal '.self::MAX_IMAGES.' Bilder je Hilfedokument.');
            if ($body === (string)$current['body_html']) { $this->pdo->commit(); return ['changed' => false, 'revision' => (int)$current['revision']]; }
            if ((int)$current['revision'] !== $revision) throw new BudgetConflict('Das Hilfedokument wurde inzwischen von jemand anderem geändert. Ihre Eingaben sind unten erhalten; bitte mit dem aktuellen Stand in einem zweiten Tab vergleichen und erneut speichern.');
            $this->pdo->prepare('UPDATE budget_help_documents SET body_html=?,revision=revision+1,updated_by=?,updated_at=NOW() WHERE tenant_id=?')->execute([$body, $access->actor, $access->tenant]);
            if ($used) $this->pdo->prepare('UPDATE budget_help_images SET attached_at=NOW() WHERE tenant_id=? AND attached_at IS NULL AND id IN ('.implode(',', array_fill(0, count($used), '?')).')')->execute([$access->tenant, ...$used]);
            \App\Core\Audit::log('budget.help_saved', $access->actor, 'budget_help', (string)$access->tenant, ['revision' => $revision + 1, 'images' => count($used), 'chars' => mb_strlen(strip_tags($body))]);
            $this->pdo->commit();
            return ['changed' => true, 'revision' => $revision + 1];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function upload(BudgetAccess $access, string $draft, string $bytes): int
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $draft)) throw new \InvalidArgumentException('Ungültiger Formularbezug. Bitte die Seite neu laden.');
        if ($bytes === '' || strlen($bytes) > self::MAX_IMAGE_BYTES) throw new \InvalidArgumentException('Erlaubt sind Bilder bis 8 MB.');
        $info = @getimagesizefromstring($bytes);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!$info || !isset($ext[$mime]) || ($info['mime'] ?? '') !== $mime || $info[0] * $info[1] > 40000000) throw new \InvalidArgumentException('Bitte ein gültiges PNG-, JPG- oder WebP-Bild mit maximal 40 Megapixeln einfügen.');
        $dir = $this->root.'/'.$access->tenant;
        $path = null; $committed = false;
        $this->pdo->beginTransaction();
        try {
            $access->recheck('manage');
            $s = $this->pdo->prepare('SELECT COUNT(*) AS amount,COALESCE(SUM(size_bytes),0) AS bytes FROM budget_help_images WHERE tenant_id=? AND uploaded_by=? AND draft_key=?');
            $s->execute([$access->tenant, $access->actor, $draft]);
            $quota = $s->fetch(PDO::FETCH_ASSOC);
            if ((int)$quota['amount'] >= self::MAX_IMAGES || (int)$quota['bytes'] + strlen($bytes) > 64 * 1024 * 1024) throw new \InvalidArgumentException('Je Bearbeitung sind maximal '.self::MAX_IMAGES.' Bilder und insgesamt 64 MB möglich.');
            foreach ([$this->root, $dir] as $folder) {
                if (is_link($folder) || (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder))) throw new \RuntimeException('Bildablage nicht verfügbar.');
            }
            $name = bin2hex(random_bytes(18)).'.'.$ext[$mime];
            $path = $dir.'/'.$name;
            if (file_put_contents($path, $bytes, LOCK_EX) !== strlen($bytes) || !chmod($path, 0600)) throw new \RuntimeException('Bild konnte nicht gespeichert werden.');
            $this->pdo->prepare('INSERT INTO budget_help_images (tenant_id,uploaded_by,draft_key,storage_name,mime_type,size_bytes,sha256,created_at) VALUES (?,?,?,?,?,?,?,NOW())')
                ->execute([$access->tenant, $access->actor, $draft, $name, $mime, strlen($bytes), hash('sha256', $bytes)]);
            $id = (int)(method_exists($this->pdo, 'lastInsertIdForTable') ? $this->pdo->lastInsertIdForTable('budget_help_images') : $this->pdo->lastInsertId());
            if ($id <= 0) throw new \RuntimeException('Speicherung konnte nicht bestätigt werden.');
            $committed = true;
            $this->pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); $committed = false; }
            if (!$committed && $path !== null && is_file($path)) unlink($path);
            throw $e;
        }
    }

    /**
     * Image of the reader's tenant: readable when it is part of the current document; budget managers also see
     * images that are not (yet) part of it (editor preview).
     * @return array{bytes:string,mime:string}
     */
    public function image(BudgetAccess $access, int $id): array
    {
        $s = $this->pdo->prepare('SELECT * FROM budget_help_images WHERE id=? AND tenant_id=?');
        $s->execute([$id, $access->tenant]);
        $image = $s->fetch(PDO::FETCH_ASSOC) ?: throw new \DomainException('Bild nicht verfügbar.');
        if (!$access->canManage() && !in_array($id, self::imageIds($this->load($access->tenant)['body_html']), true)) throw new \DomainException('Bild nicht verfügbar.');
        if (!preg_match('/^[a-f0-9]{36}\.(png|jpg|webp)$/D', (string)$image['storage_name']) || !in_array($image['mime_type'], ['image/png', 'image/jpeg', 'image/webp'], true)) throw new \DomainException('Bilddatei nicht verfügbar.');
        $dir = $this->root.'/'.$access->tenant;
        $path = $dir.'/'.$image['storage_name'];
        $real = realpath($path); $base = realpath($dir);
        if (!$base || !$real || is_link($dir) || is_link($path) || !str_starts_with($real, $base.DIRECTORY_SEPARATOR) || !is_file($path) || filesize($path) > self::MAX_IMAGE_BYTES) throw new \DomainException('Bilddatei nicht verfügbar.');
        $bytes = file_get_contents($path);
        if ($bytes === false || !hash_equals((string)$image['sha256'], hash('sha256', $bytes))) throw new \DomainException('Bilddatei nicht verfügbar.');
        return ['bytes' => $bytes, 'mime' => (string)$image['mime_type']];
    }

    /** @return list<array{token:string,label:string,group:string}> */
    public static function variables(): array
    {
        return [
            ['token' => '{budget.year}', 'label' => 'Planjahr', 'group' => 'Budget'],
            ['token' => '{budget.deadline}', 'label' => 'Abgabetermin', 'group' => 'Budget'],
            ['token' => '{budget.notify_email}', 'label' => 'Verständigungsadresse', 'group' => 'Budget'],
            ['token' => '{user.name}', 'label' => 'Name des Lesers', 'group' => 'Benutzer'],
        ];
    }

    /** Current values of the variables; planning year with the same rule as the budget overview (next year, else current year, else newest). */
    public function values(BudgetAccess $access): array
    {
        $years = (new BudgetPlanService($this->pdo))->years($access->tenant);
        $year = null;
        foreach ([(int)date('Y') + 1, (int)date('Y')] as $candidate) if (isset($years[$candidate])) { $year = $candidate; break; }
        if ($year === null && $years) $year = (int)array_key_first($years);
        $deadline = $year !== null ? (string)($years[$year]['deadline'] ?? '') : '';
        $deadline = $deadline !== '' ? (\DateTimeImmutable::createFromFormat('!Y-m-d', $deadline)?->format('d.m.Y') ?? '') : '';
        $settings = (new BudgetSettingsService($this->pdo))->settings($access->tenant);
        $user = Auth::user();
        $dash = '–';
        return [
            '{budget.year}' => $year !== null ? (string)$year : $dash,
            '{budget.deadline}' => $deadline !== '' ? $deadline : $dash,
            '{budget.notify_email}' => trim((string)$settings['notify_email']) !== '' ? trim((string)$settings['notify_email']) : $dash,
            '{user.name}' => trim((string)($user['name'] ?? $user['username'] ?? '')) ?: $dash,
        ];
    }

    /** Display HTML: cleaned again, variables in text nodes replaced, images as enlargeable help figures. */
    public function render(string $stored, array $values): string
    {
        $doc = \Dom\HTMLDocument::createFromString('<!doctype html><body>'.self::clean($stored, self::imageIds($stored)), LIBXML_NOERROR, 'UTF-8');
        $replace = function (\Dom\Node $node) use (&$replace, $values): void {
            if ($node instanceof \Dom\Text) { $node->textContent = strtr($node->textContent, $values); return; }
            foreach ($node->childNodes as $child) $replace($child);
        };
        $replace($doc->body);
        $out = '';
        foreach ($doc->body->childNodes as $node) $out .= $doc->saveHtml($node);
        return (string)preg_replace_callback('#<img src="(/system/controlling/budget/help/image\?id=\d+)" data-budget-help-image-id="\d+" alt="([^"]*)" loading="lazy">#', static function (array $m): string {
            $alt = $m[2] !== '' ? $m[2] : 'Abbildung';
            return '<span class="w-help-figure w-budget-help-figure"><button class="w-help-image-trigger" type="button" data-help-image-open data-help-image-src="'.$m[1].'" data-help-image-alt="'.$alt.'" aria-label="Bild vergrößern: '.$alt.'" aria-haspopup="dialog"><img src="'.$m[1].'" alt="'.$m[2].'" loading="lazy"><span class="w-help-image-trigger__hint" aria-hidden="true">Vergrößern</span></button></span>';
        }, $out);
    }

    /** Rebuild HTML with a small allowlist (same rules as the news editor); only authorized image IDs survive. */
    public static function clean(string $html, array $allowedImages): string
    {
        if (strlen($html) > 2000000 || !mb_check_encoding($html, 'UTF-8')) throw new \InvalidArgumentException('Der Hilfetext ist zu groß oder ungültig.');
        $doc = \Dom\HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');
        $allowed = array_fill_keys(array_map('intval', $allowedImages), true);
        $walk = function (\Dom\Node $node) use (&$walk, $allowed): string {
            if ($node instanceof \Dom\Text) return self::escape($node->textContent);
            if (!$node instanceof \Dom\Element) return '';
            $tag = strtolower($node->localName);
            if ($node->namespaceURI !== 'http://www.w3.org/1999/xhtml' || in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'template', 'form', 'input', 'textarea', 'button', 'select', 'noscript', 'svg', 'math'], true)) return '';
            if ($tag === 'img') {
                $raw = (string)$node->getAttribute('data-budget-help-image-id');
                $id = ctype_digit($raw) ? (int)$raw : 0;
                if (!$id || !isset($allowed[$id])) return '';
                return '<img src="/system/controlling/budget/help/image?id='.$id.'" data-budget-help-image-id="'.$id.'" alt="'.self::escape(mb_substr((string)$node->getAttribute('alt'), 0, 300)).'" loading="lazy">';
            }
            $inside = '';
            foreach ($node->childNodes as $child) $inside .= $walk($child);
            if (!in_array($tag, ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'blockquote', 'a', 'h2', 'h3', 'h4', 'hr'], true)) return $inside;
            if ($tag === 'br' || $tag === 'hr') return '<'.$tag.'>';
            $attributes = '';
            if ($tag === 'a') {
                $href = trim((string)$node->getAttribute('href'));
                $safe = !preg_match('/[\x00-\x20\x7f\\\\<>"\']/u', $href) && ((preg_match('~^https?://~i', $href) && filter_var($href, FILTER_VALIDATE_URL)) || preg_match('~^mailto:[^@\s]+@[^@\s]+$~i', $href) || preg_match('~^tel:\+?[0-9().-]+$~i', $href) || preg_match('~^/(?!/)~', $href));
                if (!$safe) return $inside;
                $attributes = ' href="'.self::escape($href).'" rel="noopener noreferrer"';
            }
            return '<'.$tag.$attributes.'>'.$inside.'</'.$tag.'>';
        };
        $result = '';
        foreach ($doc->body->childNodes as $node) $result .= $walk($node);
        return trim($result);
    }

    /** @return list<int> */
    public static function imageIds(string $html): array
    {
        if ($html === '') return [];
        $doc = \Dom\HTMLDocument::createFromString('<!doctype html><body>'.$html, LIBXML_NOERROR, 'UTF-8');
        $ids = [];
        foreach ($doc->getElementsByTagName('img') as $image) {
            $raw = (string)$image->getAttribute('data-budget-help-image-id');
            if (ctype_digit($raw) && (int)$raw > 0) $ids[] = (int)$raw;
        }
        return array_values(array_unique($ids));
    }

    public static function hasContent(string $html): bool
    {
        return str_contains($html, '<img ') || preg_replace('/[\s\x{00a0}\x{200b}]+/u', '', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== '';
    }

    private static function escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
