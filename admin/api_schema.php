<?php
// admin/api_schema.php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/schema.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Methode nicht erlaubt.'], JSON_UNESCAPED_UNICODE);
    exit;
}

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Datenbankverbindung nicht verfügbar.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $schema = getAllowedDatabaseSchema($pdo);

    // Seitenliste für den Action-Router (alle CMS-Seiten mit sauberen URLs)
    $pagesList = [];
    $stmt      = $pdo->query("SELECT id, title, slug, is_visible FROM pages ORDER BY title ASC");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $slug = trim((string)($p['slug'] ?? ''));
        if ($slug === '') {
            continue;
        }
        $cleanUrl     = ($slug === 'home') ? '/' : ('/' . $slug);
        $statusSuffix = empty($p['is_visible']) ? ' [Entwurf]' : '';
        $pagesList[]  = [
            'url'   => $cleanUrl,
            'label' => $p['title'] . ' (' . $cleanUrl . ')' . $statusSuffix,
            'group' => 'CMS-Seiten',
        ];
    }

    echo json_encode([
        'success' => true,
        'schema'  => $schema,
        'pages'   => $pagesList,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Fehler beim Abrufen des Datenbank-Schemas.',
    ], JSON_UNESCAPED_UNICODE);
}
