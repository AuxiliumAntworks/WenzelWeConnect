<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferAddressAiContext;
use App\Services\OfferAddressAiService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class OfferAddressAiController extends AbstractController
{
    public function extract(): string
    {
        \require_login();
        Auth::requirePermission('offers.edit');
        \csrf_check();
        $offerId = filter_var($_POST['offer_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $blockId = filter_var($_POST['block_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$offerId || !$blockId || !is_string($_POST['text'] ?? null) || strlen($_POST['text']) > OfferAddressAiService::MAX_TEXT_LENGTH * 4) {
            return $this->json(['ok'=>false, 'error'=>'Bitte einen gültigen Adresstext und Angebotsbaustein angeben.'], 422);
        }
        try {
            (new OfferAddressAiContext())->requireEditable(Database::pdo(), $offerId, $blockId);
            $now = time();
            $attempts = array_values(array_filter($_SESSION['offer_address_ai_attempts'] ?? [], static fn($at): bool => is_int($at) && $at > $now - 60));
            if (count($attempts) >= 5) {
                header('Retry-After: 60');
                return $this->json(['ok'=>false, 'error'=>'Bitte kurz warten. Maximal fünf Erkennungen pro Minute sind möglich.'], 429);
            }
            $_SESSION['offer_address_ai_attempts'] = [...$attempts, $now];
            $result = (new OfferAddressAiService())->extract($_POST['text']);
            // Recheck account, role, block and lock after the provider request as well.
            (new OfferAddressAiContext())->requireEditable(Database::pdo(), $offerId, $blockId);
            return $this->json(['ok'=>true, 'result'=>$result]);
        } catch (InvalidArgumentException $e) {
            return $this->json(['ok'=>false, 'error'=>$e->getMessage()], 422);
        } catch (RuntimeException $e) {
            $status = in_array($e->getCode(), [403,404,409,422,429,502,503], true) ? $e->getCode() : 502;
            return $this->json(['ok'=>false, 'error'=>$status === $e->getCode() ? $e->getMessage() : 'Die Adresserkennung ist derzeit nicht verfügbar.'], $status);
        } catch (Throwable) {
            return $this->json(['ok'=>false, 'error'=>'Die Adresserkennung ist derzeit nicht verfügbar. Bitte später erneut versuchen.'], 502);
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
