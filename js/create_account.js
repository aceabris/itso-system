        // Toggle password visibility
        function togglePassword(fieldId) {
            const passwordInput = document.getElementById(fieldId);
            const toggleIcon = event.currentTarget;
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

        // RFID scanning variables
        let rfidBuffer = '';
        let rfidTimeout;
        let isScanning = false;

        // RFID input handler
        const rfidInput = document.getElementById('rfid_input');
        const rfidSection = document.getElementById('rfidSection');
        const rfidStatus = document.getElementById('rfidStatus');
        const scanIndicator = document.querySelector('.scan-indicator span');

        rfidInput.addEventListener('input', function(e) {
            const value = this.value.trim();
            
            // Clear previous timeout
            clearTimeout(rfidTimeout);
            
            // Show scanning state
            rfidSection.classList.add('scanning');
            scanIndicator.textContent = 'Scanning...';
            
            // Set timeout to process the RFID after user stops typing
            rfidTimeout = setTimeout(function() {
                if (value.length > 0) {
                    processRFID(value);
                } else {
                    // Reset if empty
                    rfidSection.classList.remove('scanning');
                    scanIndicator.textContent = 'Ready to scan';
                }
            }, 500); // Wait 500ms after last input
        });

        // Handle paste events (for RFID scanners that paste)
        rfidInput.addEventListener('paste', function(e) {
            e.preventDefault();
            const pastedText = (e.clipboardData || window.clipboardData).getData('text');
            this.value = pastedText;
            processRFID(pastedText);
        });

        // Process RFID
        function processRFID(rfid) {
            // Show loading state
            rfidStatus.className = 'rfid-status info';
            rfidStatus.innerHTML = '<div class="loading-spinner"></div> Looking up RFID...';
            rfidStatus.style.display = 'flex';
            
            // Make AJAX request
            fetch(`?ajax=get_rfid_info&rfid=${encodeURIComponent(rfid)}`)
                .then(response => response.json())
                .then(data => {
                    rfidSection.classList.remove('scanning');
                    
                    if (data.success) {
                        // Success - update form
                        rfidSection.classList.remove('error');
                        rfidStatus.className = 'rfid-status success';
                        rfidStatus.innerHTML = '<i class="fas fa-check-circle"></i> RFID found! Student information loaded.';
                        
                        // Update hidden RFID field
                        document.getElementById('rfid_hidden').value = rfid;
                        
                        // Update form fields
                        document.getElementById('id_number').value = data.data.id;
                        document.getElementById('full_name').value = data.data.snames;
                        document.getElementById('course').value = data.data.course;
                        document.getElementById('section').value = data.data.section;
                        
                        // Update display info
                        document.getElementById('display_id').textContent = data.data.id;
                        document.getElementById('display_name').textContent = data.data.snames;
                        document.getElementById('display_course').textContent = data.data.course;
                        document.getElementById('display_section').textContent = data.data.section;
                        
                        // Show auto-fill info section
                        document.getElementById('autoFillInfo').classList.add('show');
                        
                        // Enable submit button
                        document.getElementById('submitBtn').disabled = false;
                        
                        // Update scan indicator
                        scanIndicator.textContent = 'Card accepted';
                        
                        // Focus on username field
                        setTimeout(() => {
                            document.getElementById('username').focus();
                        }, 300);
                        
                    } else {
                        // Error - show message
                        rfidSection.classList.add('error');
                        rfidStatus.className = 'rfid-status error';
                        rfidStatus.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + data.message;
                        
                        // Clear form
                        clearRFIDData();
                        
                        // Update scan indicator
                        scanIndicator.textContent = 'Invalid card';
                        
                        // Clear input after error
                        setTimeout(() => {
                            rfidInput.value = '';
                            rfidInput.focus();
                            scanIndicator.textContent = 'Ready to scan';
                            rfidSection.classList.remove('error');
                        }, 2000);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    rfidSection.classList.remove('scanning');
                    rfidSection.classList.add('error');
                    
                    rfidStatus.className = 'rfid-status error';
                    rfidStatus.innerHTML = '<i class="fas fa-exclamation-circle"></i> Error connecting to server';
                    
                    scanIndicator.textContent = 'Connection error';
                    
                    setTimeout(() => {
                        scanIndicator.textContent = 'Ready to scan';
                        rfidSection.classList.remove('error');
                    }, 2000);
                });
        }

        // Clear RFID data
        function clearRFIDData() {
            document.getElementById('rfid_hidden').value = '';
            document.getElementById('id_number').value = '';
            document.getElementById('full_name').value = '';
            document.getElementById('course').value = '';
            document.getElementById('section').value = '';
            document.getElementById('autoFillInfo').classList.remove('show');
            document.getElementById('submitBtn').disabled = true;
            
            document.getElementById('display_id').textContent = '-';
            document.getElementById('display_name').textContent = '-';
            document.getElementById('display_course').textContent = '-';
            document.getElementById('display_section').textContent = '-';
        }

        // Password strength checker
        const passwordInput = document.getElementById('password');
        const strengthBar = document.getElementById('passwordStrengthBar');
        
        passwordInput.addEventListener('input', function() {
            const password = this.value;
            let strength = 0;
            
            // Check length
            if (password.length >= 6) strength += 25;
            if (password.length >= 8) strength += 25;
            
            // Check for numbers
            if (/\d/.test(password)) strength += 25;
            
            // Check for special characters
            if (/[!@#$%^&*(),.?":{}|<>]/.test(password)) strength += 25;
            
            // Update bar
            strengthBar.style.width = strength + '%';
            
            // Update color
            if (strength <= 25) {
                strengthBar.style.backgroundColor = '#e53e3e';
            } else if (strength <= 50) {
                strengthBar.style.backgroundColor = '#ed8936';
            } else if (strength <= 75) {
                strengthBar.style.backgroundColor = '#ecc94b';
            } else {
                strengthBar.style.backgroundColor = '#48bb78';
            }
        });

        // Password match checker
        const confirmPassword = document.getElementById('confirm_password');
        const passwordMatchHint = document.getElementById('passwordMatchHint');
        
        function checkPasswordMatch() {
            const password = passwordInput.value;
            const confirm = confirmPassword.value;
            
            if (confirm.length > 0) {
                if (password === confirm) {
                    passwordMatchHint.innerHTML = '<i class="fas fa-check-circle" style="color: #48bb78;"></i> Passwords match';
                    passwordMatchHint.style.color = '#48bb78';
                    confirmPassword.style.borderColor = '#48bb78';
                } else {
                    passwordMatchHint.innerHTML = '<i class="fas fa-exclamation-circle" style="color: #e53e3e;"></i> Passwords do not match';
                    passwordMatchHint.style.color = '#e53e3e';
                    confirmPassword.style.borderColor = '#e53e3e';
                }
            } else {
                passwordMatchHint.innerHTML = '<i class="fas fa-info-circle"></i> Re-enter your password';
                passwordMatchHint.style.color = '#a0aec0';
                confirmPassword.style.borderColor = '#e2e8f0';
            }
        }
        
        passwordInput.addEventListener('input', checkPasswordMatch);
        confirmPassword.addEventListener('input', checkPasswordMatch);

        // Form validation
        document.getElementById('registrationForm').addEventListener('submit', function(e) {
            const password = passwordInput.value;
            const confirm = confirmPassword.value;
            const rfid = document.getElementById('rfid_hidden').value;
            
            if (!rfid) {
                e.preventDefault();
                alert('Please scan an RFID card first');
                rfidInput.focus();
                return;
            }
            
            if (password !== confirm) {
                e.preventDefault();
                alert('Passwords do not match!');
                return;
            }
        });

        // Auto-focus RFID input on page load
        window.addEventListener('load', function() {
            rfidInput.focus();
        });