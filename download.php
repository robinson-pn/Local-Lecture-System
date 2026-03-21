<?php
/* =============================================================
   DOWNLOAD.PHP
   - Prevent direct access to /uploads files.
   - Only logged-in users can download.
   - Admin can download any file.
   - Lecturer can download ONLY their own uploaded lecture.
   - Student can download any lecture.
   URL: download.php?id=LECTURE_ID
============================================================= */

include("includes/auth_check.php");
include("config/db.php");

$lectureId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($lectureId <= 0) {
    http_response_code(400);
    die("Invalid request.");
}

$stmt = $conn->prepare("SELECT id, title, file, lecturer_id FROM lectures WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $lectureId);
$stmt->execute();
$lecture = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$lecture) {
    http_response_code(404);
    die("Lecture not found.");
}

$role = $_SESSION['role'];
$uid  = (int)$_SESSION['user_id'];

$allowed = false;
if ($role === 'admin') {
    $allowed = true;
} elseif ($role === 'lecturer') {
    $allowed = ((int)$lecture['lecturer_id'] === $uid);
} else {
    $allowed = true; // student
}

if (!$allowed) {
    http_response_code(403);
    die("You do not have permission to download this file.");
}

$filename = $lecture['file'];
$filePath = __DIR__ . "/uploads/" . $filename;

if (!file_exists($filePath)) {
    http_response_code(404);
    die("File not found on server.");
}

$cleanTitle = preg_replace('/[^a-zA-Z0-9\\-_ ]/', '', $lecture['title']);
$downloadName = $cleanTitle ? ($cleanTitle . "-" . basename($filename)) : basename($filename);

header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($filePath));

readfile($filePath);
exit;