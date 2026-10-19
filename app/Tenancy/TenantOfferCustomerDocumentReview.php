<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\MailTransport;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Signed review submission: commit the review, then dispatch, without disguising delivery failures as a lost review. */
final class TenantOfferCustomerDocumentReview
{
    public function __construct(private readonly PDO $pdo,private readonly ?MailTransport $transport=null) {}

    /** Caller establishes actual login, own role view, CSRF and current workspace before calling. */
    public function request(int $actor,int $tenant,int $offer,int $document,string $workspace,string $secret,array $input,
        ?string $ip=null,?string $userAgent=null): array
    {
        $form=TenantOfferCustomerDocumentForm::request($actor,$tenant,$offer,$document,$workspace,$secret,$input);
        if ($form['action']!=='request_review' || !is_array($input['approver_user_ids']??null) || !is_string($input['approval_mode']??null)) {
            throw new InvalidArgumentException('Ungültige Prüfanforderung.');
        }
        $result=(new TenantOfferCustomerDocumentActions($this->pdo))->requestReview($actor,$tenant,$offer,$document,
            $form['expected'],$form['request'],$input['approver_user_ids'],$input['approval_mode'],$ip,$userAgent);
        $interrupted=false;
        try {
            (new TenantCustomerDocumentReviewNotification($this->pdo,$this->transport))->dispatchReview($actor,$tenant,$offer,$document,$result['review_event_id']);
        } catch (Throwable $error) {
            // The review is already committed. No rollback, second review, invented receipt or raw transport error.
            $interrupted=true;
            error_log('Document review notification interrupted: '.$result['review_event_id'].' '.get_class($error));
        }
        return $result+['review_saved'=>true,'delivery_interrupted'=>$interrupted];
    }
}
