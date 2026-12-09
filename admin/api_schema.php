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

    // Einmalige Seitenliste für den Action-Router (Fetch Once, Read Locally)
    $pagesList = [
        ['url' => '/index.php', 'label' => 'Startseite (/index.php)', 'group' => 'Systemseiten'],
        ['url' => '/screening-room.php', 'label' => 'Screening Room (/screening-room.php)', 'group' => 'Systemseiten'],
        ['url' => '/ueber-uns.php', 'label' => 'Über uns (/ueber-uns.php)', 'group' => 'Systemseiten'],
        ['url' => '/impressum.php', 'label' => 'Impressum (/impressum.php)', 'group' => 'Systemseiten'],
        ['url' => '/datenschutz.php', 'label' => 'Datenschutz (/datenschutz.php)', 'group' => 'Systemseiten'],
        ['url' => '/agb.php', 'label' => 'AGB (/agb.php)', 'group' => 'Systemseiten'],
    ];

    $stmt = $pdo->query("SELECT id, title, slug, is_visible FROM pages ORDER BY title ASC");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $slug = trim((string)($p['slug'] ?? ''));
        if ($slug === '') {
            continue;
        }
        $statusSuffix = empty($p['is_visible']) ? ' [Entwurf]' : '';
        $pagesList[]  = [
            'url'   => '/' . $slug,
            'label' => $p['title'] . ' (/' . $slug . ')' . $statusSuffix,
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
