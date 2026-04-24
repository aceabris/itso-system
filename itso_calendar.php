<?php
date_default_timezone_set('Asia/Manila');
require_once 'database.php';
require_once 'logic/config.php'; // Add this line to include config functions

// Start session to check user role
session_start();

// Check if user is logged in
$is_logged_in = isset($_SESSION['user_id']) || isset($_SESSION['student_id']);
$user_role = $_SESSION['user_role'] ?? $_SESSION['user_type'] ?? 'viewer';

// Check if this is view-only mode (from URL parameter or student login)
$view_only = isset($_GET['viewonly']) && $_GET['viewonly'] == 1;

// Force view-only for students
if ($user_role === 'viewer' || $user_role === 'student') {
    $view_only = true;
}

// Function to update scan mode config file
function updateScanModeConfigFile($attendance_mode, $session_type = 'am') {
    // Map attendance mode to scan mode constant
    switch($attendance_mode) {
        case 'single':
            $scan_mode = 'single';
            break;
        case 'session':
            // For session mode, we need to determine if it's half-day
            $scan_mode = 'half_day';
            break;
        case 'full':
            $scan_mode = 'full_day';
            break;
        default:
            $scan_mode = 'full_day';
    }
    
    // Path to config file
    $config_dir = __DIR__ . '/config/';
    $scan_mode_file = $config_dir . 'scan_mode.txt';
    
    // Create config directory if it doesn't exist
    if (!file_exists($config_dir)) {
        mkdir($config_dir, 0777, true);
    }
    
    // Write the scan mode to file
    $result = file_put_contents($scan_mode_file, $scan_mode);
    
    // Log the update
    error_log("Scan mode updated from event: attendance_mode=$attendance_mode -> scan_mode=$scan_mode, result=" . ($result ? 'success' : 'failed'));
    
    return $result !== false;
}

// Function to format time with period
function formatTimeWithPeriod($time) {
    if (!$time) return '';
    $datetime = DateTime::createFromFormat('H:i', $time);
    if (!$datetime) {
        $datetime = DateTime::createFromFormat('H:i:s', $time);
    }
    if (!$datetime) return $time;
    return $datetime->format('g:i A');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Event Calendar | <?php echo $view_only ? 'Student View' : 'Management'; ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="css/itso_calendar.css"> 
</head>
<body>
    <div class="app">
        <!-- Top Bar -->
        <div class="top-bar">
            <div class="logo-area">
                <div class="logo-icon">📅</div>
                <div class="title">
                    <h1>Event Calendar</h1>
                    <span><?php echo $view_only ? 'Student View (Read Only)' : 'Event Management'; ?></span>
                </div>
            </div>

            <?php if ($view_only): ?>
            <div class="view-only-badge">
                <i class="fas fa-eye"></i>
                <span>View Only Mode</span>
            </div>
            <?php endif; ?>

            <div class="nav-controls">
                <button class="btn btn-icon" id="prevBtn">←</button>
                <div class="month-display" id="monthLabel">Loading...</div>
                <button class="btn btn-icon" id="nextBtn">→</button>
                <button class="btn btn-primary" id="todayBtn">Today</button>
            </div>
        </div>

        <!-- Calendar -->
        <div class="calendar-container">
            <div class="weekdays">
                <div class="weekday">Sun</div>
                <div class="weekday">Mon</div>
                <div class="weekday">Tue</div>
                <div class="weekday">Wed</div>
                <div class="weekday">Thu</div>
                <div class="weekday">Fri</div>
                <div class="weekday">Sat</div>
            </div>
            <div class="calendar-grid" id="grid"></div>
        </div>
    </div>

    <!-- Modal -->
    <div class="modal-overlay" id="overlay">
        <div class="modal">
            <div class="modal-header">
                <div>
                    <h2 id="modalTitle">Events</h2>
                    <p id="modalSub">Select a date to view events</p>
                </div>
                <button class="close-btn" id="closeModal">✕</button>
            </div>

            <div class="modal-body">
                <?php if ($view_only): ?>
                <div class="view-only-notice">
                    <i class="fas fa-info-circle"></i>
                    <p>You are in view-only mode. You can browse events but cannot create, edit, or delete them.</p>
                </div>
                <?php endif; ?>

                <div>
                    <div class="section-title">📋 Scheduled Events</div>
                    <div class="event-list" id="eventList"></div>
                    <div class="empty-state" id="emptyHint" style="display: none;">
                        <p>No events scheduled for this day</p>
                    </div>
                </div>

                <?php if (!$view_only): ?>
                <!-- Add New Event Form -->
                <div style="margin-top: 28px;">
                    <div class="section-title">➕ Add New Event</div>
                    
                    <div class="audience-section" id="attendanceRules" style="background: #eef2ff; border-color: #4f46e5;">
                        <p><strong>⏰ Select attendance type below to see rules</strong></p>
                    </div>

                    <form class="event-form" id="eventForm">
                        <input type="hidden" id="eventId" name="eventId" value="" />
                        
                        <div class="form-group">
                            <label for="eventTitle">Event Title</label>
                            <input type="text" class="form-control" id="eventTitle" placeholder="e.g., General Assembly" required />
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="eventTime">Start Time</label>
                                <input type="time" class="form-control" id="eventTime" required />
                            </div>
                            <div class="form-group">
                                <label for="eventEndTime">End Time</label>
                                <input type="time" class="form-control" id="eventEndTime" required />
                            </div>
                        </div>

                        <!-- Attendance Mode Selection -->
                        <div class="form-group">
                            <label for="attendanceMode">Attendance Mode</label>
                            <select class="form-control" id="attendanceMode" required>
                                <option value="single">Single Scan (Attendance Only) - 1 scan</option>
                                <option value="session">AM/PM Session (Login + Logout) - 2 scans</option>
                                <option value="full">Full Day (AM Login + AM Logout + PM Login + PM Logout) - 4 scans</option>
                            </select>
                        </div>

                        <!-- Session Type Selection (shown only for session mode) -->
                        <div class="form-group" id="sessionTypeGroup" style="display: none;">
                            <label for="sessionType">Session Type</label>
                            <select class="form-control" id="sessionType">
                                <option value="am">AM Session (Morning)</option>
                                <option value="pm">PM Session (Afternoon)</option>
                            </select>
                        </div>

                        <!-- Year Level Selection -->
                        <div class="audience-section">
                            <div class="audience-title">
                                <span>🎓 Target Year Levels</span>
                                <span class="selected-count" id="selectedYearsCount">0 selected</span>
                            </div>
                            <div class="quick-actions">
                                <button type="button" class="quick-action-btn" id="selectAllYears">All Years</button>
                                <button type="button" class="quick-action-btn" id="clearAllYears">Clear</button>
                            </div>
                            <div class="year-levels">
                                <label class="year-option">
                                    <input type="checkbox" name="yearLevel" value="1" /> 1st Year
                                </label>
                                <label class="year-option">
                                    <input type="checkbox" name="yearLevel" value="2" /> 2nd Year
                                </label>
                                <label class="year-option">
                                    <input type="checkbox" name="yearLevel" value="3" /> 3rd Year
                                </label>
                                <label class="year-option">
                                    <input type="checkbox" name="yearLevel" value="4" /> 4th Year
                                </label>
                            </div>
                            <div style="font-size: 11px; color: #64748b; margin-top: 8px;">
                                <i>Leave unchecked for all years</i>
                            </div>
                        </div>

                        <!-- Section Selection -->
                        <div class="audience-section">
                            <div class="audience-title">
                                <span>👥 Target Sections</span>
                                <span class="selected-count" id="selectedSectionsCount">0 selected</span>
                            </div>
                            <div class="section-actions">
                                <button type="button" class="section-action-btn" id="selectAllSections">✓ Select All</button>
                                <button type="button" class="section-action-btn" id="clearAllSections">✗ Clear All</button>
                            </div>
                            <div class="section-checkbox-group" id="sectionsContainer"></div>
                            <div style="font-size: 11px; color: #64748b; margin-top: 8px;">
                                <i>Leave unchecked for all sections</i>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button type="button" class="btn" id="clearFormBtn">Clear</button>
                            <button class="btn btn-primary" type="submit" id="submitBtn">Create Event</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
    (() => {
        // Configuration
        const VIEW_ONLY = <?php echo $view_only ? 'true' : 'false'; ?>;
        // Detect when this page is embedded inside an iframe (modal mode)
        const MODAL_MODE = window.self !== window.top;
        if (MODAL_MODE) document.body.classList.add('modal-mode');
        const pad2 = (n) => String(n).padStart(2, '0');
        const keyForDate = (y, m, d) => `${y}-${pad2(m + 1)}-${pad2(d)}`;
        const monthNames = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];

        let calendarEvents = {};
        const today = new Date();
        let view = new Date(today.getFullYear(), today.getMonth(), 1);
        let selectedDateKey = null;

        const grid = document.getElementById("grid");
        const monthLabel = document.getElementById("monthLabel");
        const prevBtn = document.getElementById("prevBtn");
        const nextBtn = document.getElementById("nextBtn");
        const todayBtn = document.getElementById("todayBtn");

        const overlay = document.getElementById("overlay");
        const closeModal = document.getElementById("closeModal");
        const modalTitle = document.getElementById("modalTitle");
        const modalSub = document.getElementById("modalSub");
        const eventList = document.getElementById("eventList");
        const emptyHint = document.getElementById("emptyHint");

        // Helper Functions
        function formatTimeWithPeriod(time) {
            if (!time) return '';
            const [hours, minutes] = time.split(':');
            const hour = parseInt(hours);
            const period = hour >= 12 ? 'PM' : 'AM';
            const hour12 = hour % 12 || 12;
            return `${hour12}:${minutes} ${period}`;
        }

        function addHours(timeStr, hours) {
            if (!timeStr) return null;
            const [h, m] = timeStr.split(':').map(Number);
            const date = new Date();
            date.setHours(h + hours, m, 0);
            return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
        }

        function subtractHour(timeStr) {
            return addHours(timeStr, -1);
        }

        // Attendance Windows Function
        function getAttendanceWindows(eventDate, startTime, endTime, attendanceMode, sessionType = 'am') {
            const windows = [];
            
            switch(attendanceMode) {
                case 'single':
                    windows.push({
                        type: 'attendance',
                        label: 'Attendance Scan',
                        start: startTime,
                        end: endTime,
                        description: 'Scan once anytime during the event',
                        required: 1
                    });
                    break;
                    
                case 'session':
                    if (sessionType === 'am') {
                        windows.push(
                            {
                                type: 'login',
                                label: 'AM Login',
                                start: startTime,
                                end: addHours(startTime, 1),
                                description: 'Login within first hour of AM session',
                                required: 1
                            },
                            {
                                type: 'logout',
                                label: 'AM Logout',
                                start: subtractHour('12:00'),
                                end: '12:00',
                                description: 'Logout before lunch (last hour of AM)',
                                required: 1
                            }
                        );
                    } else {
                        windows.push(
                            {
                                type: 'login',
                                label: 'PM Login',
                                start: '13:00',
                                end: addHours('13:00', 1),
                                description: 'Login within first hour of PM session',
                                required: 1
                            },
                            {
                                type: 'logout',
                                label: 'PM Logout',
                                start: subtractHour(endTime),
                                end: endTime,
                                description: 'Logout in last hour of PM session',
                                required: 1
                            }
                        );
                    }
                    break;
                    
                case 'full':
                    windows.push(
                        {
                            type: 'login',
                            label: 'AM Login',
                            start: startTime,
                            end: addHours(startTime, 1),
                            description: 'Login within first hour',
                            required: 1
                        },
                        {
                            type: 'logout',
                            label: 'AM Logout',
                            start: subtractHour('12:00'),
                            end: '12:00',
                            description: 'Logout before lunch',
                            required: 1
                        },
                        {
                            type: 'login',
                            label: 'PM Login',
                            start: '13:00',
                            end: addHours('13:00', 1),
                            description: 'Login within first hour after lunch',
                            required: 1
                        },
                        {
                            type: 'logout',
                            label: 'PM Logout',
                            start: subtractHour(endTime),
                            end: endTime,
                            description: 'Logout in last hour',
                            required: 1
                        }
                    );
                    break;
            }
            
            return windows;
        }

        // Update attendance rules display
        function updateAttendanceRules(attendanceMode, sessionType = 'am') {
            const rulesContainer = document.getElementById('attendanceRules');
            if (!rulesContainer) return;
            
            let rulesHtml = '<p><strong>⏰ Attendance Rules:</strong></p>';
            
            switch(attendanceMode) {
                case 'single':
                    rulesHtml += '<p>• 📱 <strong>Single Scan Mode (1 scan)</strong></p>';
                    rulesHtml += '<p>  • Students scan ONCE anytime during the event</p>';
                    rulesHtml += '<p>  • No login/logout distinction</p>';
                    rulesHtml += '<p>  • Total scans required: <strong>1</strong></p>';
                    break;
                    
                case 'session':
                    rulesHtml += '<p>• 📱 <strong>Session Mode (2 scans)</strong></p>';
                    if (sessionType === 'am') {
                        rulesHtml += '<p>  • <strong>AM Session:</strong></p>';
                        rulesHtml += '<p>    • Login: First hour of AM session</p>';
                        rulesHtml += '<p>    • Logout: Last hour before lunch</p>';
                    } else {
                        rulesHtml += '<p>  • <strong>PM Session:</strong></p>';
                        rulesHtml += '<p>    • Login: First hour after lunch</p>';
                        rulesHtml += '<p>    • Logout: Last hour of PM session</p>';
                    }
                    rulesHtml += '<p>  • Total scans required: <strong>2 (Login + Logout)</strong></p>';
                    break;
                    
                case 'full':
                    rulesHtml += '<p>• 📱 <strong>Full Day Mode (4 scans)</strong></p>';
                    rulesHtml += '<p>  • <strong>AM Session:</strong></p>';
                    rulesHtml += '<p>    • Login: First hour</p>';
                    rulesHtml += '<p>    • Logout: Before lunch</p>';
                    rulesHtml += '<p>  • <strong>PM Session:</strong></p>';
                    rulesHtml += '<p>    • Login: After lunch</p>';
                    rulesHtml += '<p>    • Logout: Last hour</p>';
                    rulesHtml += '<p>  • Total scans required: <strong>4</strong></p>';
                    break;
            }
            
            rulesContainer.innerHTML = rulesHtml;
        }

        // Check if attendance is complete based on mode
        function isAttendanceComplete(attendanceRecords, attendanceMode, sessionType = 'am') {
            switch(attendanceMode) {
                case 'single':
                    return attendanceRecords.total_scans >= 1;
                    
                case 'session':
                    if (sessionType === 'am') {
                        return attendanceRecords.am_login === 1 && 
                               attendanceRecords.am_logout === 1;
                    } else {
                        return attendanceRecords.pm_login === 1 && 
                               attendanceRecords.pm_logout === 1;
                    }
                    
                case 'full':
                    return attendanceRecords.am_login === 1 && 
                           attendanceRecords.am_logout === 1 &&
                           attendanceRecords.pm_login === 1 && 
                           attendanceRecords.pm_logout === 1;
                    
                default:
                    return false;
            }
        }

        // Calculate fine amount based on missing scans
        function calculateFineAmount(attendanceRecords, attendanceMode, sessionType = 'am', finePerMissing = 25) {
            let missingScans = 0;
            
            switch(attendanceMode) {
                case 'single':
                    missingScans = attendanceRecords.total_scans >= 1 ? 0 : 1;
                    break;
                    
                case 'session':
                    if (sessionType === 'am') {
                        missingScans = (attendanceRecords.am_login ? 0 : 1) + 
                                      (attendanceRecords.am_logout ? 0 : 1);
                    } else {
                        missingScans = (attendanceRecords.pm_login ? 0 : 1) + 
                                      (attendanceRecords.pm_logout ? 0 : 1);
                    }
                    break;
                    
                case 'full':
                    missingScans = (attendanceRecords.am_login ? 0 : 1) + 
                                  (attendanceRecords.am_logout ? 0 : 1) +
                                  (attendanceRecords.pm_login ? 0 : 1) + 
                                  (attendanceRecords.pm_logout ? 0 : 1);
                    break;
            }
            
            return missingScans * finePerMissing;
        }

        function isEventCompleted(eventDate, endTime) {
            const eventEnd = new Date(eventDate + 'T' + endTime + ':00');
            const now = new Date();
            return now > eventEnd;
        }

        async function loadEvents() {
            try {
                console.log('Loading events...');
                const res = await fetch('api/events_api.php?action=list');
                const data = await res.json();
                console.log('Events loaded:', data);
                
                if (data.success && data.events) {
                    calendarEvents = data.events;
                    console.log('Calendar events:', calendarEvents);
                } else {
                    calendarEvents = {};
                }
                
                renderCalendar();
                if (selectedDateKey) renderEventList();
            } catch (err) {
                console.error('Failed to load events:', err);
                calendarEvents = {};
                renderCalendar();
            }
        }

        function renderCalendar() {
            const y = view.getFullYear();
            const m = view.getMonth();
            monthLabel.textContent = `${monthNames[m]} ${y}`;
            grid.innerHTML = "";

            const firstDayIndex = new Date(y, m, 1).getDay();
            const daysInMonth = new Date(y, m + 1, 0).getDate();
            const daysPrevMonth = new Date(y, m, 0).getDate();

            for (let i = 0; i < 42; i++) {
                const cell = document.createElement("div");
                cell.className = "calendar-cell";

                let dateObj;
                let dayNum;

                if (i < firstDayIndex) {
                    dayNum = daysPrevMonth - (firstDayIndex - 1 - i);
                    dateObj = new Date(y, m - 1, dayNum);
                    cell.classList.add("muted");
                } else if (i >= firstDayIndex + daysInMonth) {
                    dayNum = i - (firstDayIndex + daysInMonth) + 1;
                    dateObj = new Date(y, m + 1, dayNum);
                    cell.classList.add("muted");
                } else {
                    dayNum = i - firstDayIndex + 1;
                    dateObj = new Date(y, m, dayNum);
                }

                const key = keyForDate(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate());
                const events = calendarEvents[key] || [];

                if (sameDate(dateObj, today)) {
                    cell.classList.add("today");
                }

                const header = document.createElement("div");
                header.className = "date-header";
                header.innerHTML = `<span class="date-number">${dayNum}</span>`;

                if (events.length > 0) {
                    const badge = document.createElement("span");
                    badge.className = "event-badge";
                    badge.textContent = `${events.length}`;
                    header.appendChild(badge);
                }

                const previews = document.createElement("div");
                previews.className = "event-previews";

                if (MODAL_MODE) {
                    // Compact mode: show only coloured dot markers, no text
                    events.forEach(() => {
                        const dot = document.createElement("span");
                        dot.className = "event-dot";
                        previews.appendChild(dot);
                    });
                } else {
                    events.slice(0, 2).forEach(ev => {
                        const preview = document.createElement("div");
                        preview.className = "preview-item";
                        
                        const timeDisplay = ev.start_time ? formatTimeWithPeriod(ev.start_time) : 'TBD';
                        
                        preview.innerHTML = `
                            <span class="preview-title">${escapeHtml(ev.title)}</span>
                            <span class="preview-time">${timeDisplay}</span>
                        `;
                        previews.appendChild(preview);
                    });

                    if (events.length > 2) {
                        const more = document.createElement("div");
                        more.style.fontSize = "10px";
                        more.style.color = "#64748b";
                        more.style.marginTop = "4px";
                        more.style.fontWeight = "500";
                        more.textContent = `+${events.length - 2} more`;
                        previews.appendChild(more);
                    }
                }

                cell.appendChild(header);
                cell.appendChild(previews);
                cell.addEventListener("click", () => openModalForDate(dateObj));

                grid.appendChild(cell);
            }
        }

        function sameDate(a, b) {
            return a.getFullYear() === b.getFullYear() &&
                   a.getMonth() === b.getMonth() &&
                   a.getDate() === b.getDate();
        }

        function openModalForDate(dateObj) {
            selectedDateKey = keyForDate(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate());
            modalTitle.textContent = "Event Details";
            modalSub.textContent = dateObj.toLocaleDateString(undefined, {
                weekday: 'long',
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });

            renderEventList();
            if (!VIEW_ONLY) {
                populateSections();
                resetForm();
                setTimeout(() => {
                    const titleInput = document.getElementById("eventTitle");
                    if (titleInput) titleInput.focus();
                }, 50);
            }
            overlay.classList.add("open");
        }

        function closeModalFn() {
            overlay.classList.remove("open");
            selectedDateKey = null;
        }

        function renderEventList() {
            const events = (calendarEvents[selectedDateKey] || [])
                .slice()
                .sort((a, b) => (a.start_time || '').localeCompare(b.start_time || ''));

            console.log('Rendering events for', selectedDateKey, events);

            eventList.innerHTML = "";
            
            if (events.length === 0) {
                emptyHint.style.display = 'flex';
                return;
            }
            
            emptyHint.style.display = 'none';

            events.forEach(ev => {
                const item = document.createElement("div");
                item.className = "event-item";
                
                const yearLevels = ev.year_levels || [];
                const sections = ev.sections || [];
                const attendanceMode = ev.attendance_mode || 'single';
                const sessionType = ev.session_type || 'am';

                // Build attendance mode badge
                let attendanceBadge = '';
                let attendanceLabel = '';
                
                switch(attendanceMode) {
                    case 'single':
                        attendanceLabel = '📝 Single Scan (1 scan)';
                        break;
                    case 'session':
                        attendanceLabel = `📝 ${sessionType === 'am' ? 'AM' : 'PM'} Session (2 scans)`;
                        break;
                    case 'full':
                        attendanceLabel = '📝 Full Day (4 scans)';
                        break;
                }

                // Build audience tags HTML
                let audienceHtml = '';
                
                if (yearLevels.length === 0) {
                    audienceHtml += '<span class="audience-tag tag-all">📋 All Years</span>';
                } else {
                    yearLevels.forEach(y => {
                        audienceHtml += `<span class="audience-tag tag-year">🎓 Year ${y}</span>`;
                    });
                }
                
                if (sections.length === 0) {
                    audienceHtml += '<span class="audience-tag tag-section">👥 All Sections</span>';
                } else {
                    sections.forEach(s => {
                        audienceHtml += `<span class="audience-tag tag-section">👥 Section ${s}</span>`;
                    });
                }

                const timeDisplay = ev.start_time && ev.end_time ? 
                    `${formatTimeWithPeriod(ev.start_time)} - ${formatTimeWithPeriod(ev.end_time)}` : 
                    'Time TBD';
                
                const completed = ev.event_date && ev.end_time ? 
                    isEventCompleted(ev.event_date, ev.end_time) : false;
                
                // Only show action buttons if NOT in view-only mode
                let actionButtons = '';
                if (!VIEW_ONLY) {
                    actionButtons = `
                        <div class="event-actions">
                            ${completed ? `
                                <button class="fines-btn" data-id="${ev.id}" data-title="${escapeHtml(ev.title)}" data-mode="${attendanceMode}" data-session="${sessionType}">
                                    <span>💰</span> Apply Fines (₱25 per missing scan)
                                </button>
                            ` : `
                                <button class="dismiss-btn" data-id="${ev.id}" data-title="${escapeHtml(ev.title)}">
                                    <span>⏹️</span> Early Dismissal
                                </button>
                            `}
                            <button class="delete-btn" data-id="${ev.id}">
                                <span>🗑️</span> Delete
                            </button>
                        </div>
                    `;
                }
                
                item.innerHTML = `
                    <div class="event-info">
                        <h4>${escapeHtml(ev.title)}</h4>
                        <div class="event-meta">
                            <span class="event-time">${timeDisplay}</span>
                            <span class="attendance-badge attendance-${attendanceMode}">${attendanceLabel}</span>
                        </div>
                        <div class="audience-tags">
                            ${audienceHtml}
                        </div>
                    </div>
                    ${actionButtons}
                `;

                // Only add event listeners if not in view-only mode
                if (!VIEW_ONLY) {
                    const finesBtn = item.querySelector(".fines-btn");
                    if (finesBtn) {
                        finesBtn.addEventListener("click", async (e) => {
                            e.stopPropagation();
                            const eventId = e.currentTarget.dataset.id;
                            const eventTitle = e.currentTarget.dataset.title;
                            const attendanceMode = e.currentTarget.dataset.mode;
                            const sessionType = e.currentTarget.dataset.session;
                            
                            let modeText = '';
                            switch(attendanceMode) {
                                case 'single':
                                    modeText = 'who missed the single attendance scan';
                                    break;
                                case 'session':
                                    modeText = `who missed either login or logout for the ${sessionType === 'am' ? 'AM' : 'PM'} session`;
                                    break;
                                case 'full':
                                    modeText = 'who missed any of the 4 required scans (AM/PM login/logout)';
                                    break;
                            }
                            
                            if (confirm(`Apply ₱25 fine per missing scan to all students "${eventTitle}"?\n\nThis will fine students ${modeText}.`)) {
                                
                                finesBtn.innerHTML = '<span>⏳</span> Applying...';
                                finesBtn.disabled = true;
                                
                                const formData = new URLSearchParams();
                                formData.append('action', 'apply_fines');
                                formData.append('event_id', eventId);
                                formData.append('fine_amount', 25);
                                formData.append('attendance_mode', attendanceMode);
                                formData.append('session_type', sessionType);

                                try {
                                    const res = await fetch('fines_api.php', {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/x-www-form-urlencoded',
                                        },
                                        body: formData.toString()
                                    });

                                    const data = await res.json();

                                    if (data.success) {
                                        alert(`✅ Fines applied successfully!\n\nStudents fined: ${data.total_fined}\nTotal amount: ₱${data.total_amount}`);
                                        finesBtn.innerHTML = '<span>✅</span> Applied';
                                        setTimeout(() => {
                                            finesBtn.innerHTML = '<span>💰</span> Apply Fines (₱25 per missing scan)';
                                            finesBtn.disabled = false;
                                        }, 2000);
                                    } else {
                                        alert('Error applying fines: ' + (data.message || 'Unknown error'));
                                        finesBtn.innerHTML = '<span>💰</span> Apply Fines (₱25 per missing scan)';
                                        finesBtn.disabled = false;
                                    }
                                } catch (err) {
                                    console.error('Failed to apply fines:', err);
                                    alert('Failed to connect to server. Check console for details.');
                                    finesBtn.innerHTML = '<span>💰</span> Apply Fines (₱25 per missing scan)';
                                    finesBtn.disabled = false;
                                }
                            }
                        });
                    }

                    const dismissBtn = item.querySelector(".dismiss-btn");
                    if (dismissBtn) {
                        dismissBtn.addEventListener("click", async (e) => {
                            e.stopPropagation();
                            const id = e.currentTarget.dataset.id;
                            const title = e.currentTarget.dataset.title;

                            if (!confirm(`End "${title}" now?\n\nThis will change the event end time to the current time.`)) {
                                return;
                            }

                            dismissBtn.innerHTML = '<span>⏳</span> Ending...';
                            dismissBtn.disabled = true;

                            const formData = new URLSearchParams();
                            formData.append('action', 'early_dismiss');
                            formData.append('id', id);

                            try {
                                const res = await fetch('api/events_api.php', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/x-www-form-urlencoded',
                                    },
                                    body: formData.toString()
                                });

                                const data = await res.json();

                                if (data.success) {
                                    await loadEvents();
                                    renderEventList();
                                    alert(`Event ended early. New end time: ${formatTimeWithPeriod(data.new_end_time)}`);
                                } else {
                                    alert(data.message || 'Early dismissal failed.');
                                    dismissBtn.innerHTML = '<span>⏹️</span> Early Dismissal';
                                    dismissBtn.disabled = false;
                                }
                            } catch (err) {
                                console.error(err);
                                alert('Early dismissal request failed.');
                                dismissBtn.innerHTML = '<span>⏹️</span> Early Dismissal';
                                dismissBtn.disabled = false;
                            }
                        });
                    }

                    const deleteBtn = item.querySelector(".delete-btn");
                    if (deleteBtn) {
                        deleteBtn.addEventListener("click", async (e) => {
                            e.stopPropagation();
                            const id = e.currentTarget.dataset.id;
                            
                            if (!confirm('Are you sure you want to delete this event?')) {
                                return;
                            }
                            
                            const formData = new URLSearchParams();
                            formData.append('action', 'delete');
                            formData.append('id', id);

                            try {
                                const res = await fetch('api/events_api.php', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/x-www-form-urlencoded',
                                    },
                                    body: formData.toString()
                                });

                                const data = await res.json();

                                if (data.success) {
                                    await loadEvents();
                                    renderEventList();
                                } else {
                                    alert(data.message || 'Delete failed.');
                                }
                            } catch (err) {
                                console.error(err);
                                alert('Delete request failed.');
                            }
                        });
                    }
                }

                eventList.appendChild(item);
            });
        }

        function escapeHtml(str) {
            return str.replace(/[&<>"']/g, (c) => ({
                "&": "&amp;",
                "<": "&lt;",
                ">": "&gt;",
                '"': "&quot;",
                "'": "&#39;"
            }[c]));
        }

        prevBtn.addEventListener("click", () => {
            view = new Date(view.getFullYear(), view.getMonth() - 1, 1);
            renderCalendar();
        });

        nextBtn.addEventListener("click", () => {
            view = new Date(view.getFullYear(), view.getMonth() + 1, 1);
            renderCalendar();
        });

        todayBtn.addEventListener("click", () => {
            view = new Date(today.getFullYear(), today.getMonth(), 1);
            renderCalendar();
        });

        closeModal.addEventListener("click", closeModalFn);
        overlay.addEventListener("click", (e) => {
            if (e.target === overlay) closeModalFn();
        });

        document.addEventListener("keydown", (e) => {
            if (e.key === "Escape" && overlay.classList.contains("open")) {
                closeModalFn();
            }
        });

        // Initialize form elements only if not in view-only mode
        if (!VIEW_ONLY) {
            const eventForm = document.getElementById("eventForm");
            const eventId = document.getElementById("eventId");
            const eventTitle = document.getElementById("eventTitle");
            const eventTime = document.getElementById("eventTime");
            const eventEndTime = document.getElementById("eventEndTime");
            const attendanceMode = document.getElementById("attendanceMode");
            const sessionType = document.getElementById("sessionType");
            const sessionTypeGroup = document.getElementById("sessionTypeGroup");
            const sectionsContainer = document.getElementById("sectionsContainer");
            const submitBtn = document.getElementById("submitBtn");

            const selectAllSections = document.getElementById("selectAllSections");
            const clearAllSections = document.getElementById("clearAllSections");
            const selectAllYears = document.getElementById("selectAllYears");
            const clearAllYears = document.getElementById("clearAllYears");
            const clearFormBtn = document.getElementById("clearFormBtn");
            const selectedYearsCount = document.getElementById("selectedYearsCount");
            const selectedSectionsCount = document.getElementById("selectedSectionsCount");

            // Predefined sections
            const sections = [
                '1A', '1B', '1C', '2A', '2B', '2C', '3A', '3B', '3C', '4A', '4B', '4C'
            ];

            // Attendance mode change handler
            attendanceMode.addEventListener('change', (e) => {
                if (e.target.value === 'session') {
                    sessionTypeGroup.style.display = 'block';
                } else {
                    sessionTypeGroup.style.display = 'none';
                }
                updateAttendanceRules(e.target.value, sessionType.value);
            });

            sessionType.addEventListener('change', (e) => {
                updateAttendanceRules(attendanceMode.value, e.target.value);
            });

            // Populate sections
            function populateSections() {
                if (!sectionsContainer) return;
                sectionsContainer.innerHTML = '';
                sections.forEach(section => {
                    const label = document.createElement('label');
                    label.className = 'section-checkbox';
                    label.innerHTML = `
                        <input type="checkbox" name="sections" value="${section}" /> Section ${section}
                    `;
                    sectionsContainer.appendChild(label);
                });
                updateSectionCount();
            }

            // Update counts
            function updateYearCount() {
                const checkboxes = document.querySelectorAll('input[name="yearLevel"]');
                const checked = Array.from(checkboxes).filter(cb => cb.checked).length;
                if (selectedYearsCount) selectedYearsCount.textContent = `${checked} selected`;
            }

            function updateSectionCount() {
                const checkboxes = document.querySelectorAll('input[name="sections"]');
                const checked = Array.from(checkboxes).filter(cb => cb.checked).length;
                if (selectedSectionsCount) selectedSectionsCount.textContent = `${checked} selected`;
            }

            // Year level handlers
            if (selectAllYears) {
                selectAllYears.addEventListener('click', () => {
                    const checkboxes = document.querySelectorAll('input[name="yearLevel"]');
                    checkboxes.forEach(cb => cb.checked = true);
                    updateYearCount();
                });
            }

            if (clearAllYears) {
                clearAllYears.addEventListener('click', () => {
                    const checkboxes = document.querySelectorAll('input[name="yearLevel"]');
                    checkboxes.forEach(cb => cb.checked = false);
                    updateYearCount();
                });
            }

            // Section handlers
            if (selectAllSections) {
                selectAllSections.addEventListener('click', () => {
                    const checkboxes = document.querySelectorAll('input[name="sections"]');
                    checkboxes.forEach(cb => cb.checked = true);
                    updateSectionCount();
                });
            }

            if (clearAllSections) {
                clearAllSections.addEventListener('click', () => {
                    const checkboxes = document.querySelectorAll('input[name="sections"]');
                    checkboxes.forEach(cb => cb.checked = false);
                    updateSectionCount();
                });
            }

            // Clear form
            function resetForm() {
                if (eventForm) eventForm.reset();
                if (eventId) eventId.value = '';
                attendanceMode.value = 'single';
                sessionTypeGroup.style.display = 'none';
                updateAttendanceRules('single', 'am');
                updateYearCount();
                updateSectionCount();
            }

            if (clearFormBtn) {
                clearFormBtn.addEventListener('click', resetForm);
            }

            // Event form submission
            if (eventForm) {
                eventForm.addEventListener("submit", async (e) => {
                    e.preventDefault();
                    if (!selectedDateKey) {
                        alert('Please select a date first.');
                        return;
                    }

                    const title = eventTitle.value.trim();
                    const start_time = eventTime.value;
                    const end_time = eventEndTime.value;
                    const attendance_mode = attendanceMode.value;
                    const session_type = sessionType.value;
                    
                    if (!title || !start_time || !end_time) {
                        alert('Please fill in all required fields.');
                        return;
                    }

                    // Get selected year levels
                    const yearCheckboxes = document.querySelectorAll('input[name="yearLevel"]:checked');
                    let yearLevels = Array.from(yearCheckboxes).map(cb => cb.value);
                    yearLevels.sort();
                    
                    // Get selected sections
                    const sectionCheckboxes = document.querySelectorAll('input[name="sections"]:checked');
                    let sections = Array.from(sectionCheckboxes).map(cb => cb.value);
                    sections.sort();

                    const formData = new URLSearchParams();
                    formData.append('action', 'add');
                    formData.append('title', title);
                    formData.append('event_date', selectedDateKey);
                    formData.append('start_time', start_time);
                    formData.append('end_time', end_time);
                    formData.append('attendance_mode', attendance_mode);
                    formData.append('session_type', session_type);
                    formData.append('year_levels', JSON.stringify(yearLevels));
                    formData.append('sections', JSON.stringify(sections));

                    try {
                        const res = await fetch('api/events_api.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: formData.toString()
                        });

                        const data = await res.json();

                        if (data.success) {
                            // IMPORTANT: Update the config file with the selected attendance mode
                            const updateConfig = await fetch('update_scan_mode.php', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/x-www-form-urlencoded',
                                },
                                body: 'scan_mode=' + encodeURIComponent(attendance_mode === 'single' ? 'single' : (attendance_mode === 'session' ? 'half_day' : 'full_day'))
                            });
                            
                            resetForm();
                            await loadEvents();
                            renderEventList();
                            alert('Event added successfully! Scan mode updated to: ' + 
                                (attendance_mode === 'single' ? 'Single Scan' : 
                                 (attendance_mode === 'session' ? 'Half Day' : 'Full Day')));
                        } else {
                            alert(data.message || 'Failed to add event.');
                        }
                    } catch (err) {
                        console.error('Request failed:', err);
                        alert('Failed to connect to server. Check console for details.');
                    }
                });
            }

            // Add event listeners for count updates
            document.addEventListener('change', (e) => {
                if (e.target.name === 'yearLevel') {
                    updateYearCount();
                }
                if (e.target.name === 'sections') {
                    updateSectionCount();
                }
            });

            // Initial population
            populateSections();
            updateAttendanceRules('single', 'am');
        }

        // Initialize
        console.log('Initializing calendar...');
        loadEvents();
    })();
    </script>
</body>
</html>

