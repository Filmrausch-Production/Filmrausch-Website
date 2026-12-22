<?php
// includes/header.php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

/** @var PDO|null $pdo */
$pdoConn = (isset($pdo) && $pdo instanceof PDO)
    ? $pdo
    : (($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null);

if (!isset($base_path)) {
    $scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $base_path  = (strpos($scriptPath, '/admin/') !== false) ? '../' : '';
}

// === PHASE 5: DYNAMISCHE SEO- & OPENGRAPH-METADATEN ===
$seoConfig = (isset($page_seo) && is_array($page_seo)) ? $page_seo : [];

$customMetaTitle = trim((string)($seoConfig['meta_title'] ?? ''));
if ($customMetaTitle !== '') {
    $doc_title = $customMetaTitle;
} elseif (!empty($page_title_override)) {
    $doc_title = trim((string)$page_title_override) . ' | Filmrausch Production';
} else {
    $doc_title = 'Filmrausch Production | Cinematic Storytelling';
}

$defaultMetaDesc = 'Filmrausch Production aus Rostock – Experimental, Cinematic Storytelling für Kultur, Event, Imagefilm und Dokumentarfilm.';
$metaDescription = trim((string)($seoConfig['meta_description'] ?? ''));
if ($metaDescription === '') {
    $metaDescription = $defaultMetaDesc;
}

$isNoindex = !empty($seoConfig['noindex']);

// Basis-Origin für absolute Canonical- & OpenGraph-URLs (WhatsApp, LinkedIn & X benötigen absolute URLs)
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
$hostHeader = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
$siteOrigin = $hostHeader !== '' ? (($isHttps ? 'https://' : 'http://') . $hostHeader) : '';

$canonicalUrl = '';
if ($siteOrigin !== '' && empty($seoConfig['disable_canonical'])) {
    if (!empty($seoConfig['canonical_path'])) {
        $canonicalUrl = $siteOrigin . '/' . ltrim((string)$seoConfig['canonical_path'], '/');
    } elseif (!empty($_SERVER['REQUEST_URI'])) {
        $reqPath      = strtok((string)$_SERVER['REQUEST_URI'], '?') ?: '/';
        $canonicalUrl = $siteOrigin . $reqPath;
    }
}

// OpenGraph-Bild auflösen (Media-ID aus der Mediathek oder direkte URL)
$ogImageUrl = '';
$rawOgImage = $seoConfig['og_image_id'] ?? ($seoConfig['og_image_url'] ?? null);
if (!empty($rawOgImage)) {
    if (is_numeric($rawOgImage) && (int)$rawOgImage > 0 && $pdoConn !== null) {
        $ogMedia = get_media($pdoConn, (int)$rawOgImage);
        if ($ogMedia && !empty($ogMedia['filename'])) {
            $relOgPath  = '/uploads/media/' . $ogMedia['filename'];
            $ogImageUrl = $siteOrigin !== '' ? ($siteOrigin . $relOgPath) : $relOgPath;
        }
    } elseif (is_string($rawOgImage) && trim($rawOgImage) !== '') {
        $trimmedOg  = trim($rawOgImage);
        $ogImageUrl = preg_match('/^https?:\/\//i', $trimmedOg)
            ? $trimmedOg
            : ($siteOrigin !== '' ? $siteOrigin . '/' . ltrim($trimmedOg, '/') : $trimmedOg);
    }
}
$twitterCardType = $ogImageUrl !== '' ? 'summary_large_image' : 'summary';

// Leichtgewichtiger Admin-Check vor HTML-Ausgabe (nur wenn Admin-Session-Cookie existiert)
$is_logged_in_admin = false;
if (!empty($_COOKIE['FR_ADMIN_SESS'])) {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_name('FR_ADMIN_SESS');
        @session_start();
    }
    $is_logged_in_admin = !empty($_SESSION['admin_logged_in'])
        && $_SESSION['admin_logged_in'] === true
        && !empty($_SESSION['admin_user_id']);
}
?>
<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($doc_title, ENT_QUOTES, 'UTF-8'); ?></title>
    <meta name="description" content="<?php echo htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8'); ?>">
    <?php if ($isNoindex): ?>
        <meta name="robots" content="noindex, nofollow">
    <?php endif; ?>
    <?php if ($canonicalUrl !== ''): ?>
        <link rel="canonical" href="<?php echo htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endif; ?>

    <!-- OpenGraph / Social Media Vorschau -->
    <meta property="og:type" content="website">
    <meta property="og:locale" content="de_DE">
    <meta property="og:site_name" content="Filmrausch Production">
    <meta property="og:title" content="<?php echo htmlspecialchars($doc_title, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8'); ?>">
    <?php if ($canonicalUrl !== ''): ?>
        <meta property="og:url" content="<?php echo htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endif; ?>
    <?php if ($ogImageUrl !== ''): ?>
        <meta property="og:image" content="<?php echo htmlspecialchars($ogImageUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endif; ?>

    <!-- Twitter / X Card -->
    <meta name="twitter:card" content="<?php echo $twitterCardType; ?>">
    <meta name="twitter:title" content="<?php echo htmlspecialchars($doc_title, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="twitter:description" content="<?php echo htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8'); ?>">
    <?php if ($ogImageUrl !== ''): ?>
        <meta name="twitter:image" content="<?php echo htmlspecialchars($ogImageUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endif; ?>

    <!-- Favicons (Google Search, Browser & Apple Touch – 48/96/192 px PNG + /favicon.ico) -->
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="48x48" href="<?php echo htmlspecialchars($base_path . 'assets/img/system/favicon-48x48.png', ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="icon" type="image/png" sizes="96x96" href="<?php echo htmlspecialchars($base_path . 'assets/img/system/favicon-96x96.png', ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="icon" type="image/png" sizes="192x192" href="<?php echo htmlspecialchars($base_path . 'assets/img/system/favicon-192x192.png', ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?php echo htmlspecialchars($base_path . 'assets/img/system/apple-touch-icon.png', ENT_QUOTES, 'UTF-8'); ?>">

    <!-- Lokale Schriftarten (DSGVO-konform, kein externer Google-Abruf) -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/fonts.css', $base_path), ENT_QUOTES, 'UTF-8'); ?>">

    <!-- CSS Stylesheets -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/variables.css', $base_path), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/style.css', $base_path), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/responsive.css', $base_path), ENT_QUOTES, 'UTF-8'); ?>">
    <?php if (!empty($is_home) && $siteOrigin !== ''):
        $jsonLd = [
            '@context'    => 'https://schema.org',
            '@type'       => ['Organization', 'LocalBusiness'],
            'name'        => 'Filmrausch Production',
            'url'         => $siteOrigin . '/',
            'logo'        => $siteOrigin . '/assets/img/system/favicon-192x192.png',
            'email'       => 'anfrage@filmrausch-production.com',
            'description' => $metaDescription,
            'address'     => [
                '@type'           => 'PostalAddress',
                'addressLocality' => 'Rostock',
                'addressRegion'   => 'Mecklenburg-Vorpommern',
                'addressCountry'  => 'DE',
            ],
            'areaServed'  => ['Rostock', 'Mecklenburg-Vorpommern', 'Deutschland'],
            'sameAs'      => [
                'https://instagram.com/filmrausch_production',
                'https://youtube.com/@filmrauschproduction',
                'https://vimeo.com/user255892985',
            ],
        ];
    ?>
    <script type="application/ld+json"><?php echo json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
    <?php endif; ?>
</head>

<?php
$bodyFrameClass = (isset($is_home) && $is_home) ? 'page-home' : 'page-sub';
if (isset($hide_navbar_on_top)) {
    $navModeClass = $hide_navbar_on_top ? 'navbar-reveal-on-scroll' : 'navbar-always-visible';
} else {
    // Rückwärtskompatibler Fallback für statische PHP-Seiten (index.php vs. Unterseiten)
    $navModeClass = (isset($is_home) && $is_home) ? 'navbar-reveal-on-scroll' : 'navbar-always-visible';
}
?>
<body class="<?php echo $bodyFrameClass . ' ' . $navModeClass; ?>">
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
