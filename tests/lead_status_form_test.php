<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static bool $mayEdit = true;
        public static function can(string $permission): bool {
            return $permission === 'customers.edit' && self::$mayEdit;
        }
    }
}

namespace {
    require_once dirname(__DIR__).'/app/Core/Env.php';
    require_once dirname(__DIR__).'/app/Tenancy/LeadTenantMode.php';
    require_once dirname(__DIR__).'/app/Tenancy/LeadRequestContext.php';
    function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
    function selected(string $actual, string $expected): string { return $actual === $expected ? ' selected' : ''; }
    function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="test-token">'; }
    function check(bool $condition, string $message): void {
        if (!$condition) throw new RuntimeException($message);
    }

    $view = dirname(__DIR__).'/app/Views/leads/status-form.php';
    $detail = file_get_contents(dirname(__DIR__).'/app/Admin/lead_detail_view.php');
    check(str_contains($detail, "require dirname(__DIR__).'/Views/leads/status-form.php';"), 'Detail view must include the status form.');
    foreach ([false, true] as $isOfferSentSystemEvent) {
        foreach ([false, true] as $leadIsDeleted) {
            foreach ([false, true] as $mayEdit) {
                \App\Auth\Auth::$mayEdit = $mayEdit;
                $leadId = 50;
                $statusCode = 'open';
                $leadStatusOptions = ['open' => 'Offen', 'completed' => 'Erledigt'];
                $followUpAt = '2026-09-25 09:30:00';
                ob_start();
                require $view;
                $html = ob_get_clean();
                $visible = !$leadIsDeleted && $mayEdit;
                check(str_contains($html, '<form') === $visible, 'Status form visibility must respect edit permission and deletion for every lead source.');
                if (!$visible) continue;
                foreach (['action="/system/leads/show?id=50"', 'name="lead_action" value="update_status"', 'name="csrf_token"', 'value="open" selected', 'value="completed"', 'name="follow_up_at"', 'value="2026-09-25T09:30"', 'Speichern'] as $expected) {
                    check(str_contains($html, $expected), 'Missing status form contract: '.$expected);
                }
            }
        }
    }
    echo "Lead status form: offer-mail/manual leads, permissions, deletion and submit contract passed.\n";
}
