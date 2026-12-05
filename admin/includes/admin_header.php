<?php
/*/require_once '../../includes/db.php';
require_once '../../includes/helpers.php';/**/
?>
<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <title>Filmrausch CMS | Dashboard</title>
    <link rel="stylesheet" href="../assets/css/variables.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="icon" href="../assets/img/system/Filmrausch Icon Rund.svg" type="image/svg+xml">
    <style>
        .admin-body {
            margin: 0;
            font-family: var(--font-body);
            background-color: var(--navy);
            color: white;
            display: flex;
            min-height: 100vh;
        }

        .admin-sidebar {
            width: 250px;
            background: rgba(0, 0, 0, 0.4);
            border-right: 1px solid rgba(223, 202, 155, 0.1);
            padding: 20px;
            display: flex;
            flex-direction: column;
        }

        .admin-sidebar h2 {
            color: var(--gold);
            font-family: var(--font-heading);
            font-size: 1.2rem;
            text-transform: uppercase;
            margin-bottom: 30px;
            letter-spacing: 2px;
        }

        .admin-sidebar a {
            color: white;
            text-decoration: none;
            padding: 12px 15px;
            margin-bottom: 8px;
            border-radius: 4px;
            transition: 0.3s;
            border-left: 3px solid transparent;
        }

        .admin-sidebar a:hover,
        .admin-sidebar a.active {
            background: rgba(223, 202, 155, 0.05);
            color: var(--gold);
            border-left: 3px solid var(--gold);
        }

        .logout-btn {
            margin-top: auto;
            color: #ff6b6b !important;
            border-left-color: transparent !important;
        }

        .logout-btn:hover {
            background: rgba(255, 107, 107, 0.1);
        }
        
        .admin-main-content {
            flex: 1;
            padding: 40px;
            overflow-y: auto;
        }

        h1 {
            color: var(--gold);
            font-family: var(--font-heading);
            font-weight: normal;
            margin-top: 0;
        }

        .card {
            background: rgba(255, 255, 255, 0.03);
            padding: 25px;
            border-radius: 8px;
            border: 1px solid rgba(223, 202, 155, 0.1);
            margin-bottom: 20px;
        }
    </style>
</head>

<body class="admin-body">
    <?php
    // Findet heraus, auf welcher Seite wir uns gerade befinden (z.B. 'manage_content.php')
    $current_page = basename($_SERVER['PHP_SELF']);
    ?>
    <div class="admin-sidebar">
        <h2>Filmrausch CMS</h2>
        <a href="dashboard.php" class="<?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>">Dashboard</a>
        <a href="manage_projects.php" class="<?php echo ($current_page == 'manage_projects.php') ? 'active' : ''; ?>">Projekte (Portfolio)</a>
        <a href="manage_content.php" class="<?php echo ($current_page == 'manage_content.php') ? 'active' : ''; ?>">Website-Texte</a>
        <a href="manage_pages.php" class="<?php echo ($current_page == 'manage_pages.php' || $current_page == 'edit_page.php') ? 'active' : ''; ?>">Seiten</a>
        <a href="media_test.php" class="<?php echo ($current_page == 'media_test.php') ? 'active' : ''; ?>">MedienTest</a>
        <a href="logout.php" class="logout-btn">Logout</a>
    </div>

    <div class="admin-main-content">