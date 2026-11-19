<?php

declare(strict_types=1);

namespace App\Services;

use App\Auth\SysadminAccess;
use App\Tenancy\TenantM365SenderAccess;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Wochenreport des Translogica-Abgleichs (Nutzerentscheidungen 18.11.2026):
 * - Inhalt: alle Prüffälle des aktuellen Testlaufs, je Mandant.
 * - Empfänger: alle aktiven globalen Sysadmins.
 * - Absender: ein auf der Einstellungsseite festgelegter Sysadmin mit einem seiner eigenen Microsoft-Postfächer.
 * - Zeitpunkt: montags ab 7:00 Uhr, nur wenn es Prüffälle gibt. Vorher wird ein frischer Testlauf eingereiht.
 * Läuft im Translogica-Worker (eine MariaDB-Sperre, höchstens ein Versand je Kalenderwoche).
 */
final class TranslogicaSyncReportService
{
    public const CONFIG_KEY = 'translogica_report_sender';
    public const STATE_KEY = 'translogica_report_state';
    private const MAX_ATTEMPTS = 3;
    private const ROWS_PER_TENANT = 100;
    private const PATH = '/system/settings/translogica-sync';

    public function __construct(private readonly PDO $pdo) {}

    /** @return array{user_id:int,mailbox_id:int,set_by:int,set_at:string} */
    public function config(): array
    {
        $data = json_decode(OfferSettingStore::get($this->pdo, self::CONFIG_KEY, '{}'), true);
        $data = is_array($data) ? $data : [];
        return ['user_id' => (int)($data['user_id'] ?? 0), 'mailbox_id' => (int)($data['mailbox_id'] ?? 0), 'set_by' => (int)($data['set_by'] ?? 0), 'set_at' => (string)($data['set_at'] ?? '')];
    }

    public function state(): array
    {
        $data = json_decode(OfferSettingStore::get($this->pdo, self::STATE_KEY, '{}'), true);
        return is_array($data) ? $data : [];
    }

    /** Mandant für die Postfachprüfung; Sysadmins benötigen keine Mandantenfreigabe, die Abfrage aber einen gültigen Mandanten. */
    public function senderTenant(): int
    {
        return (int)$this->pdo->query('SELECT MIN(tenant_id) FROM translogica_company_tenants')->fetchColumn();
    }

    /** Eigene versandfähige Postfächer des angemeldeten Sysadmins. */
    public function mailboxOptions(int $actor): array
    {
        $tenant = $this->senderTenant();
        if ($actor <= 0 || $tenant <= 0 || !TenantM365SenderAccess::ready($this->pdo) || !SysadminAccess::allows($this->pdo, $actor)) {
            return [];
        }
        return (new TenantM365SenderAccess($this->pdo))->options($actor, $tenant);
    }

    /** Anzeige des aktuell festgelegten Absenders (ohne Zugangsdaten). */
    public function senderView(): ?array
    {
        $config = $this->config();
        if ($config['user_id'] <= 0 || $config['mailbox_id'] <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT m.mailbox_address, m.display_name, u.name AS user_name FROM user_m365_mailboxes m JOIN user_m365_connections c ON c.id = m.connection_id JOIN users u ON u.id = c.user_id WHERE m.id = ? AND c.user_id = ?');
        $stmt->execute([$config['mailbox_id'], $config['user_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $usable = false;
        try {
            $usable = SysadminAccess::allows($this->pdo, $config['user_id'])
                && (new TenantM365SenderAccess($this->pdo))->requireSender($config['user_id'], $this->senderTenant(), $config['mailbox_id']) !== [];
        } catch (Throwable) {
            $usable = false;
        }
        return [
            'address' => (string)($row['mailbox_address'] ?? ''),
            'name' => (string)($row['display_name'] ?? ''),
            'user_name' => (string)($row['user_name'] ?? ''),
            'usable' => $usable,
        ] + $config;
    }

    /** Der angemeldete Sysadmin legt eines seiner eigenen Postfächer als Absender fest (0 = Absender entfernen). */
    public function saveSender(int $actor, int $mailboxId): void
    {
        if (!SysadminAccess::allows($this->pdo, $actor)) {
            throw new RuntimeException('Nur aktive Sysadmins dürfen den Absender festlegen.');
        }
        $before = $this->config();
        if ($mailboxId > 0) {
            (new TenantM365SenderAccess($this->pdo))->requireSender($actor, $this->senderTenant(), $mailboxId);
            $value = ['user_id' => $actor, 'mailbox_id' => $mailboxId, 'set_by' => $actor, 'set_at' => date('Y-m-d H:i:s')];
        } else {
            $value = ['user_id' => 0, 'mailbox_id' => 0, 'set_by' => $actor, 'set_at' => date('Y-m-d H:i:s')];
        }
        OfferSettingStore::save($this->pdo, self::CONFIG_KEY, json_encode($value, JSON_THROW_ON_ERROR), 'json', 'Translogica-Wochenreport: Absender', 'Sysadmin und eigenes Microsoft-Postfach für den Wochenreport des Translogica-Abgleichs.');
        \App\Core\Audit::log('translogica.report_sender_changed', $actor, 'offer_setting', self::CONFIG_KEY, ['before' => $before, 'after' => $value]);
    }

    /**
     * Wird jede Minute vom Worker aufgerufen. Liefert den Status; versendet höchstens einmal je Kalenderwoche.
     *
     * @param callable(string,string,string,array):bool|null $send Testhaken (Empfänger, Betreff, HTML, Absender)
     */
    public function runIfDue(TranslogicaSyncRunService $runs, DateTimeImmutable $now, ?callable $send = null): array
    {
        if ($now->format('N') !== '1' || $now->format('H:i') < '07:00') {
            return ['status' => 'not_due'];
        }
        $week = $now->format('o-\WW');
        $state = $this->state();
        if (($state['week'] ?? '') === $week && in_array($state['status'] ?? '', ['sent', 'no_cases', 'no_sender', 'no_recipients', 'failed_final'], true)) {
            return ['status' => 'done', 'week' => $week];
        }
        $today = $now->format('Y-m-d').' 00:00:00';
        $overview = $runs->overview();
        $completed = $overview['completed'];
        if ($completed === null || (string)$completed['finished_at'] < $today) {
            $latest = $overview['latest'];
            if ($latest === null || !in_array($latest['status'], ['queued', 'running'], true)) {
                if ($latest !== null && $latest['status'] === 'failed' && (string)$latest['created_at'] >= $today) {
                    return $this->finish($week, 'failed_final', 'Testlauf für den Wochenreport fehlgeschlagen.', $state);
                }
                $run = $runs->enqueue($this->config()['user_id']);
                return ['status' => 'run_queued', 'run_id' => (int)$run['id']];
            }
            return ['status' => 'waiting_for_run'];
        }
        $runId = (int)$completed['id'];
        $cases = $this->cases($runId);
        $total = array_sum(array_column($cases, 'total'));
        if ($total === 0) {
            return $this->finish($week, 'no_cases', 'Keine Prüffälle.', $state, $runId);
        }
        $recipients = \App\Services\ImprovementSuggestionNotificationService::sysadminRecipients($this->pdo);
        if ($recipients === []) {
            return $this->finish($week, 'no_recipients', 'Kein aktiver Sysadmin mit gültiger E-Mail-Adresse.', $state, $runId);
        }
        $config = $this->config();
        if ($config['user_id'] <= 0 || $config['mailbox_id'] <= 0) {
            return $this->finish($week, 'no_sender', 'Kein Absender festgelegt.', $state, $runId);
        }
        $attempts = (($state['week'] ?? '') === $week ? (int)($state['attempts'] ?? 0) : 0) + 1;
        try {
            if (!SysadminAccess::allows($this->pdo, $config['user_id'])) {
                throw new RuntimeException('Der festgelegte Absender ist kein aktiver Sysadmin mehr.');
            }
            $subject = 'Translogica-Abgleich: '.$total.' Prüff'.($total === 1 ? 'all' : 'älle').' (KW '.$now->format('W').'/'.$now->format('o').')';
            $html = $this->html($cases, $total, $completed);
            if ($send !== null) {
                $sender = ['mailbox_address' => 'test@example.test', 'display_name' => 'Test'];
                $ok = $send(implode(',', $recipients), $subject, $html, $sender);
            } else {
                $sender = (new TenantM365SenderAccess($this->pdo))->withToken($config['user_id'], $this->senderTenant(), $config['mailbox_id']);
                $ok = MailDeliveryService::text(implode(',', $recipients), $subject, $html, (string)$sender['mailbox_address'], (string)($sender['display_name'] ?: $sender['mailbox_address']), (string)($sender['reply_to_address'] ?? ''), '', '', true, $sender);
            }
            if (!$ok) {
                throw new RuntimeException('Versand wurde nicht bestätigt.');
            }
            return $this->finish($week, 'sent', count($recipients).' Empfänger, '.$total.' Prüffälle.', $state, $runId, ['recipients' => count($recipients)]);
        } catch (Throwable $e) {
            $final = $attempts >= self::MAX_ATTEMPTS;
            return $this->finish($week, $final ? 'failed_final' : 'failed', mb_substr($e->getMessage(), 0, 500), $state, $runId, ['attempts' => $attempts]);
        }
    }

    /** @return array<int,array{name:string,rows:list<array<string,mixed>>,total:int}> Prüffälle je Mandant */
    private function cases(int $runId): array
    {
        $stmt = $this->pdo->prepare("SELECT r.tenant_id, t.name AS tenant_name, r.tl_customer_no, r.payload_json FROM translogica_sync_run_rows r JOIN app_tenants t ON t.id = r.tenant_id WHERE r.run_id = ? AND r.category = 'review' ORDER BY r.tenant_id, r.sort_name, r.tl_customer_no");
        $stmt->execute([$runId]);
        $cases = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $tenant = (int)$row['tenant_id'];
            $cases[$tenant] ??= ['name' => (string)$row['tenant_name'], 'rows' => [], 'total' => 0];
            $cases[$tenant]['total']++;
            if (count($cases[$tenant]['rows']) < self::ROWS_PER_TENANT) {
                $payload = json_decode((string)$row['payload_json'], true) ?: [];
                $cases[$tenant]['rows'][] = ['tl_no' => (string)$row['tl_customer_no'], 'name' => (string)($payload['name'] ?? ''), 'reasons' => (array)($payload['reasons'] ?? [])];
            }
        }
        return $cases;
    }

    private function html(array $cases, int $total, array $run): string
    {
        $base = ApplicationUrlService::publicBase([]);
        $url = $base.self::PATH.'?category=review';
        $style = 'border-bottom:1px solid #e5e7eb;padding:6px 8px;text-align:left;vertical-align:top;';
        $html = '<p>Der Translogica-Abgleich vom '.e(date('d.m.Y H:i', strtotime((string)$run['finished_at']) ?: time())).' hat '.(int)$total.' Prüff'.($total === 1 ? 'all' : 'älle').' ergeben, die der tägliche Abgleich nicht automatisch lösen kann.</p>';
        foreach ($cases as $tenant) {
            $html .= '<h3 style="margin:18px 0 6px;">'.e($tenant['name']).' – '.(int)$tenant['total'].'</h3>';
            $html .= '<table role="presentation" cellpadding="0" cellspacing="0" style="border-collapse:collapse;width:100%;font-size:13px;"><tr><th style="'.$style.'">TL-Nr.</th><th style="'.$style.'">Unternehmen</th><th style="'.$style.'">Grund</th></tr>';
            foreach ($tenant['rows'] as $row) {
                $html .= '<tr><td style="'.$style.'">'.e($row['tl_no']).'</td><td style="'.$style.'">'.e($row['name']).'</td><td style="'.$style.'">'.implode('<br>', array_map(static fn($r): string => e((string)$r), $row['reasons'])).'</td></tr>';
            }
            $html .= '</table>';
            if ($tenant['total'] > count($tenant['rows'])) {
                $html .= '<p>… und '.((int)$tenant['total'] - count($tenant['rows'])).' weitere in WeConnect.</p>';
            }
        }
        $html .= '<p style="margin-top:18px;">'.e($url).'</p>';
        return \App\Views\SystemMailRenderer::withLinkButton($html, $url, 'Prüffälle in WeConnect öffnen', SystemMailTemplateService::primary());
    }

    private function finish(string $week, string $status, string $message, array $previous, int $runId = 0, array $extra = []): array
    {
        $state = ['week' => $week, 'status' => $status, 'message' => $message, 'run_id' => $runId, 'at' => date('Y-m-d H:i:s')] + $extra;
        if ($status !== 'sent' && isset($previous['last_sent_at'])) {
            $state['last_sent_at'] = $previous['last_sent_at'];
        }
        if ($status === 'sent') {
            $state['last_sent_at'] = $state['at'];
        }
        OfferSettingStore::save($this->pdo, self::STATE_KEY, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'json', 'Translogica-Wochenreport: Status', 'Letzter Versandstatus des Wochenreports.');
        return $state;
    }
}
