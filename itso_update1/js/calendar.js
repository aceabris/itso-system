
        // Configuration
        const VIEW_ONLY = <?php echo $view_only ? 'true' : 'false'; ?>;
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
                    // Mode 1: Single scan anytime during event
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
                    // Mode 2: Login + Logout for either AM or PM
                    if (sessionType === 'am') {
                        // AM Session: Morning only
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
                                start: subtractHour('12:00'), // Assuming lunch at 12
                                end: '12:00',
                                description: 'Logout before lunch (last hour of AM)',
                                required: 1
                            }
                        );
                    } else {
                        // PM Session: Afternoon only
                        windows.push(
                            {
                                type: 'login',
                                label: 'PM Login',
                                start: '13:00', // 1 PM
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
                    // Mode 3: All 4 scans (AM Login + AM Logout + PM Login + PM Logout)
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
                    rulesHtml += '<p>    • Login: First hour (7:00-8:00 AM)</p>';
                    rulesHtml += '<p>    • Logout: Before lunch (11:30-12:30 PM)</p>';
                    rulesHtml += '<p>  • <strong>PM Session:</strong></p>';
                    rulesHtml += '<p>    • Login: After lunch (1:00-2:00 PM)</p>';
                    rulesHtml += '<p>    • Logout: Last hour (4:00-5:00 PM)</p>';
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
                            ` : ''}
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
                            resetForm();
                            await loadEvents();
                            renderEventList();
                            alert('Event added successfully!');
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
