<?php
// admin/api_media.php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/auth.php'; // Schutz, damit nur Admins Bilder hochladen können

header('Content-Type: application/json; charset=utf-8');

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    echo json_encode(['success' => false, 'message' => 'Datenbankverbindung nicht verfügbar.']);
    exit;
}

$action = $_REQUEST['action'] ?? '';

// === 1. BILD HOCHLADEN ===
if ($action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['file'])) {
        echo json_encode(['success' => false, 'message' => 'Keine Datei empfangen (evtl. Server-Limit post_max_size überschritten).']);
        exit;
    }
    if ($_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        $errCode = (int)$_FILES['file']['error'];
        $maxSize = ini_get('upload_max_filesize') ?: '2M';
        $errMsg  = ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE)
            ? "Datei ist zu groß (Server-Limit: {$maxSize})."
            : "Upload-Fehler (Code {$errCode}).";
        echo json_encode(['success' => false, 'message' => $errMsg]);
        exit;
    }

    $file = $_FILES['file'];
    $allowed_mimes = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png'  => ['png'],
        'image/webp' => ['webp'],
        'image/gif'  => ['gif'],
    ];

    // Echte serverseitige Bild-Header-Prüfung (funktioniert mit & ohne ext-fileinfo)
    $detected_mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected_mime = (string)finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
        }
    }
    if ($detected_mime === '' && function_exists('getimagesize')) {
        $imgInfo = @getimagesize($file['tmp_name']);
        if (is_array($imgInfo) && !empty($imgInfo['mime'])) {
            $detected_mime = (string)$imgInfo['mime'];
        }
    }
    if ($detected_mime === '' && function_exists('mime_content_type')) {
        $detected_mime = (string)mime_content_type($file['tmp_name']);
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset($allowed_mimes[$detected_mime]) || !in_array($ext, $allowed_mimes[$detected_mime], true)) {
        echo json_encode(['success' => false, 'message' => 'Nur gültige JPG-, PNG-, WEBP- und GIF-Dateien erlaubt.']);
        exit;
    }

    $original_name = pathinfo($file['name'], PATHINFO_FILENAME);

    $clean_name = preg_replace('/[^a-z0-9_-]/', '-', strtolower($original_name));
    $clean_name = preg_replace('/-+/', '-', $clean_name);
    $clean_name = trim($clean_name, '-');

    $timestamp = date('Ymd-His');

    $filename = $clean_name . '_' . $timestamp . '.' . $ext;

    $upload_dir = '../uploads/media/';
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

    if (move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
        $stmt = $pdo->prepare("INSERT INTO media (filename, alt_text, comment) VALUES (?, '', '')");
        $stmt->execute([$filename]);

        echo json_encode(['success' => true, 'media_id' => $pdo->lastInsertId(), 'filename' => $filename]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Dateisystem-Fehler.']);
    }
    exit;
}

// === 2. BILDER ABRUFEN ===
if ($action === 'get_media' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->query("SELECT * FROM media ORDER BY created_at DESC");
    $media = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'data' => $media]);
    exit;
}

// === 3. METADATEN UPDATEN (unterstützt Einzel- & Mehrfach-Bearbeitung ohne Datenverlust) ===
if ($action === 'update_media' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id      = (int)($_POST['id'] ?? 0);
    $updates = [];
    $params  = [];

    if (array_key_exists('alt_text', $_POST)) {
        $updates[] = 'alt_text = ?';
        $params[]  = trim((string)$_POST['alt_text']);
    }
    if (array_key_exists('comment', $_POST)) {
        $updates[] = 'comment = ?';
        $params[]  = trim((string)$_POST['comment']);
    }
    if (array_key_exists('tags', $_POST)) {
        $updates[] = 'tags = ?';
        $params[]  = trim((string)$_POST['tags']);
    }

    if ($id > 0 && !empty($updates)) {
        $params[] = $id;
        $stmt     = $pdo->prepare('UPDATE media SET ' . implode(', ', $updates) . ' WHERE id = ?');
        $stmt->execute($params);
    }

    echo json_encode(['success' => true]);
    exit;
}

// === 4. BILD LÖSCHEN ===
if ($action === 'delete_media' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);

    $stmt = $pdo->prepare("SELECT filename FROM media WHERE id = ?");
    $stmt->execute([$id]);
    $filename = $stmt->fetchColumn();

    if ($filename) {
        $filepath = '../uploads/media/' . $filename;
        if (file_exists($filepath)) unlink($filepath); // Datei vom Server löschen

        $pdo->prepare("DELETE FROM media WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Bild nicht gefunden.']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Ungültige Aktion.']);
