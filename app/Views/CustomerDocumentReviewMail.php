<?php
declare(strict_types=1);
namespace App\Views;

use App\Services\SpotPriceRequestRenderer;
use App\Tenancy\TenantDesignCatalog;

/** Existing reviewer-mail content; the globally required shared link button is the only layout change. */
final class CustomerDocumentReviewMail
{
    public const SUBJECT = 'Dokument zur internen Freigabe';
    public const MESSAGE = 'Bitte prüfen und entscheiden Sie das Dokument.';

    public static function html(array $document,string $adminUrl,?string $primary=null): string
    {
        $contactName = trim(implode(' ', array_filter([
            trim((string)($document['contact_title'] ?? '')),
            trim((string)($document['contact_first_name'] ?? '')),
            trim((string)($document['contact_last_name'] ?? '')),
        ])));
        $offerReference = implode(' · ', array_filter([
            trim((string)($document['offer_number'] ?? '')),
            trim((string)($document['offer_title'] ?? '')),
        ]));
        $documentDate = trim((string)($document['document_date'] ?? ''));
        $documentDateLabel = $documentDate !== '' && strtotime($documentDate) !== false
            ? date('d.m.Y', strtotime($documentDate))
            : '—';
        $approvalDetails = [
            'Kundenname'=>(string)($document['customer_name'] ?? ''),
            'Ansprechpartner'=>$contactName,
            'Interner Titel'=>(string)($document['title'] ?? ''),
            'Betreff'=>(string)($document['subject'] ?? ''),
            'Bezug zu Angebot'=>$offerReference,
            'Datum'=>$documentDateLabel,
            'Freigaberegel'=>(string)($document['approval_mode'] ?? 'all') === 'any'
                ? 'Eine Freigabe reicht (1 von X)'
                : 'Alle müssen freigeben (X von X)',
        ];
        $approvalDetailsHtml = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;max-width:680px;border-collapse:collapse;margin:20px 0;border:1px solid #dfe5ec;border-radius:8px">';
        foreach ($approvalDetails as $label=>$value) {
            $displayValue = trim($value) !== '' ? $value : '—';
            $approvalDetailsHtml .= '<tr><th scope="row" style="width:180px;padding:9px 12px;text-align:left;vertical-align:top;border-bottom:1px solid #e8edf2;background:#f6f8fa;font-size:13px">'.e($label).'</th>'
                .'<td style="padding:9px 12px;vertical-align:top;border-bottom:1px solid #e8edf2;font-size:13px">'.e($displayValue).'</td></tr>';
        }
        $approvalDetailsHtml .= '</table>';
        $design=TenantDesignCatalog::defaults();
        $button=SpotPriceRequestRenderer::emailButton($adminUrl,'Dokument im System öffnen',$primary??$design['color_primary'],$design['color_background_dark']);
        return '<div style="font-family:Montserrat,Arial,sans-serif"><p>'.nl2br(\e(self::MESSAGE)).'</p>'.$approvalDetailsHtml
            .'<p>'.$button.'</p><p>'.\e((string)$document['document_number']).'</p></div>';
    }
}
