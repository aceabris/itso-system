function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.remove('active');
    }
}

function filterTable() {
    const searchInput = document.getElementById('searchInput').value.toLowerCase();
    const sectionFilter = document.getElementById('sectionFilter').value;
    const activeTable = document.getElementById('finesTable');
    const activeRows = activeTable.getElementsByTagName('tbody')[0].getElementsByTagName('tr');

    for (const row of activeRows) {
        if (row.classList.contains('no-data-row')) {
            continue;
        }

        const studentId = row.children[0].textContent.toLowerCase();
        const studentName = row.children[1].textContent.toLowerCase();
        const section = row.dataset.section || '';

        const matchesSearch = studentId.includes(searchInput) || studentName.includes(searchInput);
        const matchesSection = !sectionFilter || section === sectionFilter;

        row.style.display = matchesSearch && matchesSection ? '' : 'none';
    }

    const paidTable = document.getElementById('paidFinesTable');
    if (!paidTable) {
        return;
    }

    const paidRows = paidTable.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
    for (const row of paidRows) {
        if (row.classList.contains('no-data-row')) {
            continue;
        }

        const studentId = row.children[0].textContent.toLowerCase();
        const studentName = row.children[1].textContent.toLowerCase();
        const section = row.dataset.section || '';

        const matchesSearch = studentId.includes(searchInput) || studentName.includes(searchInput);
        const matchesSection = !sectionFilter || section === sectionFilter;

        row.style.display = matchesSearch && matchesSection ? '' : 'none';
    }
}

function resetFilters() {
    document.getElementById('searchInput').value = '';
    document.getElementById('sectionFilter').value = '';
    filterTable();
}

function openBreakdownModal(button) {
    const row = button.closest('tr');
    const modal = document.getElementById('breakdownModal');
    const summary = document.getElementById('breakdownSummary');
    const tbody = document.getElementById('breakdownTableBody');
    const breakdown = JSON.parse(row.dataset.breakdown || '[]');

    summary.innerHTML = `
        <span class="info-chip">ID: ${row.dataset.studentId}</span>
        <span class="info-chip">Name: ${row.dataset.studentName}</span>
        <span class="info-chip">Section: ${row.dataset.section}</span>
        <span class="info-chip">Total: PHP ${Number(row.dataset.total || 0).toFixed(2)}</span>
    `;

    tbody.innerHTML = '';

    if (!breakdown.length) {
        tbody.innerHTML = '<tr><td colspan="3" style="text-align:center; padding:16px;">No fine breakdown found.</td></tr>';
    } else {
        breakdown.forEach((fine) => {
            const tr = document.createElement('tr');
            const formattedDate = fine.event_date ? new Date(fine.event_date).toLocaleDateString('en-US', {
                year: 'numeric',
                month: 'short',
                day: 'numeric'
            }) : '-';
            tr.innerHTML = `
                <td>${fine.event_name || '-'}</td>
                <td>${formattedDate}</td>
                <td>PHP ${Number(fine.fine || 0).toFixed(2)}</td>
            `;
            tbody.appendChild(tr);
        });
    }

    modal.classList.add('active');
}

function openPaidModal(button) {
    const row = button.closest('tr');
    const modal = document.getElementById('paidModal');
    const summary = document.getElementById('paidSummary');
    const studentIdInput = document.getElementById('paidStudentId');

    studentIdInput.value = row.dataset.studentId;
    summary.innerHTML = `
        <span class="info-chip">ID: ${row.dataset.studentId}</span>
        <span class="info-chip">Name: ${row.dataset.studentName}</span>
        <span class="info-chip">Section: ${row.dataset.section}</span>
        <span class="info-chip">Total to Archive: PHP ${Number(row.dataset.total || 0).toFixed(2)}</span>
    `;

    modal.classList.add('active');
}

function openPaidHistoryModal() {
    filterTable();
    const modal = document.getElementById('paidHistoryModal');
    if (modal) {
        modal.classList.add('active');
    }
}

function exportToCSV() {
    const table = document.getElementById('finesTable');
    const visibleRows = Array.from(table.querySelectorAll('tbody tr')).filter((row) => {
        return !row.classList.contains('no-data-row') && row.style.display !== 'none';
    });

    const csv = [];
    csv.push(['Student ID', 'Student Name', 'Section', 'Fine Entries', 'Total Fines', 'Latest Event Date'].join(','));

    visibleRows.forEach((row) => {
        const cells = row.querySelectorAll('td');
        const rowData = [];

        for (let i = 0; i < 6; i++) {
            let text = cells[i].textContent.trim();
            if (text.includes(',')) {
                text = `"${text}"`;
            }
            rowData.push(text);
        }

        csv.push(rowData.join(','));
    });

    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'fines_by_student_' + new Date().toISOString().slice(0, 10) + '.csv';
    a.click();
    window.URL.revokeObjectURL(url);
}

window.addEventListener('click', function (event) {
    const breakdownModal = document.getElementById('breakdownModal');
    const paidModal = document.getElementById('paidModal');
    const paidHistoryModal = document.getElementById('paidHistoryModal');

    if (event.target === breakdownModal) {
        closeModal('breakdownModal');
    }

    if (event.target === paidModal) {
        closeModal('paidModal');
    }

    if (event.target === paidHistoryModal) {
        closeModal('paidHistoryModal');
    }
});
