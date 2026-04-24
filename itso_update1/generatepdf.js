/**
 * PDF Generation Functions for ITSO Attendance & Fines Management System
 * Uses html2canvas and jsPDF libraries for client-side PDF generation
 */

/**
 * Download PDF for a specific student's fines or attendance record
 * @param {string} studentId - The student ID to generate PDF for
 */
async function downloadStudentPDF(studentId = null) {
    const { jsPDF } = window.jspdf;
    
    if (studentId) {
        // Download specific student data
        const element = document.querySelector(`#student-${studentId}-container`);
        if (!element) {
            console.error(`Element for student ${studentId} not found`);
            alert(`Student record not found for ID: ${studentId}`);
            return;
        }
        
        const canvas = await html2canvas(element);
        const imgData = canvas.toDataURL("image/png");
        
        const pdf = new jsPDF("p", "mm", "a4");
        const imgProps = pdf.getImageProperties(imgData);
        const pdfWidth = pdf.internal.pageSize.getWidth();
        const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;
        
        pdf.addImage(imgData, "PNG", 0, 0, pdfWidth, pdfHeight);
        const currentDate = new Date().toISOString().split('T')[0];
        pdf.save(`student_${studentId}_report_${currentDate}.pdf`);
    } else {
        // Download all students data
        const element = document.querySelector(".container");
        
        const canvas = await html2canvas(element);
        const imgData = canvas.toDataURL("image/png");
        
        const pdf = new jsPDF("p", "mm", "a4");
        const imgProps = pdf.getImageProperties(imgData);
        const pdfWidth = pdf.internal.pageSize.getWidth();
        const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;
        
        pdf.addImage(imgData, "PNG", 0, 0, pdfWidth, pdfHeight);
        pdf.save("students_report.pdf");
    }
}

/**
 * Download PDF for attendance records
 * @param {string} type - Type of attendance record ('all', 'today', 'yesterday', or specific date)
 */
async function downloadAttendancePDF(type = 'all') {
    const { jsPDF } = window.jspdf;
    
    const element = document.querySelector("#attendanceTable");
    if (!element) {
        console.error('Attendance table element not found');
        alert('No attendance data available to generate PDF');
        return;
    }
    
    // Check if there's actual content
    if (element.innerHTML.includes('Loading...') || element.innerHTML.includes('Error')) {
        alert('Please wait for data to load or fix any errors before generating PDF');
        return;
    }
    
    const canvas = await html2canvas(element);
    const imgData = canvas.toDataURL("image/png");
    
    const pdf = new jsPDF("p", "mm", "a4");
    const imgProps = pdf.getImageProperties(imgData);
    const pdfWidth = pdf.internal.pageSize.getWidth();
    const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;
    
    // Handle multi-page content
    const pageHeight = pdf.internal.pageSize.getHeight();
    let heightLeft = pdfHeight;
    let position = 0;
    
    pdf.addImage(imgData, "PNG", 0, position, pdfWidth, pdfHeight);
    heightLeft -= pageHeight;
    
    while (heightLeft > 0) {
        position = heightLeft - pdfHeight;
        pdf.addPage();
        pdf.addImage(imgData, "PNG", 0, position, pdfWidth, pdfHeight);
        heightLeft -= pageHeight;
    }
    
    const currentDate = new Date().toISOString().split('T')[0];
    pdf.save(`attendance_${type}_${currentDate}.pdf`);
}

/**
 * Download PDF for fines report
 * @param {string} studentId - Optional student ID for specific student fines
 */
async function downloadFinesPDF(studentId = null) {
    const { jsPDF } = window.jspdf;
    
    if (studentId) {
        // Download specific student fines
        const element = document.querySelector(`#fines-${studentId}-container`);
        if (!element) {
            console.error(`Fines element for student ${studentId} not found`);
            alert(`Fines record not found for student ID: ${studentId}`);
            return;
        }
        
        const canvas = await html2canvas(element);
        const imgData = canvas.toDataURL("image/png");
        
        const pdf = new jsPDF("p", "mm", "a4");
        const imgProps = pdf.getImageProperties(imgData);
        const pdfWidth = pdf.internal.pageSize.getWidth();
        const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;
        
        pdf.addImage(imgData, "PNG", 0, 0, pdfWidth, pdfHeight);
        const currentDate = new Date().toISOString().split('T')[0];
        pdf.save(`fines_${studentId}_${currentDate}.pdf`);
    } else {
        // Download all fines
        const element = document.querySelector("#finesTable");
        if (!element) {
            // Try alternative container
            const altElement = document.querySelector(".fines-container");
            if (!altElement) {
                console.error('Fines table element not found');
                alert('No fines data available to generate PDF');
                return;
            }
        }
        
        const targetElement = element || document.querySelector(".fines-container");
        const canvas = await html2canvas(targetElement);
        const imgData = canvas.toDataURL("image/png");
        
        const pdf = new jsPDF("p", "mm", "a4");
        const imgProps = pdf.getImageProperties(imgData);
        const pdfWidth = pdf.internal.pageSize.getWidth();
        const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;
        
        // Handle multi-page content
        const pageHeight = pdf.internal.pageSize.getHeight();
        let heightLeft = pdfHeight;
        let position = 0;
        
        pdf.addImage(imgData, "PNG", 0, position, pdfWidth, pdfHeight);
        heightLeft -= pageHeight;
        
        while (heightLeft > 0) {
            position = heightLeft - pdfHeight;
            pdf.addPage();
            pdf.addImage(imgData, "PNG", 0, position, pdfWidth, pdfHeight);
            heightLeft -= pageHeight;
        }
        
        const currentDate = new Date().toISOString().split('T')[0];
        pdf.save(`fines_report_${currentDate}.pdf`);
    }
}

/**
 * Download PDF for dashboard statistics
 */
async function downloadDashboardPDF() {
    const { jsPDF } = window.jspdf;
    
    const element = document.querySelector("#dashboard");
    if (!element) {
        console.error('Dashboard element not found');
        alert('Dashboard content not found');
        return;
    }
    
    const canvas = await html2canvas(element);
    const imgData = canvas.toDataURL("image/png");
    
    const pdf = new jsPDF("p", "mm", "a4");
    const imgProps = pdf.getImageProperties(imgData);
    const pdfWidth = pdf.internal.pageSize.getWidth();
    const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;
    
    pdf.addImage(imgData, "PNG", 0, 0, pdfWidth, pdfHeight);
    const currentDate = new Date().toISOString().split('T')[0];
    pdf.save(`dashboard_report_${currentDate}.pdf`);
}

/**
 * Download PDF for users table
 */
async function downloadUsersPDF() {
    const { jsPDF } = window.jspdf;
    
    const element = document.querySelector("#users");
    if (!element) {
        console.error('Users element not found');
        alert('Users content not found');
        return;
    }
    
    const canvas = await html2canvas(element);
    const imgData = canvas.toDataURL("image/png");
    
    const pdf = new jsPDF("p", "mm", "a4");
    const imgProps = pdf.getImageProperties(imgData);
    const pdfWidth = pdf.internal.pageSize.getWidth();
    const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;
    
    // Handle multi-page content
    const pageHeight = pdf.internal.pageSize.getHeight();
    let heightLeft = pdfHeight;
    let position = 0;
    
    pdf.addImage(imgData, "PNG", 0, position, pdfWidth, pdfHeight);
    heightLeft -= pageHeight;
    
    while (heightLeft > 0) {
        position = heightLeft - pdfHeight;
        pdf.addPage();
        pdf.addImage(imgData, "PNG", 0, position, pdfWidth, pdfHeight);
        heightLeft -= pageHeight;
    }
    
    const currentDate = new Date().toISOString().split('T')[0];
    pdf.save(`users_report_${currentDate}.pdf`);
}

/**
 * Generic PDF download function for any element
 * @param {string} elementSelector - CSS selector for the element to capture
 * @param {string} filename - Name for the PDF file (without extension)
 */
async function downloadElementPDF(elementSelector, filename) {
    const { jsPDF } = window.jspdf;
    
    const element = document.querySelector(elementSelector);
    if (!element) {
        console.error(`Element not found: ${elementSelector}`);
        alert(`Element not found: ${elementSelector}`);
        return;
    }
    
    const canvas = await html2canvas(element);
    const imgData = canvas.toDataURL("image/png");
    
    const pdf = new jsPDF("p", "mm", "a4");
    const imgProps = pdf.getImageProperties(imgData);
    const pdfWidth = pdf.internal.pageSize.getWidth();
    const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;
    
    // Handle multi-page content
    const pageHeight = pdf.internal.pageSize.getHeight();
    let heightLeft = pdfHeight;
    let position = 0;
    
    pdf.addImage(imgData, "PNG", 0, position, pdfWidth, pdfHeight);
    heightLeft -= pageHeight;
    
    while (heightLeft > 0) {
        position = heightLeft - pdfHeight;
        pdf.addPage();
        pdf.addImage(imgData, "PNG", 0, position, pdfWidth, pdfHeight);
        heightLeft -= pageHeight;
    }
    
    const currentDate = new Date().toISOString().split('T')[0];
    pdf.save(`${filename}_${currentDate}.pdf`);
}