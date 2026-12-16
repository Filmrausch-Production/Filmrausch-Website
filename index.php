<?php
require_once __DIR__ . '/includes/cms_page_loader.php';
/** @var PDO|null $pdo */
$pdo = $pdo ?? null;

// Fallback-Routing für lokalen PHP-Dev-Server (php -S / 127.0.0.1:8080), der .htaccess ignoriert
$reqPath = trim((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
if ($reqPath !== '' && strtolower($reqPath) !== 'index.php') {
    if (!renderCmsPageBySlug($pdo, $reqPath, true)) {
        renderCms404Page();
    }
    exit;
}

// Sobald eine CMS-Seite mit Slug "home" veröffentlicht (Online) ist, übernimmt das CMS automatisch die Startseite!
if (renderCmsPageBySlug($pdo, 'home', false)) {
    exit;
}
$is_home = true;
?>
<?php include __DIR__ . '/includes/header.php'; ?>

<!-- FRAME 01 -->
<section class="frame" id="frame-1">
    <div class="logo-mask" id="intro-mask"></div>

    <div class="hero-content">
        <h1 class="hero-logo">
            <img src="assets/img/system/Filmrausch Logo Breit V2 Gold Transparent.svg" alt="Filmrausch Production">
        </h1>
    </div>

    <div class="scroll-indicator arrow-down" onclick="scrollToFrame('2')">
        [ Roll Film ]
    </div>
</section>

<!-- FRAME 02 (Letterbox Trenner) -->
<section class="frame" id="frame-2">
    <h2>Experimental, Cinematic Storytelling</h2>
    <p>Wir glauben daran, dass gute Filme nicht durch riesige Budgets, sondern durch starke Visionen entstehen. Von der ersten Idee bis zum letzten Frame im Color Grading setzen wir auf eine persönliche Handschrift, echtes Handwerk und ein Sounddesign, das unter die Haut geht. Ob rohe Dokumentation, atmosphärisches Kulturevent oder der nächste Schritt für dein Start-up – wir kreieren Filme, die bleiben.</p>
</section>

<!-- FRAME 03 (Split Layout) -->
<section class="frame" id="frame-3">

    <div class="frame-3-split">
        <!-- Linke Hälfte: Karussell -->
        <div class="carousel-col">
            <h2>Selected Cuts</h2>
            <div class="carousel-container" id="carousel">
                <div class="project-card" style="background: var(--navy);">
                    <div class="project-title">
                        Selected Cuts
                        <div class="project-desc">Projekte folgen im Screening Room</div>
                    </div>
                </div>
            </div>
            <div class="carousel-dots" id="dots-container"></div>
        </div>

        <!-- Rechte Hälfte / Mobile Overlay: Dynamischer Text mit HoDs -->
        <div class="info-col" id="info-col">
            <div class="mobile-info-close" onclick="closeMobileInfo()">×</div>
            <div id="info-container">
                <div class="hod-list" id="info-hods">
                    <strong>Regie & Sound:</strong> Shiva<br>
                    <strong>Kamera & Schnitt:</strong> Kaya
                </div>
                <p id="info-desc">Ein pulsierender Rückblick auf das diesjährige Kultur Festival. Rohe Emotionen, dichte Atmosphären und ein Sounddesign, das die Energie der Live-Auftritte direkt auf den Bildschirm transportiert.</p>
            </div>
        </div>
    </div>

    <div class="frame-3-bottom">
        <a href="#" class="btn trigger-aperture">Screening Room betreten</a>
    </div>

    <div class="scroll-indicator arrow-down" onclick="scrollToFrame('4')">
        [ Next Frame ]
    </div>
</section>

<!-- FRAME 04 -->
<section class="frame" id="frame-4">
    <?php
    /* */
    $image_url = "";
    $image_alt = "Shiva und Kaya";
    $title = "Behind the Lens";
    $content_html = "<p>Hinter Filmrausch Production stehen Shiva und Kaya. Unser Fokus liegt auf der perfekten Symbiose aus organischem Bild und gewaltigem Sounddesign.</p><p>Am Set arbeiten wir professionell, aber immer nahbar und mit einer entspannten Atmosphäre.</p>";
    include 'includes/components/text_image_split.php';/**/
    ?>
    <div class="scroll-indicator arrow-down" onclick="scrollToFrame('5')">
        [ Your Frame ]
    </div>
</section>

<!-- FRAME 05 -->
<section class="frame" id="frame-5">
    <?php
    $title = "Your Frame";
    $subTitle = "Dieser Frame ist noch frei - bereit für deine Idee und unsere gemeinsame Umsetzung.";
    include 'includes/components/contact_form.php';
    ?>
    <div class="scroll-indicator arrow-up" onclick="scrollToFrame('1')">
        [ First Frame ]
    </div>
</section>

<?php include('includes/footer.php'); ?>