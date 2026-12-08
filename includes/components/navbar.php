<?php
$nav_base = (strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/admin/') !== false) ? '../' : '';
?>
<nav class="navbar" id="navbar">
    <a href="<?php echo $nav_base; ?>index.php" class="navbar-brand">
        <img src="<?php echo $nav_base; ?>assets/img/system/Filmrausch Icon Gold Transparent.svg" alt="Filmrausch Production">
        <span>Filmrausch Production</span>
    </a>

    <div class="hamburger" id="hamburger">
        <span></span>
        <span></span>
        <span></span>
    </div>

    <div class="navbar-links" id="navbar-links">
        <a href="<?php echo $nav_base; ?>screening-room.php">Projekte</a>
        <a href="<?php echo $nav_base; ?>ueber-uns.php">Über uns</a>
        <a href="<?php echo $nav_base; ?>index.php#frame-5" onclick="handleContactClick(event)">Kontakt</a>
        <a href="https://calendar.app.google/9WKEB1dGEfzeYQnq8" target="_blank" style="color: var(--gold);">Termin buchen</a>
    </div>
</nav>
