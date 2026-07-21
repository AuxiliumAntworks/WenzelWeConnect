<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\PublicOfferAssetService;

final class PublicOfferAssetController
{
    public function contactPhoto(): void { (new PublicOfferAssetService())->contactPhoto(); }
    public function download(): void { (new PublicOfferAssetService())->download(); }
}
