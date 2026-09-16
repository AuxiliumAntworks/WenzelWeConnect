<?php
declare(strict_types=1);

namespace App\Services;

final class LeadPdfFilenameService
{
    public static function create(array $lead, bool $withDocuments = false): string
    {
        $name = (string)($lead['customer_name'] ?? '').'-'.(string)($lead['subject'] ?? '');
        if (class_exists(\Normalizer::class)) $name = \Normalizer::normalize($name,\Normalizer::FORM_C) ?: $name;
        $name = trim((string)preg_replace('/[^\p{L}\p{M}\p{N}_-]+/u','-',$name),'-_');
        $prefix = 'leadbericht';
        $suffix = ($withDocuments ? '-mit-dokumenten' : '').'.pdf';
        $name = rtrim(mb_strcut($name,0,200-strlen($prefix.$suffix)-1,'UTF-8'),'-_');
        return $prefix.($name !== '' ? '-'.$name : '').$suffix;
    }

    public static function disposition(string $filename): string
    {
        return 'inline; filename="'.UploadFilename::normalize($filename,'leadbericht.pdf').'"; filename*=UTF-8\'\''.rawurlencode($filename);
    }
}
