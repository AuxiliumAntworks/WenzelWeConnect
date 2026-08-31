<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\PublicRequestTransitTimeService;
use App\Services\TrustedNetworkService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    http_response_code(404); exit;
    /* deaktiviert */
    require_login(); Auth::requirePermission('settings.view');
    $address0ImportDirectoryCandidates = [
        dirname(__DIR__, 3) . '/import/import_adressen',
        dirname(__DIR__, 3) . '/root/import/import_adressen',
        dirname(__DIR__, 4) . '/root/import/import_adressen',
        '/root/import/import_adressen',
    ];
    $address0ImportDirectory = '';
    foreach ($address0ImportDirectoryCandidates as $candidateDirectory) {
        $resolvedDirectory = realpath($candidateDirectory);
        if ($resolvedDirectory && is_dir($resolvedDirectory) && is_readable($resolvedDirectory)) {
            $address0ImportDirectory = $resolvedDirectory;
            break;
        }
    }
    if ($address0ImportDirectory === '') {
        $preferredImportDirectory = $address0ImportDirectoryCandidates[0];
        if (!is_dir($preferredImportDirectory)) {
            @mkdir($preferredImportDirectory, 0775, true);
        }
        $resolvedDirectory = realpath($preferredImportDirectory);
        if ($resolvedDirectory && is_dir($resolvedDirectory) && is_readable($resolvedDirectory)) {
            $address0ImportDirectory = $resolvedDirectory;
        }
    }
    $address0ServerFiles = [];
    if ($address0ImportDirectory !== '') {
        foreach (scandir($address0ImportDirectory) ?: [] as $fileName) {
            if ($fileName === '.' || $fileName === '..' || !preg_match('/\.sql$/i', $fileName)) { continue; }
            $filePath = realpath($address0ImportDirectory . DIRECTORY_SEPARATOR . $fileName);
            if (!$filePath || !is_file($filePath) || !is_readable($filePath)) { continue; }
            $address0ServerFiles[] = [
                'name' => $fileName,
                'path' => $filePath,
                'size' => (int)(filesize($filePath) ?: 0),
                'mtime' => (int)(filemtime($filePath) ?: 0),
            ];
        }
        usort($address0ServerFiles, static fn(array $a, array $b): int => ($b['mtime'] <=> $a['mtime']) ?: strnatcasecmp((string)$a['name'], (string)$b['name']));
    }
    $address0ServerFilesByName = [];
    foreach ($address0ServerFiles as $serverFile) { $address0ServerFilesByName[(string)$serverFile['name']] = $serverFile; }
    $shippingnetServerFiles = [];
    if ($address0ImportDirectory !== '') {
        foreach (scandir($address0ImportDirectory) ?: [] as $fileName) {
            if ($fileName === '.' || $fileName === '..' || !preg_match('/\.(xlsx|xlsm)$/i', $fileName)) { continue; }
            $filePath = realpath($address0ImportDirectory . DIRECTORY_SEPARATOR . $fileName);
            if (!$filePath || !is_file($filePath) || !is_readable($filePath)) { continue; }
            $shippingnetServerFiles[] = [
                'name' => $fileName,
                'path' => $filePath,
                'size' => (int)(filesize($filePath) ?: 0),
                'mtime' => (int)(filemtime($filePath) ?: 0),
            ];
        }
        usort($shippingnetServerFiles, static fn(array $a, array $b): int => ($b['mtime'] <=> $a['mtime']) ?: strnatcasecmp((string)$a['name'], (string)$b['name']));
    }
    $shippingnetServerFilesByName = [];
    foreach ($shippingnetServerFiles as $serverFile) { $shippingnetServerFilesByName[(string)$serverFile['name']] = $serverFile; }
    $bmdServerFiles = [];
    if ($address0ImportDirectory !== '') {
        foreach (scandir($address0ImportDirectory) ?: [] as $fileName) {
            if ($fileName === '.' || $fileName === '..' || !preg_match('/\.(xlsx|xlsm)$/i', $fileName)) { continue; }
            if (!preg_match('/(bmd|ntcs|kunden)/i', $fileName)) { continue; }
            $filePath = realpath($address0ImportDirectory . DIRECTORY_SEPARATOR . $fileName);
            if (!$filePath || !is_file($filePath) || !is_readable($filePath)) { continue; }
            $bmdServerFiles[] = [
                'name' => $fileName,
                'path' => $filePath,
                'size' => (int)(filesize($filePath) ?: 0),
                'mtime' => (int)(filemtime($filePath) ?: 0),
            ];
        }
        usort($bmdServerFiles, static fn(array $a, array $b): int => ($b['mtime'] <=> $a['mtime']) ?: strnatcasecmp((string)$a['name'], (string)$b['name']));
    }
    $bmdServerFilesByName = [];
    foreach ($bmdServerFiles as $serverFile) { $bmdServerFilesByName[(string)$serverFile['name']] = $serverFile; }
    $revenueServerFiles = [];
    if ($address0ImportDirectory !== '') {
        foreach (scandir($address0ImportDirectory) ?: [] as $fileName) {
            if ($fileName === '.' || $fileName === '..' || !preg_match('/\.sql$/i', $fileName) || !preg_match('/umsatz/i', $fileName)) { continue; }
            $filePath = realpath($address0ImportDirectory . DIRECTORY_SEPARATOR . $fileName);
            if (!$filePath || !is_file($filePath) || !is_readable($filePath)) { continue; }
            $revenueServerFiles[] = [
                'name' => $fileName,
                'path' => $filePath,
                'size' => (int)(filesize($filePath) ?: 0),
                'mtime' => (int)(filemtime($filePath) ?: 0),
            ];
        }
        usort($revenueServerFiles, static fn(array $a, array $b): int => ($b['mtime'] <=> $a['mtime']) ?: strnatcasecmp((string)$a['name'], (string)$b['name']));
    }
    $revenueServerFilesByName = [];
    foreach ($revenueServerFiles as $serverFile) { $revenueServerFilesByName[(string)$serverFile['name']] = $serverFile; }
    $selectedAddress0FileName = trim((string)($_POST['address0_server_file'] ?? ''));
    if ($selectedAddress0FileName === '' && $address0ServerFiles) {
        $selectedAddress0FileName = (string)$address0ServerFiles[0]['name'];
    }
    $selectedShippingnetFileName = trim((string)($_POST['shippingnet_server_file'] ?? ''));
    if ($selectedShippingnetFileName === '' && $shippingnetServerFiles) {
        $selectedShippingnetFileName = (string)$shippingnetServerFiles[0]['name'];
    }
    $selectedBmdFileName = trim((string)($_POST['bmd_server_file'] ?? ''));
    if ($selectedBmdFileName === '' && $bmdServerFiles) {
        $selectedBmdFileName = (string)$bmdServerFiles[0]['name'];
    }
    $selectedRevenueFileName = trim((string)($_POST['revenue_server_file'] ?? ''));
    if ($selectedRevenueFileName === '' && $revenueServerFiles) {
        $selectedRevenueFileName = (string)$revenueServerFiles[0]['name'];
    }
    $address0Path = isset($address0ServerFilesByName[$selectedAddress0FileName])
        ? (string)$address0ServerFilesByName[$selectedAddress0FileName]['path']
        : '';
    $shippingnetPath = isset($shippingnetServerFilesByName[$selectedShippingnetFileName])
        ? (string)$shippingnetServerFilesByName[$selectedShippingnetFileName]['path']
        : '';
    $bmdPath = isset($bmdServerFilesByName[$selectedBmdFileName])
        ? (string)$bmdServerFilesByName[$selectedBmdFileName]['path']
        : '';
    $revenuePath = isset($revenueServerFilesByName[$selectedRevenueFileName])
        ? (string)$revenueServerFilesByName[$selectedRevenueFileName]['path']
        : '';
    $address0Result = null;
    $address0Error = '';
    $address0FilterResult = null;
    $address0ImportResult = null;
    $address0NewCompaniesImportResult = null;
    $address0BmdUidImportResult = null;
    $address0BmdUidRun = null;
    $shippingnetComparisonResult = null;
    $bmdComparisonResult = null;
    $revenueComparisonResult = null;
    $addressMasterResult = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $address0Action = (string)($_POST['address0_action'] ?? 'analyze');
        $analysisFile = $address0Path;
        if ($selectedAddress0FileName !== '' && !isset($address0ServerFilesByName[$selectedAddress0FileName])) {
            $address0Error = 'Die gewählte Serverdatei wurde im Importverzeichnis nicht gefunden.';
        }
        if ($selectedShippingnetFileName !== '' && !isset($shippingnetServerFilesByName[$selectedShippingnetFileName])) {
            $selectedShippingnetFileName = '';
            $shippingnetPath = '';
        }
        if ($selectedBmdFileName !== '' && !isset($bmdServerFilesByName[$selectedBmdFileName])) {
            $selectedBmdFileName = '';
            $bmdPath = '';
        }
        if ($selectedRevenueFileName !== '' && !isset($revenueServerFilesByName[$selectedRevenueFileName])) {
            $selectedRevenueFileName = '';
            $revenuePath = '';
        }
        $uploaded = $_FILES['address0_file'] ?? null;
        if (is_array($uploaded) && (int)($uploaded['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ((int)($uploaded['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $address0Error = 'Die Datei konnte nicht hochgeladen werden.';
            } elseif ($address0ImportDirectory === '' || !is_dir($address0ImportDirectory) || !is_writable($address0ImportDirectory)) {
                $address0Error = 'Das Importverzeichnis ist nicht beschreibbar.';
            } else {
                $originalUploadName = basename((string)($uploaded['name'] ?? 'ADDRESS0.sql'));
                $safeUploadName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $originalUploadName) ?: 'ADDRESS0.sql';
                if (!preg_match('/\.sql$/i', $safeUploadName)) {
                    $safeUploadName .= '.sql';
                }
                $targetUploadPath = $address0ImportDirectory . DIRECTORY_SEPARATOR . $safeUploadName;
                if (is_file($targetUploadPath)) {
                    $baseUploadName = preg_replace('/\.sql$/i', '', $safeUploadName) ?: 'ADDRESS0';
                    $targetUploadPath = $address0ImportDirectory . DIRECTORY_SEPARATOR . $baseUploadName . '_' . date('Ymd_His') . '.sql';
                    $safeUploadName = basename($targetUploadPath);
                }
                $tmpUploadPath = (string)($uploaded['tmp_name'] ?? '');
                if ($tmpUploadPath === '' || !is_uploaded_file($tmpUploadPath) || !move_uploaded_file($tmpUploadPath, $targetUploadPath)) {
                    $address0Error = 'Die hochgeladene Datei konnte nicht im Importverzeichnis gespeichert werden.';
                } else {
                    @chmod($targetUploadPath, 0664);
                    $analysisFile = $targetUploadPath;
                    $address0Path = $targetUploadPath;
                    $selectedAddress0FileName = $safeUploadName;
                    $address0Error = '';
                }
            }
        }
        $shippingnetUploaded = $_FILES['shippingnet_file'] ?? null;
        if ($address0Error === '' && is_array($shippingnetUploaded) && (int)($shippingnetUploaded['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ((int)($shippingnetUploaded['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $address0Error = 'Die Shippingnet-Liste konnte nicht hochgeladen werden.';
            } elseif ($address0ImportDirectory === '' || !is_dir($address0ImportDirectory) || !is_writable($address0ImportDirectory)) {
                $address0Error = 'Das Importverzeichnis ist nicht beschreibbar.';
            } else {
                $originalUploadName = basename((string)($shippingnetUploaded['name'] ?? 'shippingnet.xlsx'));
                $safeUploadName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $originalUploadName) ?: 'shippingnet.xlsx';
                if (!preg_match('/\.(xlsx|xlsm)$/i', $safeUploadName)) { $safeUploadName .= '.xlsx'; }
                $targetUploadPath = $address0ImportDirectory . DIRECTORY_SEPARATOR . $safeUploadName;
                if (is_file($targetUploadPath)) {
                    $baseUploadName = preg_replace('/\.(xlsx|xlsm)$/i', '', $safeUploadName) ?: 'shippingnet';
                    $extension = strtolower(pathinfo($safeUploadName, PATHINFO_EXTENSION)) ?: 'xlsx';
                    $targetUploadPath = $address0ImportDirectory . DIRECTORY_SEPARATOR . $baseUploadName . '_' . date('Ymd_His') . '.' . $extension;
                    $safeUploadName = basename($targetUploadPath);
                }
                $tmpUploadPath = (string)($shippingnetUploaded['tmp_name'] ?? '');
                if ($tmpUploadPath === '' || !is_uploaded_file($tmpUploadPath) || !move_uploaded_file($tmpUploadPath, $targetUploadPath)) {
                    $address0Error = 'Die hochgeladene Shippingnet-Liste konnte nicht im Importverzeichnis gespeichert werden.';
                } else {
                    @chmod($targetUploadPath, 0664);
                    $shippingnetPath = $targetUploadPath;
                    $selectedShippingnetFileName = $safeUploadName;
                    $newServerFile = [
                        'name' => $safeUploadName,
                        'path' => $targetUploadPath,
                        'size' => (int)(filesize($targetUploadPath) ?: 0),
                        'mtime' => (int)(filemtime($targetUploadPath) ?: time()),
                    ];
                    $shippingnetServerFilesByName[$safeUploadName] = $newServerFile;
                    $shippingnetServerFiles[] = $newServerFile;
                    usort($shippingnetServerFiles, static fn(array $a, array $b): int => ($b['mtime'] <=> $a['mtime']) ?: strnatcasecmp((string)$a['name'], (string)$b['name']));
                }
            }
        }
        $bmdUploaded = $_FILES['bmd_file'] ?? null;
        if ($address0Error === '' && is_array($bmdUploaded) && (int)($bmdUploaded['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ((int)($bmdUploaded['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $address0Error = 'Die BMD-Liste konnte nicht hochgeladen werden.';
            } elseif ($address0ImportDirectory === '' || !is_dir($address0ImportDirectory) || !is_writable($address0ImportDirectory)) {
                $address0Error = 'Das Importverzeichnis ist nicht beschreibbar.';
            } else {
                $originalUploadName = basename((string)($bmdUploaded['name'] ?? 'bmd.xlsx'));
                $safeUploadName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $originalUploadName) ?: 'bmd.xlsx';
                if (!preg_match('/\.(xlsx|xlsm)$/i', $safeUploadName)) { $safeUploadName .= '.xlsx'; }
                $targetUploadPath = $address0ImportDirectory . DIRECTORY_SEPARATOR . $safeUploadName;
                if (is_file($targetUploadPath)) {
                    $baseUploadName = preg_replace('/\.(xlsx|xlsm)$/i', '', $safeUploadName) ?: 'bmd';
                    $extension = strtolower(pathinfo($safeUploadName, PATHINFO_EXTENSION)) ?: 'xlsx';
                    $targetUploadPath = $address0ImportDirectory . DIRECTORY_SEPARATOR . $baseUploadName . '_' . date('Ymd_His') . '.' . $extension;
                    $safeUploadName = basename($targetUploadPath);
                }
                $tmpUploadPath = (string)($bmdUploaded['tmp_name'] ?? '');
                if ($tmpUploadPath === '' || !is_uploaded_file($tmpUploadPath) || !move_uploaded_file($tmpUploadPath, $targetUploadPath)) {
                    $address0Error = 'Die hochgeladene BMD-Liste konnte nicht im Importverzeichnis gespeichert werden.';
                } else {
                    @chmod($targetUploadPath, 0664);
                    $bmdPath = $targetUploadPath;
                    $selectedBmdFileName = $safeUploadName;
                    $newServerFile = [
                        'name' => $safeUploadName,
                        'path' => $targetUploadPath,
                        'size' => (int)(filesize($targetUploadPath) ?: 0),
                        'mtime' => (int)(filemtime($targetUploadPath) ?: time()),
                    ];
                    $bmdServerFilesByName[$safeUploadName] = $newServerFile;
                    $bmdServerFiles[] = $newServerFile;
                    usort($bmdServerFiles, static fn(array $a, array $b): int => ($b['mtime'] <=> $a['mtime']) ?: strnatcasecmp((string)$a['name'], (string)$b['name']));
                }
            }
        }
        $revenueUploaded = $_FILES['revenue_file'] ?? null;
        if ($address0Error === '' && is_array($revenueUploaded) && (int)($revenueUploaded['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ((int)($revenueUploaded['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $address0Error = 'Die Umsatzdatei konnte nicht hochgeladen werden.';
            } elseif ($address0ImportDirectory === '' || !is_dir($address0ImportDirectory) || !is_writable($address0ImportDirectory)) {
                $address0Error = 'Das Importverzeichnis ist nicht beschreibbar.';
            } else {
                $originalUploadName = basename((string)($revenueUploaded['name'] ?? 'S_UMSATZ0.sql'));
                $safeUploadName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $originalUploadName) ?: 'S_UMSATZ0.sql';
                if (!preg_match('/\.sql$/i', $safeUploadName)) { $safeUploadName .= '.sql'; }
                $targetUploadPath = $address0ImportDirectory . DIRECTORY_SEPARATOR . $safeUploadName;
                if (is_file($targetUploadPath)) {
                    $baseUploadName = preg_replace('/\.sql$/i', '', $safeUploadName) ?: 'S_UMSATZ0';
                    $targetUploadPath = $address0ImportDirectory . DIRECTORY_SEPARATOR . $baseUploadName . '_' . date('Ymd_His') . '.sql';
                    $safeUploadName = basename($targetUploadPath);
                }
                $tmpUploadPath = (string)($revenueUploaded['tmp_name'] ?? '');
                if ($tmpUploadPath === '' || !is_uploaded_file($tmpUploadPath) || !move_uploaded_file($tmpUploadPath, $targetUploadPath)) {
                    $address0Error = 'Die hochgeladene Umsatzdatei konnte nicht im Importverzeichnis gespeichert werden.';
                } else {
                    @chmod($targetUploadPath, 0664);
                    $revenuePath = $targetUploadPath;
                    $selectedRevenueFileName = $safeUploadName;
                    $newServerFile = [
                        'name' => $safeUploadName,
                        'path' => $targetUploadPath,
                        'size' => (int)(filesize($targetUploadPath) ?: 0),
                        'mtime' => (int)(filemtime($targetUploadPath) ?: time()),
                    ];
                    $revenueServerFilesByName[$safeUploadName] = $newServerFile;
                    $revenueServerFiles[] = $newServerFile;
                    usort($revenueServerFiles, static fn(array $a, array $b): int => ($b['mtime'] <=> $a['mtime']) ?: strnatcasecmp((string)$a['name'], (string)$b['name']));
                }
            }
        }
        if ($address0Error === '' && $address0Action === 'filter_uid') {
            if ($analysisFile === '' || !is_file($analysisFile) || !is_readable($analysisFile)) {
                $address0Error = 'Bitte zuerst eine lesbare ADDRESS0-SQL-Datei auswählen.';
            } elseif ($address0ImportDirectory === '' || !is_dir($address0ImportDirectory) || !is_writable($address0ImportDirectory)) {
                $address0Error = 'Das Importverzeichnis ist nicht beschreibbar.';
            } else {
                try {
                    $sourceBaseName = basename($analysisFile);
                    $targetBaseName = preg_replace('/\.sql$/i', '', $sourceBaseName) ?: 'ADDRESS0';
                    $targetBaseName = preg_replace('/_nur_uid_\d{8}_\d{6}$/', '', $targetBaseName) ?: 'ADDRESS0';
                    $targetFileName = $targetBaseName . '_nur_uid_' . date('Ymd_His') . '.sql';
                    $targetFilePath = $address0ImportDirectory . DIRECTORY_SEPARATOR . $targetFileName;
                    $address0FilterResult = Address0ImportAnalysisService::createUidOnlyDump($analysisFile, $targetFilePath);
                    @chmod($targetFilePath, 0664);
                    $analysisFile = $targetFilePath;
                    $address0Path = $targetFilePath;
                    $selectedAddress0FileName = $targetFileName;
                    $newServerFile = [
                        'name' => $targetFileName,
                        'path' => $targetFilePath,
                        'size' => (int)(filesize($targetFilePath) ?: 0),
                        'mtime' => (int)(filemtime($targetFilePath) ?: time()),
                    ];
                    $address0ServerFilesByName[$targetFileName] = $newServerFile;
                    $address0ServerFiles[] = $newServerFile;
                    usort($address0ServerFiles, static fn(array $a, array $b): int => ($b['mtime'] <=> $a['mtime']) ?: strnatcasecmp((string)$a['name'], (string)$b['name']));
                } catch (Throwable $e) {
                    $address0Error = $e->getMessage();
                }
            }
        }
        if ($address0Error === '' && $address0Action === 'import_supplements') {
            if ($analysisFile === '' || !is_file($analysisFile) || !is_readable($analysisFile)) {
                $address0Error = 'Bitte zuerst eine lesbare ADDRESS0-SQL-Datei auswählen.';
            } else {
                try {
                    $address0ImportResult = Address0ImportAnalysisService::importSupplementsForExistingCompanies(Database::pdo(), $analysisFile, (int)(current_user_id() ?: 0));
                } catch (Throwable $e) {
                    $address0Error = $e->getMessage();
                }
            }
        }
        if ($address0Error === '' && $address0Action === 'import_new_companies') {
            if ($analysisFile === '' || !is_file($analysisFile) || !is_readable($analysisFile)) {
                $address0Error = 'Bitte zuerst eine lesbare ADDRESS0-SQL-Datei auswählen.';
            } else {
                try {
                    $address0NewCompaniesImportResult = Address0ImportAnalysisService::importNewCompanies(Database::pdo(), $analysisFile, (int)(current_user_id() ?: 0));
                } catch (Throwable $e) {
                    $address0Error = $e->getMessage();
                }
            }
        }
        if ($address0Error === '' && $address0Action === 'import_bmd_uid_addresses') {
            if ($bmdPath === '' || !is_file($bmdPath) || !is_readable($bmdPath)) {
                $address0Error = 'Bitte zuerst eine lesbare BMD-/NTCS-Kundenliste auswählen.';
            } else {
                try {
                    $address0BmdUidRun = Address0ImportAnalysisService::startBmdUidImportRun(Database::pdo(), $bmdPath, (int)(current_user_id() ?: 0));
                } catch (Throwable $e) {
                    $address0Error = $e->getMessage();
                }
            }
        }
        if ($address0Error === '') {
            try {
                $hasCasFile = $analysisFile !== '' && is_file($analysisFile) && is_readable($analysisFile);
                $hasShippingnetFile = $shippingnetPath !== '' && is_file($shippingnetPath) && is_readable($shippingnetPath);
                $hasBmdFile = $bmdPath !== '' && is_file($bmdPath) && is_readable($bmdPath);
                if ($hasCasFile || $hasShippingnetFile || $hasBmdFile) {
                    $addressMasterResult = Address0ImportAnalysisService::compareAddressMasterData(
                        Database::pdo(),
                        $hasCasFile ? $analysisFile : null,
                        $hasShippingnetFile ? $shippingnetPath : null,
                        $hasBmdFile ? $bmdPath : null
                    );
                }
                if ($analysisFile !== '' && is_file($analysisFile) && is_readable($analysisFile)) {
                    $address0Result = Address0ImportAnalysisService::analyze(Database::pdo(), $analysisFile);
                    $address0Result['file']['display_path'] = $address0Path;
                    if ($shippingnetPath !== '' && is_file($shippingnetPath) && is_readable($shippingnetPath)) {
                        $shippingnetComparisonResult = Address0ImportAnalysisService::compareMissingUidWithShippingnet($analysisFile, $shippingnetPath);
                        $shippingnetComparisonResult['file']['display_path'] = $shippingnetPath;
                    }
                    if ($bmdPath !== '' && is_file($bmdPath) && is_readable($bmdPath)) {
                        $bmdComparisonResult = Address0ImportAnalysisService::compareMissingUidWithBmd($analysisFile, $bmdPath);
                        $bmdComparisonResult['file']['display_path'] = $bmdPath;
                    }
                    if ($revenuePath !== '' && is_file($revenuePath) && is_readable($revenuePath)) {
                        $revenueComparisonResult = Address0ImportAnalysisService::compareMissingUidWithRevenue($analysisFile, $revenuePath);
                        $revenueComparisonResult['file']['display_path'] = $revenuePath;
                    }
                } elseif ($address0Action !== 'import_bmd_uid_addresses' && !$hasShippingnetFile && !$hasBmdFile) {
                    $address0Error = 'Bitte zuerst eine lesbare CAS-/ADDRESS0-, shipping.net- oder BMD-Datei auswählen.';
                }
            } catch (Throwable $e) {
                $address0Error = $e->getMessage();
            }
        }
    }
    if ($address0BmdUidRun === null && (int)($_GET['bmd_run'] ?? 0) > 0) {
        try {
            $address0BmdUidRun = Address0ImportAnalysisService::bmdUidImportProgress(Database::pdo(), (int)$_GET['bmd_run']);
            if (empty($address0BmdUidRun['ok']) || !empty($address0BmdUidRun['done'])) {
                $address0BmdUidRun = null;
            }
        } catch (Throwable) {
            $address0BmdUidRun = null;
        }
    }

    $fmt = static fn(int|float|string|null $value): string => is_numeric($value) ? number_format((float)$value, 0, ',', '.') : e((string)($value ?? ''));
    $renderRows = static function (string $title, array $rows, array $columns): void {
        echo '<div class="uk-card uk-card-default w-card w-table-card uk-margin-top"><div class="uk-card-body"><h3 class="w-section-title">'.e($title).'</h3></div><div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr>';
        foreach ($columns as $label => $key) { echo '<th>'.e((string)$label).'</th>'; }
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $status = (string)($row['name_status'] ?? '');
            $rowStyle = $status === 'ok'
                ? ' style="background:#eefaf2"'
                : ($status === 'review' ? ' style="background:#fff8e5"' : ($status === 'reject' ? ' style="background:#fff0f0"' : ''));
            echo '<tr'.$rowStyle.'>';
            foreach ($columns as $key) {
                $value = (string)($row[$key] ?? '');
                if ($key === 'status_label') {
                    $badgeClass = $status === 'ok' ? 'w-badge-active' : ($status === 'review' ? 'uk-label-warning' : 'uk-label-danger');
                    echo '<td><span class="uk-label '.e($badgeClass).'">'.e($value ?: '—').'</span></td>';
                } elseif ($key === 'name_score') {
                    echo '<td><strong>'.e($value !== '' ? $value.' %' : '—').'</strong></td>';
                } elseif ($key === 'manual_control_note') {
                    echo '<td><textarea class="uk-textarea uk-form-small" rows="4" readonly>'.e($value).'</textarea></td>';
                } else {
                    echo '<td>'.($key === 'uid' || $key === 'source_customer_number' || $key === 'external_address_id' ? '<code>'.e($value ?: '—').'</code>' : e($value ?: '—')).'</td>';
                }
            }
            echo '</tr>';
        }
        if (!$rows) { echo '<tr><td colspan="'.count($columns).'"><div class="w-empty">Keine Einträge in dieser Kategorie.</div></td></tr>'; }
        echo '</tbody></table></div></div>';
    };

    page_start('ADDRESS0-Importtest', 'Trockenlauf fuer Firmen, Ansprechpartner und externe Nummern aus ADDRESS0.');
    $address0TechnicalActions = current_user_is_sysadmin() ? '<a class="uk-button uk-button-default" href="/admin/system/mssql-drivers"><span uk-icon="cog"></span> Treiber prüfen</a><a class="uk-button uk-button-default" href="/admin/system">Systemstatus</a>' : '';
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">ADDRESS0-Importtest</h2><p class="w-card-subtitle">Keine Daten werden gespeichert. Die Auswertung prueft UID, Shipping.net/Translogica und Mehrfachadressen.</p></div><div class="w-actions">'.$address0TechnicalActions.'</div></div>';
    echo '<div class="uk-alert-primary" uk-alert><strong>Hintergrundverarbeitung aktiv:</strong> Laufende BMD-UID-Importe werden serverseitig fortgesetzt. Die Aufgabe verwendet den gemeinsamen <strong>System-Cron-Schlüssel</strong>. <a href="/admin/system/cron-jobs">Cronjobs zentral verwalten</a>.</div>';
    if ($address0Error !== '') {
        echo '<div class="uk-alert-danger" uk-alert><h3>Auswertung nicht moeglich</h3><p>'.e($address0Error).'</p></div>';
    }
    if ($address0FilterResult) {
        $sourceMb = number_format(((int)($address0FilterResult['source_size'] ?? 0)) / 1024 / 1024, 1, ',', '.');
        $targetMb = number_format(((int)($address0FilterResult['target_size'] ?? 0)) / 1024 / 1024, 1, ',', '.');
        echo '<div class="uk-alert-success" uk-alert><strong>Reduzierte Datei erstellt:</strong> <code>'.e($selectedAddress0FileName).'</code><br>'
            .e((string)($address0FilterResult['rows_removed_without_uid'] ?? 0)).' Datensaetze ohne UID entfernt, '
            .e((string)($address0FilterResult['rows_kept'] ?? 0)).' Datensaetze mit UID behalten. '
            .'Dateigroesse: '.e($sourceMb).' MB → '.e($targetMb).' MB.</div>';
    }
    if ($address0ImportResult) {
        $importSummary = is_array($address0ImportResult['summary'] ?? null) ? $address0ImportResult['summary'] : [];
        echo '<div class="uk-alert-success" uk-alert><h3>Eindeutige Ergaenzungen importiert</h3><p>'
            .$fmt($importSummary['imported'] ?? 0).' gespeichert, '
            .$fmt($importSummary['address_deviations'] ?? 0).' mit Adressmarker, '
            .$fmt($importSummary['skipped'] ?? 0).' uebersprungen, '
            .$fmt($importSummary['errors'] ?? 0).' Fehler.</p></div>';
    }
    if ($address0NewCompaniesImportResult) {
        $newSummary = is_array($address0NewCompaniesImportResult['summary'] ?? null) ? $address0NewCompaniesImportResult['summary'] : [];
        echo '<div class="uk-alert-success" uk-alert><h3>Neue Firmen importiert</h3><p>'
            .$fmt($newSummary['created'] ?? 0).' Firmen angelegt, '
            .$fmt($newSummary['mappings_created'] ?? 0).' Nummernzuordnungen gespeichert, '
            .$fmt($newSummary['skipped'] ?? 0).' uebersprungen, '
            .$fmt($newSummary['errors'] ?? 0).' Fehler.</p></div>';
    }
    if ($address0BmdUidImportResult) {
        $bmdImportSummary = is_array($address0BmdUidImportResult['summary'] ?? null) ? $address0BmdUidImportResult['summary'] : [];
        echo '<div class="uk-alert-success" uk-alert><h3>BMD-Adressen mit UID importiert</h3><p>'
            .$fmt($bmdImportSummary['created'] ?? 0).' Firmen angelegt, '
            .$fmt($bmdImportSummary['skipped'] ?? 0).' uebersprungen, '
            .$fmt($bmdImportSummary['errors'] ?? 0).' Fehler.</p></div>';
    }
    if ($address0BmdUidRun) {
        $runId = (int)($address0BmdUidRun['run_id'] ?? 0);
        $total = (int)($address0BmdUidRun['total'] ?? 0);
        $processed = (int)($address0BmdUidRun['processed'] ?? 0);
        $percent = (int)($address0BmdUidRun['percent'] ?? 0);
        echo '<div class="w-form-panel uk-margin-bottom" id="address0-bmd-import-progress" data-run-id="'.(int)$runId.'">';
        echo '<div class="w-actionbar"><div><h2 class="w-card-title">BMD-Import läuft</h2><p class="w-card-subtitle" id="address0-bmd-import-progress-text">'.$fmt($processed).' von '.$fmt($total).' UID-Adressen verarbeitet</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin">Dashboard</a></div></div>';
        echo '<progress class="uk-progress" id="address0-bmd-import-progress-bar" value="'.(int)$percent.'" max="100"></progress>';
        echo '<div class="uk-grid-small uk-child-width-1-2 uk-child-width-1-4@m" uk-grid><div><div class="w-small w-muted">Fortschritt</div><strong id="address0-bmd-import-progress-percent">'.(int)$percent.' %</strong></div><div><div class="w-small w-muted">Angelegt</div><strong id="address0-bmd-import-progress-created">'.(int)($address0BmdUidRun['created'] ?? 0).'</strong></div><div><div class="w-small w-muted">Übersprungen</div><strong id="address0-bmd-import-progress-skipped">'.(int)($address0BmdUidRun['skipped'] ?? 0).'</strong></div><div><div class="w-small w-muted">Fehler</div><strong id="address0-bmd-import-progress-errors">'.(int)($address0BmdUidRun['errors'] ?? 0).'</strong></div></div>';
        echo '<div class="uk-alert-danger uk-margin-top" id="address0-bmd-import-progress-error" hidden></div>';
        echo '<div class="w-small w-muted uk-margin-top">Der Import wird serverseitig in Batches fortgesetzt. Der Status ist zusätzlich am Dashboard sichtbar.</div>';
        echo '</div>';
        $csrfJson = json_encode(csrf_token(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $runJson = json_encode($runId);
        echo '<script>(function(){const box=document.getElementById("address0-bmd-import-progress");if(!box)return;const runId='.$runJson.';const csrf='.$csrfJson.';const bar=document.getElementById("address0-bmd-import-progress-bar");const text=document.getElementById("address0-bmd-import-progress-text");const percent=document.getElementById("address0-bmd-import-progress-percent");const created=document.getElementById("address0-bmd-import-progress-created");const skipped=document.getElementById("address0-bmd-import-progress-skipped");const errors=document.getElementById("address0-bmd-import-progress-errors");const errorBox=document.getElementById("address0-bmd-import-progress-error");let failures=0;function n(v){return Number(v||0).toLocaleString("de-AT");}function update(d){const p=Number(d.percent||0);bar.value=p;percent.textContent=p+" %";text.textContent=n(d.processed)+" von "+n(d.total)+" UID-Adressen verarbeitet";created.textContent=n(d.created);skipped.textContent=n(d.skipped);errors.textContent=n(d.errors);}function showError(message){errorBox.hidden=false;errorBox.textContent=message;}async function tick(){try{const body=new URLSearchParams();body.set("_csrf",csrf);body.set("run_id",String(runId));const response=await fetch("/admin/system/address0-bmd-import-process",{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded;charset=UTF-8","Accept":"application/json"},body:body.toString(),credentials:"same-origin",cache:"no-store"});const raw=await response.text();let data;try{data=JSON.parse(raw);}catch(e){throw new Error("Der Server hat keine gültige JSON-Antwort geliefert.");}if(!response.ok||!data.ok){throw new Error(data.message||"BMD-Import konnte nicht fortgesetzt werden.");}failures=0;errorBox.hidden=true;update(data);if(data.done){if(data.status==="failed"){showError(data.error_message||data.message||"BMD-Import fehlgeschlagen.");return;}text.textContent="BMD-Import abgeschlossen. Dashboard-Status ist aktualisiert.";window.setTimeout(function(){window.location.href="/admin";},900);return;}window.setTimeout(tick,data.busy?1500:250);}catch(e){failures++;showError((e&&e.message?e.message:"Unbekannter Fehler")+(failures<3?" - erneuter Versuch folgt.":" - Seite neu laden und den Lauf fortsetzen."));if(failures<3)window.setTimeout(tick,2500);}}tick();})();</script>';
    }
    echo '<form method="post" enctype="multipart/form-data" class="uk-card uk-card-default uk-card-body w-card">'.csrf_field().'<div class="uk-grid-small uk-flex-bottom" uk-grid>';
    echo '<div class="uk-width-2-3@m"><label>ADDRESS0-SQL-Datei am Server</label><select class="uk-select" name="address0_server_file">';
    if ($address0ServerFiles) {
        foreach ($address0ServerFiles as $serverFile) {
            $fileMeta = number_format(((int)$serverFile['size']) / 1024 / 1024, 1, ',', '.') . ' MB';
            if ((int)$serverFile['mtime'] > 0) { $fileMeta .= ' · ' . date('d.m.Y H:i', (int)$serverFile['mtime']); }
            echo '<option value="'.e((string)$serverFile['name']).'"'.selected($selectedAddress0FileName, (string)$serverFile['name']).'>'.e((string)$serverFile['name'].' · '.$fileMeta).'</option>';
        }
    } else {
        echo '<option value="">Keine .sql-Dateien gefunden</option>';
    }
    echo '</select><div class="w-small w-muted">Verzeichnis: <code>'.e($address0ImportDirectory !== '' ? $address0ImportDirectory : 'root/import/import_adressen').'</code>. Uploads werden dort gespeichert und haben fuer den Testlauf Vorrang.</div></div>';
    echo '<div class="uk-width-1-3@m"><label>SQL-Datei in dieses Verzeichnis hochladen</label><input class="uk-input" type="file" name="address0_file" accept=".sql,text/plain"></div>';
    echo '<div class="uk-width-2-3@m"><label>Shippingnet-Kundenliste am Server</label><select class="uk-select" name="shippingnet_server_file"><option value="">Keine Shippingnet-Liste verwenden</option>';
    foreach ($shippingnetServerFiles as $serverFile) {
        $fileMeta = number_format(((int)$serverFile['size']) / 1024 / 1024, 1, ',', '.') . ' MB';
        if ((int)$serverFile['mtime'] > 0) { $fileMeta .= ' · ' . date('d.m.Y H:i', (int)$serverFile['mtime']); }
        echo '<option value="'.e((string)$serverFile['name']).'"'.selected($selectedShippingnetFileName, (string)$serverFile['name']).'>'.e((string)$serverFile['name'].' · '.$fileMeta).'</option>';
    }
    echo '</select><div class="w-small w-muted">Match gegen ADDRESS0 ohne UID über Shippingnet-Kundennummern; UID aus der Shippingnet-Liste wird nur als Klärungsvorschlag verwendet.</div></div>';
    echo '<div class="uk-width-1-3@m"><label>Shippingnet-Liste hochladen</label><input class="uk-input" type="file" name="shippingnet_file" accept=".xlsx,.xlsm,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"></div>';
    echo '<div class="uk-width-2-3@m"><label>BMD-/NTCS-Kundenliste am Server</label><select class="uk-select" name="bmd_server_file"><option value="">Keine BMD-Liste verwenden</option>';
    foreach ($bmdServerFiles as $serverFile) {
        $fileMeta = number_format(((int)$serverFile['size']) / 1024 / 1024, 1, ',', '.') . ' MB';
        if ((int)$serverFile['mtime'] > 0) { $fileMeta .= ' · ' . date('d.m.Y H:i', (int)$serverFile['mtime']); }
        echo '<option value="'.e((string)$serverFile['name']).'"'.selected($selectedBmdFileName, (string)$serverFile['name']).'>'.e((string)$serverFile['name'].' · '.$fileMeta).'</option>';
    }
    echo '</select><div class="w-small w-muted">Match gegen ADDRESS0 ohne UID ueber BMD-Kto-Nr. als Shippingnet-Debitor, Gegenverrechnungskonto/Debitorennummer und Adresse.</div></div>';
    echo '<div class="uk-width-1-3@m"><label>BMD-Liste hochladen</label><input class="uk-input" type="file" name="bmd_file" accept=".xlsx,.xlsm,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"></div>';
    echo '<div class="uk-width-2-3@m"><label>Umsatzdatei S_UMSATZ0 am Server</label><select class="uk-select" name="revenue_server_file"><option value="">Keine Umsatzdatei verwenden</option>';
    foreach ($revenueServerFiles as $serverFile) {
        $fileMeta = number_format(((int)$serverFile['size']) / 1024 / 1024, 1, ',', '.') . ' MB';
        if ((int)$serverFile['mtime'] > 0) { $fileMeta .= ' · ' . date('d.m.Y H:i', (int)$serverFile['mtime']); }
        echo '<option value="'.e((string)$serverFile['name']).'"'.selected($selectedRevenueFileName, (string)$serverFile['name']).'>'.e((string)$serverFile['name'].' · '.$fileMeta).'</option>';
    }
    echo '</select><div class="w-small w-muted">Findet ADDRESS0-Datensaetze ohne UID, die ueber Shippingnet/Translogica-Schluessel Umsatz haben.</div></div>';
    echo '<div class="uk-width-1-3@m"><label>Umsatzdatei hochladen</label><input class="uk-input" type="file" name="revenue_file" accept=".sql,text/plain"></div>';
    echo '<div class="uk-width-1-1"><button class="uk-button w-primary" name="address0_action" value="analyze"><span uk-icon="search"></span> Testlauf auswerten</button> <button class="uk-button uk-button-default" name="address0_action" value="filter_uid" onclick="return confirm(\'Neue SQL-Datei ohne Datensaetze ohne UID erstellen?\');"><span uk-icon="minus-circle"></span> Datei ohne UID-Datensaetze erstellen</button> <button class="uk-button uk-button-danger" name="address0_action" value="import_supplements" onclick="return confirm(\'Eindeutige Ergaenzungen fuer bestehende Firmen jetzt speichern? Bei abweichenden Adressen wird der Kundenstamm markiert.\');"><span uk-icon="database"></span> Eindeutige Ergaenzungen importieren</button> <button class="uk-button uk-button-danger" name="address0_action" value="import_new_companies" onclick="return confirm(\'Neue Firmen aus dem Trockenlauf jetzt anlegen? Importiert werden nur eindeutige UID-Gruppen ohne Mehrfachadressen.\');"><span uk-icon="users"></span> Neue Firmen importieren</button> <button class="uk-button uk-button-danger" name="address0_action" value="import_bmd_uid_addresses" onclick="return confirm(\'BMD-Adressen mit UID jetzt als Firmen anlegen? Importiert werden alle BMD-Zeilen mit brauchbarer UID, sofern die UID noch nicht im Kundenstamm vorhanden ist.\');"><span uk-icon="database"></span> BMD-Adressen mit UID importieren</button></div>';
    echo '</div></form>';

    if ($address0BmdUidImportResult && !$address0Result) {
        $renderRows('Importprotokoll BMD-Adressen mit UID', $address0BmdUidImportResult['rows'] ?? [], [
            'UID' => 'uid',
            'BMD Name' => 'bmd_name',
            'Kunden-ID' => 'customer_id',
            'BMD-Debitorennummer' => 'bmd_number',
            'Debitor/Gegenkonto' => 'bmd_debitor_number',
            'BMD Adresse' => 'bmd_address',
            'Import' => 'import_message',
        ]);
    }

    if ($address0Result) {
        $s = $address0Result['summary'];
        echo '<div class="uk-alert-primary uk-margin-top" uk-alert><strong>Importregel:</strong> Datensaetze ohne UID werden nicht importiert. Bestehende Unternehmen werden per UID erkannt und nicht neu importiert. Fehlende Stamm-Nummern fuer Shipping.net/Translogica werden nur dann als eindeutige Ergaenzung vorgeschlagen, wenn die Nummer eindeutig ist und der Firmenname zum VIES-/Importnamen passt. Neue Firmen werden erst im Echtimport mit VIES-Adresse angelegt.</div>';
        if (!empty($address0Result['warnings'])) {
            echo '<div class="uk-alert-warning" uk-alert><h3>Hinweise</h3><ul>';
            foreach ($address0Result['warnings'] as $warning) { echo '<li>'.e((string)$warning).'</li>'; }
            echo '</ul></div>';
        }
        $snSummary = is_array($shippingnetComparisonResult['summary'] ?? null) ? $shippingnetComparisonResult['summary'] : [];
        $bmdSummary = is_array($bmdComparisonResult['summary'] ?? null) ? $bmdComparisonResult['summary'] : [];
        $rvSummary = is_array($revenueComparisonResult['summary'] ?? null) ? $revenueComparisonResult['summary'] : [];
        $companyRowsWithoutUid = (int)($s['company_rows_without_uid'] ?? 0);
        $uniqueCompaniesWithoutUid = (int)($s['unique_companies_without_uid'] ?? $companyRowsWithoutUid);
        $shippingnetUidCompanies = (int)($snSummary['unique_companies_with_uid'] ?? 0);
        $bmdUidCompanies = (int)($bmdSummary['unique_companies_with_uid'] ?? 0);
        $referenceUidCompanies = max($shippingnetUidCompanies, $bmdUidCompanies);
        $companiesWithoutAssignableUid = max(0, $uniqueCompaniesWithoutUid - $referenceUidCompanies);
        $topCards = [
            ['label' => 'Keine UID zuweisbar', 'value' => $companiesWithoutAssignableUid, 'hint' => 'eindeutige Firmen ohne UID minus beste Referenzlisten-Treffer'],
            ['label' => 'Firmen ohne UID', 'value' => $uniqueCompaniesWithoutUid, 'hint' => 'eindeutige ADDRESS0-Firmen ohne UID'],
            ['label' => 'UID aus Shippingnet', 'value' => $shippingnetUidCompanies, 'hint' => 'eindeutige UID-Kandidaten'],
            ['label' => 'UID aus BMD', 'value' => $bmdUidCompanies, 'hint' => 'Name passt, Kto-Nr. = Debitor'],
            ['label' => 'Umsatz ohne UID', 'value' => (int)($rvSummary['unique_companies_for_uid_clarification'] ?? 0), 'hint' => 'Firmen fuer UID-Klaerung'],
            ['label' => 'Shippingnet-Adressen', 'value' => (int)($snSummary['shippingnet_unique_addresses'] ?? 0), 'hint' => 'eindeutige Adressen in der Liste'],
            ['label' => 'Umsatz Treffer', 'value' => round((float)($rvSummary['matched_total_sales'] ?? 0)), 'hint' => 'Umsatzsumme der Klärungs-Treffer'],
        ];
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h3 class="w-section-title">Wichtigste Ergebnisse</h3><div class="uk-grid-small uk-child-width-1-3@m" uk-grid>';
        foreach ($topCards as $card) {
            echo '<div><div class="w-soft uk-padding-small"><div class="w-kpi-label">'.e((string)$card['label']).'</div><div class="w-kpi-value">'.$fmt($card['value']).'</div><div class="w-small w-muted">'.e((string)$card['hint']).'</div></div></div>';
        }
        echo '</div></div>';
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h3 class="w-section-title">Datei</h3><div class="uk-grid-small uk-child-width-1-3@m" uk-grid>';
        foreach ([
            'Quelle' => (string)($address0Result['file']['display_path'] ?? $address0Result['file']['path']),
            'Groesse' => number_format(((int)$address0Result['file']['size']) / 1024 / 1024, 1, ',', '.').' MB',
            'SHA1' => (string)$address0Result['file']['sha1'],
        ] as $label => $value) {
            echo '<div><div class="w-soft uk-padding-small"><div class="w-kpi-label">'.e($label).'</div><strong>'.e($value).'</strong></div></div>';
        }
        echo '</div></div>';

        $kpis = [
            ['Datensaetze', $s['rows'] ?? 0],
            ['Firmenzeilen', $s['companies'] ?? 0],
            ['Ansprechpartner', $s['contacts'] ?? 0],
            ['UID-Gruppen', $s['uid_groups'] ?? 0],
            ['UID schon in WeConnect', $s['existing_uid_groups'] ?? 0],
            ['Neue UID-Gruppen', $s['new_uid_groups'] ?? 0],
            ['Ergaenzungen gruen', $s['supplement_total'] ?? 0],
            ['Ergaenzungen pruefen', $s['supplement_review'] ?? 0],
            ['CAS-Notizen', $s['cas_note_rows'] ?? 0],
            ['Prueffall Niederlassung/Projekt', $s['branch_project_groups'] ?? 0],
            ['Ohne UID (kein Import)', $s['rows_without_uid'] ?? 0],
        ];
        echo '<div class="uk-grid-small uk-child-width-1-3@m uk-margin-top" uk-grid>';
        foreach ($kpis as [$label, $value]) {
            echo '<div><div class="uk-card uk-card-default uk-card-body w-card"><div class="w-kpi-label">'.e($label).'</div><div class="w-kpi-value">'.$fmt($value).'</div></div></div>';
        }
        echo '</div>';

        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h3 class="w-section-title">Auswertung</h3><table class="uk-table uk-table-small"><tbody>';
        echo '<tr><th>Neue Firmen</th><td>'.$fmt($s['new_uid_groups'] ?? 0).' UID-Gruppen; Stammdatenadresse im Echtimport aus VIES holen.</td></tr>';
        echo '<tr><th>Ansprechpartner zu neuen Firmen</th><td>'.$fmt($s['contacts_for_new_companies'] ?? 0).' Ansprechpartner koennen nur bei neu importierten UID-Gruppen automatisch angelegt werden.</td></tr>';
        echo '<tr><th>Shipping.net ergaenzen</th><td>'.$fmt($s['supplement_shippingnet'] ?? 0).' gruen freigegebene Stamm-Ergaenzungen.</td></tr>';
        echo '<tr><th>Translogica ergaenzen</th><td>'.$fmt($s['supplement_translogica'] ?? 0).' gruen freigegebene Stamm-Ergaenzungen.</td></tr>';
        echo '<tr><th>Adressmarker</th><td>'.$fmt($s['supplement_address_deviation'] ?? 0).' eindeutige Ergaenzungen haben abweichende ADDRESS0-Adressen und werden beim Echtimport am Kundenstamm als pruefpflichtig markiert.</td></tr>';
        echo '<tr><th>Namensabgleich</th><td><span class="uk-label w-badge-active">Name passt</span> automatisch moeglich · <span class="uk-label uk-label-warning">Name aehnlich</span> manuell pruefen · <span class="uk-label uk-label-danger">Name passt nicht</span> nicht automatisch uebernehmen.</td></tr>';
        echo '<tr><th>CAS-Notizen</th><td>'.$fmt($s['cas_note_rows'] ?? 0).' Datensaetze enthalten <code>NOTES2</code>; Ziel im Kundenstamm ist das neue Feld <strong>Notizen CAS</strong>.</td></tr>';
        echo '<tr><th>Ohne UID</th><td>'.$fmt($s['rows_without_uid'] ?? 0).' Datensaetze werden nicht importiert, weil die UID als eindeutiger Abgleich fehlt.</td></tr>';
        echo '<tr><th>Mehrfachadressen</th><td>'.$fmt($s['branch_project_groups'] ?? 0).' UID-Gruppen mit unterschiedlichen Adressen oder externen Nummern; als Niederlassung/Projekt pruefen.</td></tr>';
        echo '</tbody></table></div>';

        if ($shippingnetComparisonResult) {
            $sn = $shippingnetComparisonResult['summary'];
            echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h3 class="w-section-title">Abgleich ADDRESS0 ohne UID gegen Shippingnet</h3>';
            echo '<div class="uk-grid-small uk-child-width-1-4@m" uk-grid>';
            foreach ([
                'ADDRESS0 ohne UID' => $sn['address0_rows_without_uid'] ?? 0,
                'mit Shippingnet-Schluessel' => $sn['address0_rows_without_uid_with_shippingnet_key'] ?? 0,
                'Treffer in Shippingnet' => $sn['matches'] ?? 0,
                'UID-Kandidaten' => $sn['matches_with_uid'] ?? 0,
            ] as $label => $value) {
                echo '<div><div class="w-soft uk-padding-small"><div class="w-kpi-label">'.e($label).'</div><strong>'.$fmt($value).'</strong></div></div>';
            }
            echo '</div>';
            echo '<table class="uk-table uk-table-small uk-margin-top"><tbody>';
            echo '<tr><th>Quelle</th><td><code>'.e((string)($shippingnetComparisonResult['file']['display_path'] ?? $shippingnetComparisonResult['file']['path'] ?? '')).'</code></td></tr>';
            echo '<tr><th>Regel</th><td>ADDRESS0-Datensaetze ohne UID bleiben kein Direktimport. Wenn Shippingnet ueber Kundennummer/Adressnummer eine brauchbare UID liefert, werden sie fuer die UID-Klaerung bzw. Zwischentabelle vorgeschlagen.</td></tr>';
            echo '<tr><th>Shippingnet geladen</th><td>'.$fmt($sn['shippingnet_rows'] ?? 0).' Organisationen; '.$fmt($sn['shippingnet_rows_with_uid'] ?? 0).' mit brauchbarer UID; '.$fmt($sn['shippingnet_numbers_loaded'] ?? 0).' Nummern als Match-Schluessel.</td></tr>';
            echo '<tr><th>Shippingnet-Adressen</th><td>'.$fmt($sn['shippingnet_address_rows'] ?? 0).' Zeilen mit Adresse; '.$fmt($sn['shippingnet_unique_addresses'] ?? 0).' eindeutige Adressen fuer die Pruefung.</td></tr>';
            echo '</tbody></table></div>';
            if (!empty($shippingnetComparisonResult['warnings'])) {
                echo '<div class="uk-alert-warning" uk-alert><h3>Shippingnet-Hinweise</h3><ul>';
                foreach ($shippingnetComparisonResult['warnings'] as $warning) { echo '<li>'.e((string)$warning).'</li>'; }
                echo '</ul></div>';
            }
            $renderRows('UID-Kandidaten aus Shippingnet fuer ADDRESS0 ohne UID', $shippingnetComparisonResult['examples']['uid_candidates'] ?? [], [
                'Typ' => 'type',
                'ADDRESS0 Name' => 'address0_name',
                'Shippingnet Name' => 'shippingnet_name',
                'GP-Nr.' => 'shippingnet_number',
                'Debitor' => 'shippingnet_debitor',
                'UID' => 'uid',
                'ADDRESS0 Adresse' => 'address0_address',
                'Shippingnet Adresse' => 'shippingnet_address',
                'Entscheidung' => 'decision',
            ]);
            $renderRows('Shippingnet-Treffer ohne brauchbare UID', $shippingnetComparisonResult['examples']['matched_without_uid'] ?? [], [
                'Typ' => 'type',
                'ADDRESS0 Name' => 'address0_name',
                'Shippingnet Name' => 'shippingnet_name',
                'GP-Nr.' => 'shippingnet_number',
                'Debitor' => 'shippingnet_debitor',
                'UID' => 'uid',
                'Entscheidung' => 'decision',
            ]);
        }

        if ($bmdComparisonResult) {
            $bmd = $bmdComparisonResult['summary'];
            echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h3 class="w-section-title">Abgleich ADDRESS0 ohne UID gegen BMD</h3>';
            echo '<div class="uk-grid-small uk-child-width-1-4@m" uk-grid>';
            foreach ([
                'BMD-Zeilen' => $bmd['bmd_rows'] ?? 0,
                'BMD mit UID' => $bmd['bmd_rows_with_uid'] ?? 0,
                'Treffer ADDRESS0 ohne UID' => $bmd['matches'] ?? 0,
                'UID-Kandidaten ok' => $bmd['matches_with_uid_name_ok'] ?? 0,
            ] as $label => $value) {
                echo '<div><div class="w-soft uk-padding-small"><div class="w-kpi-label">'.e($label).'</div><strong>'.$fmt($value).'</strong></div></div>';
            }
            echo '</div>';
            echo '<table class="uk-table uk-table-small uk-margin-top"><tbody>';
            echo '<tr><th>Quelle</th><td><code>'.e((string)($bmdComparisonResult['file']['display_path'] ?? $bmdComparisonResult['file']['path'] ?? '')).'</code></td></tr>';
            echo '<tr><th>Regel</th><td>ADDRESS0-Datensaetze ohne UID bleiben kein Direktimport. Die BMD-Kto-Nr. wird als Shippingnet-Debitorennummer gegen ADDRESS0-Shippingnet-Schluessel geprueft. Wenn BMD darueber oder ueber Adresse eine brauchbare UID liefert, wird der Datensatz fuer die UID-Klaerung bzw. Zwischentabelle vorgeschlagen.</td></tr>';
            echo '<tr><th>BMD geladen</th><td>'.$fmt($bmd['bmd_rows'] ?? 0).' Kunden; '.$fmt($bmd['bmd_rows_with_uid'] ?? 0).' mit brauchbarer UID; '.$fmt($bmd['bmd_numbers_loaded'] ?? 0).' Nummern als Match-Schluessel, davon '.$fmt($bmd['bmd_debitor_numbers_loaded'] ?? 0).' Gegenverrechnungskonten/Debitoren.</td></tr>';
            echo '<tr><th>Match-Art</th><td>'.$fmt($bmd['matches_by_number'] ?? 0).' Treffer ueber Shippingnet-Debitoren/Kto-Nr.; '.$fmt($bmd['matches_by_address'] ?? 0).' Treffer ueber Adresse.</td></tr>';
            echo '<tr><th>Namensabgleich</th><td>'.$fmt($bmd['matches_with_uid_name_ok'] ?? 0).' Name passt; '.$fmt($bmd['matches_with_uid_name_review'] ?? 0).' aehnlich; '.$fmt($bmd['matches_with_uid_name_rejected'] ?? 0).' passt nicht.</td></tr>';
            echo '<tr><th>BMD-Adressen</th><td>'.$fmt($bmd['bmd_address_rows'] ?? 0).' Zeilen mit Adresse; '.$fmt($bmd['bmd_unique_addresses'] ?? 0).' eindeutige Adressen fuer die Pruefung.</td></tr>';
            echo '</tbody></table></div>';
            if (!empty($bmdComparisonResult['warnings'])) {
                echo '<div class="uk-alert-warning" uk-alert><h3>BMD-Hinweise</h3><ul>';
                foreach ($bmdComparisonResult['warnings'] as $warning) { echo '<li>'.e((string)$warning).'</li>'; }
                echo '</ul></div>';
            }
            $renderRows('UID-Kandidaten aus BMD fuer ADDRESS0 ohne UID', $bmdComparisonResult['examples']['uid_candidates'] ?? [], [
                'Typ' => 'type',
                'ADDRESS0 Name' => 'address0_name',
                'BMD Name' => 'bmd_name',
                'Kto-Nr.' => 'bmd_number',
                'Debitor/Gegenkonto' => 'bmd_debitor_number',
                'Match' => 'matched_number_type',
                'Match-Nr.' => 'matched_number',
                'UID' => 'uid',
                'Status' => 'status_label',
                'Score' => 'name_score',
                'ADDRESS0 Adresse' => 'address0_address',
                'BMD Adresse' => 'bmd_address',
                'Bruttoumsatz' => 'gross_sales',
                'Umsatz Vorjahr' => 'previous_sales',
                'Entscheidung' => 'decision',
                'Kontrolltext' => 'manual_control_note',
            ]);
            $renderRows('Adress-Treffer aus BMD fuer ADDRESS0 ohne UID', $bmdComparisonResult['examples']['address_candidates'] ?? [], [
                'Typ' => 'type',
                'ADDRESS0 Name' => 'address0_name',
                'BMD Name' => 'bmd_name',
                'Kto-Nr.' => 'bmd_number',
                'Debitor/Gegenkonto' => 'bmd_debitor_number',
                'Match' => 'matched_number_type',
                'Match-Nr.' => 'matched_number',
                'UID' => 'uid',
                'Status' => 'status_label',
                'Score' => 'name_score',
                'ADDRESS0 Adresse' => 'address0_address',
                'BMD Adresse' => 'bmd_address',
                'Bruttoumsatz' => 'gross_sales',
                'Umsatz Vorjahr' => 'previous_sales',
                'Entscheidung' => 'decision',
                'Kontrolltext' => 'manual_control_note',
            ]);
            $renderRows('BMD-Treffer ohne brauchbare UID', $bmdComparisonResult['examples']['matched_without_uid'] ?? [], [
                'Typ' => 'type',
                'ADDRESS0 Name' => 'address0_name',
                'BMD Name' => 'bmd_name',
                'Kto-Nr.' => 'bmd_number',
                'Debitor/Gegenkonto' => 'bmd_debitor_number',
                'Match' => 'matched_number_type',
                'Match-Nr.' => 'matched_number',
                'ADDRESS0 Adresse' => 'address0_address',
                'BMD Adresse' => 'bmd_address',
                'Entscheidung' => 'decision',
            ]);
            if ($address0BmdUidImportResult) {
                $renderRows('Importprotokoll BMD-Adressen mit UID', $address0BmdUidImportResult['rows'] ?? [], [
                    'UID' => 'uid',
                    'ADDRESS0 Name' => 'address0_name',
                    'BMD Name' => 'bmd_name',
                    'Kunden-ID' => 'customer_id',
                    'BMD-Debitorennummer' => 'bmd_number',
                    'Match' => 'matched_number_type',
                    'Match-Nr.' => 'matched_number',
                    'Status' => 'status_label',
                    'Score' => 'name_score',
                    'BMD Adresse' => 'bmd_address',
                    'Import' => 'import_message',
                ]);
            }
        }

        if ($revenueComparisonResult) {
            $rv = $revenueComparisonResult['summary'];
            echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h3 class="w-section-title">Abgleich ADDRESS0 ohne UID gegen Umsatz</h3>';
            echo '<div class="uk-grid-small uk-child-width-1-4@m" uk-grid>';
            foreach ([
                'Umsatzzeilen' => $rv['revenue_rows'] ?? 0,
                'Umsatz-Kunden' => $rv['revenue_customers'] ?? 0,
                'Treffer ADDRESS0 ohne UID' => $rv['matches'] ?? 0,
                'Firmen fuer UID-Klaerung' => $rv['unique_companies_for_uid_clarification'] ?? 0,
            ] as $label => $value) {
                echo '<div><div class="w-soft uk-padding-small"><div class="w-kpi-label">'.e($label).'</div><strong>'.$fmt($value).'</strong></div></div>';
            }
            echo '</div>';
            echo '<table class="uk-table uk-table-small uk-margin-top"><tbody>';
            echo '<tr><th>Quelle</th><td><code>'.e((string)($revenueComparisonResult['file']['display_path'] ?? $revenueComparisonResult['file']['path'] ?? '')).'</code></td></tr>';
            echo '<tr><th>Regel</th><td>Unternehmen ohne UID werden nicht direkt importiert. Wenn Umsatz vorhanden ist, werden sie fuer die UID-Klaerung/Zwischentabelle vorgeschlagen.</td></tr>';
            echo '<tr><th>Umsatz Treffer</th><td>'.$fmt($rv['matched_revenue_rows'] ?? 0).' Umsatzzeilen; Umsatzsumme '.$fmt(round((float)($rv['matched_total_sales'] ?? 0))).'.</td></tr>';
            echo '</tbody></table></div>';
            if (!empty($revenueComparisonResult['warnings'])) {
                echo '<div class="uk-alert-warning" uk-alert><h3>Umsatz-Hinweise</h3><ul>';
                foreach ($revenueComparisonResult['warnings'] as $warning) { echo '<li>'.e((string)$warning).'</li>'; }
                echo '</ul></div>';
            }
            $renderRows('Umsatz vorhanden, UID fehlt in ADDRESS0', $revenueComparisonResult['examples']['revenue_candidates'] ?? [], [
                'Typ' => 'type',
                'ADDRESS0 Name' => 'address0_name',
                'Umsatz Name' => 'revenue_name',
                'Match-Schluessel' => 'match_keys',
                'Umsatzzeilen' => 'revenue_rows',
                'Umsatz' => 'total_sales',
                'Adresse' => 'address',
                'Entscheidung' => 'decision',
            ]);
        }

        $renderRows('Eindeutige Ergaenzungen fuer bestehende Firmen', $address0Result['examples']['supplements'] ?? [], [
            'UID' => 'uid',
            'Kunde' => 'customer_name',
            'VIES-/Importname' => 'vies_name',
            'Status' => 'status_label',
            'Score' => 'name_score',
            'Adressstatus' => 'address_status_label',
            'Kundenadresse' => 'customer_address',
            'ADDRESS0-Adresse' => 'source_address',
            'Quelle' => 'source',
            'Kundennummer' => 'source_customer_number',
            'Adress-ID' => 'external_address_id',
            'Entscheidung' => 'decision',
            'Kontrolltext' => 'manual_control_note',
        ]);
        if ($address0ImportResult) {
            $renderRows('Importprotokoll eindeutige Ergaenzungen', $address0ImportResult['rows'] ?? [], [
                'UID' => 'uid',
                'Kunde' => 'customer_name',
                'Quelle' => 'source',
                'Kundennummer' => 'source_customer_number',
                'Adressstatus' => 'address_status_label',
                'Kundenadresse' => 'customer_address',
                'ADDRESS0-Adresse' => 'source_address',
                'Import' => 'import_message',
            ]);
        }
        $renderRows('Neue Firmen im Trockenlauf', $address0Result['examples']['new_companies'] ?? [], [
            'UID' => 'uid',
            'Name' => 'name',
            'Firmenzeilen' => 'company_rows',
            'Ansprechpartner' => 'contact_rows',
            'CAS-Notizen' => 'cas_note_rows',
            'Adressen' => 'addresses',
            'Shipping.net' => 'shippingnet',
            'Translogica' => 'translogica',
            'Entscheidung' => 'decision',
        ]);
        if ($address0NewCompaniesImportResult) {
            $renderRows('Importprotokoll neue Firmen', $address0NewCompaniesImportResult['rows'] ?? [], [
                'UID' => 'uid',
                'Name' => 'name',
                'Kunden-ID' => 'customer_id',
                'Adresse' => 'source_address',
                'Shipping.net' => 'shippingnet',
                'Translogica' => 'translogica',
                'Import' => 'import_message',
            ]);
        }
        $renderRows('Niederlassungs-/Projekt-Prueffälle', $address0Result['examples']['branch_project'] ?? [], [
            'UID' => 'uid',
            'Name' => 'name',
            'Zeilen' => 'rows',
            'Adressen' => 'addresses',
            'Shipping.net' => 'shippingnet',
            'Translogica' => 'translogica',
            'Entscheidung' => 'decision',
        ]);
        $renderRows('Bestehende UID, kein Neuimport', $address0Result['examples']['existing_skipped'] ?? [], [
            'UID' => 'uid',
            'Kunde' => 'customer_name',
            'Importname' => 'source_name',
            'Grund' => 'reason',
        ]);
        $renderRows('Datensaetze ohne UID - kein Import', $address0Result['examples']['missing_uid'] ?? [], [
            'Typ' => 'type',
            'Name' => 'name',
            'Strasse' => 'street',
            'PLZ' => 'zip',
            'Ort' => 'city',
            'Entscheidung' => 'decision',
        ]);
    }
    page_end(); exit;

};
