<?php
// admin/api_blocks.php – Lädt & speichert Page-Builder-Bäume inkl. automatischer Versions-Historie (letzte 10 Stände)
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    echo json_encode(['success' => false, 'message' => 'Datenbankverbindung nicht verfügbar.']);
    exit;
}

function ensurePageRevisionsTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS page_revisions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            page_id INT NOT NULL,
            content_json LONGTEXT NOT NULL,
            saved_by VARCHAR(120) NOT NULL DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_page_created (page_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function snapshotPageRevision(PDO $pdo, int $pageId, string $savedBy): void
{
    ensurePageRevisionsTable($pdo);
    $curStmt = $pdo->prepare("SELECT content_json FROM pages WHERE id = ? LIMIT 1");
    $curStmt->execute([$pageId]);
    $prevJson = (string)($curStmt->fetchColumn() ?? '');
    if (trim($prevJson) === '' || trim($prevJson) === '[]') {
        return;
    }

    $ins = $pdo->prepare("INSERT INTO page_revisions (page_id, content_json, saved_by) VALUES (?, ?, ?)");
    $ins->execute([$pageId, $prevJson, $savedBy]);

    // Maximal 10 letzte Revisionen pro Seite behalten
    $keepStmt = $pdo->prepare("SELECT id FROM page_revisions WHERE page_id = ? ORDER BY id DESC LIMIT 10");
    $keepStmt->execute([$pageId]);
    $keepIds = $keepStmt->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($keepIds)) {
        $placeholders = implode(',', array_fill(0, count($keepIds), '?'));
        $del = $pdo->prepare("DELETE FROM page_revisions WHERE page_id = ? AND id NOT IN ({$placeholders})");
        $del->execute(array_merge([$pageId], array_map('intval', $keepIds)));
    }
}

$method = $_SERVER['REQUEST_METHOD'];

// === 1. REVISIONEN AUFLISTEN ODER BAUM LADEN (GET) ===
if ($method === 'GET') {
    $action  = (string)($_GET['action'] ?? '');
    $page_id = (int)($_GET['page_id'] ?? 0);
    if (!$page_id) {
        echo json_encode(['success' => false, 'message' => 'Keine Seiten-ID übergeben.']);
        exit;
    }

    if ($action === 'list_revisions') {
        try {
            ensurePageRevisionsTable($pdo);
            $stmt = $pdo->prepare("SELECT id, saved_by, created_at, CHAR_LENGTH(content_json) AS size_bytes FROM page_revisions WHERE page_id = ? ORDER BY id DESC LIMIT 10");
            $stmt->execute([$page_id]);
            echo json_encode(['success' => true, 'revisions' => $stmt->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            echo json_encode(['success' => false, 'message' => 'Revisionen konnten nicht geladen werden.']);
        }
        exit;
    }

    $stmt = $pdo->prepare("SELECT content_json FROM pages WHERE id = ?");
    $stmt->execute([$page_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row && !empty($row['content_json'])) {
        $tree = json_decode($row['content_json'], true);
        echo json_encode(['success' => true, 'tree' => is_array($tree) ? $tree : []], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode(['success' => true, 'tree' => []]);
    }
    exit;
}

// === 2. BAUM SPEICHERN ODER REVISION WIEDERHERSTELLEN (POST) ===
if ($method === 'POST') {
    $data    = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $action  = (string)($data['action'] ?? '');
    $savedBy = trim((string)($_SESSION['admin_display_name'] ?? $_SESSION['admin_user'] ?? 'Admin'));

    if ($action === 'restore_revision') {
        $revId  = (int)($data['revision_id'] ?? 0);
        $pageId = (int)($data['page_id'] ?? 0);
        if ($revId <= 0 || $pageId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Ungültige Revisions-ID.']);
            exit;
        }
        try {
            ensurePageRevisionsTable($pdo);
            $revStmt = $pdo->prepare("SELECT content_json FROM page_revisions WHERE id = ? AND page_id = ? LIMIT 1");
            $revStmt->execute([$revId, $pageId]);
            $revJson = $revStmt->fetchColumn();
            if ($revJson === false) {
                echo json_encode(['success' => false, 'message' => 'Revision nicht gefunden.']);
                exit;
            }
            // Aktuellen Stand vorher selbst sichern, damit auch das Wiederherstellen rückgängig gemacht werden kann
            snapshotPageRevision($pdo, $pageId, $savedBy . ' (vor Wiederherstellung)');
            $pdo->prepare("UPDATE pages SET content_json = ? WHERE id = ?")->execute([$revJson, $pageId]);
            echo json_encode(['success' => true, 'tree' => json_decode((string)$revJson, true) ?: []], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            error_log('[Filmrausch api_blocks restore] ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Fehler beim Wiederherstellen.']);
        }
        exit;
    }

    $page_id = (int)($data['page_id'] ?? 0);
    $tree    = $data['tree'] ?? [];

    if (!$page_id) {
        echo json_encode(['success' => false, 'message' => 'Fehler: Keine Seiten-ID übergeben.']);
        exit;
    }

    try {
        snapshotPageRevision($pdo, $page_id, $savedBy);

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
    } catch (Throwable $e) {
        error_log('[Filmrausch api_blocks POST] ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Speichern der Blöcke.']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Ungültige Anfrage.']);
