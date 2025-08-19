// Dashboard JavaScript - EKSU International College Portal

document.addEventListener('DOMContentLoaded', function() {
    // Initialize dashboard
    initializeDashboard();
    
    // Initialize charts if Chart.js is available
    if (typeof Chart !== 'undefined') {
        initializeCharts();
    }
    
    // Initialize data tables
    initializeDataTables();
    
    // Initialize form handlers
    initializeFormHandlers();
    
    // Initialize sidebar toggle
    initializeSidebarToggle();
});

// Dashboard initialization
function initializeDashboard() {
    // Add fade-in animation to cards
    $('.card, .stats-card').addClass('fade-in');
    
    // Initialize tooltips and popovers
    $('[data-bs-toggle="tooltip"]').tooltip();
    $('[data-bs-toggle="popover"]').popover();
    
    // Auto-refresh dashboard data every 5 minutes
    setInterval(refreshDashboardData, 300000);
    
    // Initialize real-time clock
    updateClock();
    setInterval(updateClock, 1000);
}

// Initialize charts
function initializeCharts() {
    // User Registration Chart
    const userRegistrationCtx = document.getElementById('userRegistrationChart');
    if (userRegistrationCtx) {
        new Chart(userRegistrationCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'New Users',
                    data: [12, 19, 3, 5, 2, 3],
                    borderColor: '#722F37',
                    backgroundColor: 'rgba(114, 47, 55, 0.1)',
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    }
    
    // User Roles Distribution Chart
    const userRolesCtx = document.getElementById('userRolesChart');
    if (userRolesCtx) {
        new Chart(userRolesCtx, {
            type: 'doughnut',
            data: {
                labels: ['Students', 'Teachers', 'Parents', 'Admin', 'Others'],
                datasets: [{
                    data: [45, 20, 25, 5, 5],
                    backgroundColor: [
                        '#722F37',
                        '#8B4A52',
                        '#A66B73',
                        '#D4AF37',
                        '#C8969E'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    }
    
    // Activity Chart
    const activityCtx = document.getElementById('activityChart');
    if (activityCtx) {
        new Chart(activityCtx, {
            type: 'bar',
            data: {
                labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                datasets: [{
                    label: 'Logins',
                    data: [65, 59, 80, 81, 56, 55, 40],
                    backgroundColor: 'rgba(114, 47, 55, 0.8)'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    }
}

// Initialize data tables
function initializeDataTables() {
    if ($.fn.DataTable) {
        $('.data-table').DataTable({
            responsive: true,
            pageLength: 25,
            language: {
                search: "Search:",
                lengthMenu: "Show _MENU_ entries",
                info: "Showing _START_ to _END_ of _TOTAL_ entries",
                paginate: {
                    first: "First",
                    last: "Last",
                    next: "Next",
                    previous: "Previous"
                }
            },
            dom: '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6"f>>' +
                 '<"row"<"col-sm-12"tr>>' +
                 '<"row"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7"p>>'
        });
    }
}

// Initialize form handlers
function initializeFormHandlers() {
    // Add User Form - ensure AJAX submission only
    $(document).off('submit', '#addUserForm').on('submit', '#addUserForm', function(e) {
        e.preventDefault();
        e.stopImmediatePropagation();
        
        // Validate form first
        if (!this.checkValidity()) {
            $(this).addClass('was-validated');
            return false;
        }
        
        const formData = new FormData(this);
        formData.append('action', 'add_user');
        
        submitFormData('users.php', formData, function(response) {
            if (response.success) {
                const addModalEl = document.getElementById('addUserModal');
                bootstrap.Modal.getOrCreateInstance(addModalEl).hide();
                // Reset form
                $('#addUserForm')[0].reset();
                $('#addUserForm').removeClass('was-validated');
                location.reload();
            }
        }, function(error) {
            // Error callback - toast will be shown by submitFormData
            console.error('Add user error:', error);
        });
        
        return false;
    });
    
    // Edit User Form
    // Only initialize edit/delete handlers if we're NOT on the users.php page
    if (window.location.pathname !== '/ic/admin/users.php' && !window.location.pathname.includes('users.php')) {
        // Edit User
        $(document).on('click', '.edit-user-btn', function() {
            const userId = $(this).data('user-id');
            loadUserData(userId);
        });
        
        // Delete User
        $(document).on('click', '.delete-user-btn', function() {
            const userId = $(this).data('user-id');
            const userName = $(this).data('user-name');
            
            showConfirmation(
                `Are you sure you want to delete user "${userName}"? This action cannot be undone.`,
                function() {
                    deleteUser(userId);
                }
            );
        });
    }
    
    // Generate Password
    $('.generate-password-btn').on('click', function() {
        const password = generateSecurePassword();
        const targetInput = $(this).data('target');
        $(targetInput).val(password);
        
        // Show password temporarily and update toggle button state
        const passwordField = $(targetInput);
        const toggleButton = $(`.toggle-password[data-target="${targetInput}"]`);
        const toggleIcon = toggleButton.find('i');
        const originalType = passwordField.attr('type');
        
        // Show password and update icon
        passwordField.attr('type', 'text');
        toggleIcon.removeClass('fa-eye').addClass('fa-eye-slash');
        
        setTimeout(function() {
            // Hide password and reset icon
            passwordField.attr('type', 'password');
            toggleIcon.removeClass('fa-eye-slash').addClass('fa-eye');
        }, 3000);
        
        showToast('Password generated successfully', 'success');
    });
    
    // Password visibility toggle
    $('.toggle-password').on('click', function() {
        const target = $(this).data('target');
        const passwordField = $(target);
        const icon = $(this).find('i');
        
        if (passwordField.attr('type') === 'password') {
            passwordField.attr('type', 'text');
            icon.removeClass('fa-eye').addClass('fa-eye-slash');
        } else {
            passwordField.attr('type', 'password');
            icon.removeClass('fa-eye-slash').addClass('fa-eye');
        }
    });
    
    // Form validation
    $('.needs-validation').on('submit', function(e) {
        if (!this.checkValidity()) {
            e.preventDefault();
            e.stopPropagation();
        }
        $(this).addClass('was-validated');
    });
}

// Initialize sidebar toggle
function initializeSidebarToggle() {
    // Mobile sidebar toggle (hamburger menu)
    $('.navbar-toggler').on('click', function() {
        $('.sidebar').toggleClass('show');
    });
    
    // Close sidebar when clicking outside on mobile
    $(document).on('click', function(e) {
        if ($(window).width() <= 768) {
            if (!$(e.target).closest('.sidebar, .navbar-toggler').length) {
                $('.sidebar').removeClass('show');
            }
        }
    });
    
    // Sidebar submenu toggle
    $('.sidebar-nav [data-bs-toggle="collapse"]').on('click', function(e) {
        e.preventDefault();
        const target = $(this).attr('href');
        $(target).collapse('toggle');
        
        const icon = $(this).find('.fa-chevron-down');
        icon.toggleClass('fa-rotate-180');
    });
}

// Utility Functions

// Submit form data via AJAX
function submitFormData(url, formData, successCallback, errorCallback) {
    showLoading();
    
    // Utility to retrieve CSRF token from meta tag or hidden input
    function getCSRFToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) return meta.content;
        const input = document.querySelector('input[name="csrf_token"]');
        if (input && input.value) return input.value;
        return '';
    }
    
    // Ensure CSRF token is present either as header or form field
    const csrfToken = getCSRFToken();
    if (csrfToken && !formData.has('csrf_token')) {
        formData.append('csrf_token', csrfToken);
    }
    
    // Build headers object with required AJAX header
    const headers = {
        'X-Requested-With': 'XMLHttpRequest'  // Critical for isAjaxRequest() detection
    };
    
    // Add CSRF token to headers if available
    if (csrfToken) {
        headers['X-CSRF-Token'] = csrfToken;
    }
    
    $.ajax({
        url: url,
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        headers: headers,
        success: function(response) {
            hideLoading();
            
            if (response.success) {
                showToast(response.message || 'Operation completed successfully', 'success');
                if (typeof successCallback === 'function') {
                    successCallback(response);
                }
            } else {
                showToast(response.message || 'An error occurred', 'error');
                if (typeof errorCallback === 'function') {
                    errorCallback(response);
                }
            }
        },
        error: function(xhr, status, error) {
            hideLoading();
            showToast('Network error occurred', 'error');
            console.error('AJAX Error:', error);
            console.error('Response:', xhr.responseText);
            if (typeof errorCallback === 'function') {
                errorCallback({success: false, message: 'Network error'});
            }
        }
    });
}

// Load user data for editing
function loadUserData(userId) {
    showLoading();
    
    $.ajax({
        url: 'users.php',
        type: 'GET',
        data: { action: 'get_user', user_id: userId },
        dataType: 'json',
        success: function(response) {
            hideLoading();
            
            if (response.success) {
                populateEditForm(response.data);
                const editModalEl = document.getElementById('editUserModal');
                bootstrap.Modal.getOrCreateInstance(editModalEl).show();
            } else {
                showToast(response.message || 'Failed to load user data', 'error');
            }
        },
        error: function() {
            hideLoading();
            showToast('Failed to load user data', 'error');
        }
    });
}

// Populate edit form with user data
function populateEditForm(userData) {
    $('#editUserId').val(userData.user_id);
    $('#editFirstName').val(userData.surname);
        $('#editLastName').val(userData.other_name);
    $('#editEmail').val(userData.email);
    $('#editPhone').val(userData.phone);
    $('#editRole').val(userData.role_id);
    $('#editStatus').val(userData.status);
}

// Delete user
function deleteUser(userId) {
    const formData = new FormData();
    formData.append('action', 'delete_user');
    formData.append('user_id', userId);
    
    submitFormData('users.php', formData, function(response) {
        if (response.success) {
            location.reload();
        }
    });
}

// Generate secure password
function generateSecurePassword(length = 12) {
    const charset = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
    let password = '';
    
    // Ensure at least one character from each category
    const categories = [
        'abcdefghijklmnopqrstuvwxyz',
        'ABCDEFGHIJKLMNOPQRSTUVWXYZ',
        '0123456789',
        '!@#$%^&*'
    ];
    
    categories.forEach(category => {
        password += category.charAt(Math.floor(Math.random() * category.length));
    });
    
    // Fill the rest randomly
    for (let i = password.length; i < length; i++) {
        password += charset.charAt(Math.floor(Math.random() * charset.length));
    }
    
    // Shuffle the password
    return password.split('').sort(() => Math.random() - 0.5).join('');
}

// Refresh dashboard data
function refreshDashboardData() {
    $.ajax({
        url: 'dashboard.php',
        type: 'GET',
        data: { action: 'refresh_stats' },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                updateDashboardStats(response.data);
            }
        },
        error: function() {
            console.log('Failed to refresh dashboard data');
        }
    });
}

// Update dashboard statistics
function updateDashboardStats(data) {
    if (data.total_users) {
        $('#totalUsers').text(data.total_users);
    }
    if (data.total_students) {
        $('#totalStudents').text(data.total_students);
    }
    if (data.recent_logins) {
        $('#recentLogins').text(data.recent_logins);
    }
    if (data.active_sessions) {
        $('#activeSessions').text(data.active_sessions);
    }
}

// Update real-time clock
function updateClock() {
    const now = new Date();
    const timeString = now.toLocaleTimeString();
    const dateString = now.toLocaleDateString();
    
    $('#currentTime').text(timeString);
    $('#currentDate').text(dateString);
}

// Export data to Excel
function exportToExcel(tableId, filename) {
    const table = document.getElementById(tableId);
    if (!table) return;
    
    const wb = XLSX.utils.table_to_book(table);
    XLSX.writeFile(wb, filename + '.xlsx');
}

// Export data to PDF
function exportToPDF(elementId, filename) {
    const element = document.getElementById(elementId);
    if (!element) return;
    
    const opt = {
        margin: 1,
        filename: filename + '.pdf',
        image: { type: 'jpeg', quality: 0.98 },
        html2canvas: { scale: 2 },
        jsPDF: { unit: 'in', format: 'letter', orientation: 'portrait' }
    };
    
    html2pdf().set(opt).from(element).save();
}

// Print element
function printElement(elementId) {
    const element = document.getElementById(elementId);
    if (!element) return;
    
    const printWindow = window.open('', '_blank');
    printWindow.document.write(`
        <html>
            <head>
                <title>Print</title>
                <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
                <link href="../assets/css/dashboard.css" rel="stylesheet">
                <style>
                    @media print {
                        .no-print { display: none !important; }
                        body { font-size: 12px; }
                    }
                </style>
            </head>
            <body>
                ${element.outerHTML}
            </body>
        </html>
    `);
    
    printWindow.document.close();
    printWindow.focus();
    
    setTimeout(() => {
        printWindow.print();
        printWindow.close();
    }, 250);
}

// Search functionality
function performSearch(query, searchType) {
    if (query.length < 2) return;
    
    showLoading();
    
    $.ajax({
        url: 'search.php',
        type: 'GET',
        data: {
            q: query,
            type: searchType
        },
        dataType: 'json',
        success: function(response) {
            hideLoading();
            displaySearchResults(response.data);
        },
        error: function() {
            hideLoading();
            showToast('Search failed', 'error');
        }
    });
}

// Display search results
function displaySearchResults(results) {
    const container = $('#searchResults');
    container.empty();
    
    if (results.length === 0) {
        container.html('<p class="text-muted">No results found.</p>');
        return;
    }
    
    results.forEach(result => {
        const resultHtml = `
            <div class="search-result-item">
                <h6>${result.title}</h6>
                <p class="text-muted">${result.description}</p>
                <a href="${result.url}" class="btn btn-sm btn-outline-primary">View</a>
            </div>
        `;
        container.append(resultHtml);
    });
}

// Notification functions
function markNotificationAsRead(notificationId) {
    $.ajax({
        url: 'notifications.php',
        type: 'POST',
        data: {
            action: 'mark_read',
            notification_id: notificationId
        },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                $(`[data-notification-id="${notificationId}"]`).addClass('read');
                updateNotificationCount();
            }
        }
    });
}

function updateNotificationCount() {
    $.ajax({
        url: 'notifications.php',
        type: 'GET',
        data: { action: 'get_unread_count' },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                const count = response.data.count;
                const badge = $('.notification-badge');
                
                if (count > 0) {
                    badge.text(count).show();
                } else {
                    badge.hide();
                }
            }
        }
    });
}

// Initialize notification updates
setInterval(updateNotificationCount, 60000); // Update every minute

// File upload handler
function handleFileUpload(inputElement, callback) {
    const file = inputElement.files[0];
    if (!file) return;
    
    const formData = new FormData();
    formData.append('file', file);
    formData.append('action', 'upload_file');
    
    showLoading();
    
    $.ajax({
        url: 'upload.php',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function(response) {
            hideLoading();
            
            if (response.success) {
                showToast('File uploaded successfully', 'success');
                if (typeof callback === 'function') {
                    callback(response.data);
                }
            } else {
                showToast(response.message || 'Upload failed', 'error');
            }
        },
        error: function() {
            hideLoading();
            showToast('Upload failed', 'error');
        }
    });
}

// Auto-save functionality
function enableAutoSave(formSelector, saveUrl, interval = 30000) {
    let autoSaveTimer;
    
    $(formSelector).on('input change', function() {
        clearTimeout(autoSaveTimer);
        
        autoSaveTimer = setTimeout(function() {
            const formData = new FormData($(formSelector)[0]);
            formData.append('action', 'auto_save');
            
            $.ajax({
                url: saveUrl,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        showToast('Draft saved', 'info', 2000);
                    }
                }
            });
        }, interval);
    });
}

// Keyboard shortcuts
$(document).on('keydown', function(e) {
    // Ctrl+S to save
    if (e.ctrlKey && e.key === 's') {
        e.preventDefault();
        const activeForm = $('form:visible').first();
        if (activeForm.length) {
            activeForm.submit();
        }
    }
    
    // Escape to close modals
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal.show').forEach(function(m){
            bootstrap.Modal.getOrCreateInstance(m).hide();
        });
    }
});

// Session timeout warning
let sessionWarningShown = false;
const sessionTimeout = 30 * 60 * 1000; // 30 minutes
const warningTime = 5 * 60 * 1000; // 5 minutes before timeout

setTimeout(function() {
    if (!sessionWarningShown) {
        sessionWarningShown = true;
        showConfirmation(
            'Your session will expire in 5 minutes. Do you want to extend it?',
            function() {
                // Extend session
                $.ajax({
                    url: 'extend_session.php',
                    type: 'POST',
                    success: function() {
                        sessionWarningShown = false;
                        showToast('Session extended', 'success');
                    }
                });
            }
        );
    }
}, sessionTimeout - warningTime);

// Global error handler
window.addEventListener('error', function(e) {
    console.error('JavaScript Error:', e.error);
    // Optionally send error to server for logging
});

// Service worker registration (for offline functionality)
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js')
        .then(function(registration) {
            console.log('ServiceWorker registered');
        })
        .catch(function(error) {
            console.log('ServiceWorker registration failed');
        });
}