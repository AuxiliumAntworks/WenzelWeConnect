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
            // Nutzerauftrag 20.11.2026: nur noch „Übersicht“ und „Buchungen“ in der Reiterleiste.
            foreach (['/system/revenue/mappings', '/system/revenue/check-file', '/system/revenue/budget', '/system/budget'] as $removed) {
                if (str_contains($html, 'href="'.$removed.'"')) { throw new RuntimeException('Removed tab still visible: '.$removed); }
            }
            if (substr_count($html, '<a ') !== 2) { throw new RuntimeException('Unexpected tab count'); }
            $expectedActive = in_array($active, ['overview', 'bookings'], true) ? 1 : 0;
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
