<?php
declare(strict_types=1);

namespace App\Services;

final class PdfPageAppendService
{
    public static function append(\Mpdf\Mpdf $target, string $sourcePath): int
    {
        $pageCount = $target->setSourceFile($sourcePath);
        for ($pageNumber = 1; $pageNumber <= $pageCount; $pageNumber++) {
            $template = $target->importPage($pageNumber);
            $size = $target->getTemplateSize($template);
            $width = (float)($size['width'] ?? 210);
            $height = (float)($size['height'] ?? 297);
            $target->AddPageByArray([
                'orientation' => $width > $height ? 'L' : 'P',
                'sheet-size' => [$width, $height],
                'margin-left' => 0,
                'margin-right' => 0,
                'margin-top' => 0,
                'margin-bottom' => 0,
                'margin-header' => 0,
                'margin-footer' => 0,
            ]);
            $target->useTemplate($template, 0, 0, $width, $height, true);
        }
        return $pageCount;
    }
}
