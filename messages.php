<?php
/* ==========================================================
   MESSAGING SYSTEM - Local Lecture Sharing & Communication
   ==========================================================
   This file handles the group chat/messaging functionality
   between students and lecturers.
   
   Features:
   - Send messages to group chat
   - Reply to specific messages
   - Delete messages (own = delete all, others = hide for self)
   - Report inappropriate messages
   - Real-time message display with WhatsApp-style UI
   ========================================================== */

include("includes/auth_check.php");
include("config/db.php");

// Get current user info
$uid  = (int)$_SESSION['user_id'];
$role = $_SESSION['role'];

/* ==========================================================
   SECTION 1: DETERMINE LECTURER ROOM
   ==========================================================
   - Students select lecturer via GET ?lecturer_id=
   - Lecturers automatically use their own ID as room
   ========================================================== */

$lecturer_id = 0;

if ($role === 'lecturer') {
    // Lecturer uses their own ID for the room
    $lecturer_id = $uid;
} elseif ($role === 'student') {
    // Get list of available lecturers for student to choose from
    $lecturers = [];
    // Get lecturers sorted by latest conversation (most recent message first)
    $res = $conn->query("
        SELECT u.id, u.name, u.email, 
               COALESCE(MAX(m.created_at), '1970-01-01') as last_message
        FROM users u
        LEFT JOIN room_messages m ON m.lecturer_id = u.id
        WHERE u.role='lecturer' AND u.status='active'
        GROUP BY u.id
        ORDER BY last_message DESC, u.name ASC
    ");
    if ($res) $lecturers = $res->fetch_all(MYSQLI_ASSOC);

    // Get selected lecturer from URL or default to first
    $lecturer_id = isset($_GET['lecturer_id']) ? (int)$_GET['lecturer_id'] : 0;

    // Default to first lecturer if none selected
    if ($lecturer_id === 0 && !empty($lecturers)) {
        $lecturer_id = (int)$lecturers[0]['id'];
    }
} else {
    // Admin doesn't use chat - redirect to admin panel
    header("Location: admin.php");
    exit();
}

/* ==========================================================
   FETCH LECTURER INFO
   ========================================================== */
$lecturer_info = null;
if ($lecturer_id > 0) {
    $stmt = $conn->prepare("SELECT id, name, email FROM users WHERE id=? AND role='lecturer' LIMIT 1");
    $stmt->bind_param("i", $lecturer_id);
    $stmt->execute();
    $lecturer_info = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

/* ==========================================================
   SECTION 2: SEND NEW MESSAGE
   ==========================================================
   Handles message submission with optional reply quote
   ========================================================== */
$compose_error = "";

if (isset($_POST['send_message'])) {

    $text = trim($_POST['message_text'] ?? "");
    $reply_to_id = (int)($_POST['reply_to_id'] ?? 0);
    $reply_preview = null;

    if ($lecturer_id <= 0) {
        $compose_error = "Please select a conversation.";
    } elseif ($text === "") {
        $compose_error = "Please enter your message.";
    } else {

        // If replying, get the original message for quote preview
        if ($reply_to_id > 0) {
            $stmt = $conn->prepare("SELECT message FROM room_messages WHERE id=? AND lecturer_id=? LIMIT 1");
            $stmt->bind_param("ii", $reply_to_id, $lecturer_id);
            $stmt->execute();
            $orig = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($orig) {
                $reply_preview = mb_substr($orig['message'], 0, 80);
            }
        }

        // Store reply quote inside message text using prefix format
        $final_text = $text;
        if ($reply_preview !== null) {
            $final_text = "[REPLY_TO:$reply_to_id] " . $final_text;
        }

        // Insert the new message into database
        $stmt = $conn->prepare("INSERT INTO room_messages (lecturer_id, sender_id, message) VALUES (?, ?, ?)");
        $stmt->bind_param("iis", $lecturer_id, $uid, $final_text);
        $stmt->execute();
        $stmt->close();

        // Redirect to prevent form resubmission
        if ($role === 'student') {
            header("Location: messages.php?lecturer_id=" . $lecturer_id);
        } else {
            header("Location: messages.php");
        }
        exit();
    }
}

/* ==========================================================
   SECTION 3: DELETE MESSAGE
   ==========================================================
   - Own message => hard delete for everyone
   - Other's message => soft delete (hide for self only)
   ========================================================== */
if (isset($_POST['delete_message'])) {
    $mid = (int)($_POST['message_id'] ?? 0);

    if ($mid > 0 && $lecturer_id > 0) {

        // Get the message sender info
        $stmt = $conn->prepare("SELECT sender_id FROM room_messages WHERE id=? AND lecturer_id=? LIMIT 1");
        $stmt->bind_param("ii", $mid, $lecturer_id);
        $stmt->execute();
        $msg = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($msg) {
            if ((int)$msg['sender_id'] === $uid) {
                // Hard delete - remove for everyone
                $stmt = $conn->prepare("DELETE FROM room_messages WHERE id=?");
                $stmt->bind_param("i", $mid);
                $stmt->execute();
                $stmt->close();
            } else {
                // Soft delete - hide only for current user
                $stmt = $conn->prepare("INSERT IGNORE INTO room_message_deletes (message_id, user_id) VALUES (?, ?)");
                $stmt->bind_param("ii", $mid, $uid);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    // Redirect after delete
    if ($role === 'student') {
        header("Location: messages.php?lecturer_id=" . $lecturer_id);
    } else {
        header("Location: messages.php");
    }
    exit();
}

/* ==========================================================
   SECTION 4: REPORT MESSAGE
   ==========================================================
   - Inserts report into reported_room_messages
   - Redirects back with ?reported=1 to show success message
========================================================== */
if (isset($_POST['report_message'])) {
    $mid = (int)($_POST['message_id'] ?? 0);
    $reason = trim($_POST['reason'] ?? "");

    if ($mid > 0 && $reason !== "" && $lecturer_id > 0) {

        // Confirm message belongs to this lecturer room (security)
        $stmt = $conn->prepare("SELECT id FROM room_messages WHERE id=? AND lecturer_id=? LIMIT 1");
        $stmt->bind_param("ii", $mid, $lecturer_id);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if ($exists) {
            // ✅ Insert report (table exists in your DB)
            $stmt = $conn->prepare("INSERT INTO reported_room_messages (message_id, reporter_id, reason) VALUES (?, ?, ?)");
            $stmt->bind_param("iis", $mid, $uid, $reason);
            $stmt->execute();
            $stmt->close();
        }
    }

    // Redirect after report (success toast can be shown using URL flag)
    if ($role === 'student') {
        header("Location: messages.php?lecturer_id=" . $lecturer_id . "&reported=1");
    } else {
        header("Location: messages.php?reported=1");
    }
    exit();
}

/* ==========================================================
   SECTION 4B: MARK MESSAGES AS READ (AJAX)
   ==========================================================
   Allows users to manually mark selected messages as read
   ========================================================== */
if (isset($_POST['mark_as_read']) && isset($_POST['message_ids'])) {
    $message_ids = explode(',', $_POST['message_ids']);
    $message_ids = array_map('intval', array_filter($message_ids));
    
    if (!empty($message_ids) && $lecturer_id > 0) {
        // Update the last_read_at timestamp to include these messages
        // This effectively marks them as read by updating the read position
        $stmt = $conn->prepare("
            INSERT INTO room_reads (lecturer_id, user_id, last_read_at)
            VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE last_read_at = NOW()
        ");
        $stmt->bind_param("ii", $lecturer_id, $uid);
        $stmt->execute();
        $stmt->close();
        
        // Return success response for AJAX
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'marked_count' => count($message_ids)]);
        exit();
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'No messages to mark as read']);
        exit();
    }
}

/* ==========================================================
   SECTION 5: FETCH MESSAGES
   ==========================================================
   Retrieves messages, hiding soft-deleted ones for current user
   Also tracks which messages have been read by current user
   ========================================================== */
$messages = [];
$unread_count = 0;

if ($lecturer_id > 0) {
    // First, check if there's a last_read_at timestamp for this user/room
    $stmt = $conn->prepare("SELECT last_read_at FROM room_reads WHERE lecturer_id=? AND user_id=? LIMIT 1");
    $stmt->bind_param("ii", $lecturer_id, $uid);
    $stmt->execute();
    $last_read_result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    $last_read_at = $last_read_result['last_read_at'] ?? null;
    
    // Get all messages
    $stmt = $conn->prepare("
        SELECT m.id, m.sender_id, m.message, m.created_at, u.name AS sender_name
        FROM room_messages m
        JOIN users u ON u.id = m.sender_id
        WHERE m.lecturer_id=?
          AND NOT EXISTS (
            SELECT 1 FROM room_message_deletes d
            WHERE d.message_id = m.id AND d.user_id = ?
          )
        ORDER BY m.created_at ASC
    ");
    $stmt->bind_param("ii", $lecturer_id, $uid);
    $stmt->execute();
    $messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    // Count unread messages (messages created after last read)
    if ($last_read_at) {
        $stmt = $conn->prepare("
            SELECT COUNT(*) as cnt FROM room_messages 
            WHERE lecturer_id=? AND sender_id != ? AND created_at > ?
            AND NOT EXISTS (
                SELECT 1 FROM room_message_deletes d
                WHERE d.message_id = room_messages.id AND d.user_id = ?
            )
        ");
        $stmt->bind_param("iisi", $lecturer_id, $uid, $last_read_at, $uid);
        $stmt->execute();
        $unread_result = $stmt->get_result()->fetch_assoc();
        $unread_count = (int)($unread_result['cnt'] ?? 0);
        $stmt->close();
    } else {
        // First time viewing - count messages from others as unread
        $stmt = $conn->prepare("
            SELECT COUNT(*) as cnt FROM room_messages 
            WHERE lecturer_id=? AND sender_id != ?
            AND NOT EXISTS (
                SELECT 1 FROM room_message_deletes d
                WHERE d.message_id = room_messages.id AND d.user_id = ?
            )
        ");
        $stmt->bind_param("iii", $lecturer_id, $uid, $uid);
        $stmt->execute();
        $unread_result = $stmt->get_result()->fetch_assoc();
        $unread_count = (int)($unread_result['cnt'] ?? 0);
        $stmt->close();
    }
    
    /* Mark room as read for this user - tracks last read position */
    $stmt = $conn->prepare("
        INSERT INTO room_reads (lecturer_id, user_id, last_read_at)
        VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE last_read_at = NOW()
    ");
    $stmt->bind_param("ii", $lecturer_id, $uid);
    $stmt->execute();
    $stmt->close();
}

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Messages - Local Lecture System</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- Stylesheets - Using system dashboard styles -->
    <link rel="stylesheet" href="css/dashboard.css">
    <link rel="stylesheet" href="css/messages.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body>

<!-- ==========================================================
   NAVIGATION BAR - Professional inline design with dark mode toggle
   ========================================================== -->
<div class="navbar">
    <div class="nav-left">
        <i class="fas fa-graduation-cap"></i> Local Lecture Sharing & Communication System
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
 
<!-- !reported message successful -->
<?php if(isset($_GET['reported'])): ?>
  <div class="success-banner">
    <i class="fas fa-check-circle"></i>
    Message reported successfully. Admin will review it.
  </div>
<?php endif; ?>

<!-- ==========================================================
   MAIN CONTENT WRAPPER
   ========================================================== -->
<div class="dashboard-wrapper messaging-wrapper">
  
  <!-- ==========================================================
     WHATSAPP-STYLE MESSAGING CONTAINER
     Full page width on PC, responsive on all devices
     ========================================================== -->
  <div class="whatsapp-container">
    
    <!-- LEFT SIDEBAR: Contact/Lecturer Selection -->
    <div class="chat-sidebar">
      <div class="sidebar-header">
        <h3><i class="fas fa-user-friends"></i> Conversations</h3>
      </div>
      
      <!-- Lecturer Selector (For Students) -->
      <?php if($role === 'student'): ?>
        <div class="lecturer-selector">
          <label><i class="fas fa-chalkboard-teacher"></i> Select Instructor</label>
          <select name="lecturer_id" onchange="window.location.href='messages.php?lecturer_id='+this.value">
            <?php foreach($lecturers as $l): ?>
              <option value="<?php echo (int)$l['id']; ?>" <?php echo ((int)$l['id']===$lecturer_id) ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($l['name']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php else: ?>
        <!-- Room Info (For Lecturer) -->
        <div class="room-info-bar">
          <i class="fas fa-chalkboard-teacher"></i>
          <span><?php echo htmlspecialchars($lecturer_info['name'] ?? ''); ?></span>
          <small>Group Discussion</small>
        </div>
      <?php endif; ?>
      
      <!-- Conversation Info Panel -->
      <div class="conversation-info">
        <div class="conv-avatar">
          <i class="fas fa-user-circle"></i>
        </div>
        <div class="conv-details">
          <?php if($role === 'student'): ?>
            <?php foreach($lecturers as $l): ?>
              <?php if((int)$l['id'] === $lecturer_id): ?>
                <h4><?php echo htmlspecialchars($l['name']); ?></h4>
                <p>Instructor</p>
              <?php endif; ?>
            <?php endforeach; ?>
          <?php else: ?>
            <h4>Class Discussion</h4>
            <p>All Students</p>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- RIGHT SIDE: Chat Area -->
    <div class="chat-main">
      
      <!-- Chat Header -->
      <div class="chat-header">
        <?php if($role === 'student'): ?>
          <?php foreach($lecturers as $l): ?>
            <?php if((int)$l['id'] === $lecturer_id): ?>
              <div class="chat-header-info">
                <div class="chat-avatar-small">
                  <i class="fas fa-chalkboard-teacher"></i>
                </div>
                <div>
                  <h4><?php echo htmlspecialchars($l['name']); ?></h4>
                  <span class="chat-status">Instructor</span>
                </div>
              </div>
            <?php endif; ?>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="chat-header-info">
            <div class="chat-avatar-small">
              <i class="fas fa-users"></i>
            </div>
            <div>
              <h4>Class Discussion</h4>
              <span class="chat-status">Group Chat</span>
            </div>
          </div>
        <?php endif; ?>
        
        <!-- Message Count Badge and Mark as Read Button -->
        <div class="chat-header-actions">
          
          <?php if($role === 'student'): ?>
          <!-- Mobile Lecturer Selector - visible on mobile -->
          <div class="mobile-lecturer-select">
            <select onchange="window.location.href='messages.php?lecturer_id='+this.value">
              <?php foreach($lecturers as $l): ?>
                <option value="<?php echo (int)$l['id']; ?>" <?php echo ((int)$l['id']===$lecturer_id) ? 'selected' : ''; ?>>
                  <?php echo htmlspecialchars($l['name']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>
          
          <span class="message-count-badge">
            <i class="fas fa-comment-alt"></i>
            <?php echo count($messages); ?> messages  
            <?php if(isset($unread_count) && $unread_count > 0): ?>
                <span class="unread-badge" id="unreadBadge"><?php echo $unread_count; ?> unread</span>
            <?php endif; ?>
          </span>
        </div>
      </div>

      <!-- Messages Display Area -->
      <div class="messages-area" id="chatBox">
        <?php if(empty($messages)): ?>
          <!-- Empty State -->
          <div class="empty-chat-state">
            <div class="empty-icon">
              <i class="fas fa-comments"></i>
            </div>
            <h4>No messages yet</h4>
            <p>Begin the conversation by sending a message below.</p>
          </div>
        <?php else: ?>
          <?php foreach($messages as $m): ?>
            <?php $isMine = ((int)$m['sender_id'] === $uid); ?>

            <?php
              /* Extract reply quote if present */
              $raw = $m['message'];
              $reply_id = 0;
              $reply_content = "";
              $reply_sender = "";
              $display_text = $raw;

              if (preg_match('/^\[REPLY_TO:(\d+)\]\s(.*)$/', $raw, $matches)) {
                  $reply_id = (int)$matches[1];
                  $display_text = $matches[2];
                  
                  // Fetch the original message being replied to
                  if ($reply_id > 0) {
                      $reply_stmt = $conn->prepare("SELECT m.message, u.name FROM room_messages m JOIN users u ON u.id = m.sender_id WHERE m.id = ? LIMIT 1");
                      $reply_stmt->bind_param("i", $reply_id);
                      $reply_stmt->execute();
                      $reply_result = $reply_stmt->get_result()->fetch_assoc();
                      $reply_stmt->close();
                      if ($reply_result) {
                          $reply_content = $reply_result['message'];
                          $reply_sender = $reply_result['name'];
                      }
                  }
              }
            ?>

            <!-- Message Bubble -->
            <div class="message-wrapper <?php echo $isMine ? 'message-mine' : 'message-theirs'; ?>"
                 data-mid="<?php echo (int)$m['id']; ?>"
                 data-text="<?php echo htmlspecialchars($display_text, ENT_QUOTES); ?>"
                 data-sender="<?php echo htmlspecialchars($m['sender_name'], ENT_QUOTES); ?>"
                 data-mine="<?php echo $isMine ? '1' : '0'; ?>">

              <!-- Selection Checkbox (visible in selection mode) -->
              <div class="message-checkbox" style="display:none;">
                <input type="checkbox" class="msg-select-checkbox" value="<?php echo (int)$m['id']; ?>">
              </div>

              <?php if(!$isMine): ?>
                <div class="message-avatar">
                  <i class="fas fa-user"></i>
                </div>
              <?php endif; ?>

              <div class="message-bubble">
                <?php if(!$isMine): ?>
                  <div class="message-sender"><?php echo htmlspecialchars($m['sender_name']); ?></div>
                <?php endif; ?>

                <?php if($reply_id > 0): ?>
                  <div class="message-reply-indicator" onclick="event.stopPropagation(); scrollToMessage(<?php echo $reply_id; ?>)" title="Click to view original message" style="cursor: pointer;">
                    <i class="fas fa-reply"></i>
                    <span class="reply-to-name"><?php echo htmlspecialchars($reply_sender); ?>:</span>
                    <span class="reply-preview-text"><?php echo htmlspecialchars(mb_substr($reply_content, 0, 50)) . (strlen($reply_content) > 50 ? "..." : ""); ?></span>
                  </div>
                <?php endif; ?>

                <div class="message-content"><?php 
                  $text = htmlspecialchars($display_text);
                  // Convert URLs to clickable links
                  $text = preg_replace('/(https?:\/\/[^\s<]+)/', '<a href="$1" target="_blank" rel="noopener">$1</a>', $text);
                  echo nl2br($text); 
                ?></div>
                
                <div class="message-meta">
                  <span class="message-date"><?php echo date("M j, Y", strtotime($m['created_at'])); ?></span>
                  <span class="message-time"><?php echo date("g:i A", strtotime($m['created_at'])); ?></span>
                  <?php if($isMine): ?>
                    <i class="fas fa-check-double message-status"></i>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <!-- Reply Preview Bar (shown when replying) -->
      <div class="reply-preview-bar" id="replyPreview" style="display:none;">
        <div class="reply-indicator-line"></div>
        <div class="reply-preview-content">
          <span class="reply-label"><i class="fas fa-reply"></i> Reply to message</span>
          <span class="reply-text-preview" id="replyText"></span>
        </div>
        <button type="button" class="reply-cancel-btn" onclick="clearReply()">
          <i class="fas fa-times"></i>
        </button>
      </div>

      <!-- ==========================================================
         MESSAGE COMPOSER - Located at bottom
         ========================================================== -->
      <div class="message-composer">
        <?php if(!empty($compose_error)): ?>
          <div class="composer-error"><?php echo htmlspecialchars($compose_error); ?></div>
        <?php endif; ?>

        <form method="POST" class="composer-form" id="messageForm">
          <input type="hidden" name="reply_to_id" id="replyToId" value="0">
          
          <div class="composer-input-wrapper">
            <textarea 
              name="message_text" 
              placeholder="Type your message..." 
              required
              rows="1"
              class="composer-input"
            ></textarea>
          </div>
          
          <button type="submit" name="send_message" class="send-button">
            <i class="fas fa-paper-plane"></i>
            <span>Send</span>
          </button>
        </form>
      </div>

    </div>
  </div>
</div>

<!-- ==========================================================
   ACTION PANEL - Message options popup
   ========================================================== -->
<div class="action-panel" id="actionPanel">
  <div class="action-title"><i class="fas fa-ellipsis-v"></i> Message Options</div>

  <button class="action-btn" type="button" onclick="doReply()">
    <i class="fas fa-reply"></i> Reply
  </button>
  <button class="action-btn" type="button" onclick="openReportModal()">
    <i class="fas fa-flag"></i> Report
  </button>
  <button class="action-btn danger" type="button" onclick="openDeleteModal()">
    <i class="fas fa-trash-alt"></i> Delete
  </button>
  <button class="action-btn cancel" type="button" onclick="closeActionPanel()">
    <i class="fas fa-times"></i> Close
  </button>
</div>

<!-- ==========================================================
   DELETE CONFIRMATION MODAL
   ========================================================== -->
<div class="modal-overlay" id="deleteModal">
  <div class="modal-card">
    <div class="modal-icon delete-icon">
      <i class="fas fa-trash-alt"></i>
    </div>
    <h3 class="modal-title">Delete Message</h3>
    <p class="modal-text" id="deleteModalText">Are you sure you want to delete this message?</p>

    <form method="POST">
      <input type="hidden" name="message_id" id="deleteMessageId">
      <div class="modal-actions">
        <button type="button" class="modal-btn cancel" onclick="closeDeleteModal()">Cancel</button>
        <button type="submit" name="delete_message" class="modal-btn danger">Delete</button>
      </div>
    </form>
  </div>
</div>

<!-- ==========================================================
   REPORT MESSAGE MODAL
   ========================================================== -->
<div class="modal-overlay" id="reportModal">
  <div class="modal-card">
    <div class="modal-icon report-icon">
      <i class="fas fa-flag"></i>
    </div>
    <h3 class="modal-title">Report Message</h3>
    <p class="modal-text">Please provide a reason for reporting this message.</p>

    <form method="POST">
      <input type="hidden" name="message_id" id="reportMessageId">
      <div class="form-group">
        <input type="text" name="reason" placeholder="Enter reason..." required class="modal-input">
      </div>
      <div class="modal-actions">
        <button type="button" class="modal-btn cancel" onclick="closeReportModal()">Cancel</button>
        <button type="submit" name="report_message" class="modal-btn danger">Submit Report</button>
      </div>
    </form>
  </div>
</div>

<!-- ==========================================================
   JAVASCRIPT - Message interaction functionality
   ========================================================== -->
<script>
/* ==========================================================
   DARK MODE TOGGLE FUNCTIONALITY
   ========================================================== */
// Check for saved theme preference or default to light mode
if (localStorage.getItem('theme') === 'dark' || 
    (!localStorage.getItem('theme') && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
    document.body.classList.add('dark-mode');
    document.documentElement.classList.add('dark-mode');
}

function toggleTheme() {
    const body = document.body;
    const html = document.documentElement;
    const themeIcon = document.getElementById('themeIcon');
    
    body.classList.toggle('dark-mode');
    html.classList.toggle('dark-mode');
    
    // Save preference
    if (body.classList.contains('dark-mode')) {
        localStorage.setItem('theme', 'dark');
        if (themeIcon) themeIcon.classList.remove('fa-moon');
        if (themeIcon) themeIcon.classList.add('fa-sun');
    } else {
        localStorage.setItem('theme', 'light');
        if (themeIcon) themeIcon.classList.remove('fa-sun');
        if (themeIcon) themeIcon.classList.add('fa-moon');
    }
}

// Close mobile menu when clicking on the page content
document.addEventListener('DOMContentLoaded', function() {
    const navMenu = document.getElementById('navMenu');
    const navToggle = document.querySelector('.nav-toggle');
    const messagingWrapper = document.querySelector('.messaging-wrapper');
    
    if (navMenu && messagingWrapper) {
        messagingWrapper.addEventListener('click', function(e) {
            // Close menu if it's open and user clicks on the messaging area
            if (navMenu.classList.contains('show')) {
                navMenu.classList.remove('show');
            }
        });
    }
    
    // Auto-dismiss success banner after 4 seconds
    const successBanner = document.querySelector('.success-banner');
    if (successBanner) {
        setTimeout(function() {
            successBanner.style.opacity = '0';
            successBanner.style.transform = 'translateY(-20px)';
            setTimeout(function() {
                successBanner.style.display = 'none';
            }, 300);
        }, 4000);
    }
});

// Initialize theme icon on page load
document.addEventListener('DOMContentLoaded', function() {
    const themeIcon = document.getElementById('themeIcon');
    if (document.body.classList.contains('dark-mode') && themeIcon) {
        themeIcon.classList.remove('fa-moon');
        themeIcon.classList.add('fa-sun');
    }
});

/* Toggle mobile menu */
function toggleMenu(){
  document.getElementById("navMenu").classList.toggle("show");
}

/* Track selected message for actions */
let selectedMessageId = 0;
let selectedMessageText = "";
let selectedMessageSender = "";
let selectedIsMine = false;

/* Add click handlers to all message bubbles (only when not in selection mode) */
document.querySelectorAll(".message-wrapper").forEach(b => {
  b.addEventListener("click", function(e) {
    // Don't open action panel if clicking on a link
    if (e.target.tagName === 'A' || e.target.closest('a')) {
      return; // Let the link work normally
    }
    
    // Show action panel when clicking on a message
    selectedMessageId = parseInt(this.dataset.mid);
    selectedMessageText = this.dataset.text || "";
    selectedMessageSender = this.dataset.sender || "User";
    selectedIsMine = (this.dataset.mine === "1");

    document.getElementById("actionPanel").classList.add("show");
  });
});

/* Close action panel */
function closeActionPanel(){
  document.getElementById("actionPanel").classList.remove("show");
}

/* Handle reply action */
function doReply(){
  const previewText = selectedMessageText.length > 80 ? selectedMessageText.substring(0, 80) + "..." : selectedMessageText;
  const senderName = selectedMessageSender || "User";
  document.getElementById("replyToId").value = selectedMessageId;
  document.getElementById("replyText").textContent = senderName + ": " + previewText;
  document.getElementById("replyPreview").style.display = "flex";
  closeActionPanel();
  
  // Focus on textarea for typing
  document.querySelector('.composer-input').focus();
}

/* Clear reply preview */
function clearReply(){
  document.getElementById("replyToId").value = 0;
  document.getElementById("replyPreview").style.display = "none";
}

/* Scroll to original message when clicking on reply indicator */
function scrollToMessage(messageId) {
  const messageElement = document.querySelector('.message-wrapper[data-mid="' + messageId + '"]');
  if (messageElement) {
    messageElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
    // Add a highlight effect
    messageElement.classList.add('highlighted');
    setTimeout(() => {
      messageElement.classList.remove('highlighted');
    }, 2000);
  }
}

/* Open delete confirmation modal */
function openDeleteModal(){
  document.getElementById("deleteMessageId").value = selectedMessageId;

  const txt = selectedIsMine
    ? "This message will be permanently deleted for everyone. This action cannot be undone."
    : "This will hide the message only from your view. Other users will still see it.";

  document.getElementById("deleteModalText").textContent = txt;
  document.getElementById("deleteModal").classList.add("show");
  closeActionPanel();
}

/* Close delete modal */
function closeDeleteModal(){
  document.getElementById("deleteModal").classList.remove("show");
}

/* Open report modal */
function openReportModal(){
  document.getElementById("reportMessageId").value = selectedMessageId;
  document.getElementById("reportModal").classList.add("show");
  closeActionPanel();
}

/* Close report modal */
function closeReportModal(){
  document.getElementById("reportModal").classList.remove("show");
}

/* Auto scroll to bottom on page load */
const chatBox = document.getElementById("chatBox");
if(chatBox) {
  // Add class if there are messages
  if (chatBox.querySelector('.message-wrapper')) {
    chatBox.classList.add('has-messages');
  }
  // Scroll to bottom
  chatBox.scrollTop = chatBox.scrollHeight;
}


/* AJAX Message Sending - No Page Refresh */
const composerInput = document.querySelector('.composer-input');
const messageForm   = document.getElementById('messageForm');

if (composerInput && messageForm) {
  // Handle Enter key to send message via AJAX
  composerInput.addEventListener('keydown', function(e) {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      e.stopPropagation();
      sendMessageViaAjax();
    }
  });
  
  // Handle Send button click via AJAX
  messageForm.addEventListener('submit', function(e) {
    e.preventDefault();
    sendMessageViaAjax();
  });
}

function sendMessageViaAjax() {
  const messageText = composerInput.value.trim();
  if (!messageText) return;
  
  const replyToId = document.getElementById('replyToId').value || 0;
  const lecturerId = new URLSearchParams(window.location.search).get('lecturer_id') || 0;
  
  // Disable input during send
  composerInput.disabled = true;
  const sendBtn = messageForm.querySelector('button[name="send_message"]');
  if (sendBtn) sendBtn.disabled = true;
  
  // Create FormData
  const formData = new FormData();
  formData.append('message_text', messageText);
  formData.append('reply_to_id', replyToId);
  formData.append('send_message', '1');
  if (lecturerId) formData.append('lecturer_id', lecturerId);
  
  // Send via fetch (AJAX)
  fetch(window.location.href, {
    method: 'POST',
    body: formData,
    credentials: 'same-origin'
  })
  .then(response => {
    if (response.ok) {
      // Clear input
      composerInput.value = '';
      document.getElementById('replyToId').value = 0;
      document.getElementById('replyPreview').style.display = 'none';
      
      // Redirect to get the updated messages (avoid POST resubmission)
      const redirectUrl = window.location.pathname + (lecturerId ? '?lecturer_id=' + lecturerId : '');
      window.location.replace(redirectUrl);
    } else {
      alert('Failed to send message. Please try again.');
    }
  })
  .catch(error => {
    console.error('Error:', error);
    alert('Error sending message. Please try again.');
  })
  .finally(() => {
    // Re-enable input
    composerInput.disabled = false;
    if (sendBtn) sendBtn.disabled = false;
    composerInput.focus();
  });
}




/* Close modals when clicking outside */
document.querySelectorAll('.modal-overlay').forEach(modal => {
  modal.addEventListener('click', function(e) {
    if (e.target === this) {
      this.classList.remove('show');
    }
  });
});
</script>

</body>
</html>
