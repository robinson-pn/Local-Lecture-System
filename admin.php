<?php
/* ==========================================================
   ADMIN.PHP  –  Full-featured Admin Dashboard
   - SPA-style tab navigation (no scroll-to-section)
   - Dashboard summary with pagination (5 per section)
   - Reported Messages panel
   - Light / Dark mode toggle
   - Red-hover logout button
   - Card backgrounds matching user dashboard
   - Admin Activity Logging System
========================================================== */

include("includes/auth_check.php");
include("config/db.php");

/* ===================== SECURITY CHECK ===================== */
if($_SESSION['role'] !== 'admin'){
    header("Location: dashboard.php");
    exit();
}

/* ===================== CREATE ADMIN LOGS TABLE IF NOT EXISTS ===================== */
$conn->query("CREATE TABLE IF NOT EXISTS admin_activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    admin_name VARCHAR(255) NOT NULL,
    action_type VARCHAR(50) NOT NULL,
    target_type VARCHAR(50) NOT NULL,
    target_id INT,
    target_name VARCHAR(255),
    description TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created_at (created_at),
    INDEX idx_admin_id (admin_id),
    INDEX idx_action_type (action_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/* ===================== ADMIN ACTIVITY LOG FUNCTION ===================== */
function logAdminActivity($conn, $admin_id, $admin_name, $action_type, $target_type, $target_id = null, $target_name = null, $description = null) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $stmt = $conn->prepare("INSERT INTO admin_activity_logs (admin_id, admin_name, action_type, target_type, target_id, target_name, description, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssisss", $admin_id, $admin_name, $action_type, $target_type, $target_id, $target_name, $description, $ip);
    $stmt->execute();
    $stmt->close();
}

/* ===================== COUNTS (CARDS) ===================== */
$total_users         = $conn->query("SELECT COUNT(*) as c FROM users")->fetch_assoc()['c'] ?? 0;
$total_lectures      = $conn->query("SELECT COUNT(*) as c FROM lectures")->fetch_assoc()['c'] ?? 0;
$total_messages      = $conn->query("SELECT COUNT(*) as c FROM room_messages")->fetch_assoc()['c'] ?? 0;
$total_announcements = $conn->query("SELECT COUNT(*) as c FROM announcements")->fetch_assoc()['c'] ?? 0;

/* ===================== HANDLE USER STATUS (BLOCK/UNBLOCK) ===================== */
if(isset($_GET['toggle_user'])){
    $uid = (int)$_GET['toggle_user'];
    if($uid !== (int)$_SESSION['user_id']){
        // Get user info before changing status
        $stmt = $conn->prepare("SELECT name, status FROM users WHERE id=?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $user_info = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        $new_status = ($user_info['status'] === 'active') ? 'blocked' : 'active';
        $action_desc = "Changed user status from '{$user_info['status']}' to '$new_status'";
        
        $stmt = $conn->prepare("UPDATE users SET status=IF(status='active','blocked','active') WHERE id=?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $stmt->close();
        
        // Log the action
        logAdminActivity($conn, (int)$_SESSION['user_id'], $_SESSION['name'], 'toggle_user', 'user', $uid, $user_info['name'] ?? 'Unknown', $action_desc);
    }
    $tab = $_GET['tab'] ?? 'users';
    header("Location: admin.php?tab=$tab");
    exit();
}

/* ===================== HANDLE USER DELETE ===================== */
if(isset($_GET['delete_user'])){
    $uid = (int)$_GET['delete_user'];
    if($uid !== (int)$_SESSION['user_id']){
        // Get user info before deleting
        $stmt = $conn->prepare("SELECT name, email, role FROM users WHERE id=?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $user_info = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        $stmt = $conn->prepare("DELETE FROM users WHERE id=?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $stmt->close();
        
        // Log the action
        logAdminActivity($conn, (int)$_SESSION['user_id'], $_SESSION['name'], 'delete_user', 'user', $uid, $user_info['name'] ?? 'Unknown', "Deleted user: {$user_info['name']} ({$user_info['email']}) - Role: {$user_info['role']}");
    }
    $tab = $_GET['tab'] ?? 'users';
    header("Location: admin.php?tab=$tab");
    exit();
}

/* ===================== HANDLE LECTURE DELETE ===================== */
if(isset($_GET['delete_lecture'])){
    $lid = (int)$_GET['delete_lecture'];
    $stmt = $conn->prepare("SELECT file, title, lecturer_id FROM lectures WHERE id=?");
    $stmt->bind_param("i", $lid);
    $stmt->execute();
    $lec = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if($lec){
        $path = "uploads/".$lec['file'];
        
        // Get lecturer name
        $stmt = $conn->prepare("SELECT name FROM users WHERE id=?");
        $stmt->bind_param("i", $lec['lecturer_id']);
        $stmt->execute();
        $lecturer = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        $stmt = $conn->prepare("DELETE FROM lectures WHERE id=?");
        $stmt->bind_param("i", $lid);
        $stmt->execute();
        $stmt->close();
        if(file_exists($path)) unlink($path);
        
        // Log the action
        logAdminActivity($conn, (int)$_SESSION['user_id'], $_SESSION['name'], 'delete_lecture', 'lecture', $lid, $lec['title'] ?? 'Unknown', "Deleted lecture: {$lec['title']} by {$lecturer['name']}");
    }
    $tab = $_GET['tab'] ?? 'lectures';
    header("Location: admin.php?tab=$tab");
    exit();
}

/* ===================== HANDLE REPORTED MESSAGE ACTION ===================== */
if(isset($_GET['resolve_report'])){
    $rid = (int)$_GET['resolve_report'];
    
    // Get report info before resolving
    $stmt = $conn->prepare("SELECT rrm.*, sender.name as sender_name FROM reported_room_messages rrm JOIN users sender ON sender.id = rrm.user_id WHERE rrm.id=?");
    $stmt->bind_param("i", $rid);
    $stmt->execute();
    $report_info = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    $stmt = $conn->prepare("UPDATE reported_room_messages SET status='resolved' WHERE id=?");
    $stmt->bind_param("i", $rid);
    $stmt->execute();
    $stmt->close();
    
    // Log the action
    logAdminActivity($conn, (int)$_SESSION['user_id'], $_SESSION['name'], 'resolve_report', 'report', $rid, $report_info['sender_name'] ?? 'Unknown', "Resolved report - Reason: {$report_info['reason']}");

    header("Location: admin.php?tab=reported");
    exit();
}

if(isset($_GET['dismiss_report'])){
    $rid = (int)$_GET['dismiss_report'];
    
    // Get report info before dismissing
    $stmt = $conn->prepare("SELECT rrm.*, sender.name as sender_name FROM reported_room_messages rrm JOIN users sender ON sender.id = rrm.user_id WHERE rrm.id=?");
    $stmt->bind_param("i", $rid);
    $stmt->execute();
    $report_info = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    $stmt = $conn->prepare("UPDATE reported_room_messages SET status='dismissed' WHERE id=?");
    $stmt->bind_param("i", $rid);
    $stmt->execute();
    $stmt->close();
    
    // Log the action
    logAdminActivity($conn, (int)$_SESSION['user_id'], $_SESSION['name'], 'dismiss_report', 'report', $rid, $report_info['sender_name'] ?? 'Unknown', "Dismissed report - Reason: {$report_info['reason']}");

    header("Location: admin.php?tab=reported");
    exit();
}

/* ===================== HANDLE ANNOUNCEMENT DELETE (Admin) ===================== */
if(isset($_GET['delete_announcement'])){
    $aid = (int)$_GET['delete_announcement'];
    
    // Get announcement info before deleting
    $stmt = $conn->prepare("SELECT a.*, u.name as lecturer_name FROM announcements a JOIN users u ON u.id = a.lecturer_id WHERE a.id=?");
    $stmt->bind_param("i", $aid);
    $stmt->execute();
    $announce_info = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    $stmt = $conn->prepare("DELETE FROM announcements WHERE id=?");
    $stmt->bind_param("i", $aid);
    $stmt->execute();
    $stmt->close();
    
    // Log the action
    logAdminActivity($conn, (int)$_SESSION['user_id'], $_SESSION['name'], 'delete_announcement', 'announcement', $aid, $announce_info['title'] ?? 'Unknown', "Deleted announcement: {$announce_info['title']} by {$announce_info['lecturer_name']}");

    header("Location: admin.php?tab=announcements");
    exit();
}

/* ===================== FETCH ALL DATA ===================== */
$users = [];
$res = $conn->query("SELECT id,name,email,role,status,created_at FROM users ORDER BY created_at DESC");
if($res) $users = $res->fetch_all(MYSQLI_ASSOC);

$lectures = [];
$res2 = $conn->query("
    SELECT l.id,l.title,l.description,l.file,l.created_at,
           u.name AS lecturer_name,u.email AS lecturer_email
    FROM lectures l JOIN users u ON u.id=l.lecturer_id
    ORDER BY l.created_at DESC
");
if($res2) $lectures = $res2->fetch_all(MYSQLI_ASSOC);

$announcements = [];
$res3 = $conn->query("
    SELECT a.id,a.title,a.content,a.created_at,u.name AS lecturer_name
    FROM announcements a JOIN users u ON u.id=a.lecturer_id
    ORDER BY a.created_at DESC
");
if($res3) $announcements = $res3->fetch_all(MYSQLI_ASSOC);

/* Admin Activity Log – proper activity tracking */
$syslog = [];
$res4 = $conn->query("
    SELECT id, admin_name, action_type, target_type, target_id, target_name, description, ip_address, created_at
    FROM admin_activity_logs
    ORDER BY created_at DESC
    LIMIT 100
");
if($res4) $syslog = $res4->fetch_all(MYSQLI_ASSOC);


/* ===================== Reported room messages ===================== */
$reported = [];
$tbl_check2 = $conn->query("SHOW TABLES LIKE 'reported_room_messages'");
if($tbl_check2 && $tbl_check2->num_rows > 0){

    $res5 = $conn->query("
        SELECT rrm.id, rrm.reason, rrm.status, rrm.created_at,
               reporter.id AS reporter_id,
               reporter.name AS reporter_name, reporter.role AS reporter_role,
               sender.id AS reported_user_id,
               sender.name AS reported_name, sender.role AS reported_role,
               rm.message AS message_content
        FROM reported_room_messages rrm
        JOIN room_messages rm ON rm.id = rrm.message_id
        JOIN users reporter ON reporter.id = rrm.reporter_id
        JOIN users sender ON sender.id = rm.sender_id
        ORDER BY rrm.created_at DESC
    ");

    if($res5) $reported = $res5->fetch_all(MYSQLI_ASSOC);
}

/* Helper */
function fmt_date($ts){ return date("M j, Y", strtotime($ts)); }

/* Active tab */
$active_tab = $_GET['tab'] ?? 'dashboard';
$allowed_tabs = ['dashboard','users','lectures','announcements','syslog','reported'];
if(!in_array($active_tab, $allowed_tabs)) $active_tab = 'dashboard';
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
<meta charset="UTF-8">
<title>Admin Dashboard – Lecture System</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/admin.css">
</head>

<body>

<!-- ===== TOP BAR ===== -->
<header class="topbar">
  <div class="topbar-left">
    <button class="mobile-toggle" id="mobileToggle" aria-label="Toggle sidebar">
      <i class="fas fa-bars"></i>
    </button>
    <span class="brand-name"><i class="fas fa-graduation-cap"></i> Local Lecture Sharing &amp; Communication System</span>
  </div>

  <div class="topbar-right">
    <!-- Theme toggle -->
    <button class="theme-btn" id="themeToggle" title="Toggle light/dark mode">
      <i class="fas fa-moon" id="themeIcon"></i>
    </button>
    <span class="admin-tag"><i class="fas fa-shield-halved"></i> ADMIN</span>
    <a href="logout.php" class="top-logout"><i class="fas fa-right-from-bracket"></i> Logout</a>
  </div>
</header>

<!-- ===== LAYOUT ===== -->
<div class="layout">

  <!-- SIDEBAR -->
  <aside class="sidebar" id="sidebar">
    <div class="side-title">Admin Panel</div>

    <a href="admin.php?tab=dashboard"
       class="side-link <?php echo $active_tab==='dashboard'?'active':''; ?>">
      <i class="fas fa-house"></i> Dashboard
    </a>
    <a href="admin.php?tab=users"
       class="side-link <?php echo $active_tab==='users'?'active':''; ?>">
      <i class="fa-solid fa-users"></i> Manage Users
    </a>
    <a href="admin.php?tab=lectures"
       class="side-link <?php echo $active_tab==='lectures'?'active':''; ?>">
      <i class="fa-solid fa-book"></i> Manage Lectures
    </a>
    <a href="admin.php?tab=announcements"
       class="side-link <?php echo $active_tab==='announcements'?'active':''; ?>">
      <i class="fa-solid fa-bullhorn"></i> Announcements
    </a>
    <a href="admin.php?tab=syslog"
       class="side-link <?php echo $active_tab==='syslog'?'active':''; ?>">
      <i class="fa-solid fa-scroll"></i> System Log
    </a>
    <a href="admin.php?tab=reported"
       class="side-link <?php echo $active_tab==='reported'?'active':''; ?>">
      <i class="fa-solid fa-flag"></i> Reported Messages
      <?php if(count($reported) > 0): ?>
        <?php $pending_count = count(array_filter($reported, fn($r)=>$r['status']==='pending')); ?>
        <?php if($pending_count > 0): ?>
          <span class="badge-count"><?php echo $pending_count; ?></span>
        <?php endif; ?>
      <?php endif; ?>
    </a>

    <div class="sidebar-footer">
      <a href="logout.php" class="side-logout">
        <i class="fas fa-right-from-bracket"></i> Logout
      </a>
    </div>
  </aside>

  <!-- OVERLAY for mobile -->
  <div class="sidebar-overlay" id="sidebarOverlay"></div>

  <!-- MAIN CONTENT -->
  <main class="main">

    <?php /* ============================================================
              TAB: DASHBOARD (Summary with pagination)
           ============================================================ */ ?>
    <?php if($active_tab === 'dashboard'): ?>

    <div class="page-header">
      <h2 class="welcome">Welcome back, <?php echo htmlspecialchars(strtoupper($_SESSION['name'])); ?> 👋</h2>
      <p class="welcome-sub">Here's what's happening in your system today.</p>
    </div>

    <!-- STAT CARDS -->
    <div class="cards">
      <div class="stat-card blue">
        <div class="stat-inner">
          <div class="stat-icon"><i class="fa-solid fa-users"></i></div>
          <div class="stat-body">
            <div class="stat-num"><?php echo $total_users; ?></div>
            <div class="stat-label">Total Users</div>
          </div>
        </div>
        <i class="fa-solid fa-users stat-watermark"></i>
      </div>

      <div class="stat-card red">
        <div class="stat-inner">
          <div class="stat-icon"><i class="fas fa-book-open"></i></div>
          <div class="stat-body">
            <div class="stat-num"><?php echo $total_lectures; ?></div>
            <div class="stat-label">Total Lectures</div>
          </div>
        </div>
        <i class="fa-solid fa-book-open stat-watermark"></i>
      </div>

      <div class="stat-card green">
        <div class="stat-inner">
          <div class="stat-icon"><i class="fas fa-envelope"></i></div>
          <div class="stat-body">
            <div class="stat-num"><?php echo $total_messages; ?></div>
            <div class="stat-label">Total Messages</div>
          </div>
        </div>
        <i class="fa-solid fa-envelope stat-watermark"></i>
      </div>

      <div class="stat-card orange">
        <div class="stat-inner">
          <div class="stat-icon"><i class="fa-solid fa-bullhorn"></i></div>
          <div class="stat-body">
            <div class="stat-num"><?php echo $total_announcements; ?></div>
            <div class="stat-label">Announcements</div>
          </div>
        </div>
        <i class="fa-solid fa-bullhorn stat-watermark"></i>
      </div>
    </div>

    <!-- DASHBOARD SUMMARY GRID -->
    <div class="summary-grid">

      <!-- User Management Summary -->
      <div class="summary-box" id="sum-users">
        <div class="summary-header">
          <h3><i class="fa-solid fa-users"></i> User Management</h3>
          <a href="admin.php?tab=users" class="view-all-btn">View All <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="table-wrap">
          <table class="summary-table" id="dashUsersTable">
            <thead>
              <tr><th>Name</th><th>Role</th><th>Status</th><th>Joined</th></tr>
            </thead>
            <tbody>
            <?php foreach(array_slice($users,0,5) as $u): ?>
              <tr>
                <td><?php echo htmlspecialchars($u['name']); ?></td>
                <td><span class="role-badge role-<?php echo $u['role']; ?>"><?php echo ucfirst($u['role']); ?></span></td>
                <td><span class="status <?php echo $u['status']==='active'?'ok':'bad'; ?>"><?php echo ucfirst($u['status']); ?></span></td>
                <td><?php echo fmt_date($u['created_at']); ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="pagination-bar">
          <span class="pag-info" id="usersPageInfo">Showing 1–<?php echo min(5,count($users)); ?> of <?php echo count($users); ?> entries</span>
          <div class="pag-btns">
            <button class="pag-btn" id="usersPrev" disabled onclick="paginate('users',-1)"><i class="fa-solid fa-chevron-left"></i> Prev</button>
            <button class="pag-btn" id="usersNext" <?php echo count($users)<=5?'disabled':''; ?> onclick="paginate('users',1)">Next <i class="fa-solid fa-chevron-right"></i></button>
          </div>
        </div>
      </div>

      <!-- Lecture Management Summary -->
      <div class="summary-box" id="sum-lectures">
        <div class="summary-header">
          <h3><i class="fa-solid fa-book"></i> Lecture Management</h3>
          <a href="admin.php?tab=lectures" class="view-all-btn">View All <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="table-wrap">
          <table class="summary-table" id="dashLecturesTable">
            <thead>
              <tr><th>Title</th><th>Lecturer</th><th>Date</th></tr>
            </thead>
            <tbody>
            <?php foreach(array_slice($lectures,0,5) as $l): ?>
              <tr>
                <td><?php echo htmlspecialchars($l['title']); ?></td>
                <td><?php echo htmlspecialchars($l['lecturer_name']); ?></td>
                <td><?php echo fmt_date($l['created_at']); ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="pagination-bar">
          <span class="pag-info" id="lecturesPageInfo">Showing 1–<?php echo min(5,count($lectures)); ?> of <?php echo count($lectures); ?> entries</span>
          <div class="pag-btns">
            <button class="pag-btn" id="lecturesPrev" disabled onclick="paginate('lectures',-1)"><i class="fa-solid fa-chevron-left"></i> Prev</button>
            <button class="pag-btn" id="lecturesNext" <?php echo count($lectures)<=5?'disabled':''; ?> onclick="paginate('lectures',1)">Next <i class="fa-solid fa-chevron-right"></i></button>
          </div>
        </div>
      </div>

      <!-- Recent Announcements Summary -->
      <div class="summary-box" id="sum-announcements">
        <div class="summary-header">
          <h3><i class="fa-solid fa-bullhorn"></i> Recent Announcements</h3>
          <a href="admin.php?tab=announcements" class="view-all-btn">View All <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="table-wrap">
          <table class="summary-table" id="dashAnnouncementsTable">
            <thead>
              <tr><th>Title</th><th>Posted By</th><th>Date</th></tr>
            </thead>
            <tbody>
            <?php foreach(array_slice($announcements,0,5) as $a): ?>
              <tr>
                <td><?php echo htmlspecialchars($a['title']); ?></td>
                <td><?php echo htmlspecialchars($a['lecturer_name']); ?></td>
                <td><?php echo fmt_date($a['created_at']); ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="pagination-bar">
          <span class="pag-info" id="announcementsPageInfo">Showing 1–<?php echo min(5,count($announcements)); ?> of <?php echo count($announcements); ?> entries</span>
          <div class="pag-btns">
            <button class="pag-btn" id="announcementsPrev" disabled onclick="paginate('announcements',-1)"><i class="fa-solid fa-chevron-left"></i> Prev</button>
            <button class="pag-btn" id="announcementsNext" <?php echo count($announcements)<=5?'disabled':''; ?> onclick="paginate('announcements',1)">Next <i class="fa-solid fa-chevron-right"></i></button>
          </div>
        </div>
      </div>

      <!-- System Log Summary -->
      <div class="summary-box" id="sum-syslog">
        <div class="summary-header">
          <h3><i class="fa-solid fa-clipboard-list"></i> Admin Activity Log</h3>
          <a href="admin.php?tab=syslog" class="view-all-btn">View All <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="table-wrap">
          <table class="summary-table" id="dashSyslogTable">
            <thead>
              <tr><th>Admin</th><th>Action</th><th>Target</th><th>Date</th></tr>
            </thead>
            <tbody>
            <?php foreach(array_slice($syslog,0,5) as $s): ?>
              <tr>
                <td><?php echo htmlspecialchars($s['admin_name']); ?></td>
                <td><?php echo htmlspecialchars(str_replace('_', ' ', $s['action_type'])); ?></td>
                <td><?php echo htmlspecialchars($s['target_name'] ?? '-'); ?></td>
                <td><?php echo fmt_date($s['created_at']); ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if(empty($syslog)): ?>
              <tr><td colspan="4" class="empty-row">No activity recorded yet.</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
        <div class="pagination-bar">
          <span class="pag-info" id="syslogPageInfo">Showing 1–<?php echo min(5,count($syslog)); ?> of <?php echo count($syslog); ?> entries</span>
          <div class="pag-btns">
            <button class="pag-btn" id="syslogPrev" disabled onclick="paginate('syslog',-1)"><i class="fa-solid fa-chevron-left"></i> Prev</button>
            <button class="pag-btn" id="syslogNext" <?php echo count($syslog)<=5?'disabled':''; ?> onclick="paginate('syslog',1)">Next <i class="fa-solid fa-chevron-right"></i></button>
          </div>
        </div>
      </div>

    </div><!-- /summary-grid -->

    <!-- Embed full data as JSON for JS pagination -->
    <script>
    const ALL_DATA = {
      users: <?php echo json_encode(array_map(fn($u)=>[
        htmlspecialchars($u['name']),
        '<span class="role-badge role-'.htmlspecialchars($u['role']).'">'.ucfirst(htmlspecialchars($u['role'])).'</span>',
        '<span class="status '.($u['status']==='active'?'ok':'bad').'">'.ucfirst(htmlspecialchars($u['status'])).'</span>',
        fmt_date($u['created_at'])
      ], $users)); ?>,
      lectures: <?php echo json_encode(array_map(fn($l)=>[
        htmlspecialchars($l['title']),
        htmlspecialchars($l['lecturer_name']),
        fmt_date($l['created_at'])
      ], $lectures)); ?>,
      announcements: <?php echo json_encode(array_map(fn($a)=>[
        htmlspecialchars($a['title']),
        htmlspecialchars($a['lecturer_name']),
        fmt_date($a['created_at'])
      ], $announcements)); ?>,
      syslog: <?php echo json_encode(array_map(fn($s)=>[
        htmlspecialchars($s['admin_name']),
        htmlspecialchars($s['action_type']),
        htmlspecialchars($s['target_name'] ?? '-'),
        fmt_date($s['created_at'])
      ], $syslog)); ?>
    };
    const PAGE_STATE = { users:0, lectures:0, announcements:0, syslog:0 };
    const PAGE_SIZE = 5;

    function paginate(key, dir){
      const data = ALL_DATA[key];
      const total = data.length;
      PAGE_STATE[key] = Math.max(0, Math.min(PAGE_STATE[key]+dir, Math.ceil(total/PAGE_SIZE)-1));
      const page = PAGE_STATE[key];
      const start = page * PAGE_SIZE;
      const end   = Math.min(start + PAGE_SIZE, total);

      const tableId = {
        users:'dashUsersTable', lectures:'dashLecturesTable',
        announcements:'dashAnnouncementsTable', syslog:'dashSyslogTable'
      }[key];
      const tbody = document.querySelector('#'+tableId+' tbody');
      tbody.innerHTML = data.slice(start,end).map(row=>
        '<tr>'+row.map(cell=>'<td>'+cell+'</td>').join('')+'</tr>'
      ).join('') || '<tr><td colspan="10" class="empty-row">No data.</td></tr>';

      document.getElementById(key+'PageInfo').textContent =
        'Showing '+(total===0?0:start+1)+'–'+end+' of '+total+' entries';
      document.getElementById(key+'Prev').disabled = page === 0;
      document.getElementById(key+'Next').disabled = end >= total;
    }
    </script>

    <?php /* ============================================================
              TAB: MANAGE USERS
           ============================================================ */ ?>
    <?php elseif($active_tab === 'users'): ?>

    <div class="page-header">
      <h2 class="page-title"><i class="fa-solid fa-users"></i> User Management</h2>
      <p class="page-sub">View, block/unblock, or delete system users.</p>
    </div>

    <div class="content-box">
      <div class="box-toolbar">
        <div class="box-toolbar-left">
          <span class="entry-count"><?php echo count($users); ?> total users</span>
        </div>
        <div class="box-toolbar-right">
          <div class="search-wrap">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" id="userSearch" placeholder="Search users…" autocomplete="off">
          </div>
        </div>
      </div>

      <div class="table-wrap">
        <table id="usersTable">
          <thead>
            <tr>
              <th>#</th>
              <th>Name &amp; Role</th>
              <th>Email</th>
              <th>Status</th>
              <th>Joined</th>
              <th style="width:200px;">Actions</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach($users as $i=>$u): ?>
            <tr data-user-id="<?php echo (int)$u['id']; ?>">
              <td data-label="#"><?php echo $i+1; ?></td>
              <td data-label="Name">
                <div class="user-cell">
                  <div class="user-avatar"><?php echo strtoupper(substr($u['name'],0,1)); ?></div>
                  <div>
                    <b><?php echo htmlspecialchars($u['name']); ?></b><br>
                    <span class="role-badge role-<?php echo $u['role']; ?>"><?php echo ucfirst($u['role']); ?></span>
                  </div>
                </div>
              </td>
              <td data-label="Email"><?php echo htmlspecialchars($u['email']); ?></td>
              <td data-label="Status">
                <span class="status <?php echo $u['status']==='active'?'ok':'bad'; ?>">
                  <i class="fa-solid <?php echo $u['status']==='active'?'fa-circle-check':'fa-circle-xmark'; ?>"></i>
                  <?php echo ucfirst($u['status']); ?>
                </span>
              </td>
              <td data-label="Joined"><?php echo fmt_date($u['created_at']); ?></td>
              <td class="actions">
                <a class="btn btn-sm <?php echo $u['status']==='active'?'btn-warn':'btn-success'; ?>"
                   href="admin.php?toggle_user=<?php echo (int)$u['id']; ?>&tab=users">
                   <i class="fa-solid <?php echo $u['status']==='active'?'fa-ban':'fa-circle-check'; ?>"></i>
                   <?php echo $u['status']==='active'?'Block':'Unblock'; ?>
                </a>
                <?php if($u['id'] != $_SESSION['user_id']): ?>
                <button class="btn btn-sm btn-danger js-del-user"
                        data-id="<?php echo (int)$u['id']; ?>"
                        data-name="<?php echo htmlspecialchars($u['name'],ENT_QUOTES); ?>">
                  <i class="fa-solid fa-trash"></i> Delete
                </button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if(empty($users)): ?>
            <tr><td colspan="6" class="empty-row">No users found.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Full pagination for users tab -->
      <div class="full-pagination" id="usersPagination">
        <span class="pag-info" id="usersFullInfo"></span>
        <div class="pag-btns">
          <button class="pag-btn" id="usersFullPrev" onclick="fullPaginate('users',-1)"><i class="fa-solid fa-chevron-left"></i> Prev</button>
          <div class="page-numbers" id="usersPageNums"></div>
          <button class="pag-btn" id="usersFullNext" onclick="fullPaginate('users',1)">Next <i class="fa-solid fa-chevron-right"></i></button>
        </div>
      </div>
    </div>

    <script>
    // Live search
    document.getElementById("userSearch").addEventListener("keyup",function(){
      const q=this.value.toLowerCase();
      document.querySelectorAll("#usersTable tbody tr").forEach(tr=>{
        tr.style.display=tr.innerText.toLowerCase().includes(q)?'':'none';
      });
    });
    </script>

    <?php /* ============================================================
              TAB: MANAGE LECTURES
           ============================================================ */ ?>
    <?php elseif($active_tab === 'lectures'): ?>

    <div class="page-header">
      <h2 class="page-title"><i class="fa-solid fa-book"></i> Lecture Management</h2>
      <p class="page-sub">View and manage all uploaded lectures.</p>
    </div>

    <div class="content-box">
      <div class="box-toolbar">
        <div class="box-toolbar-left">
          <span class="entry-count"><?php echo count($lectures); ?> total lectures</span>
        </div>
        <div class="box-toolbar-right">
          <div class="search-wrap">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" id="lectureSearch" placeholder="Search lectures…" autocomplete="off">
          </div>
        </div>
      </div>

      <div class="table-wrap">
        <table id="lecturesTable">
          <thead>
            <tr>
              <th>#</th>
              <th>Title</th>
              <th>Description</th>
              <th>Lecturer</th>
              <th>Date</th>
              <th style="width:120px;">Action</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach($lectures as $i=>$l): ?>
            <tr>
              <td data-label="#"><?php echo $i+1; ?></td>
              <td data-label="Title">
                <b><?php echo htmlspecialchars($l['title']); ?></b><br>
                <?php if($l['file']): ?>
                  <a class="file-link" href="uploads/<?php echo htmlspecialchars($l['file']); ?>" target="_blank">
                    <i class="fas fa-file-pdf"></i> View File
                  </a>
                <?php endif; ?>
              </td>
              <td data-label="Description"><?php echo htmlspecialchars(mb_strimwidth($l['description'],0,80,'…')); ?></td>
              <td data-label="Lecturer">
                <?php echo htmlspecialchars($l['lecturer_name']); ?><br>
                <small><?php echo htmlspecialchars($l['lecturer_email']); ?></small>
              </td>
              <td data-label="Date"><?php echo fmt_date($l['created_at']); ?></td>
              <td class="actions">
                <button class="btn btn-sm btn-danger js-del-lecture"
                        data-id="<?php echo (int)$l['id']; ?>"
                        data-title="<?php echo htmlspecialchars($l['title'],ENT_QUOTES); ?>">
                  <i class="fa-solid fa-trash"></i> Delete
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if(empty($lectures)): ?>
            <tr><td colspan="6" class="empty-row">No lectures uploaded yet.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <script>
    document.getElementById("lectureSearch").addEventListener("keyup",function(){
      const q=this.value.toLowerCase();
      document.querySelectorAll("#lecturesTable tbody tr").forEach(tr=>{
        tr.style.display=tr.innerText.toLowerCase().includes(q)?'':'none';
      });
    });
    </script>

    <?php /* ============================================================
              TAB: ANNOUNCEMENTS
           ============================================================ */ ?>
    <?php elseif($active_tab === 'announcements'): ?>

    <div class="page-header">
      <h2 class="page-title"><i class="fa-solid fa-bullhorn"></i> Announcements</h2>
      <p class="page-sub">All announcements posted by lecturers. Admin can delete any announcement.</p>
    </div>

    <div class="content-box">
      <div class="box-toolbar">
        <div class="box-toolbar-left">
          <span class="entry-count"><?php echo count($announcements); ?> total announcements</span>
        </div>
        <div class="box-toolbar-right">
          <div class="search-wrap">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" id="annSearch" placeholder="Search announcements..." autocomplete="off">
          </div>
        </div>
      </div>

      <div class="table-wrap">
        <table id="annTable">
          <thead>
            <tr>
              <th>#</th>
              <th>Date</th>
              <th>Title</th>
              <th>Content</th>
              <th>Posted By</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach($announcements as $i=>$a): ?>
            <tr>
              <td data-label="#"><?php echo $i+1; ?></td>
              <td data-label="Date"><?php echo fmt_date($a['created_at']); ?></td>
              <td data-label="Title"><b><?php echo htmlspecialchars($a['title']); ?></b></td>
              <td data-label="Content"><?php echo htmlspecialchars(mb_strimwidth($a['content'],0,80,'…')); ?></td>
              <td data-label="Posted By"><?php echo htmlspecialchars($a['lecturer_name']); ?></td>
              <td data-label="Actions">
                <a href="#" 
                   class="btn-icon btn-delete js-del-announcement" 
                   title="Delete Announcement"
                   data-id="<?php echo (int)$a['id']; ?>"
                   data-title="<?php echo htmlspecialchars($a['title']); ?>"
                   data-lecturer="<?php echo htmlspecialchars($a['lecturer_name']); ?>">
                  <i class="fa-solid fa-trash"></i>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if(empty($announcements)): ?>
            <tr><td colspan="6" class="empty-row">No announcements yet.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <script>
    document.getElementById("annSearch").addEventListener("keyup",function(){
      const q=this.value.toLowerCase();
      document.querySelectorAll("#annTable tbody tr").forEach(tr=>{
        tr.style.display=tr.innerText.toLowerCase().includes(q)?'':'none';
      });
    });
    </script>

    <?php /* ============================================================
              TAB: SYSTEM LOG (Admin Activity Logs)
           ============================================================ */ ?>
    <?php elseif($active_tab === 'syslog'): ?>

    <div class="page-header">
      <h2 class="page-title"><i class="fa-solid fa-clipboard-list"></i> Admin Activity Log</h2>
      <p class="page-sub">Track all administrative actions performed in the system.</p>
    </div>

    <div class="content-box">
      <div class="box-toolbar">
        <div class="box-toolbar-left">
          <span class="entry-count"><?php echo count($syslog); ?> log entries</span>
        </div>
        <div class="box-toolbar-right">
          <div class="search-wrap">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" id="logSearch" placeholder="Search log..." autocomplete="off">
          </div>
        </div>
      </div>

      <div class="table-wrap">
        <table id="logTable">
          <thead>
            <tr>
              <th>#</th>
              <th>Admin</th>
              <th>Action</th>
              <th>Target</th>
              <th>Details</th>
              <th>Date & Time</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach($syslog as $i=>$s): ?>
            <tr>
              <td data-label="#"><?php echo $i+1; ?></td>
              <td data-label="Admin">
                <div class="admin-cell">
                  <i class="fa-solid fa-user-shield"></i>
                  <?php echo htmlspecialchars($s['admin_name']); ?>
                </div>
              </td>
              <td data-label="Action">
                <span class="action-badge action-<?php echo htmlspecialchars($s['action_type']); ?>">
                  <?php
                    $action_labels = [
                      'toggle_user' => '<i class="fa-solid fa-toggle-on"></i> Status Change',
                      'delete_user' => '<i class="fa-solid fa-user-xmark"></i> User Deleted',
                      'delete_lecture' => '<i class="fa-solid fa-file-xmark"></i> Lecture Deleted',
                      'resolve_report' => '<i class="fa-solid fa-check-circle"></i> Report Resolved',
                      'dismiss_report' => '<i class="fa-solid fa-xmark-circle"></i> Report Dismissed',
                      'delete_announcement' => '<i class="fa-solid fa-bullhorn"></i> Announcement Deleted'
                    ];
                    echo $action_labels[$s['action_type']] ?? htmlspecialchars($s['action_type']);
                  ?>
                </span>
              </td>
              <td data-label="Target">
                <span class="target-type"><?php echo htmlspecialchars($s['target_type']); ?></span>
                <?php if($s['target_name']): ?>
                  <br><small><?php echo htmlspecialchars($s['target_name']); ?></small>
                <?php endif; ?>
              </td>
              <td data-label="Details">
                <?php if($s['description']): ?>
                  <span class="log-description" title="<?php echo htmlspecialchars($s['description']); ?>">
                    <?php echo htmlspecialchars(mb_strimwidth($s['description'], 0, 60, '...')); ?>
                  </span>
                <?php else: ?>
                  <span class="text-muted">-</span>
                <?php endif; ?>
              </td>
              <td data-label="Date">
                <?php echo date("M j, Y", strtotime($s['created_at'])); ?>
                <br><small class="text-muted"><?php echo date("H:i:s", strtotime($s['created_at'])); ?></small>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if(empty($syslog)): ?>
            <tr><td colspan="6" class="empty-row">
              <div class="empty-state">
                <i class="fa-solid fa-clipboard-list"></i>
                <p>No admin activity recorded yet.</p>
                <small>Actions like blocking users, deleting content, and resolving reports will be logged here.</small>
              </div>
            </td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <script>
    document.getElementById("logSearch").addEventListener("keyup",function(){
      const q=this.value.toLowerCase();
      document.querySelectorAll("#logTable tbody tr").forEach(tr=>{
        tr.style.display=tr.innerText.toLowerCase().includes(q)?'':'none';
      });
    });
    </script>

    <?php /* ============================================================
              TAB: REPORTED MESSAGES
           ============================================================ */ ?>
    <?php elseif($active_tab === 'reported'): ?>

    <div class="page-header">
      <h2 class="page-title"><i class="fa-solid fa-flag"></i> Reported Messages</h2>
      <p class="page-sub">Review messages reported by students or lecturers and take action.</p>
    </div>

    <?php if(empty($reported)): ?>
    <div class="content-box">
      <div class="empty-state">
        <i class="fa-solid fa-flag-checkered empty-icon"></i>
        <h3>No Reported Messages</h3>
        <p>When users report messages, they will appear here for your review.</p>
        <div class="info-note">
          <i class="fas fa-circle-info"></i>
          <span>The reporting feature will be available once the messaging page is built. The <code>reported_messages</code> table will be created at that time.</span>
        </div>
      </div>
    </div>
    <?php else: ?>
    <div class="content-box">
      <!-- Filter tabs -->
      <div class="filter-tabs">
        <button class="filter-tab active" data-filter="all">All</button>
        <button class="filter-tab" data-filter="pending">Pending</button>
        <button class="filter-tab" data-filter="resolved">Resolved</button>
        <button class="filter-tab" data-filter="dismissed">Dismissed</button>
      </div>

      <div class="table-wrap">
        <table id="reportedTable">
          <thead>
            <tr>
              <th>#</th>
              <th>Reported By</th>
              <th>Reported User</th>
              <th>Message</th>
              <th>Reason</th>
              <th>Date</th>
              <th>Status</th>
              <th style="width:180px;">Actions</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach($reported as $i=>$r): ?>
            <tr data-status="<?php echo htmlspecialchars($r['status']); ?>">
              <td data-label="#"><?php echo $i+1; ?></td>
              <td data-label="Reported By">
                <a class="user-link" href="admin.php?tab=users&focus_user=<?php echo (int)$r['reporter_id']; ?>">
                <?php echo htmlspecialchars($r['reporter_name']); ?>
                </a><br>
                <span class="role-badge role-<?php echo $r['reporter_role']; ?>"><?php echo ucfirst($r['reporter_role']); ?></span>
              </td>
              <td data-label="Reported User">
                <a class="user-link" href="admin.php?tab=users&focus_user=<?php echo (int)$r['reported_user_id']; ?>">
                  <?php echo htmlspecialchars($r['reported_name']); ?>
                </a><br>
                <span class="role-badge role-<?php echo $r['reported_role']; ?>"><?php echo ucfirst($r['reported_role']); ?></span>
              </td>
              <td data-label="Message"><?php echo htmlspecialchars(mb_strimwidth($r['message_content'],0,80,'…')); ?></td>
              <td data-label="Reason"><?php echo htmlspecialchars($r['reason']); ?></td>
              <td data-label="Date"><?php echo fmt_date($r['created_at']); ?></td>
              <td data-label="Status">
                <span class="report-status <?php echo $r['status']; ?>">
                  <?php echo ucfirst($r['status']); ?>
                </span>
              </td>
              <td class="actions">
                <?php if($r['status']==='pending'): ?>
                  <a class="btn btn-sm btn-success"
                     href="admin.php?resolve_report=<?php echo (int)$r['id']; ?>">
                    <i class="fas fa-check"></i> Resolve
                  </a>
                  <a class="btn btn-sm btn-warn"
                     href="admin.php?dismiss_report=<?php echo (int)$r['id']; ?>">
                    <i class="fas fa-xmark"></i> Dismiss
                  </a>
                <?php else: ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>

        <script>
            (function(){
              const params = new URLSearchParams(window.location.search);
              const focus = params.get('focus_user');
              if(!focus) return;

              // First, switch to users tab if not already there
              const currentTab = params.get('tab');
              if (currentTab !== 'users') {
                // Try to find and click the users tab link
                const usersTabLink = document.querySelector('a[href*="tab=users"]');
                if (usersTabLink) {
                  usersTabLink.click();
                }
              }
              
              // Wait a moment for tab to switch, then highlight
              setTimeout(function() {
                const targetRow = document.querySelector('#usersTable tbody tr[data-user-id="' + focus + '"]');
                if (targetRow) {
                  targetRow.style.outline = "3px solid #2a5298";
                  targetRow.style.borderRadius = "10px";
                  targetRow.style.background = "rgba(42, 82, 152, 0.1)";
                  targetRow.scrollIntoView({behavior: "smooth", block: "center"});
                  
                  // Add animation
                  targetRow.style.animation = "highlightPulse 1s ease";
                }
              }, 100);
            })();
          </script> 

      </div>
    </div>

    <script>
    document.querySelectorAll('.filter-tab').forEach(btn=>{
      btn.addEventListener('click',function(){
        document.querySelectorAll('.filter-tab').forEach(b=>b.classList.remove('active'));
        this.classList.add('active');
        const f=this.dataset.filter;
        document.querySelectorAll('#reportedTable tbody tr').forEach(tr=>{
          tr.style.display=(f==='all'||tr.dataset.status===f)?'':'none';
        });
      });
    });
    </script>
    <?php endif; ?>

    <?php endif; /* end tab switch */ ?>

  </main>
</div><!-- /layout -->

<!-- ===== DELETE USER MODAL ===== -->
<div class="modal" id="userModal">
  <div class="modal-card">
    <div class="modal-icon danger"><i class="fa-solid fa-triangle-exclamation"></i></div>
    <h3 class="modal-title">Delete User</h3>
    <p class="modal-text" id="userModalText">Are you sure?</p>
    <div class="modal-actions">
      <button class="btn btn-cancel" id="closeUserModal">Cancel</button>
      <a class="btn btn-danger" id="confirmUserDelete" href="#">
        <i class="fa-solid fa-trash"></i> Yes, Delete
      </a>
    </div>
  </div>
</div>

<!-- ===== DELETE LECTURE MODAL ===== -->
<div class="modal" id="lectureModal">
  <div class="modal-card">
    <div class="modal-icon danger"><i class="fa-solid fa-triangle-exclamation"></i></div>
    <h3 class="modal-title">Delete Lecture</h3>
    <p class="modal-text" id="lectureModalText">Are you sure?</p>
    <div class="modal-actions">
      <button class="btn btn-cancel" id="closeLectureModal">Cancel</button>
      <a class="btn btn-danger" id="confirmLectureDelete" href="#">
        <i class="fa-solid fa-trash"></i> Yes, Delete
      </a>
    </div>
  </div>
</div>

<!-- ===== DELETE ANNOUNCEMENT MODAL ===== -->
<div class="modal" id="announcementModal">
  <div class="modal-card">
    <div class="modal-icon danger"><i class="fa-solid fa-triangle-exclamation"></i></div>
    <h3 class="modal-title">Delete Announcement</h3>
    <p class="modal-text" id="announcementModalText">Are you sure?</p>
    <div class="modal-actions">
      <button class="btn btn-cancel" id="closeAnnouncementModal">Cancel</button>
      <a class="btn btn-danger" id="confirmAnnouncementDelete" href="#">
        <i class="fa-solid fa-trash"></i> Yes, Delete
      </a>
    </div>
  </div>
</div>

<!-- ===== GLOBAL SCRIPTS ===== -->
<script>
/* ---- Mobile sidebar toggle ---- */
const sidebar  = document.getElementById('sidebar');
const overlay  = document.getElementById('sidebarOverlay');
const toggler  = document.getElementById('mobileToggle');

toggler.addEventListener('click',()=>{
  sidebar.classList.toggle('open');
  overlay.classList.toggle('show');
});
overlay.addEventListener('click',()=>{
  sidebar.classList.remove('open');
  overlay.classList.remove('show');
});

/* ---- Light / Dark mode ---- */
const html      = document.documentElement;
const themeBtn  = document.getElementById('themeToggle');
const themeIcon = document.getElementById('themeIcon');

// Load saved preference (use same key as other pages for consistency)
const savedTheme = localStorage.getItem('theme') || 'light';
html.setAttribute('data-theme', savedTheme);
updateThemeIcon(savedTheme);

themeBtn.addEventListener('click',()=>{
  const current = html.getAttribute('data-theme');
  const next    = current === 'dark' ? 'light' : 'dark';
  html.setAttribute('data-theme', next);
  localStorage.setItem('theme', next);
  updateThemeIcon(next);
});

function updateThemeIcon(theme){
  themeIcon.className = theme === 'dark' ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
  themeBtn.title = theme === 'dark' ? 'Switch to Light Mode' : 'Switch to Dark Mode';
}

/* ---- Delete User Modal ---- */
const userModal = document.getElementById('userModal');
document.getElementById('closeUserModal').onclick = ()=> userModal.classList.remove('show');

document.addEventListener('click',(e)=>{
  const btn = e.target.closest('.js-del-user');
  if(!btn) return;
  document.getElementById('userModalText').textContent =
    `Are you sure you want to permanently delete "${btn.dataset.name}"? This cannot be undone.`;
  document.getElementById('confirmUserDelete').href =
    `admin.php?delete_user=${btn.dataset.id}&tab=users`;
  userModal.classList.add('show');
});

/* ---- Delete Lecture Modal ---- */
const lectureModal = document.getElementById('lectureModal');
document.getElementById('closeLectureModal').onclick = ()=> lectureModal.classList.remove('show');

document.addEventListener('click',(e)=>{
  const btn = e.target.closest('.js-del-lecture');
  if(!btn) return;
  document.getElementById('lectureModalText').textContent =
    `Are you sure you want to delete the lecture "${btn.dataset.title}"? The file will also be removed.`;
  document.getElementById('confirmLectureDelete').href =
    `admin.php?delete_lecture=${btn.dataset.id}&tab=lectures`;
  lectureModal.classList.add('show');
});

/* ---- Delete Announcement Modal ---- */
const announcementModal = document.getElementById('announcementModal');
document.getElementById('closeAnnouncementModal').onclick = ()=> announcementModal.classList.remove('show');

document.addEventListener('click',(e)=>{
  const btn = e.target.closest('.js-del-announcement');
  if(!btn) return;
  document.getElementById('announcementModalText').textContent =
    `Are you sure you want to delete the announcement "${btn.dataset.title}" posted by ${btn.dataset.lecturer}?`;
  document.getElementById('confirmAnnouncementDelete').href =
    `admin.php?delete_announcement=${btn.dataset.id}&tab=announcements`;
  announcementModal.classList.add('show');
});

/* Close modals on backdrop click */
[userModal, lectureModal, announcementModal].forEach(m=>{
  m.addEventListener('click',(e)=>{ if(e.target===m) m.classList.remove('show'); });
});
</script>

</body>
</html>
