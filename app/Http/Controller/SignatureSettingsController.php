<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use Throwable;

final class SignatureSettingsController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        Auth::requirePermission('settings.signatures');
        $pdo = Database::pdo();
        \App\Services\UserSignatureSchemaService::ensure($pdo);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $result = \App\Services\SignatureSettingsService::save($pdo, $_POST, \current_user_id());
            $this->redirect('/system/settings/signatures?'.http_build_query($result['query']).($result['anchor'] !== '' ? '#'.$result['anchor'] : ''));
        }

        $template = \App\Services\SignatureTemplateService::templateHtml(\App\Core\Database::pdo());
        $rules = \App\Services\SignatureFieldService::rules(\App\Core\Database::pdo());
        $defs = \App\Services\SignatureFieldService::definitions();
        $logoOptions = \App\Services\SignatureFieldService::logoOptions(\App\Core\Database::pdo());
        $selectedLogoUrl = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'signature_logo_url', '/system/asset?key=main_logo&fallback=%2Fasset%2Fpublic-logo');
        $selectedLogoChoice = array_key_exists($selectedLogoUrl, $logoOptions) ? $selectedLogoUrl : '__custom__';
        $pending = \App\Services\SignatureSettingsService::pending($pdo);
        $websiteValues = \App\Services\SignatureTemplateService::websiteValues(\App\Core\Database::pdo());
        $preview = \App\Services\SignatureTemplateService::renderHtml(\App\Core\Database::pdo(), [
            'name' => 'Max Mustermann',
            'position' => 'Sales Manager',
            'email' => 'max.mustermann@wenzel-logistics.com',
            'phone' => '+43 316 000000',
            'mobile' => '+43 664 000000',
            'office' => 'Werndorf',
            'company' => \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'signature_company_name', \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_name', 'Wenzel Logistics')),
            'website' => $websiteValues['website'],
            'url' => $websiteValues['url'],
            'logo_url' => $selectedLogoUrl,
            'extra' => 'Your logistics partner.',
            'photo_url' => \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'signature_default_photo_url', ''),
        ], $template);

        $companyName = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'signature_company_name', \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_name', 'Wenzel Logistics'));
        $websiteUrl = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'signature_website_url', 'https://wenzel-logistics.com');
        $defaultPhotoUrl = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'signature_default_photo_url', '');
        return (new \App\Views\ViewRenderer())->render('settings/signatures', get_defined_vars());
    }
}
