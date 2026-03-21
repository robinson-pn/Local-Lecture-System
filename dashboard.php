<?php
include("includes/auth_check.php");
include("config/db.php");
/* ==========================================================
   AUTO-MIGRATE: Create tables if they don't exist yet
========================================================== */
/*
$conn->query("CREATE TABLE IF NOT EXISTS lecture_folders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  lecturer_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (lecturer_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$col_check = $conn->query("SHOW COLUMNS FROM lectures LIKE 'folder_id'");
if ($col_check && $col_check->num_rows === 0) {
    $conn->query("ALTER TABLE lectures ADD COLUMN folder_id INT NULL DEFAULT NULL");
}
$conn->query("CREATE TABLE IF NOT EXISTS folder_views (
  id INT AUTO_INCREMENT PRIMARY KEY,
  folder_id INT NOT NULL,
  student_id INT NOT NULL,
  last_viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY unique_view (folder_id, student_id),
  FOREIGN KEY (folder_id) REFERENCES lecture_folders(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 */
/* ==========================================================
   HELPER
========================================================== */
function fmt_date($ts){ return date("M j, Y", strtotime($ts)); }
$uid  = (int)$_SESSION['user_id'];
$role = $_SESSION['role'];
/* ==========================================================
   AJAX: Get folder lectures (for modal) — must be before HTML
========================================================== */
if (isset($_GET['ajax_folder']) && isset($_GET['folder_id'])) {
    $fid = (int)$_GET['folder_id'];
    $isLecturer = ($role === 'lecturer');
    if ($isLecturer) {
        $s = $conn->prepare("SELECT id, title, file, created_at FROM lectures WHERE folder_id=? AND lecturer_id=? ORDER BY created_at DESC");
        $s->bind_param("ii", $fid, $uid);
    } else {
        $s = $conn->prepare("SELECT l.id, l.title, l.file, l.created_at, u.name AS lecturer_name FROM lectures l JOIN users u ON u.id=l.lecturer_id WHERE l.folder_id=? ORDER BY l.created_at DESC");
        $s->bind_param("i", $fid);
    }
    $s->execute();
    $folderLectures = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    header('Content-Type: application/json');
    echo json_encode($folderLectures);
    exit();
}
/* ==========================================================
   AJAX: Mark folder as viewed (student)
========================================================== */
if ($role === 'student' && isset($_POST['mark_folder_viewed'])) {
    $fid = (int)$_POST['folder_id'];
    $s = $conn->prepare("INSERT INTO folder_views (folder_id, student_id) VALUES (?,?) ON DUPLICATE KEY UPDATE last_viewed_at=NOW()");
    $s->bind_param("ii", $fid, $uid);
    $s->execute(); $s->close();

/* ==========================================================
   AJAX: Check for updates (real-time sync between users)
   ========================================================== */
/* ==========================================================
   AJAX: Mark folder as viewed (student)
   - Called by JS using POST
   - Returns JSON { ok: true }
========================================================== */
if ($role === 'student' && isset($_POST['mark_folder_viewed'])) {

    $fid = (int)$_POST['folder_id'];

    $s = $conn->prepare("
        INSERT INTO folder_views (folder_id, student_id)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE last_viewed_at = NOW()
    ");
    $s->bind_param("ii", $fid, $uid);
    $s->execute();
    $s->close();

    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
    exit(); // ✅ IMPORTANT: stop here so no extra output breaks AJAX
}

/* ==========================================================
   AJAX: Check for updates (real-time sync between users)
   - Called by JS using GET ?ajax_check_updates=1
   - Returns JSON counts + last_update timestamps
========================================================== */
if (isset($_GET['ajax_check_updates'])) {

    $response = [];

    if ($role === 'student') {
        // Students check global updates
        $s = $conn->query("SELECT COUNT(*) as count, MAX(created_at) as last_update FROM lectures");
        $r = $s->fetch_assoc();
        $response['lecture_count'] = (int)$r['count'];
        $response['lecture_last_update'] = $r['last_update'];

        $s2 = $conn->query("SELECT COUNT(*) as count, MAX(created_at) as last_update FROM lecture_folders");
        $r2 = $s2->fetch_assoc();
        $response['folder_count'] = (int)$r2['count'];
        $response['folder_last_update'] = $r2['last_update'];

    } else {
        // Lecturers check only their own uploads and folders
        $s = $conn->prepare("SELECT COUNT(*) as count, MAX(created_at) as last_update FROM lectures WHERE lecturer_id=?");
        $s->bind_param("i", $uid);
        $s->execute();
        $r = $s->get_result()->fetch_assoc();
        $s->close();

        $response['lecture_count'] = (int)$r['count'];
        $response['lecture_last_update'] = $r['last_update'];

        $s2 = $conn->prepare("SELECT COUNT(*) as count, MAX(created_at) as last_update FROM lecture_folders WHERE lecturer_id=?");
        $s2->bind_param("i", $uid);
        $s2->execute();
        $r2 = $s2->get_result()->fetch_assoc();
        $s2->close();

        $response['folder_count'] = (int)$r2['count'];
        $response['folder_last_update'] = $r2['last_update'];
    }

    header('Content-Type: application/json');
    echo json_encode($response);
    exit(); // ✅ IMPORTANT: stop output
}
}
/* ==========================================================
   FOLDER ACTIONS (Lecturer only)
========================================================== */
$folderSuccess = '';
$uploadSuccess = '';
if ($role === 'lecturer') {
    // CREATE FOLDER
    if (isset($_POST['create_folder'])) {
        $fname = trim($_POST['folder_name']);
        if ($fname !== '') {
            $s = $conn->prepare("INSERT INTO lecture_folders (name, lecturer_id) VALUES (?,?)");
            $s->bind_param("si", $fname, $uid);
            $s->execute(); $s->close();
            $folderSuccess = 'Folder "' . htmlspecialchars($fname) . '" has been created successfully!';
        }
    }
    // RENAME FOLDER
    if (isset($_POST['rename_folder'])) {
        $fid   = (int)$_POST['folder_id'];
        $fname = trim($_POST['folder_name']);
        if ($fname !== '') {
            $s = $conn->prepare("UPDATE lecture_folders SET name=? WHERE id=? AND lecturer_id=?");
            $s->bind_param("sii", $fname, $fid, $uid);
            $s->execute(); $s->close();
            $folderSuccess = 'Folder renamed to "' . htmlspecialchars($fname) . '" successfully!';
        }
        header("Location: dashboard.php"); exit();
    }
    // RENAME FOLDER (GET version from JS)
    if (isset($_GET['rename_folder']) && isset($_GET['folder_id']) && isset($_GET['folder_name'])) {
        $fid   = (int)$_GET['folder_id'];
        $fname = trim($_GET['folder_name']);
        if ($fname !== '') {
            $s = $conn->prepare("UPDATE lecture_folders SET name=? WHERE id=? AND lecturer_id=?");
            $s->bind_param("sii", $fname, $fid, $uid);
            $s->execute(); $s->close();
            $folderSuccess = 'Folder renamed to "' . htmlspecialchars($fname) . '" successfully!';
        }
        header("Location: dashboard.php"); exit();
    }
    // DELETE FOLDER (DELETE lectures inside + delete their files)
if (isset($_GET['delete_folder'])) {

    $fid = (int)$_GET['delete_folder'];

    // 1) Confirm this folder belongs to current lecturer
    $s = $conn->prepare("SELECT id FROM lecture_folders WHERE id=? AND lecturer_id=?");
    $s->bind_param("ii", $fid, $uid);
    $s->execute();
    $exists = $s->get_result()->num_rows > 0;
    $s->close();

    if ($exists) {

        // 2) Fetch all lecture files inside this folder (owned by lecturer)
        $files = [];
        $q = $conn->prepare("SELECT id, file FROM lectures WHERE folder_id=? AND lecturer_id=?");
        $q->bind_param("ii", $fid, $uid);
        $q->execute();
        $rows = $q->get_result()->fetch_all(MYSQLI_ASSOC);
        $q->close();

        foreach ($rows as $r) {
            if (!empty($r['file'])) $files[] = $r['file'];
        }

        // 3) Delete lecture records inside folder
        $delLect = $conn->prepare("DELETE FROM lectures WHERE folder_id=? AND lecturer_id=?");
        $delLect->bind_param("ii", $fid, $uid);
        $delLect->execute();
        $delLect->close();

        // 4) Delete physical files from uploads/
        foreach ($files as $f) {
            $path = "uploads/" . $f;
            if (file_exists($path)) {
                unlink($path);
            }
        }

        // 5) Cleanup: remove folder views (student “new dot” tracking)
        $delViews = $conn->prepare("DELETE FROM folder_views WHERE folder_id=?");
        $delViews->bind_param("i", $fid);
        $delViews->execute();
        $delViews->close();

        // 6) Delete the folder itself
        $d = $conn->prepare("DELETE FROM lecture_folders WHERE id=? AND lecturer_id=?");
        $d->bind_param("ii", $fid, $uid);
        $d->execute();
        $d->close();

        $folderSuccess = 'Folder and all lectures inside it have been deleted successfully!';
    }

    header("Location: dashboard.php");
    exit();
}
}
/* ==========================================================
   LECTURE ACTIONS (Lecturer only)
========================================================== */
$editLecture = null;
$formError   = null;
if ($role === 'lecturer') {
    // EDIT MODE
    if (isset($_GET['edit'])) {
        $editId = (int)$_GET['edit'];
        $s = $conn->prepare("SELECT * FROM lectures WHERE id=? AND lecturer_id=?");
        $s->bind_param("ii", $editId, $uid);
        $s->execute();
        $editLecture = $s->get_result()->fetch_assoc();
        $s->close();
        if (!$editLecture) { header("Location: dashboard.php"); exit(); }
    }
    // UPDATE LECTURE
    if (isset($_POST['update_lecture'])) {
        $lectureId   = (int)$_POST['lecture_id'];
        $title       = trim($_POST['title']);
        $description = trim($_POST['description']);
        $folder_id   = !empty($_POST['folder_id']) ? (int)$_POST['folder_id'] : null;
        if ($title === '' || $description === '') {
            $formError = 'Please fill all required fields.';
        } else {
            $s = $conn->prepare("SELECT file FROM lectures WHERE id=? AND lecturer_id=?");
            $s->bind_param("ii", $lectureId, $uid);
            $s->execute();
            $old = $s->get_result()->fetch_assoc();
            $s->close();
            if (!$old) { header("Location: dashboard.php"); exit(); }
            $newFileName = $old['file'];
            if (!empty($_FILES['lecture_file']['name'])) {
                $fileData = $_FILES['lecture_file'];
                $allowed_ext = ['pdf','doc','docx','ppt','pptx'];
                $ext = strtolower(pathinfo($fileData['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, $allowed_ext)) {
                    $formError = 'Invalid file type. Use PDF, DOC/DOCX, PPT/PPTX only.';
                } elseif ($fileData['error'] !== 0) {
                    $formError = 'File upload error. Try again.';
                } else {
                    $safeName = time() . "_" . preg_replace("/[^a-zA-Z0-9\._-]/", "_", basename($fileData['name']));
                    if (move_uploaded_file($fileData['tmp_name'], "uploads/" . $safeName)) {
                        $oldPath = "uploads/" . $old['file'];
                        if (file_exists($oldPath)) unlink($oldPath);
                        $newFileName = $safeName;
                    } else {
                        $formError = 'Failed to save new file.';
                    }
                }
            }
            if (!isset($formError)) {
                $s = $conn->prepare("UPDATE lectures SET title=?, description=?, file=?, folder_id=? WHERE id=? AND lecturer_id=?");
                $s->bind_param("sssiii", $title, $description, $newFileName, $folder_id, $lectureId, $uid);
                $s->execute(); $s->close();
                header("Location: dashboard.php"); exit();
            }
        }
    }
    // UPLOAD LECTURE
    $uploadSuccess = '';
    if (isset($_POST['upload_lecture'])) {
        $title       = trim($_POST['title']);
        $description = trim($_POST['description']);
        $folder_id   = !empty($_POST['folder_id']) ? (int)$_POST['folder_id'] : null;
        $fileData    = $_FILES['lecture_file'];
        $allowed_ext = ['pdf','doc','docx','ppt','pptx'];
        $ext = strtolower(pathinfo($fileData['name'], PATHINFO_EXTENSION));
        if ($title === '' || $description === '') {
            $formError = 'Please fill all required fields.';
        } elseif (!in_array($ext, $allowed_ext)) {
            $formError = 'Invalid file type. Use PDF, DOC/DOCX, PPT/PPTX only.';
        } elseif ($fileData['error'] !== 0) {
            $formError = 'File upload error. Try again.';
        } else {
            $safeName = time() . "_" . preg_replace("/[^a-zA-Z0-9\._-]/", "_", basename($fileData['name']));
            if (move_uploaded_file($fileData['tmp_name'], "uploads/" . $safeName)) {
                $s = $conn->prepare("INSERT INTO lectures (title, description, file, lecturer_id, folder_id) VALUES (?,?,?,?,?)");
                $s->bind_param("sssii", $title, $description, $safeName, $uid, $folder_id);
                $s->execute(); $s->close();
                $uploadSuccess = 'Lecture "' . htmlspecialchars($title) . '" has been uploaded successfully!';
            } else {
                $formError = 'Failed to save file in uploads folder.';
            }
        }
    }
    // DELETE LECTURE
    if (isset($_GET['delete'])) {
        $lectureId = (int)$_GET['delete'];
        $s = $conn->prepare("SELECT file FROM lectures WHERE id=? AND lecturer_id=?");
        $s->bind_param("ii", $lectureId, $uid);
        $s->execute();
        $lec = $s->get_result()->fetch_assoc();
        $s->close();
        if ($lec) {
            $d = $conn->prepare("DELETE FROM lectures WHERE id=? AND lecturer_id=?");
            $d->bind_param("ii", $lectureId, $uid); $d->execute(); $d->close();
            $path = "uploads/" . $lec['file'];
            if (file_exists($path)) unlink($path);
            $uploadSuccess = 'Lecture has been deleted successfully!';
        }
        header("Location: dashboard.php"); exit();
    }
}
/* ==========================================================
   FETCH COUNTS
========================================================== */
if ($role === 'lecturer') {
    // Lecturer: own lectures count
    $s = $conn->prepare("SELECT COUNT(*) as total FROM lectures WHERE lecturer_id=?");
    $s->bind_param("i", $uid); $s->execute();
    $lecture_count = $s->get_result()->fetch_assoc()['total'] ?? 0;
    $s->close();
    // Lecturer: messages received from students
    $s = $conn->prepare("SELECT COUNT(*) as total FROM messages WHERE receiver_id=?");
    $s->bind_param("i", $uid); $s->execute();
    $message_count = $s->get_result()->fetch_assoc()['total'] ?? 0;
    $s->close();
    // Lecturer: room messages (group chat)
    $s = $conn->prepare("SELECT COUNT(*) as total FROM room_messages WHERE lecturer_id=?");
    $s->bind_param("i", $uid); $s->execute();
    $room_message_count = $s->get_result()->fetch_assoc()['total'] ?? 0;
    $s->close();
    
    // Calculate unread messages for lecturer (from students)
    // Get all rooms the lecturer participates in
    $s = $conn->query("SELECT DISTINCT lecturer_id FROM room_messages WHERE sender_id = " . $uid);
    $lecturer_rooms = [];
    while ($row = $s->fetch_assoc()) {
        $lecturer_rooms[] = $row['lecturer_id'];
    }
    $unread_count = 0;
    if (!empty($lecturer_rooms)) {
        foreach ($lecturer_rooms as $room_id) {
            $last_read = $conn->prepare("SELECT last_read_at FROM room_reads WHERE lecturer_id = ? AND user_id = ?");
            $last_read->bind_param("ii", $room_id, $uid);
            $last_read->execute();
            $read_result = $last_read->get_result()->fetch_assoc();
            $last_read->close();
            
            $last_read_at = $read_result['last_read_at'] ?? '1970-01-01';
            
            $cnt_stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM room_messages WHERE lecturer_id = ? AND sender_id != ? AND created_at > ?");
            $cnt_stmt->bind_param("iis", $room_id, $uid, $last_read_at);
            $cnt_stmt->execute();
            $cnt_result = $cnt_stmt->get_result()->fetch_assoc();
            $unread_count += (int)($cnt_result['cnt'] ?? 0);
            $cnt_stmt->close();
        }
    }
    // Lecturer: own announcements
    $s = $conn->prepare("SELECT COUNT(*) as total FROM announcements WHERE lecturer_id=?");
    $s->bind_param("i", $uid); $s->execute();
    $announcement_count = $s->get_result()->fetch_assoc()['total'] ?? 0;
    $s->close();
    
    // Create announcement_views table if not exists (for student read tracking)
    $conn->query("CREATE TABLE IF NOT EXISTS announcement_views (
        id INT AUTO_INCREMENT PRIMARY KEY,
        announcement_id INT NOT NULL,
        student_id INT NOT NULL,
        viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_view (announcement_id, student_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    // Calculate unread announcements for students
    $unread_announcements = 0;
    if ($role === 'student') {
        $total_announcements = $conn->query("SELECT COUNT(*) as total FROM announcements")->fetch_assoc()['total'] ?? 0;
        $viewed_count = $conn->query("SELECT COUNT(DISTINCT announcement_id) as viewed FROM announcement_views WHERE student_id = $uid")->fetch_assoc()['viewed'] ?? 0;
        $unread_announcements = max(0, $total_announcements - $viewed_count);
    }
} else {
    // Student: all lectures
    $lecture_count = $conn->query("SELECT COUNT(*) as total FROM lectures")->fetch_assoc()['total'] ?? 0;
    
    // Student: room messages (total messages received from lecturers)
    $s = $conn->prepare("SELECT COUNT(*) as total FROM room_messages WHERE sender_id != ?");
    $s->bind_param("i", $uid);
    $s->execute();
    $total_messages_received = $s->get_result()->fetch_assoc()['total'] ?? 0;
    $s->close();
    
    // Calculate unread messages for student (from lecturers)
    $s = $conn->query("SELECT DISTINCT lecturer_id FROM room_messages");
    $student_rooms = [];
    while ($row = $s->fetch_assoc()) {
        $student_rooms[] = $row['lecturer_id'];
    }
    $unread_count = 0;
    if (!empty($student_rooms)) {
        foreach ($student_rooms as $room_id) {
            $last_read = $conn->prepare("SELECT last_read_at FROM room_reads WHERE lecturer_id = ? AND user_id = ?");
            $last_read->bind_param("ii", $room_id, $uid);
            $last_read->execute();
            $read_result = $last_read->get_result()->fetch_assoc();
            $last_read->close();
            
            $last_read_at = $read_result['last_read_at'] ?? '1970-01-01';
            
            $cnt_stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM room_messages WHERE lecturer_id = ? AND sender_id != ? AND created_at > ?");
            $cnt_stmt->bind_param("iis", $room_id, $uid, $last_read_at);
            $cnt_stmt->execute();
            $cnt_result = $cnt_stmt->get_result()->fetch_assoc();
            $unread_count += (int)($cnt_result['cnt'] ?? 0);
            $cnt_stmt->close();
        }
    }
    
    // Student: all announcements
    $announcement_count = $conn->query("SELECT COUNT(*) as total FROM announcements")->fetch_assoc()['total'] ?? 0;
    
    // Create announcement_views table if not exists (for student read tracking)
    $conn->query("CREATE TABLE IF NOT EXISTS announcement_views (
        id INT AUTO_INCREMENT PRIMARY KEY,
        announcement_id INT NOT NULL,
        student_id INT NOT NULL,
        viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_view (announcement_id, student_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    // Calculate unread announcements for students
    $viewed_count = $conn->query("SELECT COUNT(DISTINCT announcement_id) as viewed FROM announcement_views WHERE student_id = $uid")->fetch_assoc()['viewed'] ?? 0;
    $unread_announcements = max(0, $announcement_count - $viewed_count);
    
    // Total instructors
    $instructor_count = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='lecturer' AND status='active'")->fetch_assoc()['total'] ?? 0;
}
/* ==========================================================
   LECTURER: Fetch folders + lectures
========================================================== */
$folders  = [];
$lectures = [];
if ($role === 'lecturer') {
    $s = $conn->prepare("SELECT * FROM lecture_folders WHERE lecturer_id=? ORDER BY created_at DESC");
    $s->bind_param("i", $uid); $s->execute();
    $folders = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    // Lectures NOT in any folder (standalone)
    $s = $conn->prepare("SELECT id, title, created_at, folder_id FROM lectures WHERE lecturer_id=? ORDER BY created_at DESC");
    $s->bind_param("i", $uid); $s->execute();
    $lectures = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    // Fetch all lecturer folders for dropdown
    $lecturerFolders = $folders;
}
/* ==========================================================
   STUDENT: Fetch recent lectures + folders
========================================================== */
$studentLectures = [];
$studentFolders  = [];
$viewedFolders   = [];
if ($role === 'student') {
    // Standalone lectures (no folder)
    $res = $conn->query("SELECT l.id, l.title, l.file, l.created_at, u.name AS lecturer_name
                         FROM lectures l JOIN users u ON u.id=l.lecturer_id
                         WHERE l.folder_id IS NULL
                         ORDER BY l.created_at DESC LIMIT 20");
    if ($res) $studentLectures = $res->fetch_all(MYSQLI_ASSOC);
    // All folders (from all lecturers) with latest lecture date
    $res2 = $conn->query("
        SELECT f.id, f.name, f.lecturer_id, f.created_at,
               u.name AS lecturer_name,
               MAX(l.created_at) AS latest_lecture_at,
               COUNT(l.id) AS lecture_count
        FROM lecture_folders f
        JOIN users u ON u.id = f.lecturer_id
        LEFT JOIN lectures l ON l.folder_id = f.id
        GROUP BY f.id
        ORDER BY f.created_at DESC
    ");
    if ($res2) $studentFolders = $res2->fetch_all(MYSQLI_ASSOC);
    // Get student's folder views for "new lecture" dot logic
    $viewedFolders = [];
    if (!empty($studentFolders)) {
        $s = $conn->prepare("SELECT folder_id, last_viewed_at FROM folder_views WHERE student_id=?");
        $s->bind_param("i", $uid); $s->execute();
        $vr = $s->get_result()->fetch_all(MYSQLI_ASSOC);
        $s->close();
        foreach ($vr as $v) {
            $viewedFolders[$v['folder_id']] = $v['last_viewed_at'];
        }
    }
}
/* ==========================================================
   SEARCH QUERY
========================================================== */
$searchQuery = trim($_GET['q'] ?? '');
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Dashboard – Lecture System</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/dashboard.css">
</head>
<body>
<!-- ===== TOP BAR ===== -->
<header class="topbar">
    <div class="topbar-left">
        <button class="mobile-toggle" id="mobileToggle" aria-label="Toggle menu">
            <i class="fas fa-bars"></i>
        </button>
        <span class="brand-name">
            <i class="fas fa-graduation-cap"></i>
            Local Lecture Sharing &amp; Communication System
        </span>
    </div>
    <div class="topbar-right">
        <button class="theme-btn" id="themeToggle" title="Toggle light/dark mode">
            <i class="fas fa-moon" id="themeIcon"></i>
        </button>
        <span class="user-tag">
            <i class="fas fa-user-circle"></i>
            <?php echo htmlspecialchars(strtoupper($_SESSION['name'])); ?>
            <span class="role-pill role-<?php echo $role; ?>"><?php echo ucfirst($role); ?></span>
        </span>
        <a href="logout.php" class="top-logout">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>
</header>
<!-- ===== LAYOUT ===== -->
<div class="layout">
    <!-- SIDEBAR -->
    <aside class="sidebar" id="sidebar">
        <div class="side-title">Navigation</div>
        <a href="dashboard.php" class="side-link <?php echo $current_page==='dashboard.php'?'active':''; ?>">
            <i class="fas fa-home"></i> Dashboard
        </a>
        <?php if($role === 'lecturer'): ?>
        <a href="#courseFolders" class="side-link" id="navCourseFolders">
            <i class="fas fa-folder"></i> Course Folders
        </a>
        <a href="#uploadLecture" class="side-link" id="navUploadLecture">
            <i class="fas fa-cloud-upload-alt"></i> Upload New Lecture
        </a>
        <a href="#manageLectures" class="side-link" id="navManageLectures">
            <i class="fas fa-list-alt"></i> Manage Lectures
        </a>
        <?php endif; ?>
        <a href="messages.php" class="side-link <?php echo $current_page==='messages.php'?'active':''; ?>">
            <i class="fas fa-envelope"></i> Messages
            <?php if(isset($unread_count) && $unread_count > 0): ?>
                <span class="badge-count"><?php echo $unread_count; ?></span>
            <?php endif; ?>
        </a>
        <a href="announcements.php" class="side-link <?php echo $current_page==='announcements.php'?'active':''; ?>">
            <i class="fas fa-bullhorn"></i> Announcements
            <?php if($role === 'student' && isset($unread_announcements) && $unread_announcements > 0): ?>
                <span class="badge-count"><?php echo $unread_announcements; ?></span>
            <?php endif; ?>
        </a>
        <div class="sidebar-footer">
            <a href="logout.php" class="side-logout">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </aside>
    <!-- OVERLAY for mobile -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <!-- MAIN CONTENT -->
    <main class="main">
        <!-- PAGE HEADER -->
        <div class="page-header">
            <div class="page-header-left">
                <h2 class="welcome">Welcome back, <?php echo htmlspecialchars(strtoupper($_SESSION['name'])); ?> 👋</h2>
                <p class="welcome-sub">
                    <?php echo $role === 'lecturer' ? "Manage your lectures, folders and communications." : "Browse lectures, folders and stay updated."; ?>
                </p>
            </div>
        </div>
        <!-- ===== STAT CARDS - Professional Dashboard Overview ===== -->
        <div class="card-container">
            <!-- Lectures Card -->
            <div class="card card-red">
                <div class="card-inner">
                    <div class="etiquette"><i class="fas fa-book-open"></i></div>
                    <div class="card-body">
                        <div class="card-num"><?php echo (int)$lecture_count; ?></div>
                        <div class="card-label"><?php echo $role === 'student' ? 'Available Lectures' : 'My Lectures'; ?></div>
                    </div>
                </div>
                <i class="fas fa-book card-watermark"></i>
            </div>
            
            <!-- Group Messages / Discussions Card - Changed to Messages Received for students -->
            <?php if($role === 'lecturer'): ?>
            <div class="card card-green">
                <div class="card-inner">
                    <div class="etiquette"><i class="fas fa-comments"></i></div>
                    <div class="card-body">
                        <div class="card-num"><?php echo (int)$room_message_count; ?></div>
                        <div class="card-label">Group Messages</div>
                    </div>
                </div>
                <i class="fas fa-comment-dots card-watermark"></i>
            </div>
            <?php else: ?>
            <div class="card card-green">
                <div class="card-inner">
                    <div class="etiquette"><i class="fas fa-envelope"></i></div>
                    <div class="card-body">
                        <div class="card-num"><?php echo (int)$total_messages_received; ?></div>
                        <div class="card-label">Messages Received</div>
                    </div>
                </div>
                <i class="fas fa-envelope-open card-watermark"></i>
            </div>
            
            <!-- Total Instructors Card (Student only) -->
            <div class="card card-purple">
                <div class="card-inner">
                    <div class="etiquette"><i class="fas fa-chalkboard-teacher"></i></div>
                    <div class="card-body">
                        <div class="card-num"><?php echo (int)$instructor_count; ?></div>
                        <div class="card-label">Total Instructors</div>
                    </div>
                </div>
                <i class="fas fa-chalkboard-teacher card-watermark"></i>
            </div>
            <?php endif; ?>
            
            <!-- Announcements Card -->
            <div class="card card-orange">
                <div class="card-inner">
                    <div class="etiquette"><i class="fas fa-bullhorn"></i></div>
                    <div class="card-body">
                        <div class="card-num"><?php echo (int)$announcement_count; ?></div>
                        <div class="card-label"><?php echo $role === 'student' ? 'Announcements' : 'My Announcements'; ?></div>
                    </div>
                </div>
                <i class="fas fa-bullhorn card-watermark"></i>
            </div>
            
            <!-- Course Folders (Lecturer only) -->
            <?php if($role === 'lecturer'): ?>
            <div class="card card-blue">
                <div class="card-inner">
                    <div class="etiquette"><i class="fas fa-folder"></i></div>
                    <div class="card-body">
                        <div class="card-num"><?php echo count($folders); ?></div>
                        <div class="card-label">Course Folders</div>
                    </div>
                </div>
                <i class="fas fa-folder-open card-watermark"></i>
            </div>
            <?php endif; ?>
        </div>
        <?php if($role === 'lecturer'): ?>
        <!-- ===== LECTURER: FOLDER MANAGEMENT STRIP ===== -->
        <div class="folder-strip" id="courseFolders">
            <div class="folder-strip-header">
                <h3><i class="fas fa-folder-open"></i> Course Folders</h3>
                <button class="btn-create-folder" id="openCreateFolder" type="button">
                    <i class="fas fa-folder-plus"></i> Create Folder
                </button>
            </div>
            <?php if($folderSuccess): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($folderSuccess); ?></div>
            <?php endif; ?>
            <?php if(empty($folders)): ?>
                <div class="folder-empty">
                    <i class="fas fa-folder-open"></i>
                    <p>No folders yet. Create a folder to organise your lectures by course.</p>
                </div>
            <?php else: ?>
                <div class="folder-grid" style="cursor: pointer;">
                    <?php foreach($folders as $folder): ?>
                        <?php
                        // Count lectures in this folder
                        $s = $conn->prepare("SELECT COUNT(*) as c FROM lectures WHERE folder_id=? AND lecturer_id=?");
                        $s->bind_param("ii", $folder['id'], $uid);
                        $s->execute();
                        $fcount = $s->get_result()->fetch_assoc()['c'] ?? 0;
                        $s->close();
                        ?>
                        <div class="folder-card" data-id="<?php echo $folder['id']; ?>" data-folder-id="<?php echo $folder['id']; ?>" data-name="<?php echo htmlspecialchars($folder['name'], ENT_QUOTES); ?>" data-folder-name="<?php echo htmlspecialchars($folder['name'], ENT_QUOTES); ?>">
                            <div class="folder-icon-wrap">
                                <i class="fas fa-folder"></i>
                            </div>
                            <div class="folder-info">
                                <div class="folder-name"><?php echo htmlspecialchars($folder['name']); ?></div>
                                <div class="folder-meta">
                                    <span><i class="fas fa-file-alt"></i> <?php echo $fcount; ?> lecture<?php echo $fcount!=1?'s':''; ?></span>
                                    <span><i class="fas fa-calendar-alt"></i> <?php echo fmt_date($folder['created_at']); ?></span>
                                </div>
                            </div>
                            <div class="folder-actions">
                                <button class="folder-btn btn-view-folder" 
                                        data-id="<?php echo $folder['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($folder['name'], ENT_QUOTES); ?>"
                                        title="View lectures in folder">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <button class="folder-btn btn-rename-folder"
                                        data-id="<?php echo $folder['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($folder['name'], ENT_QUOTES); ?>"
                                        title="Rename folder">
                                    <i class="fas fa-pen"></i>
                                </button>
                                <button class="folder-btn btn-delete-folder danger"
                                        data-id="<?php echo $folder['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($folder['name'], ENT_QUOTES); ?>"
                                        title="Delete folder">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <!-- ===== LECTURER: UPLOAD / EDIT FORM ===== -->
        <div class="section-box" id="uploadLecture">
            <h3 class="section-title">
                <i class="fas fa-<?php echo isset($editLecture) && $editLecture ? 'edit' : 'upload'; ?>"></i>
                <?php echo isset($editLecture) && $editLecture ? "Edit Lecture" : "Upload New Lecture"; ?>
            </h3>
            <?php if($uploadSuccess): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($uploadSuccess); ?></div>
            <?php endif; ?>
            <?php if(isset($formError)): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($formError); ?></div>
            <?php endif; ?>
            <form method="POST" enctype="multipart/form-data" class="form-grid">
                <?php if(isset($editLecture) && $editLecture): ?>
                    <input type="hidden" name="lecture_id" value="<?php echo (int)$editLecture['id']; ?>">
                <?php endif; ?>
                <div class="form-row">
                    <label><i class="fas fa-heading"></i> Title</label>
                    <input type="text" name="title" placeholder="Enter lecture title"
                           value="<?php echo isset($editLecture) && $editLecture ? htmlspecialchars($editLecture['title']) : ''; ?>"
                           required>
                </div>
                <div class="form-row">
                    <label><i class="fas fa-align-left"></i> Description</label>
                    <input type="text" name="description" placeholder="Brief description of this lecture"
                           value="<?php echo isset($editLecture) && $editLecture ? htmlspecialchars($editLecture['description']) : ''; ?>"
                           required>
                </div>
                <div class="form-row">
                    <label><i class="fas fa-folder"></i> Folder</label>
                    <select name="folder_id" class="form-select">
                        <option value="">— No Folder (Standalone) —</option>
                        <?php foreach($folders as $f): ?>
                            <option value="<?php echo $f['id']; ?>"
                                <?php
                                if (isset($editLecture) && $editLecture && (int)$editLecture['folder_id'] === (int)$f['id']) echo 'selected';
                                ?>>
                                <?php echo htmlspecialchars($f['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label><i class="fas fa-file-upload"></i> File</label>
                    <div class="file-ui">
                        <input type="file" id="lecture_file" name="lecture_file"
                               <?php echo isset($editLecture) && $editLecture ? '' : 'required'; ?> hidden
                               accept=".pdf,.doc,.docx,.ppt,.pptx">
                        <label for="lecture_file" class="file-btn">
                            <i class="fas fa-paperclip"></i> Choose File
                        </label>
                        <span class="file-name" id="fileName">
                            <?php echo isset($editLecture) && $editLecture ? htmlspecialchars($editLecture['file']) : 'No file chosen'; ?>
                        </span>
                        <?php if(isset($editLecture) && $editLecture): ?>
                            <small class="hint"><i class="fas fa-info-circle"></i> Leave empty to keep current file.</small>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-row form-actions-row">
                    <label></label>
                    <div class="form-btn-group">
                        <?php if(isset($editLecture) && $editLecture): ?>
                            <button type="submit" name="update_lecture" class="btn-primary">
                                <i class="fas fa-save"></i> Update Lecture
                            </button>
                            <a class="btn-cancel" href="dashboard.php">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                        <?php else: ?>
                            <button type="submit" name="upload_lecture" class="btn-primary">
                                <i class="fas fa-cloud-upload-alt"></i> Upload Lecture
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
        <div class="section-gap"></div>
        <!-- ===== LECTURER: MANAGE LECTURES TABLE ===== -->
        <div class="section-box" id="manageLectures">
            <div class="section-header">
                <h3 class="section-title"><i class="fas fa-list-alt"></i> Manage Lectures</h3>
                <span class="section-count"><?php echo count($lectures); ?> total</span>
                
                <!-- SEARCH BAR -->
                <form class="search-bar search-bar-table" method="GET" action="dashboard.php">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" name="q" placeholder="Search lectures, folders..." 
                           value="<?php echo htmlspecialchars($searchQuery); ?>" autocomplete="off">
                    <?php if($searchQuery): ?>
                        <a href="dashboard.php" class="search-clear" title="Clear search"><i class="fas fa-times"></i></a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Lecture Title</th>
                            <th>Folder</th>
                            <th style="width:130px;">Date</th>
                            <th style="width:200px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    // Separate folders and standalone lectures
                    $folderRows = [];
                    $standaloneRows = [];
                    foreach($lectures as $lec) {
                        if ($lec['folder_id']) $folderRows[] = $lec;
                        else $standaloneRows[] = $lec;
                    }
                    // Build folder name map
                    $folderNameMap = [];
                    foreach($folders as $f) $folderNameMap[$f['id']] = $f['name'];
                    // Show folders first (as special rows)
                    foreach($folders as $folder):
                        $matchSearch = $searchQuery === '' || stripos($folder['name'], $searchQuery) !== false;
                        if(!$matchSearch) continue;
                        
                        $s = $conn->prepare("SELECT COUNT(*) as c FROM lectures WHERE folder_id=? AND lecturer_id=?");
                        $s->bind_param("ii", $folder['id'], $uid);
                        $s->execute();
                        $fc = $s->get_result()->fetch_assoc()['c'] ?? 0;
                        $s->close();
                    ?>
                        <tr class="folder-row" data-id="<?php echo $folder['id']; ?>" data-folder-id="<?php echo $folder['id']; ?>" data-name="<?php echo htmlspecialchars($folder['name'], ENT_QUOTES); ?>" data-folder-name="<?php echo htmlspecialchars($folder['name'], ENT_QUOTES); ?>">
                            <td class="folder-row-title">
                                <span class="folder-row-icon"><i class="fas fa-folder"></i></span>
                                <span class="folder-row-name"><?php echo htmlspecialchars($folder['name']); ?></span>
                                <span class="folder-row-badge"><?php echo $fc; ?> lecture<?php echo $fc!=1?'s':''; ?></span>
                            </td>
                            <td><span class="tag-folder">Folder</span></td>
                            <td><?php echo fmt_date($folder['created_at']); ?></td>
                            <td class="actions">
                                <button class="btn-action btn-view btn-view-folder" 
                                        data-id="<?php echo $folder['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($folder['name'], ENT_QUOTES); ?>"
                                        title="View folder">
                                    <i class="fas fa-eye"></i> View
                                </button>
                                <button class="btn-action btn-rename btn-rename-folder"
                                        data-id="<?php echo $folder['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($folder['name'], ENT_QUOTES); ?>"
                                        title="Rename">
                                    <i class="fas fa-pen"></i>
                                </button>
                                <button class="btn-action btn-del btn-delete-folder danger"
                                        data-id="<?php echo $folder['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($folder['name'], ENT_QUOTES); ?>"
                                        title="Delete folder">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if(empty($lectures) && empty($folders) && $searchQuery === ''): ?>
                        <tr><td colspan="4" class="empty-row"><i class="fas fa-inbox"></i> No lectures uploaded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach($standaloneRows as $lec):
                            $matchSearch = $searchQuery === '' || stripos($lec['title'], $searchQuery) !== false;
                            if(!$matchSearch) continue;
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($lec['title']); ?></td>
                                <td><span class="tag-standalone">Standalone</span></td>
                                <td><?php echo fmt_date($lec['created_at']); ?></td>
                                <td class="actions">
                                    <a class="btn-action btn-edit" href="dashboard.php?edit=<?php echo (int)$lec['id']; ?>" title="Edit">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                    <button class="btn-action btn-del js-delete"
                                            data-id="<?php echo (int)$lec['id']; ?>"
                                            data-title="<?php echo htmlspecialchars($lec['title'], ENT_QUOTES); ?>"
                                            title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php else: /* STUDENT VIEW */ ?>
        <!-- ===== STUDENT: RECENT LECTURES + FOLDERS ===== -->
        <div class="section-box">
            <div class="section-header">
                <h3 class="section-title"><i class="fas fa-book-reader"></i> Recent Lectures &amp; Folders</h3>
                
                <!-- SEARCH BAR -->
                <form class="search-bar search-bar-table" method="GET" action="dashboard.php">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" name="q" placeholder="Search lectures, folders..." 
                           value="<?php echo htmlspecialchars($searchQuery); ?>" autocomplete="off">
                    <?php if($searchQuery): ?>
                        <a href="dashboard.php" class="search-clear" title="Clear search"><i class="fas fa-times"></i></a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Lecturer</th>
                            <th style="width:130px;">Date</th>
                            <th style="width:140px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php /* Folders always on top */ ?>
                    <?php 
                    $folderCount = 0;
                    foreach($studentFolders as $folder):
                        $matchSearch = $searchQuery === '' || stripos($folder['name'], $searchQuery) !== false;
                        if(!$matchSearch) continue;
                        $folderCount++;
                        // Check if there's a new lecture since last view
                        $lastViewed = $viewedFolders[$folder['id']] ?? null;
                        $hasNew = false;
                        if ($folder['latest_lecture_at']) {
                            if (!$lastViewed || strtotime($folder['latest_lecture_at']) > strtotime($lastViewed)) {
                                $hasNew = true;
                            }
                        }
                    ?>
                        <tr class="folder-row student-folder-row"
                            data-id="<?php echo $folder['id']; ?>"
                            data-folder-id="<?php echo $folder['id']; ?>"
                            data-folder-name="<?php echo htmlspecialchars($folder['name'], ENT_QUOTES); ?>"
                            style="cursor:pointer;">
                            <td class="folder-row-title">
                                <span class="folder-row-icon"><i class="fas fa-folder"></i></span>
                                <span class="folder-row-name"><?php echo htmlspecialchars($folder['name']); ?></span>
                                <span class="folder-row-badge"><?php echo $folder['lecture_count']; ?> lecture<?php echo $folder['lecture_count']!=1?'s':''; ?></span>
                                <?php if($hasNew): ?>
                                    <span class="new-dot" title="New lecture added!"></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($folder['lecturer_name']); ?></td>
                            <td><?php echo fmt_date($folder['created_at']); ?></td>
                            <td style="text-align:right;">
                                <button class="btn-download btn-open-folder"
                                        data-id="<?php echo $folder['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($folder['name'], ENT_QUOTES); ?>">
                                    <i class="fas fa-folder-open"></i> Open
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php 
                    // Count matched lectures for display
                    $matchedLectures = 0;
                    foreach($studentLectures as $row) {
                        if ($searchQuery === '' || stripos($row['title'], $searchQuery) !== false) {
                            $matchedLectures++;
                        }
                    }
                    ?>
                    
                    <?php if(empty($studentLectures) && empty($studentFolders) && $searchQuery === ''): ?>
                        <tr><td colspan="4" class="empty-row"><i class="fas fa-inbox"></i> No lectures available yet.</td></tr>
                    <?php elseif($searchQuery !== '' && $matchedLectures === 0 && count($studentFolders) === 0): ?>
                        <tr><td colspan="4" class="empty-row"><i class="fas fa-search"></i> No results found for "<?php echo htmlspecialchars($searchQuery); ?>".</td></tr>
                    <?php else: ?>
                        <?php foreach($studentLectures as $row):
                            $matchSearch = $searchQuery === '' || stripos($row['title'], $searchQuery) !== false;
                            if(!$matchSearch) continue;
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['title']); ?></td>
                                <td><?php echo htmlspecialchars($row['lecturer_name'] ?? ''); ?></td>
                                <td><?php echo fmt_date($row['created_at']); ?></td>
                                <td style="text-align:right;">
                                    <a class="btn-download"
                                       href="download.php?id=<?php echo (int)$row['id']; ?>"
                                       download>
                                        <i class="fas fa-download"></i> Download
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </main>
</div>
<!-- ===== TOAST NOTIFICATION ===== -->
<div class="toast-notification" id="toastNotification">
    <i class="fas fa-check-circle"></i>
    <span id="toastMessage"></span>
</div>
<!-- ===== MODALS ===== -->
<!-- Delete Lecture Modal -->
<div class="modal-overlay" id="deleteModal" aria-hidden="true">
    <div class="modal-card" role="dialog" aria-modal="true">
        <div class="modal-header">
            <h3 class="modal-title"><i class="fas fa-exclamation-triangle"></i> Confirm Delete</h3>
            <button class="modal-close" id="deleteLectureCloseBtn" type="button"><i class="fas fa-times"></i></button>
        </div>
        <p class="modal-text" id="deleteText">Are you sure you want to delete this lecture?</p>
        <div class="modal-actions">
            <button class="modal-btn cancel" type="button" id="deleteNoBtn">
                <i class="fas fa-times"></i> Cancel
            </button>
            <button class="modal-btn danger" type="button" id="deleteYesBtn">
                <i class="fas fa-trash"></i> Yes, Delete
            </button>
        </div>
    </div>
</div>
<!-- Delete Folder Modal -->
<div class="modal-overlay" id="deleteFolderModal" aria-hidden="true">
    <div class="modal-card" role="dialog" aria-modal="true">
        <div class="modal-header">
            <h3 class="modal-title"><i class="fas fa-exclamation-triangle"></i> Delete Folder</h3>
            <button class="modal-close" id="deleteFolderCloseBtn" type="button"><i class="fas fa-times"></i></button>
        </div>
        <p class="modal-text" id="deleteFolderText">Are you sure? Lectures inside will become standalone.</p>
        <div class="modal-actions">
            <button class="modal-btn cancel" type="button" id="deleteFolderNoBtn">
                <i class="fas fa-times"></i> Cancel
            </button>
            <button class="modal-btn danger" type="button" id="deleteFolderYesBtn">
                <i class="fas fa-trash"></i> Yes, Delete Folder
            </button>
        </div>
    </div>
</div>
<!-- Create Folder Modal -->
<div class="modal-overlay" id="createFolderModal" aria-hidden="true">
    <div class="modal-card" role="dialog" aria-modal="true">
        <div class="modal-header">
            <h3 class="modal-title"><i class="fas fa-folder-plus"></i> Create New Folder</h3>
            <button class="modal-close" id="createFolderCloseBtn" type="button"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" class="modal-form">
            <div class="modal-field">
                <label><i class="fas fa-folder"></i> Folder Name</label>
                <input type="text" name="folder_name" id="createFolderInput" placeholder="e.g. Introduction to Programming" required>
            </div>
            <div class="modal-actions">
                <button class="modal-btn cancel" type="button" id="createFolderCancelBtn">
                    <i class="fas fa-times"></i> Cancel
                </button>
                <button class="modal-btn primary" type="submit" name="create_folder">
                    <i class="fas fa-folder-plus"></i> Create Folder
                </button>
            </div>
        </form>
    </div>
</div>
<!-- Rename Folder Modal -->
<div class="modal-overlay" id="renameFolderModal" aria-hidden="true">
    <div class="modal-card" role="dialog" aria-modal="true">
        <div class="modal-header">
            <h3 class="modal-title"><i class="fas fa-pen"></i> Rename Folder</h3>
            <button class="modal-close" id="renameFolderCloseBtn" type="button"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" class="modal-form" id="renameFolderForm">
            <input type="hidden" name="folder_id" id="renameFolderIdInput">
            <div class="modal-field">
                <label><i class="fas fa-folder"></i> New Folder Name</label>
                <input type="text" name="folder_name" id="renameFolderInput" placeholder="Enter new name" required>
            </div>
            <div class="modal-actions" id="renameFolderActions">
                <button class="modal-btn cancel" type="button" id="renameFolderCancelBtn">
                    <i class="fas fa-times"></i> Cancel
                </button>
                <button class="modal-btn primary" type="button" id="renameFolderConfirmBtn">
                    <i class="fas fa-save"></i> Save Name
                </button>
            </div>
        </form>
    </div>
</div>
<!-- Lecturer: View Folder Lectures Modal -->
<div class="modal-overlay" id="viewFolderModal" aria-hidden="true">
    <div class="modal-card modal-wide" role="dialog" aria-modal="true">
        <div class="modal-header">
            <h3 class="modal-title"><i class="fas fa-folder-open"></i> <span id="viewFolderTitle">Folder</span></h3>
            <button class="modal-close" id="viewFolderCloseBtn" type="button"><i class="fas fa-times"></i></button>
        </div>
        <div id="viewFolderContent" class="modal-body">
            <div class="modal-loading"><i class="fas fa-spinner fa-spin"></i> Loading...</div>
        </div>
    </div>
</div>
<!-- Student: View Folder Lectures Modal -->
<div class="modal-overlay" id="studentFolderModal" aria-hidden="true">
    <div class="modal-card modal-wide" role="dialog" aria-modal="true">
        <div class="modal-header">
            <h3 class="modal-title"><i class="fas fa-folder-open"></i> <span id="studentFolderTitle">Folder</span></h3>
            <button class="modal-close" id="studentFolderCloseBtn" type="button"><i class="fas fa-times"></i></button>
        </div>
        <div id="studentFolderContent" class="modal-body">
            <div class="modal-loading"><i class="fas fa-spinner fa-spin"></i> Loading...</div>
        </div>
    </div>
</div>
<script>
document.addEventListener("DOMContentLoaded", () => {
    /* ===== MOBILE SIDEBAR TOGGLE ===== */
    const mobileToggle = document.getElementById("mobileToggle");
    const sidebar = document.getElementById("sidebar");
    const overlay = document.getElementById("sidebarOverlay");
    if (mobileToggle) {
        mobileToggle.addEventListener("click", () => {
            sidebar.classList.toggle("open");
            overlay.classList.toggle("show");
        });
    }
    if (overlay) {
        overlay.addEventListener("click", () => {
            sidebar.classList.remove("open");
            overlay.classList.remove("show");
        });
    }
    /* ===== INSTANT SEARCH - Filter table rows as user types ===== */
    const searchInput = document.querySelector('.search-bar-table input');
    const searchForm = document.querySelector('.search-bar-table');
    const tableBody = document.querySelector('.table-wrap tbody');
    
    // Prevent form submission on enter - allows instant filtering without page reload
    if (searchForm) {
        searchForm.addEventListener('submit', function(e) {
            e.preventDefault();
        });
    }
    
    if (searchInput && tableBody) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase().trim();
            const rows = tableBody.querySelectorAll('tr');
            let visibleCount = 0;
            
            rows.forEach(row => {
                // Skip empty row message
                if (row.classList.contains('empty-row')) return;
                
                // Get text from folder name or lecture title
                const folderName = row.querySelector('.folder-row-name');
                const titleCell = row.querySelector('td:first-child');
                
                let text = '';
                if (folderName) {
                    text = folderName.textContent.toLowerCase();
                } else if (titleCell) {
                    text = titleCell.textContent.toLowerCase();
                }
                
                if (text.includes(searchTerm) || searchTerm === '') {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });
            
            // Show/hide empty row based on results
            const emptyRow = tableBody.querySelector('.empty-row');
            if (emptyRow) {
                if (visibleCount === 0 && searchTerm !== '') {
                    // Show "no results" message
                    emptyRow.style.display = '';
                    emptyRow.innerHTML = '<td colspan="4" class="empty-row"><i class="fas fa-search"></i> No results found for "' + escHtml(searchTerm) + '".</td>';
                } else if (searchTerm === '') {
                    // Restore original empty message - show it
                    emptyRow.style.display = '';
                } else {
                    emptyRow.style.display = 'none';
                }
            }
        });
    }
    /* ===== SMOOTH SCROLL FOR ANCHOR LINKS ===== */
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const targetId = this.getAttribute('href');
            if (targetId === '#') return;
            const target = document.querySelector(targetId);
            if (target) {
                // Close mobile sidebar if open
                sidebar.classList.remove("open");
                overlay.classList.remove("show");
                
                const topbarHeight = 58;
                const targetPosition = target.getBoundingClientRect().top + window.pageYOffset - topbarHeight - 20;
                window.scrollTo({
                    top: targetPosition,
                    behavior: 'smooth'
                });
            }
        });
    });
    /* ===== THEME TOGGLE ===== */
    const themeBtn  = document.getElementById("themeToggle");
    const themeIcon = document.getElementById("themeIcon");
    const body      = document.body;
    function applyTheme(dark) {
        body.classList.toggle("dark-mode", dark);
        themeIcon.className = dark ? "fas fa-sun" : "fas fa-moon";
    }
    if (themeBtn) {
        themeBtn.addEventListener("click", () => {
            const isDark = !body.classList.contains("dark-mode");
            applyTheme(isDark);
            localStorage.setItem("theme", isDark ? "dark" : "light");
        });
        applyTheme(localStorage.getItem("theme") === "dark");
    }
    /* ===== TOAST NOTIFICATION ===== */
    function showToast(message) {
        const toast = document.getElementById('toastNotification');
        const toastMessage = document.getElementById('toastMessage');
        toastMessage.textContent = message;
        toast.classList.add('show');
        
        // Auto dismiss after 4 seconds
        setTimeout(() => {
            toast.classList.remove('show');
        }, 4000);
    }
    // Check for success messages on page load and show toast
    const successMessage = document.querySelector('.alert-success');
    if (successMessage) {
        const messageText = successMessage.textContent.trim();
        showToast(messageText);
        // Also hide the inline alert after showing toast
        setTimeout(() => {
            successMessage.style.display = 'none';
        }, 500);
    }
    /* ===== FILE INPUT DISPLAY ===== */
    const fileInput = document.getElementById("lecture_file");
    const fileName  = document.getElementById("fileName");
    if (fileInput && fileName) {
        fileInput.addEventListener("change", function () {
            fileName.textContent = this.files.length ? this.files[0].name : "No file chosen";
        });
    }
    /* ===== MODAL HELPERS ===== */
    function openModal(id) {
        const m = document.getElementById(id);
        if (m) { m.classList.add("show"); m.setAttribute("aria-hidden","false"); }
    }
    function closeModal(id) {
        const m = document.getElementById(id);
        if (m) { m.classList.remove("show"); m.setAttribute("aria-hidden","true"); }
    }
    // Close on overlay click
    document.querySelectorAll(".modal-overlay").forEach(m => {
        m.addEventListener("click", e => { if (e.target === m) m.classList.remove("show"); });
    });
    /* ===== DELETE LECTURE MODAL ===== */
    const deleteModal   = document.getElementById("deleteModal");
    const deleteText    = document.getElementById("deleteText");
    const deleteYesBtn  = document.getElementById("deleteYesBtn");
    document.getElementById("deleteNoBtn")?.addEventListener("click", () => closeModal("deleteModal"));
    document.getElementById("deleteLectureCloseBtn")?.addEventListener("click", () => closeModal("deleteModal"));
    document.addEventListener("click", e => {
        const btn = e.target.closest(".js-delete");
        if (!btn) return;
        const id    = btn.getAttribute("data-id");
        const title = btn.getAttribute("data-title") || "this lecture";
        deleteText.textContent = `Are you sure you want to delete "${title}"?`;
        deleteYesBtn.onclick = function() { 
            showToast('Deleting lecture...');
            window.location.href = `dashboard.php?delete=${id}`; 
        };
        openModal("deleteModal");
    });
    /* ===== CREATE FOLDER MODAL ===== */
    document.getElementById("openCreateFolder")?.addEventListener("click", () => {
        document.getElementById("createFolderInput").value = "";
        openModal("createFolderModal");
    });
    document.getElementById("createFolderCloseBtn")?.addEventListener("click", () => closeModal("createFolderModal"));
    document.getElementById("createFolderCancelBtn")?.addEventListener("click", () => closeModal("createFolderModal"));
    /* ===== RENAME FOLDER MODAL ===== */
    document.addEventListener("click", e => {
        const btn = e.target.closest(".btn-rename-folder");
        if (!btn) return;
        document.getElementById("renameFolderIdInput").value = btn.getAttribute("data-id");
        document.getElementById("renameFolderInput").value   = btn.getAttribute("data-name");
        openModal("renameFolderModal");
    });
    document.getElementById("renameFolderCloseBtn")?.addEventListener("click", () => closeModal("renameFolderModal"));
    document.getElementById("renameFolderCancelBtn")?.addEventListener("click", () => closeModal("renameFolderModal"));
    
    // Rename folder confirmation - submit the form
    document.getElementById("renameFolderConfirmBtn")?.addEventListener("click", () => {
        const folderId = document.getElementById("renameFolderIdInput").value;
        const folderName = document.getElementById("renameFolderInput").value;
        if (folderName.trim() !== '') {
            showToast('Renaming folder...');
            window.location.href = `dashboard.php?rename_folder=1&folder_id=${folderId}&folder_name=${encodeURIComponent(folderName)}`;
        }
    });
    /* ===== DELETE FOLDER MODAL ===== */
    const deleteFolderText   = document.getElementById("deleteFolderText");
    const deleteFolderYesBtn = document.getElementById("deleteFolderYesBtn");
    document.addEventListener("click", e => {
        const btn = e.target.closest(".btn-delete-folder");
        if (!btn) return;
        const id   = btn.getAttribute("data-id");
        const name = btn.getAttribute("data-name");
        deleteFolderText.textContent = `Delete folder "${name}"? Lectures inside will become standalone.`;
        deleteFolderYesBtn.onclick = function() { 
            showToast('Deleting folder...');
            window.location.href = `dashboard.php?delete_folder=${id}`; 
        };
        openModal("deleteFolderModal");
    });
    document.getElementById("deleteFolderCloseBtn")?.addEventListener("click", () => closeModal("deleteFolderModal"));
    document.getElementById("deleteFolderNoBtn")?.addEventListener("click", () => closeModal("deleteFolderModal"));
    /* ===== VIEW FOLDER MODAL (Lecturer) ===== */
    document.addEventListener("click", e => {
        const viewBtn = e.target.closest(".btn-view-folder");
        const rowClick = e.target.closest(".folder-row:not(.student-folder-row), .folder-card");
        
        // Handle View button click
        if (viewBtn) {
            const id = viewBtn.getAttribute("data-id");
            const name = viewBtn.getAttribute("data-name");
            document.getElementById("viewFolderTitle").textContent = name;
            document.getElementById("viewFolderContent").innerHTML = '<div class="modal-loading"><i class="fas fa-spinner fa-spin"></i> Loading...</div>';
            openModal("viewFolderModal");
            fetch(`dashboard.php?ajax_folder=1&folder_id=${id}`)
                .then(r => r.json())
                .then(lectures => {
                    if (!lectures.length) {
                        document.getElementById("viewFolderContent").innerHTML = '<p class="modal-empty"><i class="fas fa-inbox"></i> No lectures in this folder yet.</p>';
                        return;
                    }
                    let html = '<div class="table-wrap"><table><thead><tr><th>Title</th><th>Date</th><th>Actions</th></tr></thead><tbody>';
                    lectures.forEach(l => {
                        html += `<tr>
                            <td>${escHtml(l.title)}</td>
                            <td>${l.created_at ? l.created_at.substring(0,10) : ''}</td>
                            <td class="actions">
                                <a class="btn-action btn-edit" href="dashboard.php?edit=${l.id}"><i class="fas fa-edit"></i> Edit</a>
                                <button class="btn-action btn-del js-delete" data-id="${l.id}" data-title="${escHtml(l.title)}"><i class="fas fa-trash"></i></button>
                            </td>
                        </tr>`;
                    });
                    html += '</tbody></table></div>';
                    document.getElementById("viewFolderContent").innerHTML = html;
                })
                .catch(() => {
                    document.getElementById("viewFolderContent").innerHTML = '<p class="modal-empty">Failed to load lectures.</p>';
                });
            return;
        }
        
        // Handle row click (but not if clicking on rename or delete buttons)
        if (rowClick && !e.target.closest(".btn-rename-folder, .btn-delete-folder")) {
            const id   = rowClick.getAttribute("data-id") || rowClick.getAttribute("data-folder-id");
            const name = rowClick.getAttribute("data-name") || rowClick.getAttribute("data-folder-name");
            document.getElementById("viewFolderTitle").textContent = name;
            document.getElementById("viewFolderContent").innerHTML = '<div class="modal-loading"><i class="fas fa-spinner fa-spin"></i> Loading...</div>';
            openModal("viewFolderModal");
            fetch(`dashboard.php?ajax_folder=1&folder_id=${id}`)
                .then(r => r.json())
                .then(lectures => {
                    if (!lectures.length) {
                        document.getElementById("viewFolderContent").innerHTML = '<p class="modal-empty"><i class="fas fa-inbox"></i> No lectures in this folder yet.</p>';
                        return;
                    }
                    let html = '<div class="table-wrap"><table><thead><tr><th>Title</th><th>Date</th><th>Actions</th></tr></thead><tbody>';
                    lectures.forEach(l => {
                        html += `<tr>
                            <td>${escHtml(l.title)}</td>
                            <td>${l.created_at ? l.created_at.substring(0,10) : ''}</td>
                            <td class="actions">
                                <a class="btn-action btn-edit" href="dashboard.php?edit=${l.id}"><i class="fas fa-edit"></i> Edit</a>
                                <button class="btn-action btn-del js-delete" data-id="${l.id}" data-title="${escHtml(l.title)}"><i class="fas fa-trash"></i></button>
                            </td>
                        </tr>`;
                    });
                    html += '</tbody></table></div>';
                    document.getElementById("viewFolderContent").innerHTML = html;
                })
                .catch(() => {
                    document.getElementById("viewFolderContent").innerHTML = '<p class="modal-empty">Failed to load lectures.</p>';
                });
        }
    });
    document.getElementById("viewFolderCloseBtn")?.addEventListener("click", () => closeModal("viewFolderModal"));
    /* ===== STUDENT: OPEN FOLDER MODAL ===== */
    document.addEventListener("click", e => {
        const btn = e.target.closest(".btn-open-folder, .student-folder-row");
        if (!btn) return;
        // Avoid double-trigger if clicking the button inside the row
        if (btn.classList.contains("student-folder-row") && e.target.closest(".btn-open-folder")) return;
        const id   = btn.getAttribute("data-id") || btn.closest("[data-folder-id]")?.getAttribute("data-folder-id");
        const name = btn.getAttribute("data-name") || btn.closest("[data-folder-name]")?.getAttribute("data-folder-name");
        if (!id) return;
        document.getElementById("studentFolderTitle").textContent = name || "Folder";
        document.getElementById("studentFolderContent").innerHTML = '<div class="modal-loading"><i class="fas fa-spinner fa-spin"></i> Loading...</div>';
        openModal("studentFolderModal");
        fetch(`dashboard.php?ajax_folder=1&folder_id=${id}`)
            .then(r => r.json())
            .then(lectures => {
                if (!lectures.length) {
                    document.getElementById("studentFolderContent").innerHTML = '<p class="modal-empty"><i class="fas fa-inbox"></i> No lectures in this folder yet.</p>';
                    return;
                }
                let html = '<div class="table-wrap"><table><thead><tr><th>Title</th><th>Lecturer</th><th>Date</th><th></th></tr></thead><tbody>';
                lectures.forEach(l => {
                    html += `<tr>
                        <td>${escHtml(l.title)}</td>
                        <td>${escHtml(l.lecturer_name || '')}</td>
                        <td>${l.created_at ? l.created_at.substring(0,10) : ''}</td>
                        <td style="text-align:right;">
                            <a class="btn-download" href="download.php?id=${encodeURIComponent(l.id)}" download>
                                <i class="fas fa-download"></i> Download
                            </a>
                        </td>
                    </tr>`;
                });
                html += '</tbody></table></div>';
                document.getElementById("studentFolderContent").innerHTML = html;
                // Mark folder as viewed
                const fd = new FormData();
                fd.append("mark_folder_viewed", "1");
                fd.append("folder_id", id);
                fetch("dashboard.php", { method: "POST", body: fd });
                // Remove green dot from this folder row
                const row = document.querySelector(`.student-folder-row[data-folder-id="${id}"]`);
                if (row) {
                    const dot = row.querySelector(".new-dot");
                    if (dot) dot.remove();
                }
            })
            .catch(() => {
                document.getElementById("studentFolderContent").innerHTML = '<p class="modal-empty">Failed to load lectures.</p>';
            });
    });
    document.getElementById("studentFolderCloseBtn")?.addEventListener("click", () => closeModal("studentFolderModal"));
    /* ===== HELPER: Escape HTML ===== */
    function escHtml(str) {
        const d = document.createElement("div");
        d.appendChild(document.createTextNode(str || ""));
        return d.innerHTML;
    }
    /* ===== REAL-TIME AUTO-REFRESH ===== */
    let lastLectureCount = 0;
    let lastFolderCount = 0;
    let lastLectureUpdate = '';
    let lastFolderUpdate = '';
    let refreshInterval;
    
    // Store initial counts on page load
    function initRealTimeUpdates() {
        fetch('dashboard.php?ajax_check_updates=1')
            .then(r => r.json())
            .then(data => {
                lastLectureCount = data.lecture_count || 0;
                lastFolderCount = data.folder_count || 0;
                lastLectureUpdate = data.lecture_last_update || '';
                lastFolderUpdate = data.folder_last_update || '';
            })
            .catch(() => {});
    }
    
    function checkForUpdates() {
        fetch('dashboard.php?ajax_check_updates=1')
            .then(r => r.json())
            .then(data => {
                const currentLectureCount = data.lecture_count || 0;
                const currentFolderCount = data.folder_count || 0;
                const currentLectureUpdate = data.lecture_last_update || '';
                const currentFolderUpdate = data.folder_last_update || '';
                
                // Check if counts changed or if there are new updates
                if (currentLectureCount !== lastLectureCount || 
                    currentFolderCount !== lastFolderCount ||
                    currentLectureUpdate !== lastLectureUpdate ||
                    currentFolderUpdate !== lastFolderUpdate) {
                    
                    lastLectureCount = currentLectureCount;
                    lastFolderCount = currentFolderCount;
                    lastLectureUpdate = currentLectureUpdate;
                    lastFolderUpdate = currentFolderUpdate;
                    
                    // Show toast notification
                    showToast('New content available! Refreshing...');
                    
                    // Reload page after short delay
                    setTimeout(() => {
                        window.location.reload();
                    }, 2000);
                }
            })
            .catch(() => {});
    }
    
    // Initialize and start polling
    initRealTimeUpdates();
    setTimeout(() => {
        refreshInterval = setInterval(checkForUpdates, 15000); // Check every 15 seconds
    }, 10000);
});
</script>
</body>
</html>
