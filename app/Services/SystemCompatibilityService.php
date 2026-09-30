<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use App\Core\PhpRuntime;
use PDO;
use Throwable;

final class SystemCompatibilityService
{
    public function run(PDO $pdo): array
    {
        $root = dirname(__DIR__, 2);
        $checks = [];
        $add = static function (
            string $category,
            string $name,
            string $status,
            string $summary,
            string $details = ''
        ) use (&$checks): void {
            $checks[] = compact('category', 'name', 'status', 'summary', 'details');
        };

        foreach ([
            'Laufzeit'=>fn() => $this->checkRuntime($root, $add),
            'Composer'=>fn() => $this->checkComposer($root, $add),
            'Datenbank'=>fn() => $this->checkDatabase($pdo, $root, $add),
            'Dateisystem'=>fn() => $this->checkFilesystem($root, $add),
            'Backup'=>fn() => $this->checkBackupPrerequisites($root, $add),
            'Komponenten'=>fn() => $this->checkComponents($add),
            'Aktualität'=>fn() => $this->checkAvailableUpdates($pdo, $root, $add),
        ] as $category => $checkSection) {
            try {
                $checkSection();
            } catch (Throwable $e) {
                $add(
                    $category,
                    'Prüfgruppe',
                    'error',
                    'Prüfgruppe konnte nicht vollständig ausgeführt werden',
                    $e::class.': '.$e->getMessage()
                );
            }
        }

        $counts = ['ok'=>0, 'warning'=>0, 'error'=>0, 'info'=>0];
        foreach ($checks as $check) {
            $status = (string)($check['status'] ?? 'info');
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }

        return [
            'checked_at'=>date('Y-m-d H:i:s'),
            'php_version'=>PHP_VERSION,
            'sapi'=>PHP_SAPI,
            'checks'=>$checks,
            'counts'=>$counts,
            'overall'=>$counts['error'] > 0 ? 'error' : ($counts['warning'] > 0 ? 'warning' : 'ok'),
        ];
    }

    private function checkRuntime(string $root, callable $add): void
    {
        $composer = $this->jsonFile($root.'/composer.json');
        $phpConstraint = PhpRuntime::CONSTRAINT;
        $phpOk = PhpRuntime::supports(PHP_VERSION);
        $add(
            'Laufzeit',
            'PHP-Version',
            $phpOk ? 'ok' : 'error',
            PHP_VERSION.' · Anforderung '.$phpConstraint,
            $phpOk ? 'Die unterstützte Versionsreihe PHP 8.5.x ist installiert.' : 'Erforderlich ist eine stabile PHP-Version der Reihe 8.5.x. Andere Versionsreihen sind noch nicht freigegeben.'
        );

        $requiredExtensions = [];
        foreach ((array)($composer['require'] ?? []) as $package => $constraint) {
            if (str_starts_with((string)$package, 'ext-')) {
                $requiredExtensions[substr((string)$package, 4)] = (string)$constraint;
            }
        }
        $requiredExtensions['pdo_mysql'] = '*';
        foreach ($requiredExtensions as $extension => $constraint) {
            $loaded = extension_loaded($extension);
            $add(
                'Laufzeit',
                'PHP-Erweiterung '.$extension,
                $loaded ? 'ok' : 'error',
                $loaded ? 'geladen' : 'fehlt',
                'Anforderung: '.$constraint
            );
        }

        $optionalExtensions = [
            'gd'=>'Bild- und PDF-Verarbeitung',
            'curl'=>'HTTP- und Microsoft-Integrationen',
            'openssl'=>'Verschlüsselung und sichere Verbindungen',
            'fileinfo'=>'Sichere Dateityperkennung',
            'zip'=>'Office- und Archivdateien',
            'intl'=>'Internationale Formatierung',
            'opcache'=>'Produktionsleistung',
        ];
        foreach ($optionalExtensions as $extension => $purpose) {
            $loaded = $extension === 'opcache'
                ? extension_loaded('Zend OPcache')
                : extension_loaded($extension);
            $add('Laufzeit', 'Optionale Erweiterung '.$extension, $loaded ? 'ok' : 'warning', $loaded ? 'geladen' : 'nicht geladen', $purpose);
        }

        $memoryBytes = $this->iniBytes((string)ini_get('memory_limit'));
        $memoryOk = $memoryBytes < 0 || $memoryBytes >= 256 * 1024 * 1024;
        $add('Laufzeit', 'PHP memory_limit', $memoryOk ? 'ok' : 'warning', (string)ini_get('memory_limit'), 'Empfohlen: mindestens 256M für PDF-Erzeugung und Importe.');

        $uploadBytes = $this->iniBytes((string)ini_get('upload_max_filesize'));
        $uploadOk = $uploadBytes < 0 || $uploadBytes >= 12 * 1024 * 1024;
        $add('Laufzeit', 'Upload-Limit', $uploadOk ? 'ok' : 'warning', (string)ini_get('upload_max_filesize'), 'Mindestens 12M sind für die größten erlaubten Uploads erforderlich.');

        $appEnvironment = strtolower(trim((string)Env::get('APP_ENV', 'production')));
        $displayErrors = filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOL);
        $displayStatus = $appEnvironment === 'production' && $displayErrors ? 'warning' : 'ok';
        $add('Laufzeit', 'Fehleranzeige', $displayStatus, $displayErrors ? 'display_errors aktiv' : 'display_errors deaktiviert', 'APP_ENV: '.($appEnvironment !== '' ? $appEnvironment : 'nicht gesetzt'));

        $timezone = date_default_timezone_get();
        $expectedTimezone = trim((string)Env::get('APP_TIMEZONE', 'Europe/Vienna')) ?: 'Europe/Vienna';
        $add('Laufzeit', 'Zeitzone', $timezone === $expectedTimezone ? 'ok' : 'warning', $timezone, 'Erwartet: '.$expectedTimezone);
    }

    private function checkComposer(string $root, callable $add): void
    {
        $lock = $this->jsonFile($root.'/composer.lock');
        $installedPath = $root.'/vendor/composer/installed.php';
        if (!$lock || !is_file($installedPath)) {
            $add('Composer', 'Abhängigkeitsstatus', 'error', 'Composer-Dateien unvollständig', 'composer.lock und vendor/composer/installed.php müssen vorhanden sein.');
            return;
        }

        $installed = require $installedPath;
        $versions = is_array($installed['versions'] ?? null) ? $installed['versions'] : [];
        $packages = array_merge((array)($lock['packages'] ?? []), (array)($lock['packages-dev'] ?? []));
        $missing = [];
        $mismatched = [];
        foreach ($packages as $package) {
            $name = (string)($package['name'] ?? '');
            if ($name === '') { continue; }
            if (!isset($versions[$name])) {
                $missing[] = $name;
                continue;
            }
            $lockedVersion = ltrim((string)($package['version'] ?? ''), 'v');
            $installedVersion = ltrim((string)($versions[$name]['pretty_version'] ?? ''), 'v');
            if ($lockedVersion !== '' && $installedVersion !== '' && $lockedVersion !== $installedVersion) {
                $mismatched[] = $name.' (Lock '.$lockedVersion.', installiert '.$installedVersion.')';
            }
        }
        $packageStatus = $missing || $mismatched ? 'error' : 'ok';
        $packageDetails = [];
        if ($missing) { $packageDetails[] = 'Fehlend: '.implode(', ', $missing); }
        if ($mismatched) { $packageDetails[] = 'Abweichend: '.implode(', ', $mismatched); }
        $add('Composer', 'Installierte Pakete', $packageStatus, count($packages).' Pakete mit composer.lock verglichen', implode(' · ', $packageDetails));

        $importantPackages = [
            'endroid/qr-code'=>'QR-Code',
            'mpdf/mpdf'=>'PDF',
            'spomky-labs/otphp'=>'Zwei-Faktor-Authentifizierung',
        ];
        foreach ($importantPackages as $package => $component) {
            $version = (string)($versions[$package]['pretty_version'] ?? '');
            $add('Composer', $component.'-Paket', $version !== '' ? 'ok' : 'error', $version !== '' ? $package.' '.$version : $package.' fehlt');
        }

        $autoloadOk = is_file($root.'/vendor/autoload.php') && is_readable($root.'/vendor/autoload.php');
        $add('Composer', 'Autoloader', $autoloadOk ? 'ok' : 'error', $autoloadOk ? 'verfügbar' : 'fehlt', 'vendor/autoload.php');
    }

    private function checkDatabase(PDO $pdo, string $root, callable $add): void
    {
        try {
            $database = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
            $version = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
            $charset = (string)$pdo->query('SELECT @@character_set_connection')->fetchColumn();
            $collation = (string)$pdo->query('SELECT @@collation_connection')->fetchColumn();
            $add('Datenbank', 'Verbindung', 'ok', ($database !== '' ? $database : 'Datenbank').' · '.$version, 'Zeichensatz '.$charset.' · Kollation '.$collation);
        } catch (Throwable $e) {
            $add('Datenbank', 'Verbindung', 'error', 'Datenbankabfrage fehlgeschlagen', $e->getMessage());
            return;
        }

        try {
            $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) ?: [];
            $tableMap = array_fill_keys(array_map('strval', $tables), true);
            $requiredTables = [
                'users','roles','customers','customer_contacts','offers','offer_block_instances',
                'offer_contact_assignments','offer_settings','audit_logs',
            ];
            $missingTables = array_values(array_filter($requiredTables, static fn(string $table): bool => !isset($tableMap[$table])));
            $add(
                'Datenbank',
                'Kerntabellen',
                $missingTables ? 'error' : 'ok',
                $missingTables ? count($missingTables).' Kerntabellen fehlen' : count($requiredTables).' Kerntabellen vorhanden',
                $missingTables ? implode(', ', $missingTables) : ''
            );

            $schemaRequirements = [
                'customers' => [
                    'name_addition',
                    'street_addition',
                    'default_processor_contact_id',
                    'default_sales_contact_id',
                ],
                'offers' => [
                    'approval_mode',
                ],
                'offer_approvals' => [
                    'offer_id',
                    'approver_contact_id',
                    'status',
                ],
            ];
            $missingSchemaParts = [];
            foreach ($schemaRequirements as $table => $requiredColumns) {
                if (!isset($tableMap[$table])) {
                    $missingSchemaParts[] = $table.' (Tabelle)';
                    continue;
                }

                $columns = $pdo->query('SHOW COLUMNS FROM `'.str_replace('`', '``', $table).'`')->fetchAll(PDO::FETCH_COLUMN) ?: [];
                $columnMap = array_fill_keys(array_map('strval', $columns), true);
                foreach ($requiredColumns as $column) {
                    if (!isset($columnMap[$column])) {
                        $missingSchemaParts[] = $table.'.'.$column;
                    }
                }
            }
            $add(
                'Datenbank',
                'Schema-Kompatibilität',
                $missingSchemaParts ? 'error' : 'ok',
                $missingSchemaParts ? count($missingSchemaParts).' benötigte Schema-Elemente fehlen' : 'Benötigte Tabellen und Spalten vorhanden',
                $missingSchemaParts ? implode(', ', $missingSchemaParts) : 'Adresszusätze, Standard-Zuständigkeiten und Mehrfachfreigabe sind schema-seitig verfügbar.'
            );

            $migrationFiles = glob($root.'/_database/migrations/*.sql') ?: [];
            sort($migrationFiles, SORT_STRING);
            if (!isset($tableMap['schema_migrations'])) {
                $add(
                    'Datenbank',
                    'Migrationen',
                    'info',
                    'Historische Installation ohne Migrationsprotokoll',
                    'Kein verlässlicher Rückschluss auf offene Migrationen möglich. Maßgeblich ist die direkte Prüfung der benötigten Tabellen und Spalten.'
                );
            } else {
                $rows = $pdo->query('SELECT migration, checksum FROM schema_migrations')->fetchAll() ?: [];
                $applied = [];
                foreach ($rows as $row) { $applied[(string)$row['migration']] = (string)$row['checksum']; }
                $pending = [];
                $changed = [];
                $known = [];
                foreach ($migrationFiles as $path) {
                    $name = basename($path);
                    $known[$name] = true;
                    $checksum = hash_file('sha256', $path) ?: '';
                    if (!isset($applied[$name])) { $pending[] = $name; }
                    elseif ($checksum === '' || !hash_equals($applied[$name], $checksum)) { $changed[] = $name; }
                }
                $orphaned = array_values(array_diff(array_keys($applied), array_keys($known)));
                $status = $changed || $orphaned ? 'error' : ($pending ? 'warning' : 'ok');
                $details = [];
                if ($pending) { $details[] = 'Ausstehend: '.implode(', ', array_slice($pending, 0, 12)).(count($pending) > 12 ? ' …' : ''); }
                if ($changed) { $details[] = 'Nachträglich verändert: '.implode(', ', $changed); }
                if ($orphaned) { $details[] = 'Im Repository fehlend: '.implode(', ', $orphaned); }
                $add('Datenbank', 'Migrationen', $status, count($applied).' angewendet · '.count($pending).' ausstehend', implode(' · ', $details));
            }
        } catch (Throwable $e) {
            $add('Datenbank', 'Schema-Prüfung', 'error', 'Schema konnte nicht geprüft werden', $e->getMessage());
        }
    }

    private function checkFilesystem(string $root, callable $add): void
    {
        $paths = [
            ['Projekt-Storage', $root.'/storage', true],
            ['Anwendungs-Temp', $root.'/tmp', true],
            ['PHP-Temp', sys_get_temp_dir(), true],
            ['Migrationen', $root.'/_database/migrations', false],
            ['Öffentliche Assets', $root.'/public/assets', false],
        ];
        foreach ($paths as [$name, $path, $mustBeWritable]) {
            $exists = is_dir($path);
            $usable = $exists && ($mustBeWritable ? is_writable($path) : is_readable($path));
            $add(
                'Dateisystem',
                $name,
                $usable ? 'ok' : 'error',
                $usable ? ($mustBeWritable ? 'beschreibbar' : 'lesbar') : ($exists ? 'Berechtigung fehlt' : 'Verzeichnis fehlt'),
                $path
            );
        }

        $criticalFiles = [
            'Frontcontroller'=>$root.'/public/index.php',
            'Bootstrap'=>$root.'/app/bootstrap.php',
            'Routendefinition'=>$root.'/app/Http/routes.php',
            'Design-System'=>$root.'/public/assets/design-system/wc-design-system.css',
            'UIkit JavaScript'=>$root.'/public/vendor/uikit/uikit.min.js',
            'Editor.js'=>$root.'/public/vendor/editorjs/editorjs.umd.js',
        ];
        foreach ($criticalFiles as $name => $path) {
            $usable = is_file($path) && is_readable($path) && (int)filesize($path) > 0;
            $add('Dateisystem', $name, $usable ? 'ok' : 'error', $usable ? 'vorhanden und lesbar' : 'fehlt oder ist leer', $path);
        }

        $free = @disk_free_space($root);
        if (is_float($free) || is_int($free)) {
            $ok = $free >= 500 * 1024 * 1024;
            $add('Dateisystem', 'Freier Speicher', $ok ? 'ok' : 'warning', $this->formatBytes((float)$free), 'Empfohlen: mindestens 500 MB frei.');
        }
    }

    private function checkBackupPrerequisites(string $root, callable $add): void
    {
        $configPath = getenv('WECONNECT_BACKUP_CONFIG') ?: $root.'/.backup.env';
        $config = $this->envFile($configPath);
        $configAvailable = is_file($configPath) && is_readable($configPath);
        $add(
            'Backup',
            'Backup-Konfiguration',
            $configAvailable ? 'ok' : 'warning',
            $configAvailable ? 'vorhanden und lesbar' : 'noch nicht eingerichtet',
            $configPath
        );

        $scriptPath = trim((string)($config['BACKUP_SCRIPT'] ?? '')) ?: $root.'/tools/backup-to-onedrive.sh';
        $scriptPath = $this->hostPathForCheck($scriptPath, $root);
        $scriptReadable = is_file($scriptPath) && is_readable($scriptPath) && (int)filesize($scriptPath) > 0;
        $add(
            'Backup',
            'Backup-Skript',
            $scriptReadable ? 'ok' : 'error',
            $scriptReadable ? 'vorhanden und lesbar' : 'fehlt oder ist nicht lesbar',
            $scriptPath.($scriptReadable && !is_executable($scriptPath) ? ' · Aufruf über /bin/bash erforderlich, da das Ausführungsrecht fehlt.' : '')
        );

        $commands = [
            'Bash'=>[$this->hostPathForCheck($this->configuredCommand($config, 'BASH_BIN'), $root), ['bash']],
            'MariaDB/MySQL-Dump'=>[$this->hostPathForCheck($this->configuredCommand($config, 'MYSQL_DUMP_BIN'), $root), ['mariadb-dump', 'mysqldump']],
            'OneDrive-Übertragung'=>[$this->hostPathForCheck($this->configuredCommand($config, 'RCLONE_BIN'), $root), ['rclone']],
            'SHA-256-Prüfsummen'=>[$this->hostPathForCheck($this->configuredCommand($config, 'SHA256_BIN'), $root), ['sha256sum', 'shasum']],
        ];
        foreach ($commands as $label => [$configured, $fallbacks]) {
            $path = $this->findExecutable($configured !== '' ? [$configured] : $fallbacks);
            $add(
                'Backup',
                $label,
                $path !== '' ? 'ok' : 'error',
                $path !== '' ? 'verfügbar' : 'fehlt',
                $path !== '' ? $path : 'Gesucht: '.implode(', ', $configured !== '' ? [$configured] : $fallbacks)
            );
        }

        $remote = trim((string)($config['RCLONE_REMOTE'] ?? 'onedrive')) ?: 'onedrive';
        $rcloneConfigPath = trim((string)($config['RCLONE_CONFIG_FILE'] ?? ''));
        $rcloneConfigPath = $this->hostPathForCheck($rcloneConfigPath, $root);
        if ($rcloneConfigPath === '') {
            $add('Backup', 'rclone-Konfiguration', 'warning', 'Pfad nicht festgelegt', 'RCLONE_CONFIG_FILE sollte auf eine geschützte Datei außerhalb von httpdocs zeigen.');
        } else {
            $rcloneConfigReadable = is_file($rcloneConfigPath) && is_readable($rcloneConfigPath);
            $remoteConfigured = false;
            if ($rcloneConfigReadable) {
                $rcloneConfig = @parse_ini_file($rcloneConfigPath, true, INI_SCANNER_RAW);
                $remoteConfigured = is_array($rcloneConfig) && isset($rcloneConfig[$remote]);
            }
            $add(
                'Backup',
                'rclone-Konfiguration',
                $rcloneConfigReadable && $remoteConfigured ? 'ok' : 'error',
                !$rcloneConfigReadable ? 'fehlt oder ist nicht lesbar' : ($remoteConfigured ? 'OneDrive-Remote vorhanden' : 'Remote fehlt'),
                $rcloneConfigPath.' · erwartet: ['.$remote.']'
            );
        }

        $reportUrl = trim((string)($config['BACKUP_REPORT_URL'] ?? ''));
        $reportUrlValid = str_starts_with($reportUrl, 'https://') && filter_var($reportUrl, FILTER_VALIDATE_URL) !== false;
        $appKeyConfigured = trim((string)Env::get('APP_KEY', '')) !== '';
        $add(
            'Backup',
            'E-Mail-Reporting',
            $reportUrlValid && $appKeyConfigured ? 'ok' : 'error',
            $reportUrlValid && $appKeyConfigured ? 'für jeden Backup-Lauf eingerichtet' : 'nicht vollständig eingerichtet',
            'Empfänger: weconnect@wenzel-logistics.com · HTTPS-Endpunkt: '.($reportUrlValid ? 'gültig' : 'fehlt/ungültig').' · APP_KEY: '.($appKeyConfigured ? 'gesetzt' : 'fehlt')
        );

        $zip = $this->findExecutable(
            ($configured = $this->hostPathForCheck($this->configuredCommand($config, 'ZIP_BIN'), $root)) !== '' ? [$configured] : ['zip']
        );
        $unzip = $this->findExecutable(['unzip']);
        $add(
            'Backup',
            'ZIP-Archive',
            $zip !== '' && $unzip !== '' ? 'ok' : 'error',
            $zip !== '' && $unzip !== '' ? 'verfügbar, unverschlüsselt konfiguriert' : 'ZIP-Werkzeuge fehlen',
            'Die Archive werden bewusst ohne zusätzliches ZIP-Passwort erstellt.'
        );

        $databaseKeys = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME'];
        $missingDatabaseKeys = array_values(array_filter(
            $databaseKeys,
            static fn(string $key): bool => trim((string)Env::get($key, '')) === ''
        ));
        $add(
            'Backup',
            'Datenbank-Konfiguration',
            $missingDatabaseKeys ? 'error' : 'ok',
            $missingDatabaseKeys ? 'unvollständig' : 'vollständig',
            $missingDatabaseKeys ? 'Fehlend: '.implode(', ', $missingDatabaseKeys) : 'Zugangsdaten sind gesetzt; Werte werden nicht ausgegeben.'
        );

        $workDir = $this->hostPathForCheck(trim((string)($config['BACKUP_WORK_DIR'] ?? '/var/tmp/weconnect-backup')), $root);
        $writableBase = $this->nearestExistingDirectory($workDir);
        $workReady = str_starts_with($workDir, DIRECTORY_SEPARATOR)
            && $writableBase !== ''
            && is_writable($writableBase)
            && !$this->pathInside($workDir, $root);
        $add(
            'Backup',
            'Arbeitsverzeichnis',
            $workReady ? 'ok' : 'error',
            $workReady ? 'anlegbar und außerhalb des Webprojekts' : 'nicht sicher nutzbar',
            $workDir.($writableBase !== '' ? ' · nächster vorhandener Pfad: '.$writableBase : '')
        );

        $free = $writableBase !== '' ? @disk_free_space($writableBase) : false;
        if (is_float($free) || is_int($free)) {
            $minimum = 1024 * 1024 * 1024;
            $add(
                'Backup',
                'Freier Backup-Speicher',
                $free >= $minimum ? 'ok' : 'warning',
                $this->formatBytes((float)$free),
                'Empfohlen: mindestens 1 GB frei für Datei-ZIP und Datenbank-Dump.'
            );
        }

        $disabledFunctions = array_filter(array_map('trim', explode(',', (string)ini_get('disable_functions'))));
        $processFunctions = ['proc_open', 'exec', 'shell_exec'];
        $availableProcessFunctions = array_values(array_filter(
            $processFunctions,
            static fn(string $function): bool => function_exists($function) && !in_array($function, $disabledFunctions, true)
        ));
        $add(
            'Backup',
            'PHP-Prozessfunktionen',
            'info',
            $availableProcessFunctions ? 'teilweise verfügbar' : 'für Web-PHP gesperrt',
            ($availableProcessFunctions ? implode(', ', $availableProcessFunctions) : 'keine').' · Für einen Hosting-Cronjob, der Bash direkt startet, nicht erforderlich.'
        );

        $target = trim((string)($config['RCLONE_BASE_PATH'] ?? 'WeConnect-Backup')) ?: 'WeConnect-Backup';
        $add(
            'Backup',
            'OneDrive-Ziel',
            'info',
            $remote.':'.$target,
            'Die Anmeldung des rclone-Remotes wird erst beim manuellen Testlauf beziehungsweise Cronjob geprüft.'
        );
    }

    private function envFile(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) { return []; }
        $values = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) { continue; }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) { continue; }
            $values[$key] = trim(trim($value), "\"'");
        }
        return $values;
    }

    private function configuredCommand(array $config, string $key): string
    {
        return trim((string)($config[$key] ?? ''));
    }

    private function hostPathForCheck(string $path, string $root): string
    {
        if ($path === '') { return ''; }
        $subscriptionRoot = dirname($root);
        foreach (['/httpdocs', '/private'] as $jailedRoot) {
            if ($path === $jailedRoot || str_starts_with($path, $jailedRoot.'/')) {
                return $subscriptionRoot.$path;
            }
        }
        return $path;
    }

    private function findExecutable(array $commands): string
    {
        $searchPaths = array_values(array_unique(array_filter(array_merge(
            explode(PATH_SEPARATOR, (string)getenv('PATH')),
            ['/usr/local/bin', '/usr/bin', '/bin', '/usr/local/sbin', '/usr/sbin', '/sbin']
        ))));
        foreach ($commands as $command) {
            $command = trim((string)$command);
            if ($command === '') { continue; }
            $candidates = [];
            if (str_contains($command, DIRECTORY_SEPARATOR)) {
                $candidates[] = $command;
            } else {
                $candidates[] = $command;
                foreach ($searchPaths as $directory) {
                    $candidates[] = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$command;
                }
            }
            foreach (array_unique($candidates) as $candidate) {
                if (is_file($candidate) && is_executable($candidate)) { return realpath($candidate) ?: $candidate; }
                if ($this->processStarts($candidate)) { return $candidate.' (durch Prozessprobe bestätigt)'; }
            }
        }
        return '';
    }

    private function processStarts(string $command): bool
    {
        $disabledFunctions = array_filter(array_map('trim', explode(',', (string)ini_get('disable_functions'))));
        if (!function_exists('proc_open') || in_array('proc_open', $disabledFunctions, true)) { return false; }
        $descriptors = [
            0=>['pipe', 'r'],
            1=>['pipe', 'w'],
            2=>['pipe', 'w'],
        ];
        $pipes = [];
        try {
            $process = @proc_open([$command, '--version'], $descriptors, $pipes, null, null, ['bypass_shell'=>true]);
            if (!is_resource($process)) { return false; }
            fclose($pipes[0]);
            stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function nearestExistingDirectory(string $path): string
    {
        $candidate = $path;
        while ($candidate !== '' && $candidate !== dirname($candidate)) {
            if (is_dir($candidate)) { return realpath($candidate) ?: $candidate; }
            $candidate = dirname($candidate);
        }
        return is_dir($candidate) ? (realpath($candidate) ?: $candidate) : '';
    }

    private function pathInside(string $child, string $parent): bool
    {
        $separator = DIRECTORY_SEPARATOR;
        $child = rtrim($child, $separator).$separator;
        $parent = rtrim($parent, $separator).$separator;
        return str_starts_with($child, $parent);
    }

    private function checkComponents(callable $add): void
    {
        $classes = [
            'App\\Core\\Database'=>'Anwendungskern',
            'App\\Auth\\Auth'=>'Authentifizierung',
            'App\\Database\\MigrationRunner'=>'Migrationsverwaltung',
            'App\\Services\\OfferMailSendService'=>'Mailversand',
            'App\\Services\\CustomerDocumentService'=>'Kundendokumente',
            'App\\Services\\RevenueReportingService'=>'Umsatzmodul',
            'Mpdf\\Mpdf'=>'PDF-Komponente',
            'Endroid\\QrCode\\Writer\\SvgWriter'=>'QR-Code-Komponente',
            'OTPHP\\TOTP'=>'Zwei-Faktor-Komponente',
        ];
        foreach ($classes as $class => $label) {
            $loaded = class_exists($class);
            $add('Komponenten', $label, $loaded ? 'ok' : 'error', $loaded ? 'ladbar' : 'Klasse fehlt', $class);
        }

        try {
            $qrCode = new \Endroid\QrCode\QrCode(data: 'compatibility-check', size: 96, margin: 4);
            $svg = (new \Endroid\QrCode\Writer\SvgWriter())->write($qrCode)->getString();
            $add('Komponenten', 'QR-Code-Funktionstest', str_contains($svg, '<svg') ? 'ok' : 'error', str_contains($svg, '<svg') ? 'SVG erfolgreich erzeugt' : 'Ungültige SVG-Ausgabe');
        } catch (Throwable $e) {
            $add('Komponenten', 'QR-Code-Funktionstest', 'error', 'QR-Code-Erzeugung fehlgeschlagen', $e->getMessage());
        }

        $pdfRequirements = [
            'mPDF-Klasse'=>class_exists(\Mpdf\Mpdf::class),
            'mbstring'=>extension_loaded('mbstring'),
            'DOM'=>extension_loaded('dom'),
            'PHP-Temp beschreibbar'=>is_dir(sys_get_temp_dir()) && is_writable(sys_get_temp_dir()),
        ];
        $missingPdfRequirements = array_keys(array_filter($pdfRequirements, static fn(bool $available): bool => !$available));
        $add(
            'Komponenten',
            'PDF-Kompatibilität',
            $missingPdfRequirements ? 'error' : 'ok',
            $missingPdfRequirements ? 'PDF-Voraussetzungen fehlen' : 'mPDF-Voraussetzungen vollständig',
            $missingPdfRequirements ? implode(', ', $missingPdfRequirements) : 'Der Prüfbericht erzeugt bewusst kein vollständiges PDF und bleibt dadurch speicherschonend.'
        );

        try {
            $document = new \DOMDocument();
            $valid = $document->loadHTML('<!doctype html><html><body>OK</body></html>');
            $add('Komponenten', 'HTML-/DOM-Verarbeitung', $valid ? 'ok' : 'error', $valid ? 'DOM-Verarbeitung funktioniert' : 'DOM-Verarbeitung fehlgeschlagen');
        } catch (Throwable $e) {
            $add('Komponenten', 'HTML-/DOM-Verarbeitung', 'error', 'DOM-Verarbeitung fehlgeschlagen', $e->getMessage());
        }
    }

    private function checkAvailableUpdates(PDO $pdo, string $root, callable $add): void
    {
        if (!extension_loaded('curl')) {
            $add('Aktualität', 'Online-Prüfung', 'info', 'Nicht verfügbar', 'Die PHP-Erweiterung curl wird für die Abfrage der offiziellen Release-Quellen benötigt.');
            return;
        }

        $packages = [
            'endroid/qr-code'=>'QR-Code',
            'mpdf/mpdf'=>'PDF',
            'spomky-labs/otphp'=>'Zwei-Faktor-Authentifizierung',
        ];
        $urls = [
            'php'=>'https://www.php.net/releases/index.php?json&version=8&max=100',
        ];
        foreach ($packages as $package => $label) {
            $urls['package:'.$package] = 'https://repo.packagist.org/p2/'.$package.'.json';
        }

        $databaseVersion = '';
        try {
            $databaseVersion = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
        } catch (Throwable) {
            // Die Datenbankverbindung wird bereits in der Schema-Prüfung bewertet.
        }
        $isMariaDb = stripos($databaseVersion, 'mariadb') !== false;
        if ($isMariaDb) {
            $urls['mariadb-lines'] = 'https://downloads.mariadb.org/rest-api/mariadb/';
        }

        $responses = $this->fetchJsonBatch($urls);
        $phpReleases = array_keys((array)($responses['php'] ?? []));
        $latestPhp = $this->latestStableVersion($phpReleases);
        if ($latestPhp === '') {
            $add('Aktualität', 'PHP', 'info', 'Online-Stand nicht ermittelbar', 'Installiert: '.PHP_VERSION.' · Quelle: php.net');
        } else {
            $updateAvailable = version_compare($latestPhp, PHP_VERSION, '>');
            $add(
                'Aktualität',
                'PHP',
                $updateAvailable ? 'info' : 'ok',
                $updateAvailable ? 'Neuere stabile Version verfügbar' : 'Aktueller stabiler Stand',
                'Installiert: '.PHP_VERSION.' · Verfügbar: '.$latestPhp.' · Quelle: php.net'
            );
        }

        $installedPath = $root.'/vendor/composer/installed.php';
        $installed = is_file($installedPath) ? require $installedPath : [];
        $installedVersions = is_array($installed['versions'] ?? null) ? $installed['versions'] : [];
        foreach ($packages as $package => $label) {
            $installedVersion = ltrim((string)($installedVersions[$package]['pretty_version'] ?? ''), 'v');
            $metadata = (array)($responses['package:'.$package] ?? []);
            $availableVersions = array_column((array)($metadata['packages'][$package] ?? []), 'version');
            $latestVersion = $this->latestStableVersion(array_map('strval', $availableVersions));
            if ($installedVersion === '' || $latestVersion === '') {
                $add(
                    'Aktualität',
                    $label,
                    'info',
                    'Online-Stand nicht vollständig ermittelbar',
                    'Installiert: '.($installedVersion !== '' ? $installedVersion : 'unbekannt').' · Quelle: Packagist'
                );
                continue;
            }

            $updateAvailable = version_compare($latestVersion, $installedVersion, '>');
            $add(
                'Aktualität',
                $label,
                $updateAvailable ? 'info' : 'ok',
                $updateAvailable ? 'Neuere stabile Version verfügbar' : 'Aktueller stabiler Stand',
                'Installiert: '.$installedVersion.' · Verfügbar: '.$latestVersion.' · Paket: '.$package
            );
        }

        if ($databaseVersion === '') {
            $add('Aktualität', 'Datenbank', 'info', 'Version nicht ermittelbar', 'Die Online-Prüfung der Datenbankversion wurde übersprungen.');
            return;
        }
        if (!$isMariaDb) {
            $add(
                'Aktualität',
                'Datenbank',
                'info',
                'Automatischer Versionsvergleich nicht verfügbar',
                'Installiert: '.$databaseVersion.' · Für MySQL wird wegen der getrennten LTS- und Innovation-Reihen kein pauschales Upgrade empfohlen.'
            );
            return;
        }

        preg_match('/\d+\.\d+\.\d+/', $databaseVersion, $installedMatch);
        $installedMariaDb = (string)($installedMatch[0] ?? '');
        $installedLine = preg_match('/^(\d+\.\d+)\./', $installedMariaDb, $lineMatch) ? (string)$lineMatch[1] : '';
        $majorReleases = (array)(($responses['mariadb-lines']['major_releases'] ?? null) ?: []);
        $stableLines = [];
        foreach ($majorReleases as $release) {
            if (strcasecmp((string)($release['release_status'] ?? ''), 'Stable') === 0) {
                $stableLines[] = (string)($release['release_id'] ?? '');
            }
        }
        $latestStableLine = $this->latestStableVersion($stableLines);
        $releaseUrls = [];
        if ($installedLine !== '') {
            $releaseUrls['installed-line'] = 'https://downloads.mariadb.org/rest-api/mariadb/'.$installedLine.'/latest/';
        }
        if ($latestStableLine !== '' && $latestStableLine !== $installedLine) {
            $releaseUrls['latest-line'] = 'https://downloads.mariadb.org/rest-api/mariadb/'.$latestStableLine.'/latest/';
        }
        $releaseResponses = $this->fetchJsonBatch($releaseUrls);
        $latestInstalledLine = $this->latestMariaDbPointRelease((array)($releaseResponses['installed-line'] ?? []));
        $latestMainline = $latestStableLine === $installedLine
            ? $latestInstalledLine
            : $this->latestMariaDbPointRelease((array)($releaseResponses['latest-line'] ?? []));
        $latestMariaDb = $latestMainline !== '' ? $latestMainline : $latestStableLine;

        if ($installedMariaDb === '' || $latestMariaDb === '') {
            $add('Aktualität', 'MariaDB', 'info', 'Online-Stand nicht vollständig ermittelbar', 'Installiert: '.$databaseVersion.' · Quelle: MariaDB Foundation');
            return;
        }

        $updateAvailable = version_compare($latestMariaDb, $installedMariaDb, '>');
        $details = 'Installiert: '.$installedMariaDb;
        if ($latestInstalledLine !== '') {
            $details .= ' · Aktuell in Reihe '.$installedLine.': '.$latestInstalledLine;
        }
        $details .= ' · Neueste stabile Reihe: '.$latestMariaDb.' · Quelle: MariaDB Foundation';
        $add(
            'Aktualität',
            'MariaDB',
            $updateAvailable ? 'info' : 'ok',
            $updateAvailable ? 'Neuere stabile Version verfügbar' : 'Aktueller stabiler Stand',
            $details
        );
    }

    private function fetchJsonBatch(array $urls): array
    {
        if (!$urls || !extension_loaded('curl')) { return []; }

        $multiHandle = curl_multi_init();
        $handles = [];
        foreach ($urls as $key => $url) {
            $handle = curl_init((string)$url);
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER=>true,
                CURLOPT_FOLLOWLOCATION=>true,
                CURLOPT_CONNECTTIMEOUT=>2,
                CURLOPT_TIMEOUT=>5,
                CURLOPT_MAXREDIRS=>3,
                CURLOPT_USERAGENT=>'Wenzel-WeConnect-Compatibility-Check/1.0',
                CURLOPT_HTTPHEADER=>['Accept: application/json'],
            ]);
            curl_multi_add_handle($multiHandle, $handle);
            $handles[(string)$key] = $handle;
        }

        do {
            $status = curl_multi_exec($multiHandle, $running);
            if ($running > 0) {
                $selected = curl_multi_select($multiHandle, 0.5);
                if ($selected === -1) { usleep(10000); }
            }
        } while ($running > 0 && $status === CURLM_OK);

        $responses = [];
        foreach ($handles as $key => $handle) {
            $body = curl_multi_getcontent($handle);
            $httpStatus = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            if ($httpStatus >= 200 && $httpStatus < 300 && is_string($body)) {
                $decoded = json_decode($body, true);
                if (is_array($decoded)) {
                    $responses[$key] = $decoded;
                }
            }
            curl_multi_remove_handle($multiHandle, $handle);
        }
        curl_multi_close($multiHandle);

        return $responses;
    }

    private function latestStableVersion(array $versions): string
    {
        $stable = [];
        foreach ($versions as $version) {
            $normalized = ltrim(trim((string)$version), 'v');
            if (preg_match('/^\d+\.\d+(?:\.\d+){0,2}$/', $normalized)) {
                $stable[] = $normalized;
            }
        }
        usort($stable, 'version_compare');
        return $stable ? (string)end($stable) : '';
    }

    private function latestMariaDbPointRelease(array $response): string
    {
        $releases = (array)($response['releases'] ?? []);
        return $this->latestStableVersion(array_keys($releases));
    }

    private function jsonFile(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) { return []; }
        $decoded = json_decode((string)file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') { return -1; }
        $number = (float)$value;
        return (int)round($number * match (strtolower(substr($value, -1))) {
            'g'=>1024 ** 3,
            'm'=>1024 ** 2,
            'k'=>1024,
            default=>1,
        });
    }

    private function formatBytes(float $bytes): string
    {
        $units = ['B','KB','MB','GB','TB'];
        $index = 0;
        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes /= 1024;
            $index++;
        }
        return number_format($bytes, $index > 1 ? 1 : 0, ',', '.').' '.$units[$index];
    }
}
