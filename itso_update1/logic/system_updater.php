<?php

require_once __DIR__ . '/itso_auth.php';
require_once __DIR__ . '/../database.php';

function updaterGetConfig(): array
{
    static $config;

    if ($config === null) {
        $config = require __DIR__ . '/../config/updater.php';
    }

    return $config;
}

function updaterProjectRoot(): string
{
    return dirname(__DIR__);
}

function updaterEnvironmentMode(): string
{
    $mode = strtolower((string)(updaterGetConfig()['environment_mode'] ?? 'live'));
    $valid = ['local', 'live', 'both'];

    return in_array($mode, $valid, true) ? $mode : 'live';
}

function updaterExportEnabled(): bool
{
    return in_array(updaterEnvironmentMode(), ['local', 'both'], true);
}

function updaterImportEnabled(): bool
{
    return in_array(updaterEnvironmentMode(), ['live', 'both'], true);
}

function updaterEnsureDirectories(): void
{
    $config = updaterGetConfig();
    $paths = [
        $config['updates_root'] ?? '',
        $config['packages_dir'] ?? '',
        $config['temp_dir'] ?? '',
        $config['backups_dir'] ?? '',
        $config['logs_dir'] ?? '',
        $config['state_dir'] ?? ''
    ];

    foreach ($paths as $path) {
        if ($path === '') {
            continue;
        }

        if (!is_dir($path)) {
            @mkdir($path, 0775, true);
        }
    }
}

function updaterCsrfToken(): string
{
    if (empty($_SESSION['updater_csrf_token'])) {
        $_SESSION['updater_csrf_token'] = bin2hex(random_bytes(32));
    }

    return (string)$_SESSION['updater_csrf_token'];
}

function updaterVerifyCsrf(?string $token): bool
{
    $sessionToken = (string)($_SESSION['updater_csrf_token'] ?? '');
    return $sessionToken !== '' && is_string($token) && hash_equals($sessionToken, $token);
}

function updaterSanitizeVersion(string $version): string
{
    $version = trim($version);
    $version = preg_replace('/[^A-Za-z0-9._-]/', '', $version);
    return $version !== '' ? $version : '0.0.0';
}

function updaterNormalizeRelativePath(string $path): ?string
{
    $path = str_replace('\\', '/', trim($path));

    if ($path === '' || strpos($path, "\0") !== false) {
        return null;
    }

    if (preg_match('/^[A-Za-z]:\//', $path) || str_starts_with($path, '/')) {
        return null;
    }

    $segments = explode('/', $path);
    $normalized = [];

    foreach ($segments as $segment) {
        if ($segment === '' || $segment === '.') {
            continue;
        }

        if ($segment === '..') {
            return null;
        }

        if (strpos($segment, ':') !== false) {
            return null;
        }

        $normalized[] = $segment;
    }

    if ($normalized === []) {
        return null;
    }

    return implode('/', $normalized);
}

function updaterIsProtectedPath(string $path): bool
{
    $normalizedPath = updaterNormalizeRelativePath($path);
    if ($normalizedPath === null) {
        return true;
    }

    $normalizedPath = ltrim($normalizedPath, '/');
    $basename = strtolower((string)basename($normalizedPath));
    $protected = updaterGetConfig()['protected_paths'] ?? [];

    if ($basename === '.env') {
        return true;
    }

    foreach ($protected as $protectedPath) {
        $protectedNormalized = str_replace('\\', '/', trim((string)$protectedPath));
        $protectedNormalized = ltrim($protectedNormalized, '/');

        if ($protectedNormalized === '') {
            continue;
        }

        if (str_ends_with($protectedNormalized, '/')) {
            $dirPrefix = rtrim($protectedNormalized, '/') . '/';
            if ($normalizedPath === rtrim($protectedNormalized, '/') || str_starts_with($normalizedPath, $dirPrefix)) {
                return true;
            }
            continue;
        }

        if (strcasecmp($normalizedPath, $protectedNormalized) === 0) {
            return true;
        }
    }

    return false;
}

function updaterIsAllowedExportPath(string $path): bool
{
    $normalizedPath = updaterNormalizeRelativePath($path);
    if ($normalizedPath === null || updaterIsProtectedPath($normalizedPath)) {
        return false;
    }

    $config = updaterGetConfig();
    $basename = basename($normalizedPath);
    if (in_array($basename, $config['always_allow_files'] ?? [], true)) {
        return true;
    }

    $extension = strtolower((string)pathinfo($normalizedPath, PATHINFO_EXTENSION));
    return $extension !== '' && in_array($extension, $config['allowed_extensions'] ?? [], true);
}

function updaterAbsolutePath(string $relativePath): string
{
    return updaterProjectRoot() . '/' . str_replace('\\', '/', $relativePath);
}

function updaterListExportableFiles(): array
{
    $root = updaterProjectRoot();
    $directory = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
    $iterator = new RecursiveIteratorIterator($directory, RecursiveIteratorIterator::SELF_FIRST);
    $files = [];

    foreach ($iterator as $item) {
        $fullPath = str_replace('\\', '/', $item->getPathname());
        $relativePath = substr($fullPath, strlen(str_replace('\\', '/', $root)) + 1);

        if ($relativePath === false || $relativePath === '') {
            continue;
        }

        $normalized = updaterNormalizeRelativePath($relativePath);
        if ($normalized === null) {
            continue;
        }

        if ($item->isDir()) {
            if (updaterIsProtectedPath($normalized)) {
                $iterator->next();
            }
            continue;
        }

        if (!updaterIsAllowedExportPath($normalized)) {
            continue;
        }

        $files[] = $normalized;
    }

    sort($files, SORT_NATURAL | SORT_FLAG_CASE);
    return array_values(array_unique($files));
}

function updaterGroupFilesByDirectory(array $files): array
{
    $grouped = [];

    foreach ($files as $file) {
        $normalized = updaterNormalizeRelativePath((string)$file);
        if ($normalized === null) {
            continue;
        }

        $directory = dirname($normalized);
        $directory = $directory === '.' ? 'Project Root' : $directory;
        $grouped[$directory][] = $normalized;
    }

    ksort($grouped, SORT_NATURAL | SORT_FLAG_CASE);

    foreach ($grouped as &$directoryFiles) {
        sort($directoryFiles, SORT_NATURAL | SORT_FLAG_CASE);
    }
    unset($directoryFiles);

    return $grouped;
}

function updaterReadCurrentVersion(): array
{
    $config = updaterGetConfig();
    $file = (string)($config['current_version_file'] ?? '');

    if ($file === '' || !is_file($file)) {
        return [
            'version' => 'Not set',
            'system' => $config['system_name'] ?? 'System',
            'exported_at' => null,
            'notes' => ''
        ];
    }

    $content = @file_get_contents($file);
    $decoded = json_decode((string)$content, true);

    if (!is_array($decoded)) {
        return [
            'version' => 'Unknown',
            'system' => $config['system_name'] ?? 'System',
            'exported_at' => null,
            'notes' => ''
        ];
    }

    return $decoded;
}

function updaterWriteCurrentVersion(array $versionData): bool
{
    updaterEnsureDirectories();
    $config = updaterGetConfig();
    $file = (string)($config['current_version_file'] ?? '');

    if ($file === '') {
        return false;
    }

    return @file_put_contents(
        $file,
        json_encode($versionData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
    ) !== false;
}

function updaterWriteLog(string $message, string $level = 'INFO', array $context = []): void
{
    updaterEnsureDirectories();
    $config = updaterGetConfig();
    $logDir = (string)($config['logs_dir'] ?? '');

    if ($logDir === '') {
        return;
    }

    $line = sprintf(
        "[%s] [%s] %s",
        date('Y-m-d H:i:s'),
        strtoupper($level),
        $message
    );

    if ($context !== []) {
        $line .= ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    $line .= PHP_EOL;
    @file_put_contents($logDir . '/updater-' . date('Y-m-d') . '.log', $line, FILE_APPEND);
}

function updaterVerifyAdminPassword(int $userId, string $password): bool
{
    global $conn;

    if ($userId <= 0 || $password === '' || !$conn instanceof mysqli) {
        return false;
    }

    $sql = "SELECT password, role FROM users WHERE user_id = ? LIMIT 1";
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!is_array($user) || ($user['role'] ?? '') !== 'admin') {
        return false;
    }

    return hash_equals((string)$user['password'], $password);
}

function updaterSetMaintenanceMode(bool $enabled): bool
{
    updaterEnsureDirectories();
    $config = updaterGetConfig();
    $flagFile = (string)($config['maintenance_flag_file'] ?? '');

    if ($flagFile === '') {
        return false;
    }

    if ($enabled) {
        return @file_put_contents($flagFile, date('c')) !== false;
    }

    if (is_file($flagFile)) {
        return @unlink($flagFile);
    }

    return true;
}

function updaterIsMaintenanceMode(): bool
{
    $config = updaterGetConfig();
    $flagFile = (string)($config['maintenance_flag_file'] ?? '');

    return $flagFile !== '' && is_file($flagFile);
}

function updaterMakeTempDirectory(string $prefix): string
{
    updaterEnsureDirectories();
    $base = rtrim((string)(updaterGetConfig()['temp_dir'] ?? ''), '/\\');
    $path = $base . '/' . $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
    @mkdir($path, 0775, true);

    return $path;
}

function updaterDeleteDirectory(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }

    @rmdir($directory);
}

function updaterEnsureParentDirectory(string $filePath): bool
{
    $parent = dirname($filePath);

    if (is_dir($parent)) {
        return true;
    }

    return @mkdir($parent, 0775, true);
}

function updaterCopyFile(string $source, string $destination): bool
{
    if (!is_file($source)) {
        return false;
    }

    if (!updaterEnsureParentDirectory($destination)) {
        return false;
    }

    return @copy($source, $destination);
}

function updaterBuildVersionData(string $version, string $notes, string $exportedBy): array
{
    $config = updaterGetConfig();

    return [
        'version' => updaterSanitizeVersion($version),
        'system' => (string)($config['system_name'] ?? 'System'),
        'exported_at' => date('Y-m-d H:i:s'),
        'notes' => trim($notes),
        'exported_by' => $exportedBy
    ];
}

function updaterBuildManifest(array $files): array
{
    $normalized = [];

    foreach ($files as $file) {
        $path = updaterNormalizeRelativePath((string)$file);
        if ($path === null || !updaterIsAllowedExportPath($path)) {
            continue;
        }
        $normalized[] = $path;
    }

    $normalized = array_values(array_unique($normalized));
    sort($normalized, SORT_NATURAL | SORT_FLAG_CASE);

    return [
        'replace' => $normalized,
        'skip' => updaterGetConfig()['protected_paths'] ?? []
    ];
}

function updaterCreateExportPackage(string $version, string $notes, array $selectedFiles, string $exportedBy): array
{
    updaterEnsureDirectories();

    if (!class_exists('ZipArchive')) {
        return [
            'success' => false,
            'message' => 'ZipArchive is not available on this PHP host.'
        ];
    }

    $eligibleFiles = array_flip(updaterListExportableFiles());
    $filesToPackage = [];

    foreach ($selectedFiles as $selectedFile) {
        $normalized = updaterNormalizeRelativePath((string)$selectedFile);
        if ($normalized === null || !isset($eligibleFiles[$normalized])) {
            continue;
        }

        $filesToPackage[] = $normalized;
    }

    $filesToPackage = array_values(array_unique($filesToPackage));

    if ($filesToPackage === []) {
        return [
            'success' => false,
            'message' => 'Select at least one allowed application file to export.'
        ];
    }

    $safeVersion = updaterSanitizeVersion($version);
    $versionData = updaterBuildVersionData($safeVersion, $notes, $exportedBy);
    $manifest = updaterBuildManifest($filesToPackage);
    $packageFilename = sprintf('update_%s_%s.zip', $safeVersion, date('Ymd_His'));
    $packagePath = rtrim((string)(updaterGetConfig()['packages_dir'] ?? ''), '/\\') . '/' . $packageFilename;

    $zip = new ZipArchive();
    if ($zip->open($packagePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return [
            'success' => false,
            'message' => 'Failed to create the update ZIP package.'
        ];
    }

    $zip->addFromString('version.json', json_encode($versionData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    foreach ($manifest['replace'] as $relativePath) {
        $absolutePath = updaterAbsolutePath($relativePath);
        if (!is_file($absolutePath)) {
            continue;
        }
        $zip->addFile($absolutePath, $relativePath);
    }

    $zip->close();

    updaterWriteCurrentVersion($versionData + ['source' => 'local-export']);
    updaterWriteLog('Export package created.', 'INFO', [
        'package' => $packageFilename,
        'version' => $safeVersion,
        'file_count' => count($manifest['replace']),
        'user' => $exportedBy
    ]);

    return [
        'success' => true,
        'message' => 'Update package created successfully.',
        'package_name' => $packageFilename,
        'package_path' => $packagePath,
        'version' => $versionData,
        'manifest' => $manifest
    ];
}

function updaterExtractZipSafely(string $zipPath, string $tempDirectory): array
{
    $zip = new ZipArchive();

    if ($zip->open($zipPath) !== true) {
        return [
            'success' => false,
            'message' => 'Unable to open the uploaded ZIP package.'
        ];
    }

    $entries = [];

    for ($index = 0; $index < $zip->numFiles; $index++) {
        $entryName = (string)$zip->getNameIndex($index);
        $entryName = str_replace('\\', '/', $entryName);

        if ($entryName === '' || str_ends_with($entryName, '/')) {
            continue;
        }

        $normalized = updaterNormalizeRelativePath($entryName);
        if ($normalized === null) {
            $zip->close();
            return [
                'success' => false,
                'message' => 'Package validation failed because an invalid path was found.',
                'invalid_path' => $entryName
            ];
        }

        $stream = $zip->getStream($entryName);
        if (!is_resource($stream)) {
            $zip->close();
            return [
                'success' => false,
                'message' => 'Package validation failed because a file could not be read.',
                'invalid_path' => $entryName
            ];
        }

        $targetPath = $tempDirectory . '/' . $normalized;
        if (!updaterEnsureParentDirectory($targetPath)) {
            fclose($stream);
            $zip->close();
            return [
                'success' => false,
                'message' => 'Unable to prepare the temporary extraction folder.'
            ];
        }

        $destination = @fopen($targetPath, 'wb');
        if (!is_resource($destination)) {
            fclose($stream);
            $zip->close();
            return [
                'success' => false,
                'message' => 'Unable to extract the uploaded ZIP package.'
            ];
        }

        while (!feof($stream)) {
            fwrite($destination, (string)fread($stream, 8192));
        }

        fclose($stream);
        fclose($destination);
        $entries[] = $normalized;
    }

    $zip->close();

    return [
        'success' => true,
        'entries' => $entries
    ];
}

function updaterReadPackageJson(string $filePath): ?array
{
    if (!is_file($filePath)) {
        return null;
    }

    $content = @file_get_contents($filePath);
    $decoded = json_decode((string)$content, true);

    return is_array($decoded) ? $decoded : null;
}

function updaterValidatePackageMetadata(string $tempDirectory): array
{
    $manifestPath = $tempDirectory . '/manifest.json';
    $versionPath = $tempDirectory . '/version.json';
    $manifest = updaterReadPackageJson($manifestPath);
    $version = updaterReadPackageJson($versionPath);

    if (!is_array($manifest) || !isset($manifest['replace']) || !is_array($manifest['replace'])) {
        return [
            'success' => false,
            'message' => 'Package is missing a valid manifest.json file.'
        ];
    }

    if (!is_array($version) || !isset($version['version'])) {
        return [
            'success' => false,
            'message' => 'Package is missing a valid version.json file.'
        ];
    }

    $replace = [];
    foreach ($manifest['replace'] as $replacePath) {
        $normalized = updaterNormalizeRelativePath((string)$replacePath);
        if ($normalized === null) {
            return [
                'success' => false,
                'message' => 'Package manifest contains an invalid file path.',
                'invalid_path' => $replacePath
            ];
        }
        $replace[] = $normalized;
    }

    $manifest['replace'] = array_values(array_unique($replace));
    $manifest['skip'] = is_array($manifest['skip'] ?? null) ? $manifest['skip'] : [];

    return [
        'success' => true,
        'manifest' => $manifest,
        'version' => $version
    ];
}

function updaterCreateBackupDirectory(string $version): string
{
    updaterEnsureDirectories();
    $base = rtrim((string)(updaterGetConfig()['backups_dir'] ?? ''), '/\\');
    $directory = $base . '/' . date('Ymd_His') . '_' . updaterSanitizeVersion($version);
    @mkdir($directory, 0775, true);

    return $directory;
}

function updaterImportPackage(array $uploadedFile, int $adminUserId, string $confirmPassword = ''): array
{
    updaterEnsureDirectories();
    $config = updaterGetConfig();
    $result = [
        'success' => false,
        'status' => 'failed',
        'message' => '',
        'uploaded_package' => null,
        'uploaded_version' => null,
        'current_version' => updaterReadCurrentVersion(),
        'files_replaced' => [],
        'files_skipped' => [],
        'files_missing' => [],
        'warnings' => [],
        'errors' => [],
        'backup_folder' => null
    ];

    if (!class_exists('ZipArchive')) {
        $result['message'] = 'ZipArchive is not available on this PHP host.';
        $result['errors'][] = $result['message'];
        return $result;
    }

    if (($config['require_password_confirmation'] ?? false) && !updaterVerifyAdminPassword($adminUserId, $confirmPassword)) {
        $result['message'] = 'Admin password confirmation failed.';
        $result['errors'][] = $result['message'];
        return $result;
    }

    if (($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $result['message'] = 'Please choose a valid ZIP file to import.';
        $result['errors'][] = $result['message'];
        return $result;
    }

    $originalName = (string)($uploadedFile['name'] ?? 'update.zip');
    $extension = strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION));
    if ($extension !== 'zip') {
        $result['message'] = 'Only ZIP update packages are allowed.';
        $result['errors'][] = $result['message'];
        return $result;
    }

    $size = (int)($uploadedFile['size'] ?? 0);
    if ($size <= 0 || $size > (int)($config['max_upload_size_bytes'] ?? 0)) {
        $result['message'] = 'The uploaded ZIP package is empty or exceeds the size limit.';
        $result['errors'][] = $result['message'];
        return $result;
    }

    $safeBaseName = preg_replace('/[^A-Za-z0-9._-]/', '_', pathinfo($originalName, PATHINFO_FILENAME));
    $storedPackageName = $safeBaseName . '_' . date('Ymd_His') . '.zip';
    $storedPackagePath = rtrim((string)($config['packages_dir'] ?? ''), '/\\') . '/' . $storedPackageName;

    if (!@move_uploaded_file((string)$uploadedFile['tmp_name'], $storedPackagePath)) {
        $result['message'] = 'Failed to store the uploaded ZIP package.';
        $result['errors'][] = $result['message'];
        return $result;
    }

    $result['uploaded_package'] = $storedPackageName;
    $tempDirectory = updaterMakeTempDirectory('import');
    $extract = updaterExtractZipSafely($storedPackagePath, $tempDirectory);

    if (!($extract['success'] ?? false)) {
        $result['message'] = (string)($extract['message'] ?? 'Package extraction failed.');
        $result['errors'][] = $result['message'];
        updaterDeleteDirectory($tempDirectory);
        updaterWriteLog('Package validation failed before apply.', 'ERROR', [
            'package' => $storedPackageName,
            'reason' => $result['message']
        ]);
        return $result;
    }

    $metadata = updaterValidatePackageMetadata($tempDirectory);
    if (!($metadata['success'] ?? false)) {
        $result['message'] = (string)($metadata['message'] ?? 'Package metadata validation failed.');
        $result['errors'][] = $result['message'];
        updaterDeleteDirectory($tempDirectory);
        updaterWriteLog('Package metadata validation failed.', 'ERROR', [
            'package' => $storedPackageName,
            'reason' => $result['message']
        ]);
        return $result;
    }

    $manifest = $metadata['manifest'];
    $version = $metadata['version'];
    $result['uploaded_version'] = $version;
    $backupDirectory = updaterCreateBackupDirectory((string)($version['version'] ?? 'unknown'));
    $result['backup_folder'] = str_replace('\\', '/', $backupDirectory);

    updaterSetMaintenanceMode(true);

    try {
        foreach ($manifest['replace'] as $relativePath) {
            $normalized = updaterNormalizeRelativePath($relativePath);

            if ($normalized === null) {
                $result['warnings'][] = 'Skipped invalid manifest path: ' . $relativePath;
                $result['files_skipped'][] = $relativePath;
                continue;
            }

            if (updaterIsProtectedPath($normalized)) {
                $result['warnings'][] = 'Protected path skipped: ' . $normalized;
                $result['files_skipped'][] = $normalized;
                continue;
            }

            if (!updaterIsAllowedExportPath($normalized)) {
                $result['warnings'][] = 'Disallowed file type skipped: ' . $normalized;
                $result['files_skipped'][] = $normalized;
                continue;
            }

            $sourcePath = $tempDirectory . '/' . $normalized;
            if (!is_file($sourcePath)) {
                $result['warnings'][] = 'File declared in manifest but missing in package: ' . $normalized;
                $result['files_missing'][] = $normalized;
                continue;
            }

            $destinationPath = updaterAbsolutePath($normalized);

            if (is_file($destinationPath)) {
                $backupPath = $backupDirectory . '/' . $normalized;
                if (!updaterCopyFile($destinationPath, $backupPath)) {
                    $result['errors'][] = 'Backup failed for ' . $normalized . '. File was left unchanged.';
                    $result['files_skipped'][] = $normalized;
                    continue;
                }
            }

            if (!updaterCopyFile($sourcePath, $destinationPath)) {
                $result['errors'][] = 'Failed to replace ' . $normalized . '.';
                $result['files_skipped'][] = $normalized;
                continue;
            }

            $result['files_replaced'][] = $normalized;
        }
    } finally {
        updaterSetMaintenanceMode(false);
        updaterDeleteDirectory($tempDirectory);
    }

    if ($result['files_replaced'] === []) {
        $result['message'] = 'No live files were updated.';
        $result['status'] = $result['errors'] === [] ? 'warning' : 'failed';
        $result['success'] = false;
    } elseif ($result['errors'] === []) {
        $result['message'] = 'Update package applied successfully.';
        $result['status'] = 'success';
        $result['success'] = true;
        updaterWriteCurrentVersion($version + [
            'imported_at' => date('Y-m-d H:i:s'),
            'source' => 'live-import',
            'package' => $storedPackageName
        ]);
    } else {
        $result['message'] = 'Update package applied with warnings. Some files were not updated.';
        $result['status'] = 'partial';
        $result['success'] = true;
    }

    updaterWriteLog('Import package processed.', $result['errors'] === [] ? 'INFO' : 'WARNING', [
        'package' => $storedPackageName,
        'version' => $version['version'] ?? 'unknown',
        'replaced' => count($result['files_replaced']),
        'skipped' => count($result['files_skipped']),
        'missing' => count($result['files_missing']),
        'errors' => count($result['errors']),
        'backup_folder' => $result['backup_folder']
    ]);

    return $result;
}

function updaterRelativeStoragePath(?string $absolutePath): ?string
{
    if (!is_string($absolutePath) || $absolutePath === '') {
        return null;
    }

    $config = updaterGetConfig();
    $packagesDir = str_replace('\\', '/', (string)($config['packages_dir'] ?? ''));
    $absolutePath = str_replace('\\', '/', $absolutePath);

    if (!str_starts_with($absolutePath, $packagesDir . '/')) {
        return null;
    }

    return basename($absolutePath);
}

function updaterReadPackageForDownload(string $packageName): ?array
{
    $safeName = basename($packageName);
    if ($safeName === '' || !preg_match('/\.zip$/i', $safeName)) {
        return null;
    }

    $path = rtrim((string)(updaterGetConfig()['packages_dir'] ?? ''), '/\\') . '/' . $safeName;
    if (!is_file($path)) {
        return null;
    }

    return [
        'path' => $path,
        'name' => $safeName
    ];
}
