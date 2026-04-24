function showTab(tabName, element) {
    // Hide all tab contents
    var contents = document.getElementsByClassName('tab-content');
    for (var i = 0; i < contents.length; i++) {
        contents[i].classList.remove('active');
    }
    
    // Remove active from all sidebar tabs
    var tabs = document.getElementsByClassName('sidebar-tab');
    for (var i = 0; i < tabs.length; i++) {
        tabs[i].classList.remove('active');
    }
    
    // Show selected
    document.getElementById(tabName).classList.add('active');
    element.classList.add('active');
    
    // Update URL without page reload (for bookmarking)
    var url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.pushState({}, '', url);
    
    // Handle scan tabs visibility
    var scanTabs = document.getElementById('scan-type-tabs');
    var courseFilter = document.getElementById('course-section-filter');
    
    if (tabName === 'scans') {
        if (scanTabs) scanTabs.style.display = 'flex';
        if (courseFilter) courseFilter.style.display = 'block';
        loadScanData('all');
    } else {
        if (scanTabs) scanTabs.style.display = 'none';
        if (courseFilter) courseFilter.style.display = 'none';
    }

    closeMobileSidebar();
}

function toggleMobileSidebar() {
    var sidebar = document.getElementById('dashboardSidebar');
    var toggle = document.querySelector('.mobile-menu-toggle');
    var isOpen = sidebar && sidebar.classList.contains('mobile-open');

    if (isOpen) {
        closeMobileSidebar();
    } else {
        openMobileSidebar();
    }

    if (toggle && sidebar) {
        toggle.setAttribute('aria-expanded', sidebar.classList.contains('mobile-open') ? 'true' : 'false');
    }
}

function openMobileSidebar() {
    var sidebar = document.getElementById('dashboardSidebar');
    var toggle = document.querySelector('.mobile-menu-toggle');

    if (!sidebar) return;

    sidebar.classList.add('mobile-open');
    document.body.classList.add('mobile-nav-open');

    if (toggle) {
        toggle.setAttribute('aria-expanded', 'true');
    }
}

function closeMobileSidebar() {
    var sidebar = document.getElementById('dashboardSidebar');
    var toggle = document.querySelector('.mobile-menu-toggle');

    if (sidebar) {
        sidebar.classList.remove('mobile-open');
    }

    document.body.classList.remove('mobile-nav-open');

    if (toggle) {
        toggle.setAttribute('aria-expanded', 'false');
    }
}

// Global variable to track current filter
var currentScanType = 'all';

function showScanType(type, element) {
    var tabs = document.getElementsByClassName('scan-type-tab');
    for (var i = 0; i < tabs.length; i++) {
        tabs[i].classList.remove('active');
    }
    
    element.classList.add('active');
    currentScanType = type;
    loadScanData(type);
}

function loadScanData(scanType) {
    var contentElement = document.getElementById('scan-report-content');
    if (!contentElement) return;
    
    contentElement.innerHTML = '<div class="loading"></div>';
    
    var url = 'scan_record.php?type=' + encodeURIComponent(scanType);
    
    if (scanType === 'custom') {
        var customDate = document.getElementById('custom-date').value;
        if (customDate) {
            url = 'scan_record.php?date=' + encodeURIComponent(customDate);
        } else {
            alert('Please select a date first');
            return;
        }
    }
    
    var course = document.getElementById('filter-course')?.value || '';
    var section = document.getElementById('filter-section')?.value || '';
    var eventName = document.getElementById('filter-event')?.value || '';
    
    if (course) url += '&course=' + encodeURIComponent(course);
    if (section) url += '&section=' + encodeURIComponent(section);
    if (eventName) url += '&event=' + encodeURIComponent(eventName);
    
    fetch(url)
        .then(response => response.text())
        .then(data => {
            contentElement.innerHTML = data;
        })
        .catch(error => {
            contentElement.innerHTML = '<div style="color:red; text-align:center; padding:20px;">Error loading data</div>';
        });
}

function clearFilter() {
    var customDate = document.getElementById('custom-date');
    if (customDate) customDate.value = '';
    
    var firstScanTab = document.querySelector('.scan-type-tab');
    if (firstScanTab) {
        showScanType('all', firstScanTab);
    }
}

function applyCourseSectionFilter() {
    loadScanData(currentScanType);
}

function clearCourseSectionFilter() {
    document.getElementById('filter-course').value = '';
    document.getElementById('filter-section').value = '';
    document.getElementById('filter-event').value = '';
    loadScanData(currentScanType);
}

function downloadScanReportPDF() {
    var scanType = currentScanType || 'all';
    var customDate = document.getElementById('custom-date')?.value || '';
    var course = document.getElementById('filter-course')?.value || '';
    var section = document.getElementById('filter-section')?.value || '';
    var eventName = document.getElementById('filter-event')?.value || '';
    
    var url = 'generatepdf.php?type=attendance&filter=' + encodeURIComponent(scanType);
    
    if (scanType === 'custom' && customDate) {
        url += '&date=' + encodeURIComponent(customDate);
    }
    
    if (course) url += '&course=' + encodeURIComponent(course);
    if (section) url += '&section=' + encodeURIComponent(section);
    if (eventName) url += '&event=' + encodeURIComponent(eventName);
    
    window.open(url, '_blank');
}

// Events Modal Functions
function openEventsModal() {
    var modal = document.getElementById('eventsModal');
    var iframe = document.getElementById('calendarIframe');
    
    if (!modal || !iframe) return;
    
    iframe.src = 'itso_calendar.php';
    modal.classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeEventsModal() {
    var modal = document.getElementById('eventsModal');
    var iframe = document.getElementById('calendarIframe');
    
    if (modal) modal.classList.remove('active');
    document.body.style.overflow = '';
    document.documentElement.style.overflowY = 'auto';
    
    setTimeout(function() {
        if (iframe) iframe.src = 'about:blank';
    }, 300);
}

// Scanner Modal Functions
function openScannerModal() {
    console.log('Opening scanner modal');
    var modal = document.getElementById('scannerModal');
    var iframe = document.getElementById('scannerIframe');
    
    if (!modal) {
        console.error('Scanner modal not found');
        alert('Scanner modal not found. Please check the page.');
        return;
    }
    
    if (!iframe) {
        console.error('Scanner iframe not found');
        alert('Scanner iframe not found. Please check the page.');
        return;
    }
    
    // Reload scanner.php when opening with cache-busting parameter
    var timestamp = new Date().getTime();
    iframe.src = 'scanner.php?' + timestamp;
    
    // Show modal
    modal.classList.add('active');
    document.body.style.overflow = 'hidden';
    
    console.log('Scanner modal opened');
}

function closeScannerModal() {
    console.log('Closing scanner modal');
    var modal = document.getElementById('scannerModal');
    var iframe = document.getElementById('scannerIframe');
    
    if (modal) {
        modal.classList.remove('active');
    }
    
    // Restore body scrolling
    document.body.style.overflow = '';
    document.documentElement.style.overflowY = 'auto';
    
    // Clear iframe content
    if (iframe) {
        iframe.src = 'about:blank';
    }
    
    // Refresh scan data if on scans tab
    var activeTab = document.querySelector('.tab-content.active');
    if (activeTab && activeTab.id === 'scans' && typeof loadScanData === 'function') {
        loadScanData(currentScanType);
    }
}

// Close modal when clicking outside
window.onclick = function(event) {
    var eventsModal = document.getElementById('eventsModal');
    if (eventsModal && event.target === eventsModal) {
        closeEventsModal();
    }
    
    var scannerModal = document.getElementById('scannerModal');
    if (scannerModal && event.target === scannerModal) {
        closeScannerModal();
    }
}

// Close scanner with Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeMobileSidebar();

        var scannerModal = document.getElementById('scannerModal');
        if (scannerModal && scannerModal.classList.contains('active')) {
            closeScannerModal();
        }
        
        var eventsModal = document.getElementById('eventsModal');
        if (eventsModal && eventsModal.classList.contains('active')) {
            closeEventsModal();
        }
    }
});

// Function to refresh student photo
function refreshStudentPhoto() {
    const studentId = document.getElementById('student-id-display')?.textContent;
    if (!studentId || studentId === 'N/A') return;
    
    fetch(`dashboard.php?action=get_photo&id=${encodeURIComponent(studentId)}`)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.photo_url) {
                const container = document.getElementById('student-photo-container');
                const existingImg = document.getElementById('student-photo-img');
                
                if (existingImg && existingImg.src === data.photo_url) return;
                
                if (container) {
                    container.innerHTML = '';
                    const img = document.createElement('img');
                    img.id = 'student-photo-img';
                    img.src = data.photo_url;
                    img.alt = 'Student Photo';
                    img.style.width = '100%';
                    img.style.height = '100%';
                    img.style.objectFit = 'cover';
                    
                    img.onerror = function() {
                        this.style.display = 'none';
                        container.innerHTML = '<i class="fas fa-user-graduate" id="student-photo-placeholder"></i>';
                    };
                    
                    container.appendChild(img);
                }
            }
        })
        .catch(error => console.error('Error refreshing photo:', error));
}

// Set active tab on page load
document.addEventListener('DOMContentLoaded', function() {
    console.log('Dashboard loaded - Scanner functions available');
    
    // Test if functions are defined
    if (typeof openScannerModal === 'function') {
        console.log('openScannerModal function is available');
    } else {
        console.error('openScannerModal function is NOT defined');
    }
    
    var urlParams = new URLSearchParams(window.location.search);
    var tab = urlParams.get('tab');
    
    if (tab) {
        var tabButtons = document.querySelectorAll('.sidebar-tab');
        for (var i = 0; i < tabButtons.length; i++) {
            var btn = tabButtons[i];
            var onclickAttr = btn.getAttribute('onclick');
            if (onclickAttr && onclickAttr.includes("'" + tab + "'")) {
                btn.click();
                break;
            }
        }
    }
    
    setTimeout(refreshStudentPhoto, 1000);
});

setInterval(refreshStudentPhoto, 30000);

document.addEventListener('visibilitychange', function() {
    if (!document.hidden) {
        refreshStudentPhoto();
    }
});
