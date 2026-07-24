<?php

declare(strict_types=1);

namespace App\Services;

use Mpdf\Mpdf;

final class CustomerDocumentPdf extends Mpdf
{
    /** @var array{left:float,right:float,top:float,bottom:float,footer:float} */
    private array $followingPageMargins;
    private float $firstPageLeftMargin;

    /** @param array<string,mixed> $config @param array{left:float,right:float,top:float,bottom:float,footer:float} $followingPageMargins */
    public function __construct(array $config, array $followingPageMargins)
    {
        $this->followingPageMargins = $followingPageMargins;
        $this->firstPageLeftMargin = (float)($config['margin_left'] ?? 15);
        parent::__construct($config);
    }

    public function AddPage(
        $orientation = '',
        $condition = '',
        $resetpagenum = '',
        $pagenumstyle = '',
        $suppress = '',
        $mgl = '',
        $mgr = '',
        $mgt = '',
        $mgb = '',
        $mgh = '',
        $mgf = '',
        $ohname = '',
        $ehname = '',
        $ofname = '',
        $efname = '',
        $ohvalue = 0,
        $ehvalue = 0,
        $ofvalue = 0,
        $efvalue = 0,
        $pagesel = '',
        $newformat = ''
    ) {
        $previousPage = $this->page;
        if ($previousPage >= 1) {
            $mgl = $this->followingPageMargins['left'];
            $mgr = $this->followingPageMargins['right'];
            $mgt = $this->followingPageMargins['top'];
            $mgb = $this->followingPageMargins['bottom'];
            $mgf = $this->followingPageMargins['footer'];
        }
        $result = parent::AddPage(
            $orientation,
            $condition,
            $resetpagenum,
            $pagenumstyle,
            $suppress,
            $mgl,
            $mgr,
            $mgt,
            $mgb,
            $mgh,
            $mgf,
            $ohname,
            $ehname,
            $ofname,
            $efname,
            $ohvalue,
            $ehvalue,
            $ofvalue,
            $efvalue,
            $pagesel,
            $newformat
        );
        if ($previousPage === 1) {
            // mPDF restores the previous X position after an automatic page break.
            // MarginCorrection transfers that position to the independent page-2 margin.
            $this->MarginCorrection = $this->followingPageMargins['left'] - $this->firstPageLeftMargin;
        } elseif ($previousPage >= 2) {
            $this->MarginCorrection = 0;
        }
        if ($this->page >= 2 && isset($this->flowingBlockAttr['width'])) {
            $this->flowingBlockAttr['width'] = $this->pgwidth * self::SCALE;
        }
        return $result;
    }
}
