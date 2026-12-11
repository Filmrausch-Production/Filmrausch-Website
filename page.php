<?php
// page.php – Zentraler Frontend-Router für alle im Page Builder erstellten CMS-Seiten (saubere URLs via .htaccess)
require_once __DIR__ . '/includes/cms_page_loader.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;

$requestedSlug = trim((string)($_GET['slug'] ?? ''), "/ \t\n\r\0\x0B");

if ($requestedSlug === '' || !renderCmsPageBySlug($pdo, $requestedSlug, true)) {
    renderCms404Page();
}
