<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Core\Database;
use App\Tenancy\TenantCustomerDocumentCutover;
/** Preserve legacy route permissions and handlers until the atomic document release. */
final class CustomerDocumentCutoverController extends AbstractController
{
    public function index(): ?string {return $this->dispatch('index');}
    public function offerSearch(): ?string {return $this->dispatch('offerSearch');}
    public function edit(): ?string {return $this->dispatch('edit');}
    public function show(): ?string {return $this->dispatch('show');}
    public function upload(): ?string {return $this->dispatch('upload');}
    public function download(): ?string {return $this->dispatch('download');}
    public function pdf(): ?string {return $this->dispatch('pdf');}
    public function action(): ?string {return $this->dispatch('action');}
    public function publicPortal(): ?string {return $this->dispatch('publicPortal');}
    public function publicDownload(): ?string {return $this->dispatch('publicDownload');}
    private function dispatch(string $method): ?string
    {
        $gate=new TenantCustomerDocumentCutover(Database::pdo());
        try {
            $controller=$gate->enter()?new TenantCustomerDocumentController():new CustomerDocumentController();
            return $controller->$method();
        } finally {$gate->leave();}
    }
}
