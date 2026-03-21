<?php
// Start session on every page that includes this file
session_start();

// If user is not logged in, redirect to login page
if(!isset($_SESSION['user_id'])){
    header("Location: index.php");
    exit();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Lecture Sharing System</title>

    <!-- Link to main stylesheet -->
    <link rel="stylesheet" href="css/style.css">
</head>

<body>

<!-- Top Navigation Bar -->
<div class="navbar">

    <!-- System Logo / Name -->
    <div class="logo">
        Local Lecture Sharing & Communication System
    </div>

    <!-- Navigation Links -->
    <div class="nav-links">
        <a href="dashboard.php">Dashboard</a>
        <a href="messages.php">Messages</a>
        <a href="announcements.php">Announcements</a>
        
        <!-- Dark Mode Toggle Button -->
        <button type="button" class="theme-toggle-btn" id="headerThemeToggle" onclick="toggleHeaderTheme()" title="Toggle Light/Dark Mode">
            <i class="fas fa-moon" id="headerThemeIcon"></i>
        </button>
        
        <a href="logout.php" class="logout">Logout</a>
    </div>

</div>

<!-- Main Content Wrapper -->
<div class="container">

<script>
/* Dark Mode Toggle for header.php */
function toggleHeaderTheme() {
    const body = document.body;
    const themeIcon = document.getElementById('headerThemeIcon');
    
    body.classList.toggle('dark-mode');
    document.documentElement.classList.toggle('dark-mode');
    
    if (body.classList.contains('dark-mode')) {
        localStorage.setItem('theme', 'dark');
        if (themeIcon) {
            themeIcon.classList.remove('fa-moon');
            themeIcon.classList.add('fa-sun');
        }
    } else {
        localStorage.setItem('theme', 'light');
        if (themeIcon) {
            themeIcon.classList.remove('fa-sun');
            themeIcon.classList.add('fa-moon');
        }
    }
}

// Initialize theme on page load
if (localStorage.getItem('theme') === 'dark' || 
    (!localStorage.getItem('theme') && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
    document.body.classList.add('dark-mode');
    document.documentElement.classList.add('dark-mode');
    document.addEventListener('DOMContentLoaded', function() {
        const themeIcon = document.getElementById('headerThemeIcon');
        if (themeIcon) {
            themeIcon.classList.remove('fa-moon');
            themeIcon.classList.add('fa-sun');
        }
    });
}
</script>
