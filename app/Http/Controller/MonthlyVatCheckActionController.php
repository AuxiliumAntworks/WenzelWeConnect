<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\MonthlyVatCheckActionService;

final class MonthlyVatCheckActionController
{
    public function run(): void { (new MonthlyVatCheckActionService())->run(); }
    public function cancel(): void { (new MonthlyVatCheckActionService())->cancel(); }
    public function process(): void { (new MonthlyVatCheckActionService())->process(); }
    public function resend(): void { (new MonthlyVatCheckActionService())->resend(); }
    public function correctAddress(): void { (new MonthlyVatCheckActionService())->correctAddress(); }
    public function csv(): void { (new MonthlyVatCheckActionService())->csv(); }
    public function testHmrc(): void { (new MonthlyVatCheckActionService())->testHmrc(); }
}
