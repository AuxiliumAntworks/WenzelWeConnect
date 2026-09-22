<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferCompanyService;

final class CompanyContactSettingsController extends AbstractController
{
    public function index(): void
    {
            require_login(); Auth::requirePermission('offers.templates'); \App\Http\OfferModuleAccess::requireReady();
            $pdo = Database::pdo();
        
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                csrf_check();
                $central = \App\Services\OfferContactDataService::companyDefaults();
                foreach (array_keys($central) as $key) {
                    $central[$key] = trim((string)($_POST['central'][$key] ?? ''));
                }
                // These are deliberately multiline plain-text fields. Older forms could
                // initialize Editor.js here and save JSON. Convert it once on save so
                // future PDF output and editing preserve the entered paragraphs.
                foreach (['legal_notes', 'certifications'] as $plainTextKey) {
                    if (editorjs_is_json((string)($central[$plainTextKey] ?? ''))) {
                        $central[$plainTextKey] = editorjs_plain_text((string)$central[$plainTextKey]);
                    }
                }
                $branches = [];
                $postBranches = $_POST['branches'] ?? [];
                if (is_array($postBranches)) {
                    foreach ($postBranches as $branch) {
                        if (!is_array($branch)) { continue; }
                        $row = [
                            'name' => trim((string)($branch['name'] ?? '')),
                            'street' => trim((string)($branch['street'] ?? '')),
                            'zip' => trim((string)($branch['zip'] ?? '')),
                            'city' => trim((string)($branch['city'] ?? '')),
                            'country' => trim((string)($branch['country'] ?? '')),
                            'phone' => trim((string)($branch['phone'] ?? '')),
                            'email' => trim((string)($branch['email'] ?? '')),
                        ];
                        if (implode('', $row) !== '') { $branches[] = $row; }
                    }
                }
                \App\Services\OfferContactDataService::saveCompany($central, $branches);
                \App\Services\OfferContactDataService::saveCompanyPdfSettings(
                    (string)($_POST['pdf_title'] ?? 'Firmenkontaktdaten Wenzel'),
                    (string)($_POST['page_break_mode'] ?? 'none')
                );
                OfferCompanyService::saveSignatureSettings($pdo, $_POST);
                redirect('/system/settings/company-contact?saved=1');
            }
        
            $data = \App\Services\OfferContactDataService::companyData();
            $central = $data['central'];
            $branches = $data['branches'];
            $pdfSettings = \App\Services\OfferContactDataService::companyPdfSettings();
            $offerCompanies = OfferCompanyService::all($pdo, false);
            while (count($branches) < 4) {
                $branches[] = ['name'=>'','street'=>'','zip'=>'','city'=>'','country'=>'','phone'=>'','email'=>''];
            }
        
        echo $this->render('settings/company-contact', get_defined_vars());
    }
}
