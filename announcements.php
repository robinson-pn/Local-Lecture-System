<?php
include("includes/auth_check.php");
include("config/db.php");

$uid  = (int)$_SESSION['user_id'];
$role = $_SESSION['role'];
$current_page = basename($_SERVER['PHP_SELF']);

/* Helper: date format like "Mar 15, 2026" */
function fmt_date($ts){
  return date("M j, Y", strtotime($ts));
}

/* Helper: time format like "2:30 PM" */
function fmt_time($ts){
  return date("g:i A", strtotime($ts));
}

/* ==========================================================
   LECTURER: CREATE ANNOUNCEMENT
========================================================== */
$announce_success = '';
$announce_error = '';

if ($role === 'lecturer' && isset($_POST['create_announcement'])) {

    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');

    if ($title !== '' && $content !== '') {
        $stmt = $conn->prepare("INSERT INTO announcements (lecturer_id, title, content) VALUES (?, ?, ?)");
        $stmt->bind_param("iss", $uid, $title, $content);
        if ($stmt->execute()) {
            $announce_success = 'Announcement published successfully!';
        } else {
            $announce_error = 'Failed to publish announcement. Please try again.';
        }
        $stmt->close();
    } else {
        $announce_error = 'Please fill in all required fields.';
    }
}

/* ==========================================================
   LECTURER: LOAD ONE ANNOUNCEMENT FOR EDIT
========================================================== */
$editAnnouncement = null;

if ($role === 'lecturer' && isset($_GET['edit'])) {
    $aid = (int)$_GET['edit'];

    $stmt = $conn->prepare("SELECT * FROM announcements WHERE id=? AND lecturer_id=? LIMIT 1");
    $stmt->bind_param("ii", $aid, $uid);
    $stmt->execute();
    $editAnnouncement = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$editAnnouncement) {
        header("Location: announcements.php");
        exit();
    }
}

/* ==========================================================
   LECTURER: UPDATE ANNOUNCEMENT
========================================================== */
if ($role === 'lecturer' && isset($_POST['update_announcement'])) {

    $aid = (int)($_POST['announcement_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');

    if ($aid > 0 && $title !== '' && $content !== '') {
        $stmt = $conn->prepare("UPDATE announcements SET title=?, content=? WHERE id=? AND lecturer_id=?");
        $stmt->bind_param("ssii", $title, $content, $aid, $uid);
        if ($stmt->execute()) {
            $announce_success = 'Announcement updated successfully!';
        } else {
            $announce_error = 'Failed to update announcement. Please try again.';
        }
        $stmt->close();
    } else {
        $announce_error = 'Please fill in all required fields.';
    }
}

/* ==========================================================
   LECTURER: DELETE ANNOUNCEMENT
========================================================== */
if ($role === 'lecturer' && isset($_GET['delete'])) {

    $aid = (int)$_GET['delete'];

    $stmt = $conn->prepare("DELETE FROM announcements WHERE id=? AND lecturer_id=?");
    $stmt->bind_param("ii", $aid, $uid);
    $stmt->execute();
    $stmt->close();

    header("Location: announcements.php");
    exit();
}

/* ==========================================================
   FETCH ANNOUNCEMENTS (role-based)
   - Student: all announcements from all lecturers
   - Lecturer: only their announcements
========================================================== */
$announcements = [];

if ($role === 'student') {

    $res = $conn->query("
        SELECT a.id, a.title, a.content, a.created_at, u.name AS lecturer_name
        FROM announcements a
        JOIN users u ON u.id = a.lecturer_id
        ORDER BY a.created_at DESC
    ");
    if ($res) $announcements = $res->fetch_all(MYSQLI_ASSOC);

} elseif ($role === 'lecturer') {

    $stmt = $conn->prepare("
        SELECT id, title, content, created_at
        FROM announcements
        WHERE lecturer_id=?
        ORDER BY created_at DESC
    ");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $announcements = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

} else {
    // admin can also see announcements if you want later, but for now redirect
    header("Location: admin.php");
    exit();
}

/* ==========================================================
   FETCH ANNOUNCEMENT COUNTS
========================================================== */
$total_announcements = count($announcements);

// Mark announcements as viewed for students (when they visit the page)
if ($role === 'student') {
    // Create table if not exists
    $conn->query("CREATE TABLE IF NOT EXISTS announcement_views (
        id INT AUTO_INCREMENT PRIMARY KEY,
        announcement_id INT NOT NULL,
        student_id INT NOT NULL,
        viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_view (announcement_id, student_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    // Mark all announcements as viewed for this student
    if (!empty($announcements)) {
        foreach ($announcements as $a) {
            $aid = (int)$a['id'];
            $stmt = $conn->prepare("INSERT IGNORE INTO announcement_views (announcement_id, student_id) VALUES (?, ?)");
            $stmt->bind_param("ii", $aid, $uid);
            $stmt->execute();
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Announcements - Local Lecture Sharing & Communication System</title>
<link rel="stylesheet" href="css/dashboard.css">
<link rel="stylesheet" href="css/announcements.css">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body>

<!-- ==========================================================
   NAVIGATION BAR - Professional inline design with dark mode toggle
   ========================================================== -->
<div class="navbar">
    <div class="nav-left">
        <i class="fas fa-graduation-cap"></i>
        <span class="nav-brand">Local Lecture Sharing & Communication System</span>
    </div>

    <div class="nav-toggle" onclick="toggleMenu()">☰</div>

    <div class="nav-right" id="navMenu">
        <a href="dashboard.php" class="<?php if($current_page=='dashboard.php') echo 'active'; ?>">
            <i class="fas fa-home"></i> Dashboard
        </a>
        <a href="messages.php" class="<?php if($current_page=='messages.php') echo 'active'; ?>">
            <i class="fas fa-comments"></i> Messages
        </a>
        <a href="announcements.php" class="<?php if($current_page=='announcements.php') echo 'active'; ?>">
            <i class="fas fa-bullhorn"></i> Announcements
        </a>
        
        <!-- Dark Mode Toggle Button -->
        <button type="button" class="theme-toggle-btn" id="themeToggle" onclick="toggleTheme()" title="Toggle Light/Dark Mode">
            <i class="fas fa-moon" id="themeIcon"></i>
        </button>
        
        <a href="logout.php" class="logout-btn">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>
</div>

<!-- Success/Error Messages with Auto-Hide -->
<?php if($announce_success): ?>
  <div class="success-banner" id="successBanner">
    <i class="fas fa-check-circle"></i>
    <?php echo htmlspecialchars($announce_success); ?>
  </div>
<?php endif; ?>

<?php if($announce_error): ?>
  <div class="error-banner" id="errorBanner">
    <i class="fas fa-exclamation-circle"></i>
    <?php echo htmlspecialchars($announce_error); ?>
  </div>
<?php endif; ?>

<!-- ==========================================================
   MAIN CONTENT WRAPPER - WhatsApp-style app-like layout
   ========================================================== -->
<div class="announcements-wrapper">
    
    <!-- Page Header -->
    <div class="page-header">
        <div class="welcome-text">
            <i class="fas fa-bullhorn"></i>
            Announcements
        </div>
        <p class="page-subtitle">
            <?php if($role === 'student'): ?>
                View all course announcements from your instructors
            <?php else: ?>
                Manage and publish course announcements
            <?php endif; ?>
        </p>
    </div>

    <!-- Stats Cards Row -->
    <div class="stats-row">
        <div class="stat-card">
            <div class="stat-icon stat-icon-primary">
                <i class="fas fa-bullhorn"></i>
            </div>
            <div class="stat-info">
                <div class="stat-number"><?php echo $total_announcements; ?></div>
                <div class="stat-label"><?php echo $total_announcements == 1 ? 'Announcement' : 'Announcements'; ?></div>
            </div>
        </div>
        
        <?php if($role === 'lecturer'): ?>
        <div class="stat-card">
            <div class="stat-icon stat-icon-success">
                <i class="fas fa-user-graduate"></i>
            </div>
            <div class="stat-info">
                <div class="stat-number"><?php echo $conn->query("SELECT COUNT(*) as total FROM users WHERE role='student' AND status='active'")->fetch_assoc()['total'] ?? 0; ?></div>
                <div class="stat-label">Active Students</div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <?php if($role === 'lecturer'): ?>
    <!-- Lecturer: Create/Edit Announcement Form -->
    <div class="section-card announce-form-card">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-<?php echo $editAnnouncement ? 'edit' : 'plus-circle'; ?>"></i>
                <?php echo $editAnnouncement ? 'Update Announcement' : 'Create New Announcement'; ?>
            </h3>
        </div>
        
        <form method="POST" class="ann-form" id="announcementForm">
            <?php if($editAnnouncement): ?>
              <input type="hidden" name="announcement_id" value="<?php echo (int)$editAnnouncement['id']; ?>">
            <?php endif; ?>

            <div class="form-group">
                <label for="title">
                    <i class="fas fa-heading"></i> Title
                </label>
                <input type="text" 
                       id="title" 
                       name="title" 
                       required
                       placeholder="Enter announcement title..."
                       value="<?php echo $editAnnouncement ? htmlspecialchars($editAnnouncement['title']) : ''; ?>">
            </div>

            <div class="form-group">
                <label for="content">
                    <i class="fas fa-align-left"></i> Description
                </label>
                <textarea id="content" 
                          name="content" 
                          required
                          placeholder="Enter announcement details..."
                          rows="5"><?php echo $editAnnouncement ? htmlspecialchars($editAnnouncement['content']) : ''; ?></textarea>
            </div>

            <div class="form-actions">
                <?php if($editAnnouncement): ?>
                    <button type="submit" name="update_announcement" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update Announcement
                    </button>
                    <a href="announcements.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Cancel
                    </a>
                <?php else: ?>
                    <button type="submit" name="create_announcement" class="btn btn-primary">
                        <i class="fas fa-paper-plane"></i> Publish Announcement
                    </button>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="section-divider"></div>
    <?php endif; ?>

    <!-- Announcements List -->
    <div class="announcements-section">
        <div class="section-header">
            <h3 class="section-title">
                <i class="fas fa-list-alt"></i>
                <?php if($role === 'student'): ?>
                    All Announcements
                <?php else: ?>
                    My Announcements
                <?php endif; ?>
            </h3>
            <span class="badge badge-primary"><?php echo $total_announcements; ?></span>
        </div>

        <?php if(empty($announcements)): ?>
            <div class="empty-state-card">
                <div class="empty-icon">
                    <i class="fas fa-bullhorn"></i>
                </div>
                <h4>No Announcements Yet</h4>
                <?php if($role === 'lecturer'): ?>
                    <p>Create your first announcement using the form above.</p>
                <?php else: ?>
                    <p>There are no announcements at this time.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>

            <div class="announcements-list">
                <?php foreach($announcements as $a): ?>
                    <div class="announcement-card">
                        <div class="announcement-header">
                            <div class="announcement-meta">
                                <?php if($role === 'student'): ?>
                                    <span class="lecturer-badge">
                                        <i class="fas fa-chalkboard-teacher"></i>
                                        <?php echo htmlspecialchars($a['lecturer_name']); ?>
                                    </span>
                                <?php endif; ?>
                                <span class="date-badge">
                                    <i class="fas fa-calendar-alt"></i>
                                    <?php echo fmt_date($a['created_at']); ?>
                                </span>
                            </div>
                            
                            <?php if($role === 'lecturer'): ?>
                                <div class="announcement-actions">
                                    <a href="announcements.php?edit=<?php echo (int)$a['id']; ?>" 
                                       class="action-btn edit-btn" 
                                       title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <button type="button" 
                                            class="action-btn delete-btn" 
                                            title="Delete"
                                            onclick="openDeleteModal(<?php echo (int)$a['id']; ?>, '<?php echo htmlspecialchars(addslashes($a['title'])); ?>')">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <h3 class="announcement-title">
                            <i class="fas fa-bullhorn"></i>
                            <?php echo htmlspecialchars($a['title']); ?>
                        </h3>
                        
                        <div class="announcement-content">
                            <?php echo nl2br(htmlspecialchars($a['content'])); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>
    </div>
</div>

<script>
/* ==========================================================
   Auto-Hide Notifications (3 seconds)
   ========================================================== */
document.addEventListener('DOMContentLoaded', function() {
    // Auto-dismiss success banner after 3 seconds
    const successBanner = document.getElementById('successBanner');
    if (successBanner) {
        setTimeout(function() {
            successBanner.style.opacity = '0';
            successBanner.style.transform = 'translateY(-20px)';
            setTimeout(function() {
                successBanner.style.display = 'none';
            }, 300);
        }, 3000);
    }
    
    // Auto-dismiss error banner after 5 seconds
    const errorBanner = document.getElementById('errorBanner');
    if (errorBanner) {
        setTimeout(function() {
            errorBanner.style.opacity = '0';
            errorBanner.style.transform = 'translateY(-20px)';
            setTimeout(function() {
                errorBanner.style.display = 'none';
            }, 300);
        }, 5000);
    }
});

/* ==========================================================
   Delete Confirmation Modal
   ========================================================== */
function openDeleteModal(announcementId, announcementTitle) {
    const modal = document.getElementById('deleteModal');
    const titleElement = document.getElementById('deleteAnnouncementTitle');
    const confirmBtn = document.getElementById('confirmDeleteBtn');
    
    titleElement.textContent = announcementTitle;
    confirmBtn.href = 'announcements.php?delete=' + announcementId;
    
    modal.classList.add('show');
}

function closeDeleteModal() {
    const modal = document.getElementById('deleteModal');
    modal.classList.remove('show');
}

// Close modal when clicking outside
document.addEventListener('click', function(e) {
    const modal = document.getElementById('deleteModal');
    if (e.target === modal) {
        closeDeleteModal();
    }
});

/* ==========================================================
   Theme Toggle - Uses localStorage for persistence
   ========================================================== */
function toggleMenu(){
    document.getElementById("navMenu").classList.toggle("show");
}

// Theme initialization
document.addEventListener('DOMContentLoaded', function() {
    // Check for saved theme preference or use system preference
    const savedTheme = localStorage.getItem('theme');
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    
    if (savedTheme === 'dark' || (!savedTheme && prefersDark)) {
        document.body.classList.add('dark-mode');
        document.documentElement.classList.add('dark-mode');
        updateThemeIcon();
    }
});

function toggleTheme() {
    const body = document.body;
    const html = document.documentElement;
    const themeIcon = document.getElementById('themeIcon');
    
    body.classList.toggle('dark-mode');
    html.classList.toggle('dark-mode');
    
    // Save preference
    if (body.classList.contains('dark-mode')) {
        localStorage.setItem('theme', 'dark');
    } else {
        localStorage.setItem('theme', 'light');
    }
    
    updateThemeIcon();
}

function updateThemeIcon() {
    const themeIcon = document.getElementById('themeIcon');
    if (document.body.classList.contains('dark-mode')) {
        themeIcon.classList.remove('fa-moon');
        themeIcon.classList.add('fa-sun');
    } else {
        themeIcon.classList.remove('fa-sun');
        themeIcon.classList.add('fa-moon');
    }
}

// Close mobile menu when clicking outside
document.addEventListener('click', function(e) {
    const navMenu = document.getElementById('navMenu');
    const navToggle = document.querySelector('.nav-toggle');
    
    if (navMenu && navToggle && !navMenu.contains(e.target) && !navToggle.contains(e.target)) {
        navMenu.classList.remove('show');
    }
});
</script>

<!-- Delete Confirmation Modal -->
<div class="modal-overlay" id="deleteModal">
    <div class="modal-card">
        <div class="modal-header-delete">
            <i class="fas fa-exclamation-triangle"></i>
            <h3>Delete Announcement</h3>
        </div>
        <div class="modal-body-delete">
            <p>Are you sure you want to delete this announcement?</p>
            <p class="delete-item-title" id="deleteAnnouncementTitle"></p>
        </div>
        <div class="modal-actions-delete">
            <a href="#" class="btn btn-danger" id="confirmDeleteBtn">
                <i class="fas fa-trash-alt"></i> Delete
            </a>
            <button type="button" class="btn btn-secondary" onclick="closeDeleteModal()">
                <i class="fas fa-times"></i> Cancel
            </button>
        </div>
    </div>
</div>

</body>
</html>
