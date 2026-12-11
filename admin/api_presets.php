<?php
// admin/api_presets.php – CRUD-API für wiederverwendbare Page-Builder-Vorlagen ("Deine Presets")
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Datenbankverbindung nicht verfügbar.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// === 1. ALLE PRESETS LADEN (GET) ===
if ($method === 'GET') {
    try {
        $rows = $pdo->query("SELECT id, name, root_type, tree_json, created_at FROM presets ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        $presets = [];
        foreach ($rows as $row) {
            $decoded = json_decode((string)$row['tree_json'], true);
            if (!is_array($decoded)) {
                continue;
            }
            $presets[] = [
                'id'         => (int)$row['id'],
                'name'       => (string)$row['name'],
                'root_type'  => (string)$row['root_type'],
                'node'       => $decoded,
                'created_at' => (string)$row['created_at'],
            ];
        }
        echo json_encode(['success' => true, 'data' => $presets], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Fehler beim Laden der Presets.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// === 2. PRESET SPEICHERN ODER LÖSCHEN (POST) ===
if ($method === 'POST') {
    $payload = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        echo json_encode(['success' => false, 'message' => 'Ungültige JSON-Nutzdaten.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $action = (string)($payload['action'] ?? '');

    if ($action === 'save') {
        $name = trim((string)($payload['name'] ?? ''));
        $node = $payload['node'] ?? null;

        if ($name === '' || !is_array($node) || empty($node['type'])) {
            echo json_encode(['success' => false, 'message' => 'Bitte gib einen Preset-Namen an.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $name     = substr($name, 0, 120);
        $rootType = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$node['type']) ?: 'section';
        $treeJson = json_encode($node, JSON_UNESCAPED_UNICODE);

        try {
            $stmt = $pdo->prepare("INSERT INTO presets (name, root_type, tree_json) VALUES (?, ?, ?)");
            $stmt->execute([$name, $rootType, $treeJson]);
            $newId = (int)$pdo->lastInsertId();

            echo json_encode([
                'success' => true,
                'preset'  => [
                    'id'        => $newId,
                    'name'      => $name,
                    'root_type' => $rootType,
                    'node'      => $node,
                ],
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Speichern des Presets.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($action === 'update') {
        $id   = (int)($payload['id'] ?? 0);
        $name = isset($payload['name']) ? trim((string)$payload['name']) : '';
        $node = $payload['node'] ?? null;

        if ($id <= 0 || !is_array($node) || empty($node['type'])) {
            echo json_encode(['success' => false, 'message' => 'Ungültige Preset-Daten zum Aktualisieren.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Verhindert rekursive presetId-Verschachtelung innerhalb der Preset-Definition selbst
        unset($node['presetId'], $node['presetName']);

        $rootType = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$node['type']) ?: 'section';
        $treeJson = json_encode($node, JSON_UNESCAPED_UNICODE);

        try {
            if ($name !== '') {
                $name = substr($name, 0, 120);
                $stmt = $pdo->prepare("UPDATE presets SET name = ?, root_type = ?, tree_json = ? WHERE id = ?");
                $stmt->execute([$name, $rootType, $treeJson, $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE presets SET root_type = ?, tree_json = ? WHERE id = ?");
                $stmt->execute([$rootType, $treeJson, $id]);
            }

            $fetch = $pdo->prepare("SELECT id, name, root_type FROM presets WHERE id = ? LIMIT 1");
            $fetch->execute([$id]);
            $row = $fetch->fetch(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'preset'  => [
                    'id'        => $id,
                    'name'      => (string)($row['name'] ?? $name),
                    'root_type' => $rootType,
                    'node'      => $node,
                ],
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Aktualisieren des Presets.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($payload['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Ungültige Preset-ID.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        try {
            $pdo->prepare("DELETE FROM presets WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Löschen.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}

echo json_encode(['success' => false, 'message' => 'Ungültige Anfrage.'], JSON_UNESCAPED_UNICODE);
