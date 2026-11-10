<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferLoadingImportAiService;
use App\Services\OfferLoadingImportContextService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class OfferLoadingImportController extends AbstractController
{
    public function extract(): string
    {
        \require_login();
        Auth::requirePermission('offers.edit');
        \csrf_check();
        $offerId = filter_var($_POST['offer_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $blockId = filter_var($_POST['block_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$offerId || !$blockId || !is_string($_POST['text'] ?? null) || strlen($_POST['text']) > OfferLoadingImportAiService::MAX_TEXT_LENGTH * 4) {
            return $this->json(['ok'=>false,'error'=>'Bitte einen gültigen Mailtext und Angebotsbaustein angeben.'], 422);
        }
        $now = time();
        $attempts = array_values(array_filter($_SESSION['offer_loading_ai_attempts'] ?? [], static fn($at): bool => is_int($at) && $at > $now - 60));
        if (count($attempts) >= 5) {
            header('Retry-After: 60');
            return $this->json(['ok'=>false,'error'=>'Bitte kurz warten. Maximal fünf Erkennungen pro Minute sind möglich.'], 429);
        }
        $_SESSION['offer_loading_ai_attempts'] = [...$attempts, $now];
        try {
            $context = (new OfferLoadingImportContextService())->load(Database::pdo(), $offerId, $blockId);
            $result = (new OfferLoadingImportAiService())->extract($_POST['text'], $context['catalog'], $context['addresses']);
            return $this->json(['ok'=>true,'result'=>$result]);
        } catch (InvalidArgumentException $e) {
            return $this->json(['ok'=>false,'error'=>$e->getMessage()], 422);
        } catch (RuntimeException $e) {
            $status = $e->getCode();
            return $this->json(['ok'=>false,'error'=>in_array($status, [403,404,422,429,502,503], true) ? $e->getMessage() : 'Die Erkennung ist derzeit nicht verfügbar.'], in_array($status, [403,404,422,429,502,503], true) ? $status : 502);
        } catch (Throwable) {
            return $this->json(['ok'=>false,'error'=>'Die Erkennung ist derzeit nicht verfügbar. Bitte später erneut versuchen.'], 502);
        }
    }

    private function json(array $data, int $status = 200): string
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        return (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
