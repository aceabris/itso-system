<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/error.log');

date_default_timezone_set('Asia/Manila');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/logic/itso_auth.php';
require_once __DIR__ . '/logic/database_sync.php';

function extractRequestedSyncTables(array $request): array
{
    $tables = $request['sync_tables'] ?? [];

    if (!is_array($tables)) {
        return [];
    }

    $normalized = [];
    foreach ($tables as $tableName) {
        $tableName = trim((string)$tableName);
        if ($tableName !== '') {
            $normalized[] = $tableName;
        }
    }

    return array_values(array_unique($normalized));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php?tab=users');
    exit;
}

if (!isLoggedIn()) {
    header('Location: itso-login.php');
    exit;
}

if (!isAdmin()) {
    $_SESSION['sync_feedback'] = [
        'type' => 'error',
        'message' => 'Only admin users can run database sync.'
    ];
    header('Location: dashboard.php?tab=users');
    exit;
}

$csrfToken = $_POST['sync_csrf_token'] ?? '';
$sessionToken = $_SESSION['sync_csrf_token'] ?? '';

if (!$csrfToken || !$sessionToken || !hash_equals($sessionToken, $csrfToken)) {
    $_SESSION['sync_feedback'] = [
        'type' => 'error',
        'message' => 'Invalid sync request token. Please refresh the page and try again.'
    ];
    header('Location: dashboard.php?tab=users');
    exit;
}

$syncAction = $_POST['sync_action'] ?? '';
$config = require __DIR__ . '/config/sync_config.php';
$syncService = new DatabaseSyncService($conn, $config);
$syncService->setSelectedTables(extractRequestedSyncTables($_POST));
$triggeredBy = getCurrentUsername() ?? 'unknown';

try {
    if ($syncAction === 'push_to_online') {
        $syncResult = $syncService->syncToOnline($triggeredBy);
        $message = $syncResult['success']
            ? 'Local data was synced to the online database successfully.'
            : 'Sync to online finished with warnings. Review the per-table results below.';
        $type = $syncResult['success'] ? 'success' : 'error';
    } elseif ($syncAction === 'pull_from_online') {
        $syncResult = $syncService->syncToLocalFromOnline($triggeredBy);
        $message = $syncResult['success']
            ? 'Online data was synced to the local database successfully.'
            : 'Sync to local finished with warnings. Review the per-table results below.';
        $type = $syncResult['success'] ? 'success' : 'error';
    } else {
        throw new RuntimeException('Unknown sync action requested.');
    }

    $_SESSION['sync_feedback'] = [
        'type' => $type,
        'message' => $message
    ];
    $_SESSION['sync_result'] = $syncResult;
} catch (Throwable $error) {
    error_log('Database sync error: ' . $error->getMessage());

    $_SESSION['sync_feedback'] = [
        'type' => 'error',
        'message' => $error->getMessage()
    ];
    $_SESSION['sync_result'] = null;
}

header('Location: dashboard.php?tab=users');
exit;
