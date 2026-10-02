<?php
declare(strict_types=1);
namespace App\Views;

use App\Services\{TenderOverviewTimeline,TenderDocumentService};
use App\Tenancy\TenantDesignCatalog;

final class TenderOverviewPdfRenderer
{
    public static function render(array $report,string $qr): array
    {
        $design = TenantDesignCatalog::validate($report['design'],true);
        $e = static fn(mixed $value):string=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        // Break unspaced names without dropping any stored characters.
        $text = static function(mixed $value) use ($e):string {
            $value = trim((string)$value);
            $value = preg_replace_callback('/[^\s]{35,}/u',static fn(array $m):string=>implode("\u{200B}",mb_str_split($m[0],25,'UTF-8')),$value);
            return nl2br($e($value === '' ? 'Nicht angegeben' : $value));
        };
        $date = static fn(?string $value):string=>($d=TenderOverviewTimeline::date($value)) ? $d->format('d.m.Y H:i').' Uhr' : 'Nicht angegeben';
        $t = $report['tender']; $a = $report['approval']; $s = $report['submission'];
        $groups = TenderDocumentService::documentGroups();
        $facts = ['Nummer'=>'#'.(int)$t['id'],'Kunde'=>$t['customer_name'],'Status'=>$t['status_label'],
            'Kategorie'=>$t['category_label'],'Priorität'=>$t['priority_label'],'Abgabefrist'=>$date($t['submission_deadline'] ?? null),
            'Ansprechpartner'=>$t['customer_contact_name'] ?? '', 'Verantwortlich'=>$t['processor_name'] ?? '',
            'Betreuung'=>$t['sales_name'] ?? '', 'Erstellt'=>$date($t['created_at'] ?? null)];
        ob_start(); require __DIR__.'/tenders/pdf/overview-styles.php'; $css = ob_get_clean();
        ob_start(); require __DIR__.'/tenders/pdf/overview.php'; $html = ob_get_clean();
        $footer = (new ViewRenderer())->render('offers/pdf/footer',['left'=>$report['tenant_name'].' · Ausschreibung #'.(int)$t['id'],
            'dark'=>$design['pdf_footer_dark_color'],'accent'=>$design['pdf_footer_accent_color'],'fontSize'=>8]);
        return [$css,$html,$footer];
    }
}
