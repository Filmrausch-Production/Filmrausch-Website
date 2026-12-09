<?php
// includes/header.php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

if (!isset($base_path)) {
    $scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $base_path  = (strpos($scriptPath, '/admin/') !== false) ? '../' : '';
}
$doc_title = !empty($page_title_override)
    ? $page_title_override . ' | Filmrausch Production'
    : 'Filmrausch Production | Cinematic Storytelling';
?>
<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <!-- Der Titel wird später in Phase 5 dynamisch gemacht -->
    <title><?php echo htmlspecialchars($doc_title, ENT_QUOTES, 'UTF-8'); ?></title>

    <!-- Favicon -->
    <link rel="icon" href="<?php echo $base_path; ?>assets/img/system/Filmrausch Icon Rund.svg" type="image/svg+xml">

    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@400;500;700&family=Work+Sans:wght@300;400;500&display=swap" rel="stylesheet">

    <!-- CSS Stylesheets -->
    <link rel="stylesheet" href="<?php echo $base_path; ?>assets/css/variables.css">
    <link rel="stylesheet" href="<?php echo $base_path; ?>assets/css/style.css">
    <link rel="stylesheet" href="<?php echo $base_path; ?>assets/css/components.css">
    <link rel="stylesheet" href="<?php echo $base_path; ?>assets/css/responsive.css">
</head>

<body class="<?php echo (isset($is_home) && $is_home) ? 'page-home' : 'page-sub'; ?>">
    <!-- Dynamisches Filmkorn Overlay -->
    <div class="film-grain"></div>

    <!-- Blende (Aperture) -->
    <div class="aperture-overlay" id="aperture"></div>

    <!-- Navbar & Hamburger Menu -->
    <?php include __DIR__ . '/components/navbar.php'; ?>
    <!-- Ränder (Film Border) -->
    <div class="film-border top" id="fb-top"></div>
    <div class="film-border bottom" id="fb-bottom"></div>
    <div class="film-border left" id="fb-left"></div>
    <div class="film-border right" id="fb-right"></div>

    <!-- Wrapper für alles, was gescrollt werden kann -->
    <div class="scroll-container" id="main-scroll">