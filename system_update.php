<?php

require_once __DIR__ . '/logic/itso_auth.php';
require_once __DIR__ . '/logic/system_updater.php';

requireLogin();

if (!isAdmin()) {
    header('Location: dashboard.php');
    exit;
}

updaterEnsureDirectories();

function renderUpdateList(array $items, string $emptyMessage): string
{
    if ($items === []) {
        return '<p class="muted">' . htmlspecialchars($emptyMessage) . '</p>';
    }

    $html = '<ul class="result-list">';
    foreach ($items as $item) {
        $html .= '<li>' . htmlspecialchars((string)$item) . '</li>';
    }
    $html .= '</ul>';

    return $html;
}

$mode = updaterEnvironmentMode();
$config = updaterGetConfig();
$exportEnabled = updaterExportEnabled();
$importEnabled = updaterImportEnabled();
$currentVersion = updaterReadCurrentVersion();
$allExportableFiles = updaterListExportableFiles();
$groupedExportableFiles = updaterGroupFilesByDirectory($allExportableFiles);
$selectedFiles = $allExportableFiles;
$exportResult = null;
$importResult = null;
$pageError = '';

if (isset($_GET['action']) && $_GET['action'] === 'download' && $exportEnabled) {
    $package = updaterReadPackageForDownload((string)($_GET['package'] ?? ''));

    if ($package === null) {
        http_response_code(404);
        exit('Package not found.');
    }

    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($package['path']));
    header('Content-Disposition: attachment; filename="' . basename($package['name']) . '"');
    readfile($package['path']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!updaterVerifyCsrf($_POST['csrf_token'] ?? null)) {
        $pageError = 'The security token is invalid or expired. Please refresh the page and try again.';
    } else {
        $action = (string)($_POST['updater_action'] ?? '');

        if ($action === 'export_package' && $exportEnabled) {
            $selectedFiles = array_map('strval', (array)($_POST['selected_files'] ?? []));
            $exportResult = updaterCreateExportPackage(
                (string)($_POST['version'] ?? ''),
                (string)($_POST['notes'] ?? ''),
                $selectedFiles,
                getCurrentUsername() ?? 'admin'
            );

            if (($exportResult['success'] ?? false) === true) {
                $currentVersion = updaterReadCurrentVersion();
            }
        } elseif ($action === 'import_package' && $importEnabled) {
            $importResult = updaterImportPackage(
                $_FILES['update_package'] ?? [],
                (int)(getCurrentUserId() ?? 0),
                (string)($_POST['confirm_password'] ?? '')
            );

            if (($importResult['success'] ?? false) === true) {
                $currentVersion = updaterReadCurrentVersion();
            }
        }
    }
}

$selectedLookup = array_fill_keys(array_map('strval', $selectedFiles), true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Update</title>
    <style>
        :root {
            --bg: #f3f6fb;
            --card: #ffffff;
            --line: #dbe4f0;
            --text: #1f2937;
            --muted: #64748b;
            --primary: #0f4c81;
            --primary-soft: #e8f1fb;
            --success: #166534;
            --success-soft: #dcfce7;
            --warning: #92400e;
            --warning-soft: #fef3c7;
            --danger: #991b1b;
            --danger-soft: #fee2e2;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: "Segoe UI", Tahoma, sans-serif;
            background: linear-gradient(180deg, #eef4fb 0%, #f8fafc 45%, #eef2f7 100%);
            color: var(--text);
        }

        .page {
            max-width: 1280px;
            margin: 0 auto;
            padding: 28px 18px 40px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .topbar h1 {
            margin: 0;
            font-size: 30px;
        }

        .topbar p {
            margin: 8px 0 0;
            color: var(--muted);
        }

        .back-link,
        .button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 16px;
            border-radius: 10px;
            border: 1px solid transparent;
            background: var(--primary);
            color: #fff;
            text-decoration: none;
            cursor: pointer;
            font-weight: 600;
        }

        .button.secondary,
        .back-link.secondary {
            background: #fff;
            color: var(--text);
            border-color: var(--line);
        }

        .layout {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 20px;
        }

        .card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
        }

        .card h2,
        .card h3 {
            margin-top: 0;
        }

        .status-grid,
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
        }

        .status-box {
            padding: 14px;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid var(--line);
        }

        .status-box strong {
            display: block;
            margin-bottom: 6px;
            font-size: 12px;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .notice {
            margin-bottom: 18px;
            padding: 14px 16px;
            border-radius: 12px;
            border: 1px solid transparent;
        }

        .notice.error {
            background: var(--danger-soft);
            border-color: #fca5a5;
            color: var(--danger);
        }

        .notice.success {
            background: var(--success-soft);
            border-color: #86efac;
            color: var(--success);
        }

        .notice.warning {
            background: var(--warning-soft);
            border-color: #fcd34d;
            color: var(--warning);
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 16px;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 16px;
        }

        label {
            font-weight: 600;
        }

        input[type="text"],
        input[type="password"],
        input[type="file"],
        textarea {
            width: 100%;
            padding: 12px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            font: inherit;
            background: #fff;
        }

        textarea {
            min-height: 96px;
            resize: vertical;
        }

        .file-toolbar {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        .file-groups {
            max-height: 520px;
            overflow: auto;
            border: 1px solid var(--line);
            border-radius: 14px;
            background: #fbfdff;
            padding: 14px;
        }

        .file-group + .file-group {
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid #e5edf7;
        }

        .file-group h4 {
            margin: 0 0 10px;
            color: var(--primary);
        }

        .file-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 7px 0;
            border-bottom: 1px dashed #edf2f7;
        }

        .file-item:last-child {
            border-bottom: 0;
        }

        .file-item code,
        .path-list code {
            font-size: 13px;
            background: #eff6ff;
            padding: 2px 6px;
            border-radius: 6px;
        }

        .muted {
            color: var(--muted);
        }

        .path-list {
            margin: 0;
            padding-left: 18px;
        }

        .result-sections {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 14px;
            margin-top: 16px;
        }

        .result-card {
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 14px;
            background: #fff;
        }

        .result-card h4 {
            margin-top: 0;
            margin-bottom: 10px;
        }

        .result-list {
            margin: 0;
            padding-left: 18px;
            max-height: 220px;
            overflow: auto;
        }

        .pill {
            display: inline-flex;
            padding: 5px 10px;
            border-radius: 999px;
            background: var(--primary-soft);
            color: var(--primary);
            font-size: 13px;
            font-weight: 600;
        }

        @media (max-width: 980px) {
            .layout {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="page">
        <div class="topbar">
            <div>
                <h1>System Update Center</h1>
                <p>Safe package-based updater for admin use. Export on local, import on live, and keep sensitive runtime files untouched.</p>
            </div>
            <a href="dashboard.php" class="back-link secondary">Back to Dashboard</a>
        </div>

        <?php if ($pageError !== ''): ?>
            <div class="notice error"><?php echo htmlspecialchars($pageError); ?></div>
        <?php endif; ?>

        <?php if (updaterIsMaintenanceMode()): ?>
            <div class="notice warning">Maintenance mode flag is currently active. The last update may not have finished cleanly.</div>
        <?php endif; ?>

        <div class="card" style="margin-bottom: 20px;">
            <div class="status-grid">
                <div class="status-box">
                    <strong>Environment</strong>
                    <div><?php echo htmlspecialchars(strtoupper($mode)); ?></div>
                </div>
                <div class="status-box">
                    <strong>Current Installed Version</strong>
                    <div><?php echo htmlspecialchars((string)($currentVersion['version'] ?? 'Not set')); ?></div>
                </div>
                <div class="status-box">
                    <strong>Last Version Timestamp</strong>
                    <div><?php echo htmlspecialchars((string)($currentVersion['imported_at'] ?? $currentVersion['exported_at'] ?? 'Not recorded')); ?></div>
                </div>
                <div class="status-box">
                    <strong>Protected Areas</strong>
                    <div><?php echo count((array)($config['protected_paths'] ?? [])); ?> paths</div>
                </div>
            </div>
        </div>

        <div class="layout">
            <div>
                <?php if ($exportEnabled): ?>
                    <div class="card">
                        <h2>Export Update Package</h2>
                        <p class="muted">Create a ZIP package with selected application files plus <code>manifest.json</code> and <code>version.json</code>. Protected and runtime folders stay excluded.</p>

                        <?php if (is_array($exportResult)): ?>
                            <div class="notice <?php echo ($exportResult['success'] ?? false) ? 'success' : 'error'; ?>">
                                <?php echo htmlspecialchars((string)($exportResult['message'] ?? '')); ?>
                                <?php if (($exportResult['success'] ?? false) && !empty($exportResult['package_name'])): ?>
                                    <div style="margin-top: 10px;">
                                        <a class="button" href="system_update.php?action=download&amp;package=<?php echo urlencode((string)$exportResult['package_name']); ?>">Download ZIP Package</a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(updaterCsrfToken()); ?>">
                            <input type="hidden" name="updater_action" value="export_package">

                            <div class="form-row">
                                <div class="field">
                                    <label for="version">Version Number</label>
                                    <input type="text" id="version" name="version" value="<?php echo htmlspecialchars((string)($_POST['version'] ?? ($currentVersion['version'] ?? '1.0.0'))); ?>" placeholder="1.0.5" required>
                                </div>
                                <div class="field">
                                    <label>Package Contents</label>
                                    <div class="pill"><?php echo count($allExportableFiles); ?> eligible files detected</div>
                                </div>
                            </div>

                            <div class="field">
                                <label for="notes">Release Notes</label>
                                <textarea id="notes" name="notes" placeholder="Fixed attendance logic and improved photo handling"><?php echo htmlspecialchars((string)($_POST['notes'] ?? '')); ?></textarea>
                            </div>

                            <div class="file-toolbar">
                                <strong>Select application files to include</strong>
                                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                    <button type="button" class="button secondary" onclick="setAllExportFiles(true)">Select All</button>
                                    <button type="button" class="button secondary" onclick="setAllExportFiles(false)">Clear All</button>
                                </div>
                            </div>

                            <div class="file-groups">
                                <?php foreach ($groupedExportableFiles as $groupLabel => $groupFiles): ?>
                                    <div class="file-group">
                                        <h4><?php echo htmlspecialchars($groupLabel); ?></h4>
                                        <?php foreach ($groupFiles as $filePath): ?>
                                            <label class="file-item">
                                                <input
                                                    type="checkbox"
                                                    class="export-file-checkbox"
                                                    name="selected_files[]"
                                                    value="<?php echo htmlspecialchars($filePath); ?>"
                                                    <?php echo isset($selectedLookup[$filePath]) ? 'checked' : ''; ?>
                                                >
                                                <code><?php echo htmlspecialchars($filePath); ?></code>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div style="margin-top: 18px;">
                                <button type="submit" class="button">Export Update ZIP</button>
                            </div>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="card">
                        <h2>Export Update Package</h2>
                        <div class="notice warning">Export is disabled in this environment. Set <code>environment_mode</code> to <code>local</code> or <code>both</code> in <code>config/updater.php</code> if you want this server to build packages.</div>
                    </div>
                <?php endif; ?>

                <?php if ($importEnabled): ?>
                    <div class="card" style="margin-top: 20px;">
                        <h2>Import Update Package</h2>
                        <p class="muted">Upload a ZIP package from the local system. The updater stores the upload under <code>updates/packages</code>, extracts it safely into a temp folder, validates it, backs up replaced files, and skips protected paths.</p>

                        <?php if (is_array($importResult)): ?>
                            <div class="notice <?php echo ($importResult['status'] ?? 'failed') === 'success' ? 'success' : (($importResult['status'] ?? '') === 'partial' || ($importResult['status'] ?? '') === 'warning' ? 'warning' : 'error'); ?>">
                                <?php echo htmlspecialchars((string)($importResult['message'] ?? '')); ?>
                            </div>

                            <div class="summary-grid">
                                <div class="status-box">
                                    <strong>Uploaded Package Version</strong>
                                    <div><?php echo htmlspecialchars((string)($importResult['uploaded_version']['version'] ?? 'Unknown')); ?></div>
                                </div>
                                <div class="status-box">
                                    <strong>Current Live Version</strong>
                                    <div><?php echo htmlspecialchars((string)(updaterReadCurrentVersion()['version'] ?? 'Unknown')); ?></div>
                                </div>
                                <div class="status-box">
                                    <strong>Backup Folder</strong>
                                    <div><?php echo htmlspecialchars((string)($importResult['backup_folder'] ?? 'Not created')); ?></div>
                                </div>
                                <div class="status-box">
                                    <strong>Stored Package</strong>
                                    <div><?php echo htmlspecialchars((string)($importResult['uploaded_package'] ?? 'N/A')); ?></div>
                                </div>
                            </div>

                            <div class="result-sections">
                                <div class="result-card">
                                    <h4>Files Replaced</h4>
                                    <?php echo renderUpdateList((array)($importResult['files_replaced'] ?? []), 'No files were replaced.'); ?>
                                </div>
                                <div class="result-card">
                                    <h4>Files Skipped</h4>
                                    <?php echo renderUpdateList((array)($importResult['files_skipped'] ?? []), 'No files were skipped.'); ?>
                                </div>
                                <div class="result-card">
                                    <h4>Missing In Package</h4>
                                    <?php echo renderUpdateList((array)($importResult['files_missing'] ?? []), 'No manifest entries were missing.'); ?>
                                </div>
                                <div class="result-card">
                                    <h4>Warnings</h4>
                                    <?php echo renderUpdateList((array)($importResult['warnings'] ?? []), 'No warnings were recorded.'); ?>
                                </div>
                                <div class="result-card">
                                    <h4>Errors</h4>
                                    <?php echo renderUpdateList((array)($importResult['errors'] ?? []), 'No errors were recorded.'); ?>
                                </div>
                                <div class="result-card">
                                    <h4>Package Notes</h4>
                                    <p class="muted"><?php echo nl2br(htmlspecialchars((string)($importResult['uploaded_version']['notes'] ?? 'No release notes provided.'))); ?></p>
                                </div>
                            </div>
                        <?php endif; ?>

                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(updaterCsrfToken()); ?>">
                            <input type="hidden" name="updater_action" value="import_package">

                            <div class="form-row">
                                <div class="field">
                                    <label for="update_package">ZIP Package</label>
                                    <input type="file" id="update_package" name="update_package" accept=".zip" required>
                                </div>
                                <?php if (($config['require_password_confirmation'] ?? false) === true): ?>
                                    <div class="field">
                                        <label for="confirm_password">Confirm Admin Password</label>
                                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Enter your current admin password" required>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="notice warning">
                                Protected paths are never overwritten, even if they appear inside the uploaded ZIP or inside <code>manifest.json</code>.
                            </div>

                            <button type="submit" class="button">Import Update ZIP</button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="card" style="margin-top: 20px;">
                        <h2>Import Update Package</h2>
                        <div class="notice warning">Import is disabled in this environment. Set <code>environment_mode</code> to <code>live</code> or <code>both</code> in <code>config/updater.php</code> if this server should apply updates.</div>
                    </div>
                <?php endif; ?>
            </div>

            <div>
                <div class="card">
                    <h3>Protected Paths</h3>
                    <p class="muted">These paths are excluded from both export and import by default.</p>
                    <ul class="path-list">
                        <?php foreach ((array)($config['protected_paths'] ?? []) as $protectedPath): ?>
                            <li><code><?php echo htmlspecialchars((string)$protectedPath); ?></code></li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="card" style="margin-top: 20px;">
                    <h3>Updater Storage</h3>
                    <ul class="path-list">
                        <li><code>updates/packages/</code> stores exported and uploaded ZIP files.</li>
                        <li><code>updates/temp/</code> holds temporary extracted package contents during validation.</li>
                        <li><code>updates/backups/</code> stores backups of files replaced during import.</li>
                        <li><code>updates/logs/</code> stores detailed updater logs.</li>
                        <li><code>updates/state/current_version.json</code> stores the latest successful version info.</li>
                    </ul>
                </div>

                <div class="card" style="margin-top: 20px;">
                    <h3>Manifest Rules</h3>
                    <ul class="path-list">
                        <li>Only <code>manifest.json</code> listed files are candidates for replacement.</li>
                        <li>Missing files in the package are logged and skipped.</li>
                        <li>Protected paths stay untouched even if the package tries to include them.</li>
                        <li>Live files are backed up before any replacement is attempted.</li>
                        <li>No live file deletion is performed.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <script>
        function setAllExportFiles(checked) {
            var boxes = document.querySelectorAll('.export-file-checkbox');
            for (var i = 0; i < boxes.length; i++) {
                boxes[i].checked = checked;
            }
        }
    </script>
</body>
</html>
