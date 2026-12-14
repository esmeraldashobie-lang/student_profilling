<?php
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

// Include database connection
require_once("../db.php");


// Get current admin info
$admin_id = $_SESSION['admin_id'];
$admin_username = $_SESSION['admin_username'];

// Fetch full name of admin from database
$admin_fullname = $admin_username; // fallback to username/email if full name not found
$stmt = $conn->prepare("SELECT username FROM admins WHERE id = ?");
if ($stmt) {
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $stmt->bind_result($full_name);
    if ($stmt->fetch()) {
        if (!empty($full_name)) {
            $admin_fullname = $full_name;
        }
    }
    $stmt->close();
}

// Get statistics
$stats = [];

// Total students
$result = $conn->query("SELECT COUNT(*) as total FROM students");
$stats['total_students'] = $result->fetch_assoc()['total'];

// Removed verified and pending stats

// Get recent students for display
$result = $conn->query("
    SELECT s.*, c.name as course_name, c.code as course_code 
    FROM students s 
    LEFT JOIN courses c ON s.course_id = c.id 
    ORDER BY s.created_at DESC 
    LIMIT 100
");
$recent_students = $result->fetch_all(MYSQLI_ASSOC);

// Get course distribution
$result = $conn->query("
    SELECT c.name as course_name, c.code as course_code, COUNT(s.id) as student_count
    FROM courses c
    LEFT JOIN students s ON c.id = s.course_id
    GROUP BY c.id, c.name, c.code
    ORDER BY student_count DESC
");
$course_distribution = $result->fetch_all(MYSQLI_ASSOC);

// Removed verified and pending students queries
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Student Profiling System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="admin_dashboard.css">
    <style>
        /* Reset + base */
        *, *::before, *::after { box-sizing: border-box; }
        html, body { height: 100%; }
        body {
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f8f9fc;
            color: #333;
            line-height: 1.6;
        }

        /* Layout wrapper */
        .dashboard-container { display: block; min-height: 100vh; }

        /* Sidebar */
        .sidebar {
            width: 250px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            position: fixed;
            top: 0;
            left: 0;
            bottom: 0;
            overflow-y: auto;
            z-index: 1000;
            padding-bottom: 40px;
        }

        .sidebar-header { padding: 20px; border-bottom: 1px solid rgba(255,255,255,0.08); text-align: center; }
        .sidebar-header .logo { width: 80px; height: 80px; border-radius: 50%; object-fit: cover; display: block; margin: 0 auto 10px; border: 3px solid rgba(255,255,255,0.22); }
        .sidebar-header .admin-text { color: white; font-size: 1.05rem; font-weight: 700; margin: 0; }

        .sidebar-menu { padding: 12px 0; }
        .menu-item { display: block; padding: 12px 20px; color: white; text-decoration: none; transition: background 0.2s ease, border-left-color 0.2s ease; border-left: 3px solid transparent; cursor: pointer; }
        .menu-item:hover { background: rgba(255,255,255,0.06); border-left-color: rgba(255,255,255,0.6); }
        .menu-item.active { background: rgba(255,255,255,0.09); border-left-color: rgba(255,255,255,0.9); }
        .menu-item i { margin-right: 10px; width: 20px; }

        /* Main Content area (accounts for fixed sidebar) */
        .main-content { margin-left: 250px; padding: 24px; min-height: 100vh; background: transparent; }

        .header { background: #fff; padding: 18px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; }
        .header h1 { color: #333; font-size: 1.6rem; margin: 0; }
        .header .admin-info { display: flex; align-items: center; gap: 12px; }

        .admin-avatar { width: 40px; height: 40px; background: linear-gradient(135deg, #667eea, #764ba2); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: 700; }
        .logout-btn { background: #dc3545; color: white; padding: 8px 12px; border: none; border-radius: 6px; text-decoration: none; transition: background 0.2s ease; }
        .logout-btn:hover { background: #c82333; }

        /* Cards and grids */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 18px; margin-bottom: 26px; }
        .stat-card { background: #fff; padding: 20px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); transition: transform 0.15s ease; }
        .stat-card:hover { transform: translateY(-4px); }
        .stat-card .number { font-size: 2.1rem; font-weight: 700; color: #222; }

        /* Sections */
        .content-section { background: #fff; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 18px; overflow: hidden; }
        .section-header { background: #f8f9fc; padding: 16px 20px; border-bottom: 1px solid #e6e9f2; }
        .section-header h3 { margin: 0; font-size: 1rem; color: #222; }
        .section-content { padding: 16px 20px; }

        /* Tables */
        .table { width: 100%; border-collapse: separate; border-spacing: 0 8px; }
        .table th, .table td { padding: 12px 14px; text-align: left; vertical-align: middle; }
        .table thead th { background: transparent; color: #555; font-weight: 700; }
        .table tbody tr { background: #fff; border-radius: 8px; box-shadow: 0 1px 2px rgba(0,0,0,0.03); }

        /* Buttons */
        .btn { padding: 6px 12px; border: none; border-radius: 6px; font-size: 0.9rem; cursor: pointer; margin-right: 6px; }
        .btn-primary { background: #4e73df; color: #fff; }
        .btn-warning { background: #f6c23e; color: #fff; }
        .btn-danger { background: #dc3545; color: #fff; }

        /* Quick actions */
        .quick-actions { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 20px; }
        .quick-action { background: #fff; padding: 18px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); text-align: center; }

        /* Modal */
        .modal { display: none; position: fixed; z-index: 1200; inset: 0; background-color: rgba(0,0,0,0.45); }
        .modal-content { background: #fff; margin: 3% auto; padding: 18px; border-radius: 10px; width: 92%; max-width: 900px; max-height: 80vh; overflow-y: auto; }
        .close { color: #666; float: right; font-size: 26px; font-weight: 700; cursor: pointer; }

        /* Responsive tweaks */
        @media (max-width: 900px) {
            .main-content { margin-left: 0; padding: 12px; }
            .sidebar { position: relative; width: 100%; height: auto; }
            .menu-item { padding: 10px 14px; }
        }

        /* Small helper for clearance iframe/content if used */
        iframe { width: 100%; border: none; background: #f4f4f4; }
        /* Hide dashboard content when loading management fragments */
        .hide-dashboard .main-content > :not(#management) { display: none !important; }
        .hide-dashboard #management { display: block !important; }
    </style>
</head>
<body>
    
     <!-- Sidebar -->
     <div class="sidebar">
        <div class="sidebar-header">
            <img src="../nemsu.png" alt="NEMSU Logo" class="logo">
        <div class="admin-text">Admin Panel</div>
        </div>
        <div>
            <?php include 'sidebar.php'; ?>
        </div>
    </div>


    <div class="dashboard-container" id="content">
        <!-- Main Content -->
        <div class="main-content">

            <!-- Header -->
            <div class="header">
                <h1>Admin Overview</h1>
                <div class="admin-info">
                    <div class="admin-avatar">
                        <?php echo strtoupper(substr($admin_username, 0, 1)); ?>
                    </div>
                    <span>Welcome, <?php echo htmlspecialchars($admin_fullname); ?></span>
                    <a href="admin_logout.php" class="logout-btn">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>

            

            <!-- Quick Actions -->
            <div class="quick-actions">
                <a href="students_management.php" class="quick-action">
                    <i class="fas fa-users"></i>
                    <h4>Manage Students</h4>
                    <p>View and edit student information</p>
                </a>
                <a href="faculty_management.php" class="quick-action">
                    <i class="fas fa-user-tie"></i>
                    <h4>Manage Faculty</h4>
                    <p>View, search, and manage faculty records</p>
                </a>
            </div>

            <!-- Statistics Cards -->
            <div id="dashboardOverview">
                <div class="stats-grid">
                    <div class="stat-card primary" style="cursor: pointer;" onclick="showAllStudents()">
                        <div class="icon"><i class="fas fa-users"></i></div>
                        <h3>Total Students</h3>
                        <div class="number"><?php echo number_format($stats['total_students']); ?></div>
                    </div>
                    <!-- Removed Verified Students and Pending Verification stat cards -->
                    <?php foreach ($course_distribution as $course): ?>
                    <div class="stat-card primary" onclick="showCourseStudents('<?php echo htmlspecialchars($course['course_code']); ?>')" style="cursor: pointer;">
                        <div class="icon"><i class="fas fa-users"></i></div>
                        <h3><?php echo htmlspecialchars($course['course_name']); ?> Students</h3>
                        <div class="number"><?php echo number_format($course['student_count']); ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>


            <!-- All Students Alphabetical Section -->
            <div id="all-students-section" class="content-section" style="display:none;">
                <div class="section-header">
                    <h3><i class="fas fa-users"></i> All Students (Alphabetical)</h3>
                </div>
                <div class="section-content">
                    <input type="text" id="studentSearchInput" placeholder="Search students..." style="margin-bottom: 15px; padding: 8px; width: 100%; max-width: 400px; border: 1px solid #ccc; border-radius: 4px;">
                    <table class="table" id="studentsTable">
                        <thead>
                            <tr>
                    <th>Student ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Course</th>
                    <th>Year Level</th>
                    <th>Section</th>
                    <!-- Removed Status column header -->
                    <th>Enrolled</th>
                    <th>Actions</th>
                            </tr> 
                        </thead>
                        <tbody>
                            <?php
                            // Fetch all students ordered alphabetically by full_name
                            $all_students_result = $conn->query("
                                SELECT s.*, c.name as course_name, c.code as course_code 
                                FROM students s 
                                LEFT JOIN courses c ON s.course_id = c.id 
                                ORDER BY s.full_name ASC
                            ");
                            $all_students = $all_students_result->fetch_all(MYSQLI_ASSOC);
                            foreach ($all_students as $student):
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($student['student_id']); ?></td>
                                <td><a href="#" onclick="viewStudent('<?php echo $student['student_id']; ?>'); return false;" style="color: #007bff; text-decoration: none;"><?php echo htmlspecialchars($student['full_name']); ?></a></td>
                                <td><?php echo htmlspecialchars($student['email']); ?></td>
                                <td>
                                    <?php
                                    $courseText = '';
                                    if (!empty($student['course_code'])) {
                                        $courseText .= '[' . htmlspecialchars($student['course_code']) . '] ';
                                    }
                                    $courseText .= htmlspecialchars($student['course_name'] ?? 'No Course');
                                    echo $courseText;
                                    ?>
                                </td>
                                <td><?php echo htmlspecialchars($student['yearlevel'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($student['section'] ?? ''); ?></td>
                                <!-- Removed Status cell -->
                                <!--
                                <td>
                                    <?php if ($student['email_verified']): ?>
                                        <span class="badge badge-success">Verified</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning">Pending</span>
                                    <?php endif; ?>
                                </td>
                                -->
                                <td><?php echo date('M d, Y', strtotime($student['created_at'])); ?></td>
                                <td>
                                    <button class="btn btn-primary btn-sm" onclick="viewStudent('<?php echo $student['student_id']; ?>')">View</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <script>
                    // Improved search filter for All Students table
                    document.getElementById('studentSearchInput').addEventListener('keyup', function() {
                        const filter = this.value.trim().toLowerCase();
                        const rows = document.querySelectorAll('#studentsTable tbody tr');
                        rows.forEach(row => {
                            const text = row.textContent.toLowerCase();
                            row.style.display = text.includes(filter) ? '' : 'none';
                        });
                    });
                </script>
            </div>

            <!-- Course Students -->
            <div id="course-students-section" class="content-section" style="display:none;">
                <div class="section-header">
                    <h3><i class="fas fa-users"></i> Students in <span id="course-title"></span></h3>
                    <div style="margin-top: 10px;">
                        <label for="admin-filter-yearlevel">Year Level:</label>
                        <select id="admin-filter-yearlevel" name="admin-filter-yearlevel">
                            <option value="">Select Year Level</option>
                            <!-- Year levels will be dynamically populated -->
                        </select>

                        <label for="admin-filter-section" style="margin-left: 20px; display:none;">Section:</label>
                        <select id="admin-filter-section" name="admin-filter-section" style="display:none;">
                            <option value="">Select Section</option>
                            <!-- Sections will be dynamically populated -->
                        </select>

                        <span id="student-count-display" style="margin-left: 20px; font-weight: bold;"></span>
                    </div>
                </div>
                <div class="section-content">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Student ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Status</th>
                                <th>Section</th>
                                <th>Year Level</th>
                                <th>Enrolled</th>
                            </tr>
                        </thead>
                        <tbody id="course-students-tbody">
                        </tbody>
                    </table>
                </div>
            </div>






            <!-- Management Section -->
            <div id="management" class="content-section" style="display:none;">
                <div class="section-content" id="management-container">
                </div>
            </div>

            <!-- Reports Section removed -->
            <!--
            <div id="reports-section" class="content-section" style="display:none;">
                <div class="section-header">
                    <h3><i class="fas fa-chart-bar"></i> Reports</h3>
                </div>
                <div class="section-content">
                    <p>Generate and view various reports on students, courses, and clearances.</p>
                    <button class="btn btn-primary" onclick="generateReport('students')">Generate Students Report</button>
                    <button class="btn btn-primary" onclick="generateReport('courses')">Generate Courses Report</button>
                    <button class="btn btn-primary" onclick="generateReport('clearances')">Generate Clearances Report</button>
                    <div id="report-output" style="margin-top:20px;"></div>
                </div>
            </div>
            -->

            <!-- Removed Verified Students, Pending Students, and Settings Sections -->
            </div>
            
            
        </div>

    <!-- Add Student Modal -->
    <div id="addStudentModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeAddStudentModal()">&times;</span>
            <h2>Add New Student</h2>
            <form id="addStudentForm">
                <label>Student ID: <input type="text" name="student_id" required></label><br>
                <label>Full Name: <input type="text" name="full_name" required></label><br>
                <label>Username: <input type="text" name="username" required></label><br>
                <label>Email: <input type="email" name="email" required></label><br>
                <label>Password: <input type="password" name="password" required></label><br>
                <label>Course: <select name="course_id">
                    <option value="">Select Course</option>
                    <?php
                    $courses_result = $conn->query("SELECT id, name, code FROM courses");
                    while ($course = $courses_result->fetch_assoc()) {
                        echo "<option value='{$course['id']}'>[{$course['code']}] {$course['name']}</option>";
                    }
                    ?>
                </select></label><br>
                <button type="submit" class="btn btn-primary">Add Student</button>
            </form>
        </div>
    </div>

    <!-- View Student Modal -->
    <div id="viewStudentModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeViewStudentModal()">&times;</span>
            <h2>Student Profile</h2>
            <div id="studentProfileContent"></div>
        </div>
    </div>

    <!-- Add Course Modal -->
    <div id="addCourseModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeAddCourseModal()">&times;</span>
            <h2>Add New Course</h2>
            <form id="addCourseForm">
                <label>Course Code: <input type="text" name="course_code" required></label><br>
                <label>Course Name: <input type="text" name="course_name" required></label><br>
                <button type="submit" class="btn btn-primary">Add Course</button>
            </form>
        </div>
    </div>

    <!-- Edit Course Modal -->
    <div id="editCourseModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeEditCourseModal()">&times;</span>
            <h2>Edit Course</h2>
            <form id="editCourseForm">
                <input type="hidden" name="course_id" id="edit_course_id">
                <label>Course Code: <input type="text" name="course_code" id="edit_course_code" required></label><br>
                <label>Course Name: <input type="text" name="course_name" id="edit_course_name" required></label><br>
                <button type="submit" class="btn btn-primary">Update Course</button>
            </form>
        </div>
    </div>

    <script>
        // Add click handlers for menu items
        document.querySelectorAll('.menu-item').forEach(item => {
            item.addEventListener('click', function(e) {
                const href = this.getAttribute('href');
                if (href && href.startsWith('#')) {
                    e.preventDefault();

                    // Remove active class from all items
                    document.querySelectorAll('.menu-item').forEach(i => i.classList.remove('active'));

                    // Add active class to clicked item
                    this.classList.add('active');

                    // Hide all sections
                    document.querySelectorAll('.content-section').forEach(section => {
                        section.style.display = 'none';
                    });

                    // Hide dashboard overview
                    const dashboardOverview = document.getElementById('dashboardOverview');
                    if (dashboardOverview) {
                        dashboardOverview.style.display = 'none';
                    }

                    // Show the corresponding section
                    const target = href.substring(1) + '-section';
                    const targetSection = document.getElementById(target);
                    if (targetSection) {
                        targetSection.style.display = 'block';
                    }
                }
                // If href is not #, allow default navigation
            });
        });

        // AJAX fragment loader for admin dashboard (loads pages into sections)
        function loadAdminFragment(url, containerId) {
            const container = document.getElementById(containerId);
            if (!container) return;
            container.innerHTML = '<p style="color:#666">Loading...</p>';
            fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => { if (!r.ok) throw new Error('Network error'); return r.text(); })
                .then(html => {
                    container.innerHTML = html;
                    // Execute any inline scripts in the loaded HTML
                    const scripts = container.querySelectorAll('script');
                    scripts.forEach(script => {
                        if (script.src) {
                            // External script
                            const newScript = document.createElement('script');
                            newScript.src = script.src;
                            document.head.appendChild(newScript);
                        } else {
                            // Inline script
                            try {
                                (new Function(script.textContent))();
                            } catch (e) {
                                console.error('Error executing script:', e);
                            }
                        }
                    });
                    // Rebind forms to submit via AJAX and reload fragment on success
                    const forms = container.querySelectorAll('form');
                    forms.forEach(f => {
                        // Intercept ALL forms inside the loaded fragment, and submit to their own action
                        f.addEventListener('submit', function(ev) {
                            ev.preventDefault();
                            const fd = new FormData(f);
                            // Default to the fragment URL we loaded if no explicit action is provided
                            const targetUrl = f.action || url;
                            fetch(targetUrl, { method: f.method || 'POST', credentials: 'same-origin', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                                .then(r => r.text())
                                .then(() => loadAdminFragment(url, containerId))
                                .catch(err => alert('Request failed: ' + err.message));
                        }, { once: true });
                    });
                    
                    // Re-bind event listeners for dynamically loaded content
                    if (typeof bindManagementButtons === 'function') {
                        bindManagementButtons();
                    }
                    if (typeof bindModalButtons === 'function') {
                        bindModalButtons();
                    }
                })
                .catch(err => {
                    container.innerHTML = '<p style="color:#c00">Failed to load. <a href="clearance.php">Open in new page</a></p>';
                    console.error(err);
                });
        }

        // Modal functions moved here from fragments to be globally available
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
        }
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        function openEditModal(id, name, email) {
            document.getElementById('edit_student_id').value = id;
            document.getElementById('edit_student_name').value = name;
            document.getElementById('edit_student_email').value = email;
            document.getElementById('edit_student_password').value = '';
            openModal('editModal');
        }
        function deleteStudent(id) {
            document.getElementById('delete_student_id').value = id;
            openModal('deleteModal');
        }
        

        // Bind sidebar links that have data-ajax-href to load fragments into management container
        document.querySelectorAll('.menu-item[data-ajax-href]').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                // mark active
                document.querySelectorAll('.menu-item').forEach(i => i.classList.remove('active'));
                this.classList.add('active');
                // add class to hide dashboard sections
                document.body.classList.add('hide-dashboard');
                // hide other content sections
                document.querySelectorAll('.content-section').forEach(s => s.style.display = 'none');
                // hide overview cards
                const dashboardOverview = document.getElementById('dashboardOverview');
                if (dashboardOverview) dashboardOverview.style.display = 'none';
                // show management section
                const managementSection = document.getElementById('management');
                if (managementSection) {
                    managementSection.style.display = 'block';
                    managementSection.scrollIntoView({ behavior: 'smooth' });
                }
                // load fragment
                loadAdminFragment(this.getAttribute('data-ajax-href'), 'management-container');
            });
        });

        // Bind Dashboard link to restore dashboard view
        document.querySelectorAll('.menu-item[href="admin_dashboard.php"]').forEach(link => {
            link.addEventListener('click', function() {
                document.body.classList.remove('hide-dashboard');
                // show overview
                const dashboardOverview = document.getElementById('dashboardOverview');
                if (dashboardOverview) dashboardOverview.style.display = 'block';
                // hide management container
                const managementSection = document.getElementById('management');
                if (managementSection) managementSection.style.display = 'none';
            });
        });

function bindManagementButtons() {
    // Remove existing event listeners to prevent duplicates
    document.querySelectorAll('.btn-edit').forEach(button => {
        button.replaceWith(button.cloneNode(true));
    });
    document.querySelectorAll('.btn-delete').forEach(button => {
        button.replaceWith(button.cloneNode(true));
    });

    // Re-select buttons after cloning
    document.querySelectorAll('.btn-edit').forEach(button => {
        button.addEventListener('click', function() {
            const tr = this.closest('tr');
            const id = this.getAttribute('onclick').match(/\d+/)[0];
            const name = tr.querySelector('td:nth-child(2)').textContent;
            const email = tr.querySelector('td:nth-child(3)').textContent;
            openEditModal(id, name, email);
        });
    });
    // Delete buttons
    document.querySelectorAll('.btn-delete').forEach(button => {
        button.addEventListener('click', function() {
            const id = this.getAttribute('onclick').match(/\d+/)[0];
            const isInstructor = this.closest('table').id === 'instructorsTable';
            if (isInstructor) {
                document.getElementById('delete_instructor_id').value = id;
                openModal('deleteInstructorModal');
            } else {
                document.getElementById('delete_student_id').value = id;
                openModal('deleteModal');
            }
        });
    });
}

function bindModalButtons() {
    // Bind modal open/close buttons for add/edit/delete modals inside management container
    const addModal = document.getElementById('addModal');
    const editModal = document.getElementById('editModal');
    const deleteModal = document.getElementById('deleteModal');

    // Close buttons
    document.querySelectorAll('.modal .close').forEach(closeBtn => {
        closeBtn.addEventListener('click', () => {
            closeBtn.closest('.modal').style.display = 'none';
        });
    });

    // Add modal open button
    const addButtons = document.querySelectorAll('button[onclick^="openModal(\'addModal\'"]');
    addButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            if (addModal) addModal.style.display = 'block';
        });
    });

    // Edit modal open buttons are handled by bindManagementButtons

    // Delete modal open buttons are handled by bindManagementButtons
}

        // Show all students section on clicking Total Students card
        function showAllStudents() {
            // Hide all other content sections
            document.querySelectorAll('.content-section').forEach(section => {
                section.style.display = 'none';
            });
            // Show the all students section
            const allStudentsSection = document.getElementById('all-students-section');
            if (allStudentsSection) {
                allStudentsSection.style.display = 'block';
                allStudentsSection.scrollIntoView({ behavior: 'smooth' });
            }
        }

        // Show all courses section on clicking Total Courses card
        function showAllCourses() {
            // Hide all other content sections
            document.querySelectorAll('.content-section').forEach(section => {
                section.style.display = 'none';
            });
            // Show the all courses section
            const allCoursesSection = document.getElementById('all-courses-section');
            if (allCoursesSection) {
                allCoursesSection.style.display = 'block';
                allCoursesSection.scrollIntoView({ behavior: 'smooth' });
            }
        }

        // Modal functions
        function openAddStudentModal() {
            document.getElementById('addStudentModal').style.display = 'block';
        }

        function closeAddStudentModal() {
            document.getElementById('addStudentModal').style.display = 'none';
        }

        function viewStudent(studentId) {
            // Fetch student data and populate modal
            fetch('get_student_profile.php?student_id=' + studentId)
                .then(response => response.text())
                .then(data => {
                    document.getElementById('studentProfileContent').innerHTML = data;
                    document.getElementById('viewStudentModal').style.display = 'block';
                    // Scroll modal content to top for visibility
                    document.querySelector('#viewStudentModal .modal-content').scrollTop = 0;
                })
                .catch(error => console.error('Error:', error));
        }

        function closeViewStudentModal() {
            document.getElementById('viewStudentModal').style.display = 'none';
        }

        function editStudent(studentId) {
            // For now, just alert; implement edit functionality later
            alert('Edit student ' + studentId + ' - functionality to be implemented');
        }

        function generateReport(type) {
            document.getElementById('report-output').innerHTML = '<p>Generating ' + type + ' report... Please wait.</p>';
            // Simulate report generation
            setTimeout(() => {
                document.getElementById('report-output').innerHTML = '<p>' + type.charAt(0).toUpperCase() + type.slice(1) + ' report generated successfully!</p><button class="btn btn-primary">Download Report</button>';
            }, 2000);
        }

        // Enhanced section navigation
        function showSection(section) {
            console.log('Showing section:', section);
            
            // Hide all sections first
            document.querySelectorAll('.content-section').forEach(sec => {
                sec.style.display = 'none';
            });
            
            // Also hide dashboardOverview if it's not the target
            const dashboardOverview = document.getElementById('dashboardOverview');
            if (dashboardOverview && section !== 'dashboardOverview') {
                dashboardOverview.style.display = 'none';
            }
            
            // Show the target section
            const targetSection = document.getElementById(section);
            if (targetSection) {
                targetSection.style.display = 'block';
                targetSection.scrollIntoView({ behavior: 'smooth' });
                console.log('Activated section:', section);
            } else {
                console.warn('No section found with id:', section);
                // If section not found, show dashboard overview
                if (dashboardOverview) {
                    dashboardOverview.style.display = 'block';
                    console.log('Falling back to dashboard overview');
                }
            }
        }
        
        // Handle hash navigation on page load
        function handleHashNavigation() {
            const hash = window.location.hash.substring(1);
            if (hash) {
                if (hash === 'students') {
                    showSection('students-section');
                } else if (hash === 'courses') {
                    showSection('courses-section');
                } else if (hash === 'dashboard') {
                    showSection('dashboardOverview');
                } else {
                    // Try to show section with the hash as ID
                    showSection(hash);
                }
            }
        }
        
        // Initialize navigation on page load
        document.addEventListener('DOMContentLoaded', function() {
            handleHashNavigation();
        });
        
        // Handle browser back/forward navigation
        window.addEventListener('hashchange', handleHashNavigation);

        // Show students filtered by course code, year level, and section
            function showCourseStudents(courseCode, yearLevel = '', section = '') {
                // Hide other sections
                document.querySelectorAll('.content-section').forEach(section => {
                    section.style.display = 'none';
                });

                // Reset year level and section dropdowns when course changes
                const adminFilterYearLevel = document.getElementById('admin-filter-yearlevel');
                const adminFilterSection = document.getElementById('admin-filter-section');
                const adminFilterSectionLabel = document.querySelector('label[for="admin-filter-section"]');
                if (adminFilterYearLevel && adminFilterSection && adminFilterSectionLabel) {
                    // Populate year level dropdown dynamically based on students of selected course
                    const students = <?php echo json_encode($recent_students); ?>.filter(s => s.course_code === courseCode);
                    const yearLevels = [...new Set(students.map(s => s.yearlevel).filter(yl => yl))];
                    adminFilterYearLevel.innerHTML = '<option value="">Select Year Level</option>';
                    yearLevels.forEach(yl => {
                        const option = document.createElement('option');
                        option.value = yl;
                        option.textContent = yl;
                        adminFilterYearLevel.appendChild(option);
                    });
                    // Remove setting value here to avoid overriding fixed default
                    /*
                    if (yearLevels.length > 0) {
                        adminFilterYearLevel.value = yearLevels[0];
                        // Trigger change event to populate sections
                        const event = new Event('change');
                        adminFilterYearLevel.dispatchEvent(event);
                    } else {
                        adminFilterYearLevel.value = '';
                        adminFilterSection.innerHTML = '<option value="">Select Section</option>';
                        adminFilterSection.style.display = 'none';
                        adminFilterSectionLabel.style.display = 'none';
                    }
                    */

                    // Show year level dropdown only if there are year levels
                    if (yearLevels.length > 0) {
                        adminFilterYearLevel.style.display = 'inline-block';
                        adminFilterYearLevel.previousElementSibling.style.display = 'inline-block'; // label
                    } else {
                        adminFilterYearLevel.style.display = 'none';
                        adminFilterYearLevel.previousElementSibling.style.display = 'none'; // label
                    }
                }

                // Set course title
                const course = <?php echo json_encode($course_distribution); ?>.find(c => c.course_code === courseCode);
                if (course) {
                    document.getElementById('course-title').textContent = course.course_name + ' (' + courseCode + ')';
                } else {
                    document.getElementById('course-title').textContent = courseCode;
                }

                // Clear previous rows
                const tbody = document.getElementById('course-students-tbody');
                tbody.innerHTML = '';

                // Filter students by course code, year level, and section
                let students = <?php echo json_encode($recent_students); ?>.filter(s => s.course_code === courseCode);
                if (yearLevel) {
                    students = students.filter(s => s.yearlevel === yearLevel);
                }
                if (section) {
                    students = students.filter(s => s.section === section);
                }

                // Update student count display
                const countDisplay = document.getElementById('student-count-display');
                if (countDisplay) {
                    if (yearLevel || section) {
                        countDisplay.textContent = `Total Students: ${students.length}`;
                    } else {
                        countDisplay.textContent = '';
                    }
                }

                if (students.length === 0) {
                    const tr = document.createElement('tr');
                    const td = document.createElement('td');
                    td.colSpan = 7;
                    td.textContent = 'No students found for this course with the selected filters.';
                    tr.appendChild(td);
                    tbody.appendChild(tr);
                } else {
                    students.forEach(student => {
                        const tr = document.createElement('tr');

                        const tdId = document.createElement('td');
                        tdId.textContent = student.student_id;
                        tr.appendChild(tdId);

                        const tdName = document.createElement('td');
                        const aName = document.createElement('a');
                        aName.href = '#';
                        aName.textContent = student.full_name;
                        aName.style.color = '#007bff';
                        aName.style.textDecoration = 'none';
                        aName.onclick = function(e) {
                            e.preventDefault();
                            viewStudent(student.student_id);
                        };
                        tdName.appendChild(aName);
                        tr.appendChild(tdName);

                        const tdEmail = document.createElement('td');
                        tdEmail.textContent = student.email;
                        tr.appendChild(tdEmail);

                        const tdStatus = document.createElement('td');
                        tdStatus.textContent = student.email_verified ? 'Verified' : 'Pending';
                        tr.appendChild(tdStatus);

                        const tdSection = document.createElement('td');
                        tdSection.textContent = student.section || '';
                        tr.appendChild(tdSection);

                        const tdYearLevel = document.createElement('td');
                        tdYearLevel.textContent = student.yearlevel || '';
                        tr.appendChild(tdYearLevel);

                        const tdEnrolled = document.createElement('td');
                        tdEnrolled.textContent = new Date(student.created_at).toLocaleDateString();
                        tr.appendChild(tdEnrolled);

                        tbody.appendChild(tr);
                    });
                }

                // Show the course students section
                document.getElementById('course-students-section').style.display = 'block';
                document.getElementById('course-students-section').scrollIntoView({ behavior: 'smooth' });
            }

        // Admin filter dropdowns event listeners
        const adminFilterYearLevel = document.getElementById('admin-filter-yearlevel');
        const adminFilterSection = document.getElementById('admin-filter-section');
        const adminFilterSectionLabel = document.querySelector('label[for="admin-filter-section"]');

        // Populate year level dropdown with fixed options
        function populateYearLevels(courseCode) {
            const adminFilterYearLevel = document.getElementById('admin-filter-yearlevel');
            const adminFilterSection = document.getElementById('admin-filter-section');
            const adminFilterSectionLabel = document.querySelector('label[for="admin-filter-section"]');

            if (!adminFilterYearLevel || !adminFilterSection || !adminFilterSectionLabel) return;

            // Fixed year level options
            const fixedYearLevels = ['1st Year', '2nd Year', '3rd Year', '4th Year'];

            // Clear and populate year level dropdown
            adminFilterYearLevel.innerHTML = '<option value="">Select Year Level</option>';
            fixedYearLevels.forEach(yl => {
                const option = document.createElement('option');
                option.value = yl;
                option.textContent = yl;
                adminFilterYearLevel.appendChild(option);
            });

            // Set default selected value to "1st Year"
            adminFilterYearLevel.value = '1st Year';

            // Reset section dropdown
            adminFilterSection.innerHTML = '<option value="">Select Section</option>';
            adminFilterSection.style.display = 'none';
            adminFilterSectionLabel.style.display = 'none';

            // Show year level dropdown and label
            adminFilterYearLevel.style.display = 'inline-block';
            adminFilterYearLevel.previousElementSibling.style.display = 'inline-block'; // label
        }

        // Event listener for year level change
        document.getElementById('admin-filter-yearlevel').addEventListener('change', () => {
            const adminFilterYearLevel = document.getElementById('admin-filter-yearlevel');
            const adminFilterSection = document.getElementById('admin-filter-section');
            const adminFilterSectionLabel = document.querySelector('label[for="admin-filter-section"]');
            const yearLevel = adminFilterYearLevel.value;

            if (yearLevel) {
                // Populate sections for selected year level and course
                const courseCode = document.getElementById('course-title').textContent.split('(').pop().replace(')', '').trim();
                let sections = [...new Set(<?php echo json_encode($recent_students); ?>.filter(s => s.yearlevel === yearLevel && s.course_code === courseCode).map(s => s.section))].filter(s => s);

                // Sort sections alphabetically
                sections = sections.sort((a, b) => a.localeCompare(b));

                adminFilterSection.innerHTML = '<option value="">Select Section</option>';
                sections.forEach(section => {
                    const option = document.createElement('option');
                    option.value = section;
                    option.textContent = section;
                    adminFilterSection.appendChild(option);
                });

                if (sections.length > 0) {
                    adminFilterSection.style.display = 'inline-block';
                    adminFilterSectionLabel.style.display = 'inline-block';
                } else {
                    adminFilterSection.style.display = 'none';
                    adminFilterSectionLabel.style.display = 'none';
                }
            } else {
                adminFilterSection.style.display = 'none';
                adminFilterSectionLabel.style.display = 'none';
                adminFilterSection.value = '';
            }

            // Ensure the selected year level remains visible
            adminFilterYearLevel.value = yearLevel;

            showCourseStudents(document.getElementById('course-title').textContent.split('(').pop().replace(')', '').trim(), yearLevel, '');
        });

        adminFilterSection.addEventListener('change', () => {
            showCourseStudents(document.getElementById('course-title').textContent.split('(').pop().replace(')', '').trim(), adminFilterYearLevel.value, adminFilterSection.value);
        });

        // Close modals when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }

        // On page load, show students for the first course to initialize dropdowns
        document.addEventListener('DOMContentLoaded', () => {
            const firstCourse = <?php echo json_encode($course_distribution); ?>[0];
            if (firstCourse) {
                showCourseStudents(firstCourse.course_code);
            }
        });

        // Course management functions
        function openAddCourseModal() {
            document.getElementById('addCourseModal').style.display = 'block';
        }

        function closeAddCourseModal() {
            document.getElementById('addCourseModal').style.display = 'none';
        }

        function openEditCourseModal(courseId, courseName) {
            document.getElementById('edit_course_id').value = courseId;
            document.getElementById('edit_course_code').value = courseId;
            document.getElementById('edit_course_name').value = courseName;
            document.getElementById('editCourseModal').style.display = 'block';
        }

        function closeEditCourseModal() {
            document.getElementById('editCourseModal').style.display = 'none';
        }

        function deleteCourse(courseId) {
            if (confirm('Are you sure you want to delete this course? This will remove the course assignment from all students.')) {
                fetch('admin_delete_course.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'course_id=' + encodeURIComponent(courseId)
                })
                .then(response => response.json())
                .then(data => {
                    alert(data.message);
                    if (data.success) {
                        location.reload(); // Reload to update the table
                    }
                })
                .catch(error => console.error('Error:', error));
            }
        }

        // Handle add course form submission
        document.getElementById('addCourseForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            fetch('admin_add_course.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                alert(data.message);
                if (data.success) {
                    closeAddCourseModal();
                    location.reload(); // Reload to update the table
                }
            })
            .catch(error => console.error('Error:', error));
        });

        // Handle edit course form submission
        document.getElementById('editCourseForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            fetch('admin_edit_course.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                alert(data.message);
                if (data.success) {
                    closeEditCourseModal();
                    location.reload(); // Reload to update the table
                }
            })
            .catch(error => console.error('Error:', error));
        });
    </script>
    <!-- Add Student Modal -->
    <div id="addModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addModal')">&times;</span>
            <h2>Add Student</h2>
            <form method="POST" action="students_management.php">
                <label for="name">Name:</label>
                <input type="text" id="name" name="name" required>
                <label for="email">Email:</label>
                <input type="email" id="email" name="email" required>
                <label for="password">Password:</label>
                <input type="password" id="password" name="password" required>
                <button type="submit" name="add_student" class="btn-primary">Add Student</button>
            </form>
        </div>
    </div>

    <!-- Edit Student Modal -->
    <div id="editModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeModal('editModal')">&times;</span>
            <h2>Edit Student</h2>
            <form method="POST" action="students_management.php">
                <input type="hidden" id="edit_student_id" name="id">
                <label for="edit_student_name">Name:</label>
                <input type="text" id="edit_student_name" name="edit_name" required>
                <label for="edit_student_email">Email:</label>
                <input type="email" id="edit_student_email" name="edit_email" required>
                <label for="edit_student_password">Password (leave blank to keep current):</label>
                <input type="password" id="edit_student_password" name="password">
                <button type="submit" name="edit_student" class="btn-primary">Update Student</button>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeModal('deleteModal')">&times;</span>
            <h2>Confirm Delete</h2>
            <p>Are you sure you want to delete this student?</p>
            <form method="POST" action="">
                <input type="hidden" id="delete_student_id" name="delete_id">
                <button type="submit" name="delete_student" class="btn-danger">Delete</button>
                <button type="button" onclick="closeModal('deleteModal')" class="btn-secondary">Cancel</button>
            </form>
        </div>
    </div>

    <!-- Add Instructor Modal -->
    <div id="addInstructorModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addInstructorModal')">&times;</span>
            <h2>Add Instructor</h2>
            <form method="POST" action="instructor_management.php">
                <label for="full_name">Name:</label>
                <input type="text" id="full_name" name="full_name" required>
                <label for="email">Email:</label>
                <input type="email" id="email" name="email" required>
                <label for="password">Password:</label>
                <input type="password" id="password" name="password" required>
                <button type="submit" name="add_instructor" class="btn-primary">Add Instructor</button>
            </form>
        </div>
    </div>

    <!-- Edit Instructor Modal -->
    <div id="editInstructorModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeModal('editInstructorModal')">&times;</span>
            <h2>Edit Instructor</h2>
            <form method="POST" action="instructor_management.php">
                <input type="hidden" id="edit_instructor_id" name="id">
                <label for="edit_instructor_name">Name:</label>
                <input type="text" id="edit_instructor_name" name="full_name" required>
                <label for="edit_instructor_email">Email:</label>
                <input type="email" id="edit_instructor_email" name="email" required>
                <label for="edit_instructor_password">Password (leave blank to keep current):</label>
                <input type="password" id="edit_instructor_password" name="password">
                <button type="submit" name="edit_instructor" class="btn-primary">Update Instructor</button>
            </form>
        </div>
    </div>

    <!-- Delete Instructor Confirmation Modal -->
    <div id="deleteInstructorModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeModal('deleteInstructorModal')">&times;</span>
            <h2>Confirm Delete</h2>
            <p>Are you sure you want to delete this instructor?</p>
            <form method="POST" action="">
                <input type="hidden" id="delete_instructor_id" name="delete_id">
                <button type="submit" name="delete_instructor" class="btn-danger">Delete</button>
                <button type="button" onclick="closeModal('deleteInstructorModal')" class="btn-secondary">Cancel</button>
            </form>
        </div>
    </div>

</body>
</html>