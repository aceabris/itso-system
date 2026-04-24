<?php
/**
 * Configuration Logic
 * Handles reading and writing configuration files
 */

// Configuration file paths
define('CONFIG_DIR', __DIR__ . '/../config/');
define('DISPLAY_TEXT_FILE', CONFIG_DIR . 'display_text.txt');
define('EVENT_DATE_FILE', CONFIG_DIR . 'event_date.txt');
define('START_TIME_FILE', CONFIG_DIR . 'start_time.txt');
define('END_TIME_FILE', CONFIG_DIR . 'end_time.txt');
define('FINE_AMOUNT_FILE', CONFIG_DIR . 'fine_amount.txt');
define('SCAN_MODE_FILE', CONFIG_DIR . 'scan_mode.txt');
define('GENERAL_CLEANING_FILE', CONFIG_DIR . 'general_cleaning_active.txt');

// Scan mode constants
define('SCAN_MODE_SINGLE', 'single');           // 1 scan only (login)
define('SCAN_MODE_HALF_DAY', 'half_day');       // Login/Logout for morning OR afternoon
define('SCAN_MODE_FULL_DAY', 'full_day');       // Login/Logout for morning AND afternoon

/**
 * Read display text from config file
 * @return string
 */
function getDisplayText(): string {
    return trim((string)@file_get_contents(DISPLAY_TEXT_FILE));
}

/**
 * Read event date from config file
 * @return string
 */
function getEventDate(): string {
    return trim((string)@file_get_contents(EVENT_DATE_FILE));
}

/**
 * Read start time from config file
 * @return string
 */
function getStartTime(): string {
    return trim((string)@file_get_contents(START_TIME_FILE));
}

/**
 * Read end time from config file
 * @return string
 */
function getEndTime(): string {
    return trim((string)@file_get_contents(END_TIME_FILE));
}

/**
 * Read fine amount from config file
 * @return string
 */
function getFineAmount(): string {
    $amount = trim((string)@file_get_contents(FINE_AMOUNT_FILE));
    return $amount !== '' ? $amount : '0';
}

/**
 * Read scan mode from config file
 * @return string
 */
function getScanMode(): string {
    $mode = trim((string)@file_get_contents(SCAN_MODE_FILE));
    // Default to full_day if not set or invalid
    $validModes = [SCAN_MODE_SINGLE, SCAN_MODE_HALF_DAY, SCAN_MODE_FULL_DAY];
    return in_array($mode, $validModes) ? $mode : SCAN_MODE_FULL_DAY;
}

function isGeneralCleaningActive(): bool {
    $value = trim((string)@file_get_contents(GENERAL_CLEANING_FILE));
    return $value === '1';
}

function setGeneralCleaningActive(bool $active): array {
    if (file_put_contents(GENERAL_CLEANING_FILE, $active ? '1' : '0') === false) {
        return [
            'success' => false,
            'message' => 'Failed to update general cleaning status.'
        ];
    }

    return [
        'success' => true,
        'message' => $active ? 'GENERAL CLEANING CCS activated.' : 'GENERAL CLEANING CCS deactivated.'
    ];
}

/**
 * Get all display configuration as array
 * @return array
 */
function getDisplayConfig(): array {
    return [
        'display_text' => getDisplayText(),
        'event_date' => getEventDate(),
        'start_time' => getStartTime(),
        'end_time' => getEndTime(),
        'fine_amount' => getFineAmount(),
        'scan_mode' => getScanMode(),
        'general_cleaning_active' => isGeneralCleaningActive()
    ];
}

/**
 * Update display settings
 * @param string $displayText
 * @param string $eventDate
 * @param string $startTime
 * @param string $endTime
 * @param string $fineAmount
 * @param string $scanMode
 * @return array ['success' => bool, 'message' => string]
 */
function updateDisplaySettings(string $displayText, string $eventDate, string $startTime, string $endTime, string $fineAmount = '0', string $scanMode = SCAN_MODE_FULL_DAY): array {
    $success = true;
    $errors = [];
    
    if (file_put_contents(DISPLAY_TEXT_FILE, $displayText) === false) {
        $success = false;
        $errors[] = "display_text.txt";
    }
    if (file_put_contents(EVENT_DATE_FILE, $eventDate) === false) {
        $success = false;
        $errors[] = "event_date.txt";
    }
    if (file_put_contents(START_TIME_FILE, $startTime) === false) {
        $success = false;
        $errors[] = "start_time.txt";
    }
    if (file_put_contents(END_TIME_FILE, $endTime) === false) {
        $success = false;
        $errors[] = "end_time.txt";
    }
    if (file_put_contents(FINE_AMOUNT_FILE, $fineAmount) === false) {
        $success = false;
        $errors[] = "fine_amount.txt";
    }
    if (file_put_contents(SCAN_MODE_FILE, $scanMode) === false) {
        $success = false;
        $errors[] = "scan_mode.txt";
    }
    
    if ($success) {
        return [
            'success' => true,
            'message' => "Display settings updated successfully!"
        ];
    } else {
        return [
            'success' => false,
            'message' => "Error updating display settings. Failed files: " . implode(', ', $errors)
        ];
    }
}

/**
 * Clear all display settings
 * @return array ['success' => bool, 'message' => string]
 */
function clearDisplaySettings(): array {
    $success = true;
    $errors = [];
    
    if (file_put_contents(DISPLAY_TEXT_FILE, '') === false) {
        $success = false;
        $errors[] = "display_text.txt";
    }
    if (file_put_contents(EVENT_DATE_FILE, '') === false) {
        $success = false;
        $errors[] = "event_date.txt";
    }
    if (file_put_contents(START_TIME_FILE, '') === false) {
        $success = false;
        $errors[] = "start_time.txt";
    }
    if (file_put_contents(END_TIME_FILE, '') === false) {
        $success = false;
        $errors[] = "end_time.txt";
    }
    if (file_put_contents(FINE_AMOUNT_FILE, '0') === false) {
        $success = false;
        $errors[] = "fine_amount.txt";
    }
    if (file_put_contents(SCAN_MODE_FILE, SCAN_MODE_FULL_DAY) === false) {
        $success = false;
        $errors[] = "scan_mode.txt";
    }
    
    if ($success) {
        return [
            'success' => true,
            'message' => "Display settings cleared successfully!"
        ];
    } else {
        return [
            'success' => false,
            'message' => "Error clearing display settings. Failed files: " . implode(', ', $errors)
        ];
    }
}

/**
 * Handle display settings form submission
 * @return array|null Result message or null if not a form submission
 */
function handleDisplaySettingsSubmission(): ?array {
    // Handle display text updates
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['display_text'])) {
        $new_text = $_POST['display_text'];
        $event_date = $_POST['event_date'] ?? '';
        $start_time = $_POST['start_time'] ?? '';
        $end_time = $_POST['end_time'] ?? '';
        $fine_amount = $_POST['fine_amount'] ?? '0';
        $scan_mode = $_POST['scan_mode'] ?? SCAN_MODE_FULL_DAY;
        
        // Validate scan mode
        $validModes = [SCAN_MODE_SINGLE, SCAN_MODE_HALF_DAY, SCAN_MODE_FULL_DAY];
        if (!in_array($scan_mode, $validModes)) {
            $scan_mode = SCAN_MODE_FULL_DAY;
        }
        
        return updateDisplaySettings($new_text, $event_date, $start_time, $end_time, $fine_amount, $scan_mode);
    }
    
    // Handle clear display settings
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['clear_display'])) {
        return clearDisplaySettings();
    }
    
    return null;
}
