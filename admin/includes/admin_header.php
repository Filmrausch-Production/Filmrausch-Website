<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Filmrausch CMS | Backend</title>
    <link rel="icon" href="../assets/img/system/Filmrausch Icon Rund.svg" type="image/svg+xml">
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@400;500;600;700&family=Work+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/variables.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body class="admin-body">
    <?php
    $current_page   = basename($_SERVER['PHP_SELF']);
    $logoutCsrfUrl  = 'logout.php' . (isset($admin_csrf_token) && $admin_csrf_token !== '' ? '?csrf=' . rawurlencode($admin_csrf_token) : '');
    ?>
    <aside class="admin-sidebar">
        <a href="dashboard.php" class="admin-sidebar-brand">
            <img src="../assets/img/system/Filmrausch Icon Gold Transparent.svg" alt="Filmrausch">
            <span>Filmrausch CMS</span>
        </a>

        <div class="admin-nav-section">Verwaltung</div>
        <a href="dashboard.php" class="<?php echo ($current_page === 'dashboard.php') ? 'active' : ''; ?>">Dashboard</a>
        <a href="manage_pages.php" class="<?php echo ($current_page === 'manage_pages.php' || $current_page === 'edit_page.php') ? 'active' : ''; ?>">Seiten &amp; Builder</a>
        <a href="manage_navbar.php" class="<?php echo ($current_page === 'manage_navbar.php') ? 'active' : ''; ?>">Navigation &amp; Footer</a>
        <a href="manage_projects.php" class="<?php echo ($current_page === 'manage_projects.php') ? 'active' : ''; ?>">Projekte (Portfolio)</a>
        <button type="button" class="sidebar-nav-btn" onclick="openStandaloneMediaLibrary()">Medienbibliothek</button>
        <a href="manage_content.php" class="<?php echo ($current_page === 'manage_content.php') ? 'active' : ''; ?>">Globale Texte</a>

        <div class="sidebar-footer">
            <a href="../index.php" target="_blank" rel="noopener noreferrer">↗ Live-Website öffnen</a>
            <a href="manage_users.php" class="<?php echo ($current_page === 'manage_users.php') ? 'active' : ''; ?>">Benutzerkonten</a>
            <a href="<?php echo htmlspecialchars($logoutCsrfUrl, ENT_QUOTES, 'UTF-8'); ?>" class="logout-btn">Abmelden</a>
        </div>
    </aside>

    <div class="admin-main-content">
