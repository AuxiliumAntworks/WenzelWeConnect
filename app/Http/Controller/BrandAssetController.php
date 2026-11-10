<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\BrandAssetService;

final class BrandAssetController extends AbstractController
{
    public function loginLogo(): never{$this->service()->loginLogo();}
    public function publicLogo(): never{$this->service()->publicLogo();}
    public function publicLogoDark(): never{$this->service()->publicLogo(true);}
    public function portalLogo(): never{$this->service()->portalLogo();}
    public function mailLogo(): never{$this->service()->mailLogo($_GET['tenant']??null,$_GET['variant']??null);}
    public function favicon(): never{$this->service()->favicon();}
    public function loginBackground(): never{$this->service()->loginBackground();}
    public function adminAsset(): never{$this->service()->adminAsset((string)($_GET['key']??''),(string)($_GET['fallback']??'/asset/public-logo'));}
    private function service(): BrandAssetService{return new BrandAssetService();}
}
