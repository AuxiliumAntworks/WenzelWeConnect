<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\LeadDocumentService;

final class LeadDocumentController
{
    public function upload(): void { (new LeadDocumentService())->upload(); }
    public function download(): void { (new LeadDocumentService())->download(); }
    public function delete(): void { (new LeadDocumentService())->delete(); }
    public function pdf(): void { (new LeadDocumentService())->pdf(); }
    public function pdfWithDocuments(): void { (new LeadDocumentService())->pdfWithDocuments(); }
}
