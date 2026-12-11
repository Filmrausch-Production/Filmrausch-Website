<?php
// includes/cms_page_loader.php
// Zentrale Hilfsfunktionen zum Laden & Rendern von CMS-Seiten im Live-Frontend (Phase 6).

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/renderer.php';

/**
 * Prüft leichtgewichtig (ohne Session-Zwang für normale Besucher), ob aktuell ein Backend-Admin eingeloggt ist.
 */
function isCurrentVisitorLoggedInAdmin(): bool
{
    if (empty($_COOKIE['FR_ADMIN_SESS'])) {
        return false;
    }
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_name('FR_ADMIN_SESS');
        @session_start();
    }
    return !empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true && !empty($_SESSION['admin_user_id']);
}

/**
 * Sucht eine CMS-Seite anhand ihres Slugs (unterstützt auch verschachtelte Pfade wie "projekte/mein-film").
 */
function findCmsPageBySlug(PDO $pdo, string $rawSlug): ?array
{
    $cleanPath = trim($rawSlug, "/ \t\n\r\0\x0B");
    if ($cleanPath === '') {
        return null;
    }

    // Zuerst exakten Slug prüfen
    $stmt = $pdo->prepare('SELECT * FROM pages WHERE slug = ? LIMIT 1');
    $stmt->execute([$cleanPath]);
    $page = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($page) {
        return $page;
    }

    // Bei verschachtelten URLs (parent/child): letztes Segment als Slug auflösen
    if (strpos($cleanPath, '/') !== false) {
        $segments = array_values(array_filter(explode('/', $cleanPath), 'strlen'));
        $leafSlug = end($segments);
        if (is_string($leafSlug) && $leafSlug !== '') {
            $stmt->execute([$leafSlug]);
            $leafPage = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($leafPage) {
                return $leafPage;
            }
        }
    }

    return null;
}

/**
 * Rendert eine vollständige CMS-Seite inkl. Header, dynamischer SEO/OpenGraph-Tags, Block-Baum und Footer.
 * Gibt true zurück, wenn die Seite gefunden & gerendert wurde; false wenn nicht vorhanden oder nicht veröffentlicht.
 */
function renderCmsPageBySlug(?PDO $pdo, string $slug, bool $allowAdminDraft = true): bool
{
    if (!($pdo instanceof PDO)) {
        return false;
    }

    $page = findCmsPageBySlug($pdo, $slug);
    if (!$page) {
        return false;
    }

    $isVisible   = !empty($page['is_visible']);
    $isAdminView = false;

    if (!$isVisible) {
        if ($allowAdminDraft && isCurrentVisitorLoggedInAdmin()) {
            $isAdminView = true;
        } else {
            return false;
        }
    }

    $settings           = !empty($page['settings_json']) ? (json_decode((string)$page['settings_json'], true) ?: []) : [];
    $tree               = !empty($page['content_json']) ? (json_decode((string)$page['content_json'], true) ?: []) : [];
    $use_frames         = !empty($settings['use_frames']);
    $hide_navbar_on_top = !empty($settings['hide_navbar_on_top']);

    $pageContext = [
        'title' => (string)($page['title'] ?? ''),
        'slug'  => (string)($page['slug'] ?? ''),
    ];

    // Variablen für includes/header.php bereitstellen
    $is_home             = $use_frames;
    $page_title_override = $pageContext['title'];
    $base_path           = '/';
    $page_seo            = (isset($settings['seo']) && is_array($settings['seo'])) ? $settings['seo'] : [];
    $page_seo['canonical_path'] = ($pageContext['slug'] === 'home') ? '/' : ('/' . ltrim($pageContext['slug'], '/'));

    if ($isAdminView) {
        $page_seo['noindex'] = 1;
    }

    include __DIR__ . '/header.php';

    if ($isAdminView) {
        echo '<div style="position: fixed; bottom: 20px; left: 20px; z-index: 5500; background: rgba(10, 17, 24, 0.94); border: 1px solid rgba(223, 202, 155, 0.5); color: var(--gold); padding: 10px 16px; border-radius: 6px; font-size: 0.82rem; backdrop-filter: blur(8px); box-shadow: 0 10px 30px rgba(0,0,0,0.6);">'
            . '🔒 <strong>Entwurfs-Ansicht</strong> (nur für dich als Admin sichtbar) · '
            . '<a href="/admin/edit_page.php?id=' . (int)$page['id'] . '" style="color: var(--white); text-decoration: underline;">Im Builder öffnen</a>'
            . '</div>';
    }

    echo '<main class="cms-page-content">';
    if (is_array($tree) && !empty($tree)) {
        echo renderPageTree($tree, $pageContext);
    } else {
        echo '<section style="min-height: 60vh; display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; padding: 60px 20px;">'
            . '<h1 style="color: var(--gold); font-size: 2.4rem; margin-bottom: 12px;">' . htmlspecialchars($pageContext['title'], ENT_QUOTES, 'UTF-8') . '</h1>'
            . '<p style="opacity: 0.7;">Diese Seite befindet sich aktuell im Aufbau.</p>'
            . '</section>';
    }
    echo '</main>';

    include __DIR__ . '/footer.php';
    return true;
}

/**
 * Rendert eine cineastische 404-Fehlerseite im Filmrausch-Look.
 */
function renderCms404Page(): void
{
    if (!headers_sent()) {
        http_response_code(404);
    }
    $is_home             = false;
    $hide_navbar_on_top  = false;
    $page_title_override = 'Seite nicht gefunden (404)';
    $base_path           = '/';
    $page_seo            = [
        'meta_title'        => '404 – Szene nicht gefunden | Filmrausch Production',
        'meta_description'  => 'Die angeforderte Seite existiert leider nicht oder wurde verschoben.',
        'noindex'           => 1,
        'disable_canonical' => true,
    ];

    include __DIR__ . '/header.php';
    ?>
    <main class="subpage-main" style="justify-content: center; min-height: 78vh;">
        <p style="color: var(--gold); letter-spacing: 3px; text-transform: uppercase; font-size: 0.85rem; margin-bottom: 12px;">Frame Missing · 404</p>
        <h1 style="margin-bottom: 18px;">Diese Szene wurde geschnitten.</h1>
        <p style="margin-bottom: 32px; opacity: 0.78;">Die aufgerufene Adresse existiert nicht oder ist noch nicht veröffentlicht.</p>
        <a href="/" class="btn trigger-aperture">Zurück zur Startseite</a>
    </main>
    <?php
    include __DIR__ . '/footer.php';
}
