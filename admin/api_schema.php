<?php
// admin/api_schema.php
require_once 'auth.php';
require_once '../includes/db.php';
require_once '../includes/schema.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Methode nicht erlaubt.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($pdo)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Datenbankverbindung nicht verfügbar.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $schema = getAllowedDatabaseSchema($pdo);
    echo json_encode([
        'success' => true,
        'schema'  => $schema,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Fehler beim Abrufen des Datenbank-Schemas.',
    ], JSON_UNESCAPED_UNICODE);
}
