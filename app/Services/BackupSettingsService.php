<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class BackupSettingsService
{
    private const DEFAULTS = [
        'RCLONE_REMOTE'=>'Onedrive',
        'RCLONE_BASE_PATH'=>'WeConnect-Backup',
        'BACKUP_TIMEZONE'=>'CET-1CEST,M3.5.0,M10.5.0/3',
        'BACKUP_REPORT_URL'=>'https://weconnect.wenzel-logistics.com/cron/backup-report',
        'DAILY_RETENTION_DAYS'=>'14',
        'WEEKLY_RETENTION_DAYS'=>'56',
        'MONTHLY_RETENTION_DAYS'=>'370',
        'YEARLY_RETENTION_DAYS'=>'3650',
        'DB_EXCLUDED_TABLES'=>'change_logs,audit_logs',
        'KEEP_LOCAL_AFTER_UPLOAD'=>'false',
    ];

    public function __construct(private readonly string $projectRoot)
    {
    }

    /** @return array<string,string> */
    public function load(): array
    {
        $path = $this->configPath();
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Die Backup-Konfiguration ist nicht vorhanden oder nicht lesbar.');
        }
        $values = self::DEFAULTS;
        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (!preg_match('/^\s*([A-Z][A-Z0-9_]*)\s*=\s*(.*)$/', $line, $matches)) {
                continue;
            }
            $value = trim((string)$matches[2]);
            if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
                $value = substr($value, 1, -1);
            }
            $values[(string)$matches[1]] = $value;
        }
        return $values;
    }

    /** @return array{before:array<string,string>,after:array<string,string>,changed:list<string>} */
    public function save(array $input): array
    {
        $path = $this->configPath();
        if (is_link($path) || !is_file($path) || !is_readable($path) || !is_writable($path)) {
            throw new RuntimeException('Die Backup-Konfiguration kann vom Webprozess nicht sicher geschrieben werden.');
        }

        $before = $this->load();
        $after = $this->validate($input);
        $updates = array_intersect_key($after, self::DEFAULTS);
        $lines = file($path, FILE_IGNORE_NEW_LINES) ?: [];
        $written = [];
        $output = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*([A-Z][A-Z0-9_]*)\s*=/', $line, $matches) && array_key_exists((string)$matches[1], $updates)) {
                $key = (string)$matches[1];
                if (isset($written[$key])) {
                    continue;
                }
                $output[] = $key.'='.$updates[$key];
                $written[$key] = true;
                continue;
            }
            $output[] = $line;
        }
        foreach ($updates as $key => $value) {
            if (!isset($written[$key])) {
                $output[] = $key.'='.$value;
            }
        }

        $contents = rtrim(implode("\n", $output))."\n";
        $temporary = dirname($path).'/.backup.env.'.bin2hex(random_bytes(8)).'.tmp';
        try {
            if (file_put_contents($temporary, $contents, LOCK_EX) !== strlen($contents)) {
                throw new RuntimeException('Die neue Backup-Konfiguration konnte nicht vollständig geschrieben werden.');
            }
            @chmod($temporary, 0600);
            if (!rename($temporary, $path)) {
                throw new RuntimeException('Die Backup-Konfiguration konnte nicht atomar ersetzt werden.');
            }
            @chmod($path, 0600);
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }

        $changed = [];
        foreach ($updates as $key => $value) {
            if (($before[$key] ?? '') !== $value) {
                $changed[] = $key;
            }
        }
        return ['before'=>$before, 'after'=>$this->load(), 'changed'=>$changed];
    }

    /** @return array{mode:?string,secure:bool} */
    public function configPermissions(): array
    {
        $path = $this->configPath();
        clearstatcache(true, $path);
        $permissions = !is_link($path) && is_file($path) ? @fileperms($path) : false;
        $mode = $permissions === false ? null : ($permissions & 07777);
        return ['mode'=>$mode === null ? null : sprintf('%03o', $mode), 'secure'=>$mode === 0600];
    }

    public function configPath(): string
    {
        return rtrim($this->projectRoot, '/').'/.backup.env';
    }

    /** @return array<string,string> */
    private function validate(array $input): array
    {
        $remote = trim((string)($input['RCLONE_REMOTE'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $remote)) {
            throw new RuntimeException('Der rclone-Remote-Name darf nur Buchstaben, Zahlen, Unterstrich und Bindestrich enthalten.');
        }

        $basePath = trim((string)($input['RCLONE_BASE_PATH'] ?? ''), " \t\n\r\0\x0B/");
        if ($basePath === '' || strlen($basePath) > 200 || str_contains($basePath, '..') || !preg_match('/^[A-Za-z0-9._\/-]+$/', $basePath)) {
            throw new RuntimeException('Der OneDrive-Basispfad ist ungültig.');
        }

        $timezone = trim((string)($input['BACKUP_TIMEZONE'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_+.,\/-]{1,100}$/', $timezone)) {
            throw new RuntimeException('Die Backup-Zeitzone ist ungültig.');
        }

        $reportUrl = trim((string)($input['BACKUP_REPORT_URL'] ?? ''));
        $urlParts = parse_url($reportUrl);
        if (filter_var($reportUrl, FILTER_VALIDATE_URL) === false
            || strtolower((string)($urlParts['scheme'] ?? '')) !== 'https'
            || !empty($urlParts['user']) || !empty($urlParts['pass'])
            || isset($urlParts['query']) || isset($urlParts['fragment'])) {
            throw new RuntimeException('Der Reporting-Endpunkt muss eine HTTPS-Adresse ohne Zugangsdaten oder Queryparameter sein.');
        }

        $retention = [];
        foreach ([
            'DAILY_RETENTION_DAYS'=>[1,365],
            'WEEKLY_RETENTION_DAYS'=>[7,730],
            'MONTHLY_RETENTION_DAYS'=>[30,3650],
            'YEARLY_RETENTION_DAYS'=>[365,7300],
        ] as $key => [$minimum, $maximum]) {
            $raw = trim((string)($input[$key] ?? ''));
            if (!ctype_digit($raw) || (int)$raw < $minimum || (int)$raw > $maximum) {
                throw new RuntimeException($key.' muss zwischen '.$minimum.' und '.$maximum.' Tagen liegen.');
            }
            $retention[$key] = (int)$raw;
        }
        if (!($retention['DAILY_RETENTION_DAYS'] <= $retention['WEEKLY_RETENTION_DAYS']
            && $retention['WEEKLY_RETENTION_DAYS'] <= $retention['MONTHLY_RETENTION_DAYS']
            && $retention['MONTHLY_RETENTION_DAYS'] <= $retention['YEARLY_RETENTION_DAYS'])) {
            throw new RuntimeException('Die Aufbewahrung muss von täglich über wöchentlich und monatlich bis jährlich ansteigen.');
        }

        $excluded = trim((string)($input['DB_EXCLUDED_TABLES'] ?? ''));
        $tables = [];
        foreach (explode(',', $excluded) as $table) {
            $table = trim($table);
            if ($table === '') {
                continue;
            }
            if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                throw new RuntimeException('Die Liste ausgeschlossener Tabellen enthält einen ungültigen Namen.');
            }
            $tables[$table] = true;
        }

        return [
            'RCLONE_REMOTE'=>$remote,
            'RCLONE_BASE_PATH'=>$basePath,
            'BACKUP_TIMEZONE'=>$timezone,
            'BACKUP_REPORT_URL'=>$reportUrl,
            'DAILY_RETENTION_DAYS'=>(string)$retention['DAILY_RETENTION_DAYS'],
            'WEEKLY_RETENTION_DAYS'=>(string)$retention['WEEKLY_RETENTION_DAYS'],
            'MONTHLY_RETENTION_DAYS'=>(string)$retention['MONTHLY_RETENTION_DAYS'],
            'YEARLY_RETENTION_DAYS'=>(string)$retention['YEARLY_RETENTION_DAYS'],
            'DB_EXCLUDED_TABLES'=>implode(',', array_keys($tables)),
            'KEEP_LOCAL_AFTER_UPLOAD'=>!empty($input['KEEP_LOCAL_AFTER_UPLOAD']) ? 'true' : 'false',
        ];
    }
}
