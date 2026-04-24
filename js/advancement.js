// js/advancement.js

let allStudents = [];
let selectedStudents = new Set();

// Load data on page load
document.addEventListener('DOMContentLoaded', () => {
    // Check if elements exist before loading
    if (document.getElementById('filterSection') && 
        document.getElementById('filterCourse') && 
        document.getElementById('searchInput')) {
        loadFilterSections();    // For filter dropdown
        loadCourses();           // For filter dropdown
        loadBatchSections();     // For batch update dropdown
        loadStudents();
    } else {
        console.error('Required DOM elements not found');
    }
});

// Load sections for the filter dropdown
async function loadFilterSections() {
    try {
        const response = await fetch('api/get_sections.php');
        const sections = await response.json();
        
        const select = document.getElementById('filterSection');
        if (!select) return;
        
        if (Array.isArray(sections)) {
            sections.forEach(section => {
                if (section && section.trim() !== '') {
                    const option = document.createElement('option');
                    option.value = section;
                    option.textContent = section;
                    select.appendChild(option);
                }
            });
        }
    } catch (error) {
        console.error('Failed to load sections for filter:', error);
    }
}

// Load sections for the batch update dropdown
async function loadBatchSections() {
    try {
        const response = await fetch('api/get_sections.php');
        
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        
        const sections = await response.json();
        console.log('Loaded sections for batch:', sections);
        
        const select = document.getElementById('newSection');
        if (!select) {
            console.error('newSection select element not found');
            return;
        }
        
        // Clear existing options
        select.innerHTML = '<option value="">Select a section...</option>';
        
        if (Array.isArray(sections) && sections.length > 0) {
            sections.forEach(section => {
                if (section && section.trim() !== '') {
                    const option = document.createElement('option');
                    option.value = section;
                    option.textContent = section;
                    select.appendChild(option);
                }
            });
            console.log(`Added ${sections.length} sections to dropdown`);
        } else {
            console.warn('No sections found');
            const option = document.createElement('option');
            option.textContent = 'No sections available';
            option.disabled = true;
            select.appendChild(option);
        }
        
    } catch (error) {
        console.error('Failed to load sections for batch update:', error);
        const select = document.getElementById('newSection');
        if (select) {
            select.innerHTML = '<option value="">Error loading sections</option>';
        }
    }
}

// Load courses
async function loadCourses() {
    try {
        const response = await fetch('api/get_courses.php');
        const courses = await response.json();
        
        const select = document.getElementById('filterCourse');
        if (!select) return;
        
        if (Array.isArray(courses)) {
            courses.forEach(course => {
                if (course && course.trim() !== '') {
                    const option = document.createElement('option');
                    option.value = course;
                    option.textContent = course;
                    select.appendChild(option);
                }
            });
        }
    } catch (error) {
        console.error('Failed to load courses:', error);
    }
}

// Load students
async function loadStudents() {
    // Get elements with null checks
    const sectionSelect = document.getElementById('filterSection');
    const courseSelect = document.getElementById('filterCourse');
    const searchInput = document.getElementById('searchInput');
    
    // Default values if elements don't exist
    const section = sectionSelect ? sectionSelect.value : '';
    const course = courseSelect ? courseSelect.value : '';
    const search = searchInput ? searchInput.value : '';
    
    // Build URL with parameters
    let url = 'api/students.php?';
    const params = [];
    
    if (section) params.push(`section=${encodeURIComponent(section)}`);
    if (course) params.push(`course=${encodeURIComponent(course)}`);
    if (search) params.push(`search=${encodeURIComponent(search)}`);
    
    // Add cache-busting parameter
    params.push(`_=${Date.now()}`);
    
    url += params.join('&');
    
    const tbody = document.getElementById('studentsTableBody');
    if (tbody) {
        tbody.innerHTML = '<tr><td colspan="6" class="loading">Loading students...</td></tr>';
    }
    
    try {
        const response = await fetch(url);
        const data = await response.json();
        
        if (data.error) {
            showMessage(data.error, 'error');
            allStudents = [];
        } else {
            allStudents = data;
        }
        
        updateTable();
        updateStats();
        
    } catch (error) {
        console.error('Error:', error);
        showMessage('Failed to load students: ' + error.message, 'error');
        allStudents = [];
        updateTable();
    }
}

// Update table
function updateTable() {
    const tbody = document.getElementById('studentsTableBody');
    if (!tbody) return;
    
    if (allStudents.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="empty-state">No students found</td></tr>';
        return;
    }
    
    tbody.innerHTML = allStudents.map(student => `
        <tr>
            <td class="checkbox-col">
                <input type="checkbox" 
                       class="student-checkbox" 
                       data-id="${escapeHtml(student.id)}"
                       onchange="toggleStudent('${student.id}')"
                       ${selectedStudents.has(student.id) ? 'checked' : ''}>
            </td>
            <td class="student-id">${escapeHtml(student.id)}</td>
            <td>${escapeHtml(student.rfid)}</td>
            <td><strong>${escapeHtml(student.snames)}</strong></td>
            <td>${escapeHtml(student.course)}</td>
            <td><span class="badge">${escapeHtml(student.section)}</span></td>
        </tr>
    `).join('');
    
    const selectAllCheckbox = document.getElementById('selectAll');
    if (selectAllCheckbox) {
        selectAllCheckbox.checked = selectedStudents.size === allStudents.length && allStudents.length > 0;
    }
}

// Toggle individual student
function toggleStudent(studentId) {
    if (selectedStudents.has(studentId)) {
        selectedStudents.delete(studentId);
    } else {
        selectedStudents.add(studentId);
    }
    updateStats();
    updateTable();
}

// Toggle select all
function toggleSelectAll() {
    const selectAllCheckbox = document.getElementById('selectAll');
    
    if (selectAllCheckbox && selectAllCheckbox.checked) {
        allStudents.forEach(student => {
            selectedStudents.add(student.id);
        });
    } else {
        selectedStudents.clear();
    }
    
    updateStats();
    updateTable();
}

// Update stats
function updateStats() {
    const totalSpan = document.getElementById('totalStudents');
    const selectedSpan = document.getElementById('selectedCount');
    const batchForm = document.getElementById('batchUpdateForm');
    
    if (totalSpan) totalSpan.textContent = allStudents.length;
    if (selectedSpan) selectedSpan.textContent = selectedStudents.size;
    
    if (batchForm) {
        batchForm.style.display = selectedStudents.size > 0 ? 'block' : 'none';
    }
}

// Batch update
async function batchUpdate() {
    const newSectionSelect = document.getElementById('newSection');
    const newCourseInput = document.getElementById('newCourse');
    
    const newSection = newSectionSelect ? newSectionSelect.value : '';
    const newCourse = newCourseInput ? newCourseInput.value.trim() : '';
    
    if (!newSection) {
        showMessage('Please select a section', 'error');
        return;
    }
    
    if (selectedStudents.size === 0) {
        showMessage('No students selected', 'error');
        return;
    }
    
    if (!confirm(`Are you sure you want to update ${selectedStudents.size} student(s) to new section: ${newSection}?`)) {
        return;
    }
    
    const updateBtn = document.getElementById('updateBtn');
    if (updateBtn) {
        updateBtn.disabled = true;
        updateBtn.textContent = 'Updating...';
    }
    
    try {
        const response = await fetch('api/batch_update_section.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                student_ids: Array.from(selectedStudents),
                new_section: newSection,
                new_course: newCourse || null
            })
        });
        
        const result = await response.json();
        
        if (result.error) {
            showMessage(result.error, 'error');
        } else {
            showMessage(result.message, 'success');
            selectedStudents.clear();
            await loadStudents();
            if (newCourseInput) newCourseInput.value = '';
        }
        
    } catch (error) {
        showMessage('Update failed: ' + error.message, 'error');
    } finally {
        if (updateBtn) {
            updateBtn.disabled = false;
            updateBtn.textContent = '🚀 Update Selected Students';
        }
    }
}

// Reset filters
function resetFilters() {
    const sectionSelect = document.getElementById('filterSection');
    const courseSelect = document.getElementById('filterCourse');
    const searchInput = document.getElementById('searchInput');
    
    if (sectionSelect) sectionSelect.value = '';
    if (courseSelect) courseSelect.value = '';
    if (searchInput) searchInput.value = '';
    
    loadStudents();
}

// Show message
function showMessage(text, type) {
    const messageDiv = document.getElementById('message');
    if (!messageDiv) return;
    messageDiv.textContent = text;
    messageDiv.className = `message ${type}`;
    messageDiv.style.display = 'block';
    
    setTimeout(() => {
        messageDiv.style.display = 'none';
    }, 5000);
}

// Escape HTML
function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}