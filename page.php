<?php
// page.php – Zentraler Frontend-Router für alle CMS-Seiten sowie System-/Fehlerseiten (404, 403, 500, Wartung)
require_once __DIR__ . '/includes/cms_page_loader.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;

$errorParam = trim((string)($_GET['error'] ?? ''));
if ($errorParam === '403') {
    renderCmsSystemPage($pdo, '403', 403);
    exit;
}
if ($errorParam === '404') {
    renderCmsSystemPage($pdo, '404', 404);
    exit;
}
if ($errorParam === '500') {
    renderCmsSystemPage($pdo, '500', 500);
    exit;
}

$requestedSlug = trim((string)($_GET['slug'] ?? ''), "/ \t\n\r\0\x0B");

if ($requestedSlug === '' || !renderCmsPageBySlug($pdo, $requestedSlug, true)) {
    renderCms404Page($pdo);
}
