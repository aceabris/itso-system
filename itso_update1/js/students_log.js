function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

let currentStudentsPage = 1;
let studentsListRequestId = 0;

const searchStudents = debounce(() => {
    loadStudentsPage(1);
}, 500);

function loadStudentsPage(page = 1) {
    const container = document.getElementById('studentsListContainer');
    const sectionField = document.getElementById('section');
    const searchField = document.getElementById('search');
    const filterForm = document.getElementById('filterForm');

    if (!container || !filterForm) {
        return;
    }

    currentStudentsPage = Math.max(1, parseInt(page, 10) || 1);
    const requestId = ++studentsListRequestId;

    const params = new URLSearchParams();
    params.set('action', 'students_list');
    params.set('page', String(currentStudentsPage));

    if (sectionField && sectionField.value) {
        params.set('section', sectionField.value);
    }

    if (searchField && searchField.value.trim()) {
        params.set('search', searchField.value.trim());
    }

    const lockedHeight = Math.max(container.offsetHeight, 320);
    container.style.minHeight = lockedHeight + 'px';
    container.classList.add('is-loading');

    fetch('students_log.php?' + params.toString(), {
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
        .then(response => {
            if (!response.ok) {
                throw new Error('Failed to load students');
            }

            return response.text();
        })
        .then(html => {
            if (requestId !== studentsListRequestId) {
                return;
            }

            container.innerHTML = html;

            const browserParams = new URLSearchParams();
            browserParams.set('page', String(currentStudentsPage));

            if (sectionField && sectionField.value) {
                browserParams.set('section', sectionField.value);
            }

            if (searchField && searchField.value.trim()) {
                browserParams.set('search', searchField.value.trim());
            }

            window.history.replaceState({}, '', 'students_log.php?' + browserParams.toString());
            container.classList.remove('is-loading');
            container.style.minHeight = '';
        })
        .catch(error => {
            if (requestId !== studentsListRequestId) {
                return;
            }

            container.classList.remove('is-loading');
            container.style.minHeight = '';
            showNotification('Error loading students: ' + error.message, 'error');
        });
}

window.searchStudents = searchStudents;
window.loadStudentsPage = loadStudentsPage;

// Function to load course and section dropdowns
function loadDropdowns() {
    console.log('Loading dropdowns...');
    
    // Fetch unique courses
    fetch('get_dropdown_options.php?type=courses')
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('Courses data:', data);
            if (data.success) {
                const courseSelect = document.getElementById('edit_course');
                if (courseSelect) {
                    courseSelect.innerHTML = '<option value="">Select Course</option>';
                    if (data.options && data.options.length > 0) {
                        data.options.forEach(course => {
                            const option = document.createElement('option');
                            option.value = course;
                            option.textContent = course;
                            courseSelect.appendChild(option);
                        });
                        console.log('Added', data.options.length, 'courses');
                    } else {
                        courseSelect.innerHTML += '<option value="" disabled>No courses available</option>';
                    }
                }
            } else {
                console.error('Error loading courses:', data.error);
            }
        })
        .catch(error => console.error('Error loading courses:', error));
    
    // Fetch unique sections
    fetch('get_dropdown_options.php?type=sections')
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('Sections data:', data);
            if (data.success) {
                const sectionSelect = document.getElementById('edit_section');
                if (sectionSelect) {
                    sectionSelect.innerHTML = '<option value="">Select Section</option>';
                    if (data.options && data.options.length > 0) {
                        data.options.forEach(section => {
                            const option = document.createElement('option');
                            option.value = section;
                            option.textContent = section;
                            sectionSelect.appendChild(option);
                        });
                        console.log('Added', data.options.length, 'sections');
                    } else {
                        sectionSelect.innerHTML += '<option value="" disabled>No sections available</option>';
                    }
                }
            } else {
                console.error('Error loading sections:', data.error);
            }
        })
        .catch(error => console.error('Error loading sections:', error));
}

function editStudent(studentId) {
    console.log('Editing student:', studentId);
    showLoading(true);
    
    // First, show the modal with loading state
    document.getElementById('editModal').style.display = 'block';
    
    // Set loading text in dropdowns
    const courseSelect = document.getElementById('edit_course');
    const sectionSelect = document.getElementById('edit_section');
    
    if (courseSelect) courseSelect.innerHTML = '<option value="">Loading courses...</option>';
    if (sectionSelect) sectionSelect.innerHTML = '<option value="">Loading sections...</option>';
    
    // Load dropdowns
    loadDropdowns();
    
    // Fetch student data
    fetch(`?action=get_student&id=${encodeURIComponent(studentId)}`)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.text();
        })
        .then(text => {
            showLoading(false);
            let data;
            try {
                data = JSON.parse(text);
            } catch (e) {
                throw new Error('Invalid JSON: ' + text.substring(0, 200));
            }

            if (data.success) {
                document.getElementById('edit_student_id').value = data.student.id;
                document.getElementById('edit_rfid').value = data.student.rfid;
                document.getElementById('edit_snames').value = data.student.snames;
                
                // Set course and section after dropdowns are populated
                setTimeout(() => {
                    if (data.student.course && courseSelect) {
                        courseSelect.value = data.student.course;
                        console.log('Set course to:', data.student.course);
                    }
                    if (data.student.section && sectionSelect) {
                        sectionSelect.value = data.student.section;
                        console.log('Set section to:', data.student.section);
                    }
                }, 500);
            } else {
                showNotification('Error fetching student data: ' + data.error, 'error');
            }
        })
        .catch(error => {
            showLoading(false);
            showNotification('Error: ' + error.message, 'error');
            console.error('Error:', error);
        });
}

function closeModal() {
    document.getElementById('editModal').style.display = 'none';
}

let currentStudentId = null;

function viewFines(studentId, studentName) {
    currentStudentId = studentId;
    showLoading(true);

    fetch(`?action=get_fines&id=${encodeURIComponent(studentId)}`)
        .then(response => response.text())
        .then(text => {
            showLoading(false);
            console.log('RAW get_fines RESPONSE:', text);

            let data;
            try {
                data = JSON.parse(text);
            } catch (e) {
                throw new Error('Server returned invalid JSON: ' + text);
            }

            if (!data.success) {
                throw new Error(data.error || 'Failed to load fines.');
            }

            populateFinesTable(data, studentId, studentName);
            document.getElementById('finesModal').style.display = 'block';
        })
        .catch(error => {
            showLoading(false);
            showNotification('Error: ' + error.message, 'error');
        });
}

document.addEventListener('DOMContentLoaded', function() {
    const filterForm = document.getElementById('filterForm');

    if (filterForm) {
        filterForm.addEventListener('submit', function(event) {
            event.preventDefault();
            loadStudentsPage(1);
        });
    }

    const downloadBtn = document.getElementById('downloadPdfBtn');
    if (downloadBtn) {
        downloadBtn.addEventListener('click', function() {
            if (currentStudentId) {
                window.open('generate_fines_pdf.php?id=' + encodeURIComponent(currentStudentId), '_blank');
            }
        });
    }
});

function populateFinesTable(data, studentId, studentName) {
    // Update summary section
    document.getElementById('summaryStudentName').textContent = studentName;
    document.getElementById('summaryStudentId').textContent = studentId;
    
    const summary = data.summary || { total_fines: 0, event_count: 0 };
    const totalEvents = Number(data.total_events || 0);
    
    document.getElementById('summaryTotalEvents').textContent = totalEvents;
    document.getElementById('summaryTotalFines').textContent = '₱' + Number(summary.total_fines || 0).toFixed(2);
    
    // Populate table
    const tbody = document.getElementById('finesTableBody');
    tbody.innerHTML = '';

    const fines = Array.isArray(data.fines) ? data.fines : [];

    if (fines.length === 0) {
        const emptyRow = document.createElement('tr');
        emptyRow.innerHTML = `
            <td style="text-align: center;" colspan="3">No events found</td>
        `;
        tbody.appendChild(emptyRow);
        return;
    }

    fines.forEach((fine) => {
        const row = document.createElement('tr');
        const formattedDate = fine.event_date ? formatDate(fine.event_date) : '-';
        const eventName = fine.event_name || '-';
        const status = fine.status || 'absent';
        const fineAmount = fine.fine ? '₱' + Number(fine.fine).toFixed(2) : '₱0.00';
        
        // Add status indicator
        const statusBadge = status === 'present' 
            ? '<span style="color: #48bb78; font-weight: 600;">PRESENT</span>' 
            : '<span style="color: #f56565; font-weight: 600;">ABSENT</span>';
        
        row.innerHTML = `
            <td style="text-align: left;">
                ${escapeHtml(eventName)}
                <div style="font-size: 11px; color: #718096; margin-top: 3px;">${statusBadge}</div>
            </td>
            <td style="text-align: center;">${formattedDate}</td>
            <td style="text-align: right; ${status === 'absent' ? 'color: #f56565; font-weight: 600;' : ''}">${fineAmount}</td>
        `;
        tbody.appendChild(row);
    });
}

function formatDate(dateStr) {
    const date = new Date(dateStr);
    const options = { year: 'numeric', month: '2-digit', day: '2-digit' };
    return date.toLocaleDateString('en-US', options);
}

function closeFinesModal() {
    document.getElementById('finesModal').style.display = 'none';
}

window.onclick = function(event) {
    const editModal = document.getElementById('editModal');
    const finesModal = document.getElementById('finesModal');

    if (event.target == editModal) {
        editModal.style.display = 'none';
    } else if (event.target == finesModal) {
        finesModal.style.display = 'none';
    }
};

const cloudName = "dlpxh0d55";
const uploadPreset = "itso_photos";

function openUploadModal(studentId) {
    document.getElementById("upload_student_id").value = studentId;
    document.getElementById("uploadModal").style.display = "block";
}

function closeUploadModal() {
    document.getElementById("uploadModal").style.display = "none";
    document.getElementById("uploadStatus").innerText = "";
    document.getElementById("upload_photo_file").value = "";
}

async function uploadStudentPhoto() {
    const studentId = document.getElementById("upload_student_id").value;
    const fileInput = document.getElementById("upload_photo_file");
    const status = document.getElementById("uploadStatus");

    if (!fileInput.files.length) {
        showNotification("Please select a photo.", "warning");
        return;
    }

    const file = fileInput.files[0];
    status.innerHTML = '<span class="loading"></span> Uploading to Cloudinary...';

    const formData = new FormData();
    formData.append("file", file);
    formData.append("upload_preset", uploadPreset);

    try {
        const uploadRes = await fetch(
            `https://api.cloudinary.com/v1_1/${cloudName}/image/upload`,
            { method: "POST", body: formData }
        );

        const cloud = await uploadRes.json();

        if (!cloud.secure_url) {
            status.innerText = "Upload failed: " + (cloud.error?.message || "No secure_url returned.");
            return;
        }

        status.innerHTML = '<span class="loading"></span> Saving to database...';

        const saveRes = await fetch("save_photo_url.php", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
                id: studentId,
                photo_url: cloud.secure_url,
                public_id: cloud.public_id
            })
        });

        const resultText = await saveRes.text();

        if (!saveRes.ok) {
            status.innerText = "Save failed: " + resultText;
            return;
        }

        if (resultText.trim() === "OK") {
            status.innerHTML = '✅ <span style="color: #48bb78;">Photo uploaded and saved successfully!</span>';
            setTimeout(closeUploadModal, 2000);
        } else {
            status.innerText = "Server response: " + resultText;
        }
    } catch (err) {
        status.innerText = "Error: " + err.message;
    }
}

function openPhotoByStudentId(studentId) {
    const modal = document.getElementById("photoModal");
    const img = document.getElementById("photoModalImg");
    const msg = document.getElementById("photoModalMsg");

    img.src = "";
    img.style.display = "none";
    msg.innerHTML = '<span class="loading"></span> Loading photo...';
    modal.style.display = "flex";

    fetch(`?action=get_photo&id=${encodeURIComponent(studentId)}`)
        .then(r => r.text())
        .then(text => {
            let data;
            try {
                data = JSON.parse(text);
            } catch (e) {
                throw new Error('Invalid JSON: ' + text);
            }

            if (!data.success) {
                msg.textContent = data.error || "Photo not found.";
                return;
            }

            const photoUrl = data.photo_url;

            if (!photoUrl) {
                msg.textContent = "No photo uploaded for this student.";
                return;
            }

            img.onload = () => {
                msg.textContent = "";
                img.style.display = "block";
            };

            img.onerror = () => {
                img.style.display = "none";
                msg.textContent = "Photo failed to load (broken link or blocked).";
            };

            img.src = photoUrl;
        })
        .catch(err => {
            msg.textContent = "Error: " + err.message;
        });
}

function closePhotoModal() {
    document.getElementById("photoModal").style.display = "none";
    document.getElementById("photoModalImg").src = "";
    document.getElementById("photoModalMsg").textContent = "";
}

function closePhotoIfOutside(event) {
    if (event.target.id === "photoModal") closePhotoModal();
}

function showLoading(show) {
    // You can implement a global loading indicator here
    if (show) {
        // Optional: Add loading spinner overlay
        console.log('Loading...');
    } else {
        console.log('Loading complete');
    }
}

function showNotification(message, type = 'info') {
    // Create a temporary notification element
    const notification = document.createElement('div');
    notification.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 12px 24px;
        background: ${type === 'error' ? '#f56565' : type === 'success' ? '#48bb78' : '#4299e1'};
        color: white;
        border-radius: 8px;
        font-weight: 500;
        z-index: 10000;
        animation: slideIn 0.3s ease-out;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    `;
    notification.textContent = message;
    document.body.appendChild(notification);
    
    setTimeout(() => {
        notification.style.animation = 'slideOut 0.3s ease-out';
        setTimeout(() => {
            notification.remove();
        }, 300);
    }, 3000);
}

// Helper function to escape HTML
function escapeHtml(str) {
    if (!str) return '';
    return str.replace(/[&<>]/g, function(m) {
        if (m === '&') return '&amp;';
        if (m === '<') return '&lt;';
        if (m === '>') return '&gt;';
        return m;
    });
}

// Add CSS animations for notifications
const style = document.createElement('style');
style.textContent = `
    @keyframes slideIn {
        from {
            opacity: 0;
            transform: translateX(100px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }
    
    @keyframes slideOut {
        from {
            opacity: 1;
            transform: translateX(0);
        }
        to {
            opacity: 0;
            transform: translateX(100px);
        }
    }
`;
document.head.appendChild(style);
