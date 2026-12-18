<?php
// admin/api_blocks.php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    echo json_encode(['success' => false, 'message' => 'Datenbankverbindung nicht verfügbar.']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// === 1. BAUM LESEN (GET) ===
if ($method === 'GET') {
    $page_id = isset($_GET['page_id']) ? (int)$_GET['page_id'] : 0;
    
    if (!$page_id) {
        echo json_encode(['success' => false, 'message' => 'Keine Seiten-ID übergeben.']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT content_json FROM pages WHERE id = ?");
        $stmt->execute([$page_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Den gespeicherten String direkt als JSON parsen und zurückgeben
        $tree = !empty($row['content_json']) ? json_decode($row['content_json'], true) : [];
        echo json_encode(['success' => true, 'data' => $tree]);
    } catch (Exception $e) {
        error_log('[Filmrausch api_blocks GET] ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Laden der Blöcke.']);
    }
    exit;
}

// === 2. BAUM SPEICHERN (POST) ===
if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $page_id = (int)($data['page_id'] ?? 0);
    $tree = $data['tree'] ?? [];

    if (!$page_id) {
        echo json_encode(['success' => false, 'message' => 'Fehler: Keine Seiten-ID übergeben.']);
        exit;
    }

    try {
        // Den gesamten Baum in einen JSON-String verwandeln
        $json_string = json_encode($tree, JSON_UNESCAPED_UNICODE);
        
        $stmt = $pdo->prepare("UPDATE pages SET content_json = ? WHERE id = ?");
        $stmt->execute([$json_string, $page_id]);

        // Automatischen HTML-Snapshot für Startseite & 503-Wartungsseite im Hintergrund aktuell halten
        if (function_exists('frGenerateStaticSnapshot')) {
            $slugStmt = $pdo->prepare("SELECT slug FROM pages WHERE id = ? LIMIT 1");
            $slugStmt->execute([$page_id]);
            $savedSlug = (string)$slugStmt->fetchColumn();
            if ($savedSlug === 'home') {
                frGenerateStaticSnapshot($pdo, 'home', 'index_backup.html');
            }
            $mCfg = function_exists('frGetMaintenanceConfig') ? frGetMaintenanceConfig() : [];
            $active503 = (string)($mCfg['active_503_slug'] ?? 'system-wartung');
            if ($savedSlug !== '' && ($savedSlug === $active503 || $savedSlug === 'system-wartung' || $savedSlug === 'system-coming-soon')) {
                frGenerateStaticSnapshot($pdo, $active503, 'maintenance_snapshot.html');
            }
        }
        
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        error_log('[Filmrausch api_blocks POST] ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Speichern der Blöcke.']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Ungültige Anfrage.']);