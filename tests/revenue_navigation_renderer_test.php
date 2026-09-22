<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $manage = false;
        public static function can(string $permission): bool {
            if ($permission !== 'revenue.manage') { throw new \RuntimeException('Unexpected permission'); }
            return self::$manage;
        }
    }
}
namespace {
    require __DIR__.'/../app/bootstrap.php';
    use App\Auth\Auth;
    use App\Views\RevenueRenderer;

    foreach ([false, true] as $manage) {
        Auth::$manage = $manage;
        foreach (['overview', 'bookings', 'mappings', 'check'] as $active) {
            ob_start();
            RevenueRenderer::moduleNav($active);
            $html = ob_get_clean();
            if (!str_contains($html, 'aria-label="Umsatzmodul"')) { throw new RuntimeException('Navigation missing'); }
            if (str_contains($html, 'href="/system/revenue/mappings"') !== $manage) { throw new RuntimeException('Management permission ignored'); }
            $expectedActive = $active === 'mappings' && !$manage ? 0 : 1;
            if (substr_count($html, 'class="is-active"') !== $expectedActive) { throw new RuntimeException('Wrong active navigation item'); }
            if (str_contains($html, 'WenzelToastQueue.push')) { throw new RuntimeException('Unexpected flash'); }
        }
    }
    ob_start();
    RevenueRenderer::moduleNav('mappings', ['success'=>'Zuordnung gespeichert.', 'danger'=>'<script>alert(1)</script>']);
    $html = ob_get_clean();
    if (substr_count($html, 'WenzelToastQueue.push(') !== 2 || !str_contains($html, 'Zuordnung gespeichert.')) { throw new RuntimeException('Flash messages missing or duplicated'); }
    if (str_contains($html, '<script>alert(1)</script>')) { throw new RuntimeException('Unescaped flash message'); }
    echo "Revenue navigation: all sections, permissions and safe flash rendering passed.\n";
}
