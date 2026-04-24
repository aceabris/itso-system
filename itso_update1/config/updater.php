<?php

$updaterProjectRoot = dirname(__DIR__);
$updaterDetectedMode = 'live';
$updaterHttpHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
$updaterServerName = strtolower((string)($_SERVER['SERVER_NAME'] ?? ''));

if (
    $updaterHttpHost === 'localhost'
    || $updaterHttpHost === '127.0.0.1'
    || $updaterServerName === 'localhost'
    || $updaterServerName === '127.0.0.1'
) {
    $updaterDetectedMode = 'local';
}

return [
    'system_name' => 'RFID Attendance System',
    'environment_mode' => $updaterDetectedMode,
    'require_password_confirmation' => true,
    'max_upload_size_bytes' => 50 * 1024 * 1024,
    'updates_root' => $updaterProjectRoot . '/updates',
    'packages_dir' => $updaterProjectRoot . '/updates/packages',
    'temp_dir' => $updaterProjectRoot . '/updates/temp',
    'backups_dir' => $updaterProjectRoot . '/updates/backups',
    'logs_dir' => $updaterProjectRoot . '/updates/logs',
    'state_dir' => $updaterProjectRoot . '/updates/state',
    'current_version_file' => $updaterProjectRoot . '/updates/state/current_version.json',
    'maintenance_flag_file' => $updaterProjectRoot . '/updates/state/maintenance.flag',
    'allowed_extensions' => [
        'php',
        'html',
        'css',
        'js',
        'json',
        'txt',
        'md',
        'png',
        'jpg',
        'jpeg',
        'gif',
        'svg',
        'webp',
        'ico',
        'woff',
        'woff2',
        'ttf',
        'eot'
    ],
    'always_allow_files' => [
        '.htaccess'
    ],
    'protected_paths' => [
        '.env',
        'database.php',
        'config/database.php',
        'config/db.php',
        'config/sync_config.php',
        'uploads/',
        'user_uploads/',
        'user_photos/',
        'logs/',
        'cache/',
        'sessions/',
        'updates/'
    ]
];
