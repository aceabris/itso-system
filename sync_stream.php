<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/error.log');
set_time_limit(0);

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

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('X-Accel-Buffering: no');

function sendSyncEvent(string $event, array $payload): void
{
    echo "event: {$event}\n";
    echo 'data: ' . json_encode($payload) . "\n\n";

    if (function_exists('ob_flush')) {
        @ob_flush();
    }

    flush();
}

if (!isLoggedIn()) {
    sendSyncEvent('failure', ['message' => 'You must be logged in to run sync.']);
    exit;
}

if (!isAdmin()) {
    sendSyncEvent('failure', ['message' => 'Only admin users can run database sync.']);
    exit;
}

$csrfToken = $_GET['sync_csrf_token'] ?? '';
$sessionToken = $_SESSION['sync_csrf_token'] ?? '';

if (!$csrfToken || !$sessionToken || !hash_equals($sessionToken, $csrfToken)) {
    sendSyncEvent('failure', ['message' => 'Invalid sync request token. Please refresh the page and try again.']);
    exit;
}

$syncAction = $_GET['sync_action'] ?? '';
$triggeredBy = getCurrentUsername() ?? 'unknown';
$config = require __DIR__ . '/config/sync_config.php';

session_write_close();

try {
    $syncService = new DatabaseSyncService($conn, $config);
    $syncService->setSelectedTables(extractRequestedSyncTables($_GET));
    $syncService->setProgressCallback(function (array $progress): void {
        sendSyncEvent('progress', $progress);
    });

    if ($syncAction === 'push_to_online') {
        $syncResult = $syncService->syncToOnline($triggeredBy);
        $feedback = [
            'type' => $syncResult['success'] ? 'success' : 'error',
            'message' => $syncResult['success']
                ? 'Local data was synced to the online database successfully.'
                : 'Sync to online finished with warnings. Review the per-table results below.'
        ];
    } elseif ($syncAction === 'pull_from_online') {
        $syncResult = $syncService->syncToLocalFromOnline($triggeredBy);
        $feedback = [
            'type' => $syncResult['success'] ? 'success' : 'error',
            'message' => $syncResult['success']
                ? 'Online data was synced to the local database successfully.'
                : 'Sync to local finished with warnings. Review the per-table results below.'
        ];
    } else {
        throw new RuntimeException('Unknown sync action requested.');
    }

    session_start();
    $_SESSION['sync_feedback'] = $feedback;
    $_SESSION['sync_result'] = $syncResult;
    session_write_close();

    sendSyncEvent('complete', [
        'message' => $feedback['message'],
        'type' => $feedback['type'],
        'summary' => $syncResult
    ]);
} catch (Throwable $error) {
    error_log('Database sync stream error: ' . $error->getMessage());

    session_start();
    $_SESSION['sync_feedback'] = [
        'type' => 'error',
        'message' => $error->getMessage()
    ];
    $_SESSION['sync_result'] = null;
    session_write_close();

    sendSyncEvent('failure', ['message' => $error->getMessage()]);
}
