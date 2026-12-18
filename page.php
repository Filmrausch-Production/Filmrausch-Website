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

if ($requestedSlug !== '' && renderCmsPageBySlug($pdo, $requestedSlug, true)) {
    exit;
}

// 301-Weiterleitungen prüfen, bevor 404 ausgeliefert wird
if ($requestedSlug !== '' && $pdo instanceof PDO) {
    try {
        $normSlug = strtolower($requestedSlug);
        $rStmt = $pdo->prepare("SELECT id, target_url, status_code FROM redirects WHERE source_slug = ? LIMIT 1");
        $rStmt->execute([$normSlug]);
        $redir = $rStmt->fetch(PDO::FETCH_ASSOC);
        if ($redir && !empty($redir['target_url'])) {
            require_once __DIR__ . '/includes/helpers.php';
            $safeTarget = sanitize_url((string)$redir['target_url'], '/');
            $code = ((int)($redir['status_code'] ?? 301) === 302) ? 302 : 301;
            $pdo->prepare("UPDATE redirects SET hits = hits + 1 WHERE id = ?")->execute([(int)$redir['id']]);
            header('Location: ' . $safeTarget, true, $code);
            exit;
        }
    } catch (\Throwable $e) {
    }
}

renderCms404Page($pdo);
