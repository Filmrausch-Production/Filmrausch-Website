<?php
// admin/api_media.php – Enterprise Medien-API (Bilder, Videos MP4/WebM, SVG, GD-Optimierung, Projektbezug & Verwendungs-Check)
ob_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

$GLOBALS['fr_media_json_sent'] = false;

function respondMediaJson(array $payload, int $statusCode = 200): void
{
    $GLOBALS['fr_media_json_sent'] = true;
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

register_shutdown_function(function (): void {
    if (!empty($GLOBALS['fr_media_json_sent'])) {
        return;
    }
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        $msg = 'Server-Fehler beim Verarbeiten der Datei.';
        if (stripos((string)$err['message'], 'memory') !== false) {
            $msg = 'Bild ist für die automatische Server-Optimierung zu groß (Arbeitsspeicher-Limit). Aktiviere „Original behalten“ oder verkleinere das Bild vorher.';
        }
        echo json_encode(['success' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    }
});

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    respondMediaJson(['success' => false, 'message' => 'Datenbankverbindung nicht verfügbar.'], 500);
}

$action = $_REQUEST['action'] ?? '';

/**
 * Konvertiert PHP-Byte-Angaben wie "128M" oder "512K" in Bytes (-1 bei unbegrenzt).
 */
function parsePhpMemoryBytes(string $val): int
{
    $val = trim($val);
    if ($val === '' || $val === '-1') {
        return -1;
    }
    $unit = strtolower(substr($val, -1));
    $num  = (float)$val;
    if ($unit === 'g') {
        return (int)($num * 1024 * 1024 * 1024);
    }
    if ($unit === 'm') {
        return (int)($num * 1024 * 1024);
    }
    if ($unit === 'k') {
        return (int)($num * 1024);
    }
    return (int)$num;
}

/**
 * Erkennt den echten MIME-Typ einer hochgeladenen Datei über finfo, getimagesize und Magic-Bytes.
 */
function detectUploadedMimeType(string $tmpPath, string $ext): string
{
    $detected = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected = (string)finfo_file($finfo, $tmpPath);
            finfo_close($finfo);
        }
    }

    if ($detected === '' && function_exists('getimagesize')) {
        $imgInfo = @getimagesize($tmpPath);
        if (is_array($imgInfo) && !empty($imgInfo['mime'])) {
            $detected = (string)$imgInfo['mime'];
        }
    }

    if ($detected === '' || $detected === 'application/octet-stream' || $detected === 'text/plain' || $detected === 'text/xml') {
        $head = @file_get_contents($tmpPath, false, null, 0, 512);
        if (is_string($head) && $head !== '') {
            if ($ext === 'mp4' && strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp') {
                return 'video/mp4';
            }
            if ($ext === 'webm' && strncmp($head, "\x1A\x45\xDF\xA3", 4) === 0) {
                return 'video/webm';
            }
            if ($ext === 'svg' && stripos($head, '<svg') !== false) {
                return 'image/svg+xml';
            }
        }
    }

    return strtolower($detected);
}

/**
 * Bereinigt hochgeladene SVG-Dateien gegen XSS (<script>, <foreignObject>, on*-Handler, javascript:-URIs).
 */
function sanitizeSvgContent(string $svg): string
{
    $svg = (string)preg_replace('#<(script|iframe|object|embed|foreignObject|audio|video)\b[^>]*>.*?</\1>#is', '', $svg);
    $svg = (string)preg_replace('#<(script|iframe|object|embed|foreignObject)\b[^>]*/?>#is', '', $svg);
    $svg = (string)preg_replace('/\s+on[a-zA-Z0-9_-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $svg);
    $svg = (string)preg_replace('/\b(href|xlink:href|src)\s*=\s*(["\']?)\s*(?:javascript|vbscript|data:text\/html)[^"\'>\s]*\2/i', '', $svg);
    return $svg;
}

/**
 * Optimiert große JPG/PNG/WEBP-Bilder optional per GD auf max. 2560 px Kantenlänge und Web-Kompression
 * sowie optional automatische Konvertierung in platzsparendes WebP (inkl. voller Alpha-Transparenz).
 */
function optimizeUploadedImage(string &$destPath, string &$filename, string &$mime, int $maxDim = 2560, bool $convertToWebp = false): bool
{
    if (!extension_loaded('gd')) {
        return false;
    }
    $info = @getimagesize($destPath);
    if (!is_array($info) || empty($info[0]) || empty($info[1])) {
        return false;
    }
    $origW    = (int)$info[0];
    $origH    = (int)$info[1];
    $origSize = (int)(@filesize($destPath) ?: 0);

    $wantWebp = $convertToWebp
        && function_exists('imagewebp')
        && in_array($mime, ['image/jpeg', 'image/png'], true);

    // Kleine Bilder (< 2560 px und < 350 KB) ohne WebP-Konvertierung nicht unnötig neu komprimieren
    if (!$wantWebp && $origW <= $maxDim && $origH <= $maxDim && $origSize > 0 && $origSize < 350 * 1024) {
        return false;
    }

    // Speicher-Schutz: Verhindert PHP-OOM-Fatal-Errors bei sehr hochauflösenden PNGs/JPGs (z. B. 128M Limit auf KonsoleH)
    $memLimit = parsePhpMemoryBytes((string)ini_get('memory_limit'));
    if ($memLimit > 0) {
        $previewW = $origW;
        $previewH = $origH;
        if ($origW > $maxDim || $origH > $maxDim) {
            $previewScale = min($maxDim / $origW, $maxDim / $origH);
            $previewW     = max(1, (int)round($origW * $previewScale));
            $previewH     = max(1, (int)round($origH * $previewScale));
        }
        $estimatedBytes = (int)(($origW * $origH * 5) + ($previewW * $previewH * 5) + (20 * 1024 * 1024));
        $availableBytes = $memLimit - memory_get_usage(true);
        if ($estimatedBytes >= $availableBytes) {
            return false;
        }
    }

    $srcImg = null;
    if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
        $srcImg = @imagecreatefromjpeg($destPath);
    } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
        $srcImg = @imagecreatefrompng($destPath);
    } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
        $srcImg = @imagecreatefromwebp($destPath);
    }
    if (!$srcImg) {
        return false;
    }

    // EXIF-Orientierung bei Handy-/Kamera-JPGs automatisch korrigieren
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($destPath);
        $ori  = isset($exif['Orientation']) ? (int)$exif['Orientation'] : 1;
        if ($ori === 3) {
            $srcImg = imagerotate($srcImg, 180, 0);
        } elseif ($ori === 6) {
            $srcImg = imagerotate($srcImg, -90, 0);
            [$origW, $origH] = [$origH, $origW];
        } elseif ($ori === 8) {
            $srcImg = imagerotate($srcImg, 90, 0);
            [$origW, $origH] = [$origH, $origW];
        }
    }

    $targetW = $origW;
    $targetH = $origH;
    $resized = false;
    if ($origW > $maxDim || $origH > $maxDim) {
        $scale   = min($maxDim / $origW, $maxDim / $origH);
        $targetW = max(1, (int)round($origW * $scale));
        $targetH = max(1, (int)round($origH * $scale));
        $resized = true;
    }

    $dstImg = imagecreatetruecolor($targetW, $targetH);
    if ($mime === 'image/png' || $mime === 'image/webp' || $wantWebp) {
        imagealphablending($dstImg, false);
        imagesavealpha($dstImg, true);
        $transparent = imagecolorallocatealpha($dstImg, 0, 0, 0, 127);
        imagefilledrectangle($dstImg, 0, 0, $targetW, $targetH, $transparent);
    }
    imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $targetW, $targetH, imagesx($srcImg), imagesy($srcImg));

    $tmpOut = $destPath . '.opt';
    $saved  = false;
    if ($wantWebp) {
        $saved = @imagewebp($dstImg, $tmpOut, 84);
    } elseif ($mime === 'image/jpeg') {
        $saved = @imagejpeg($dstImg, $tmpOut, 85);
    } elseif ($mime === 'image/png') {
        $saved = @imagepng($dstImg, $tmpOut, 7);
    } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
        $saved = @imagewebp($dstImg, $tmpOut, 84);
    }

    if (PHP_VERSION_ID < 80500 && function_exists('imagedestroy')) {
        @imagedestroy($srcImg);
        @imagedestroy($dstImg);
    }
    unset($srcImg, $dstImg);

    if ($saved && is_file($tmpOut)) {
        $newSize = (int)(@filesize($tmpOut) ?: 0);
        if ($resized || ($newSize > 0 && $newSize < $origSize)) {
            if ($wantWebp) {
                $newFilename = preg_replace('/\.[^.]+$/', '.webp', $filename);
                $newDestPath = dirname($destPath) . DIRECTORY_SEPARATOR . $newFilename;
                if (@rename($tmpOut, $newDestPath)) {
                    @unlink($destPath);
                    $destPath = $newDestPath;
                    $filename = (string)$newFilename;
                    $mime     = 'image/webp';
                    return true;
                }
                @unlink($tmpOut);
                return false;
            }
            @rename($tmpOut, $destPath);
            return true;
        }
        @unlink($tmpOut);
    }
    return false;
}

/**
 * Ermittelt alle Verwendungen eines Mediums in Projekten und CMS-Seiten.
 */
function findMediaUsages(PDO $pdo, int $mediaId, string $filename): array
{
    $usages = [];

    // 1. Projekte prüfen (Poster, Cover, Szenenbilder-Galerie, Video-URL)
    $pStmt = $pdo->query("SELECT id, title, poster_image_id, cover_image_id, gallery_json, video_url FROM projects");
    foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $proj) {
        $pTitle = (string)$proj['title'];
        if ((int)($proj['poster_image_id'] ?? 0) === $mediaId) {
            $usages[] = ['type' => 'Projekt', 'label' => $pTitle, 'role' => 'Film-Poster'];
        }
        if ((int)($proj['cover_image_id'] ?? 0) === $mediaId) {
            $usages[] = ['type' => 'Projekt', 'label' => $pTitle, 'role' => '16:9 Cover'];
        }
        if (!empty($proj['gallery_json'])) {
            $gIds = json_decode((string)$proj['gallery_json'], true);
            if (is_array($gIds) && in_array($mediaId, array_map('intval', $gIds), true)) {
                $usages[] = ['type' => 'Projekt', 'label' => $pTitle, 'role' => 'Szenenbilder-Galerie'];
            }
        }
        if ($filename !== '' && !empty($proj['video_url']) && strpos((string)$proj['video_url'], $filename) !== false) {
            $usages[] = ['type' => 'Projekt', 'label' => $pTitle, 'role' => 'Projekt-Video'];
        }
    }

    // 2. CMS-Seiten prüfen (content_json & SEO OpenGraph)
    $pgStmt   = $pdo->query("SELECT id, title, slug, content_json, settings_json FROM pages");
    $idRegex  = '/"(?:media_id|bg_media_id|cover_media_id)"\s*:\s*"?' . $mediaId . '"?(?=[,\}\]])/';
    $galRegex = '/"images"\s*:\s*\[[^\]]*\b' . $mediaId . '\b[^\]]*\]/';
    foreach ($pgStmt->fetchAll(PDO::FETCH_ASSOC) as $pg) {
        $pgTitle = (string)$pg['title'] . ' (/' . (string)$pg['slug'] . ')';
        $cJson   = (string)($pg['content_json'] ?? '');
        $sJson   = (string)($pg['settings_json'] ?? '');

        $inContent = ($cJson !== '') && (
            preg_match($idRegex, $cJson)
            || preg_match($galRegex, $cJson)
            || ($filename !== '' && strpos($cJson, $filename) !== false)
        );
        if ($inContent) {
            $usages[] = ['type' => 'Seite', 'label' => $pgTitle, 'role' => 'Page-Builder-Inhalt'];
        }

        if ($sJson !== '') {
            $sArr = json_decode($sJson, true);
            if (is_array($sArr) && (int)($sArr['seo']['og_image_id'] ?? 0) === $mediaId) {
                $usages[] = ['type' => 'Seite', 'label' => $pgTitle, 'role' => 'SEO Social-Share-Bild'];
            }
        }
    }

    return $usages;
}

// === 1. MEDIUM HOCHLADEN (BILD, VIDEO MP4/WEBM ODER SVG) ===
if ($action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (function_exists('frIsScopeInMaintenance') && frIsScopeInMaintenance('media')) {
        respondMediaJson(['success' => false, 'message' => 'Medien-Uploads sind aktuell wegen aktiver Medien-Wartung pausiert.'], 503);
    }
    if (!isset($_FILES['file'])) {
        $postMax = ini_get('post_max_size') ?: '50M';
        echo json_encode(['success' => false, 'message' => "Keine Datei empfangen (Server-Limit post_max_size: {$postMax})."]);
        exit;
    }
    if ($_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        $errCode = (int)$_FILES['file']['error'];
        $maxSize = ini_get('upload_max_filesize') ?: '50M';
        $errMsg  = ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE)
            ? "Datei ist zu groß (Server-Limit: {$maxSize})."
            : "Upload-Fehler (Code {$errCode}).";
        echo json_encode(['success' => false, 'message' => $errMsg]);
        exit;
    }

    $file = $_FILES['file'];
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    $allowedMap = [
        'image/jpeg'    => ['exts' => ['jpg', 'jpeg'], 'type' => 'image'],
        'image/png'     => ['exts' => ['png'],         'type' => 'image'],
        'image/webp'    => ['exts' => ['webp'],        'type' => 'image'],
        'image/gif'     => ['exts' => ['gif'],         'type' => 'image'],
        'image/svg+xml' => ['exts' => ['svg'],         'type' => 'image'],
        'video/mp4'     => ['exts' => ['mp4'],         'type' => 'video'],
        'video/webm'    => ['exts' => ['webm'],        'type' => 'video'],
    ];

    $detectedMime = detectUploadedMimeType($file['tmp_name'], $ext);
    if (!isset($allowedMap[$detectedMime]) || !in_array($ext, $allowedMap[$detectedMime]['exts'], true)) {
        echo json_encode([
            'success' => false,
            'message' => 'Erlaubt sind JPG, PNG, WEBP, GIF, SVG sowie Videos im MP4- oder WebM-Format.',
        ]);
        exit;
    }

    $mediaType    = $allowedMap[$detectedMime]['type'];
    $originalName = pathinfo($file['name'], PATHINFO_FILENAME);
    $cleanName    = preg_replace('/[^a-z0-9_-]/', '-', strtolower($originalName));
    $cleanName    = trim((string)preg_replace('/-+/', '-', (string)$cleanName), '-') ?: 'media';
    $filename     = $cleanName . '_' . date('Ymd-His') . '_' . substr(bin2hex(random_bytes(3)), 0, 6) . '.' . $ext;

    $uploadDir = __DIR__ . '/../uploads/media/';
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true)) {
        if (is_file(__DIR__ . '/../includes/alerts.php')) {
            require_once __DIR__ . '/../includes/alerts.php';
            frSendServiceAlert('media_storage_error', 'Medien-Speicher: Upload-Ordner konnte nicht erstellt werden', $uploadDir);
        }
        respondMediaJson(['success' => false, 'message' => 'Upload-Ordner uploads/media/ konnte nicht erstellt werden (Schreibrechte prüfen).'], 500);
    }
    if (!is_writable($uploadDir)) {
        if (is_file(__DIR__ . '/../includes/alerts.php')) {
            require_once __DIR__ . '/../includes/alerts.php';
            frSendServiceAlert('media_storage_error', 'Medien-Speicher: Upload-Ordner nicht beschreibbar', $uploadDir);
        }
        respondMediaJson(['success' => false, 'message' => 'Upload-Ordner uploads/media/ ist nicht beschreibbar (Schreibrechte prüfen).'], 500);
    }
    $destPath = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        respondMediaJson(['success' => false, 'message' => 'Dateisystem-Fehler beim Speichern der hochgeladenen Datei.'], 500);
    }

    $optimized    = false;
    $keepOriginal = !empty($_POST['keep_original']);
    $convertWebp  = !empty($_POST['convert_webp']);

    if ($detectedMime === 'image/svg+xml') {
        $rawSvg = (string)@file_get_contents($destPath);
        @file_put_contents($destPath, sanitizeSvgContent($rawSvg));
    } elseif ($mediaType === 'image' && !$keepOriginal && in_array($detectedMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        $optimized = optimizeUploadedImage($destPath, $filename, $detectedMime, 2560, $convertWebp);
    }

    $fileSize = (int)(@filesize($destPath) ?: 0);
    $width    = null;
    $height   = null;
    if ($mediaType === 'image' && $detectedMime !== 'image/svg+xml') {
        $dim = @getimagesize($destPath);
        if (is_array($dim)) {
            $width  = (int)$dim[0];
            $height = (int)$dim[1];
        }
    }

    $projectId = (!empty($_POST['project_id']) && is_numeric($_POST['project_id']) && (int)$_POST['project_id'] > 0)
        ? (int)$_POST['project_id']
        : null;

    try {
        $stmt = $pdo->prepare("
            INSERT INTO media (filename, media_type, mime_type, file_size, width, height, alt_text, comment, tags, project_id)
            VALUES (?, ?, ?, ?, ?, ?, '', '', '', ?)
        ");
        $stmt->execute([$filename, $mediaType, $detectedMime, $fileSize, $width, $height, $projectId]);
    } catch (\Throwable $e) {
        @unlink($destPath);
        error_log('api_media.php upload DB error: ' . $e->getMessage());
        respondMediaJson(['success' => false, 'message' => 'Datenbankfehler beim Speichern der Mediendaten.'], 500);
    }

    respondMediaJson([
        'success'    => true,
        'media_id'   => (int)$pdo->lastInsertId(),
        'filename'   => $filename,
        'media_type' => $mediaType,
        'file_size'  => $fileSize,
        'width'      => $width,
        'height'     => $height,
        'optimized'  => $optimized,
    ]);
}

// === 2. MEDIEN & PROJEKT-LISTE ABRUFEN ===
if ($action === 'get_media' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->query("
        SELECT m.*, p.title AS project_title
        FROM media m
        LEFT JOIN projects p ON m.project_id = p.id
        ORDER BY m.created_at DESC, m.id DESC
    ");
    $media    = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $projects = $pdo->query("SELECT id, title FROM projects ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success'          => true,
        'data'             => $media,
        'projects'         => $projects,
        'max_upload_label' => ini_get('upload_max_filesize') ?: '50M',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// === 3. VERWENDUNGS-CHECK (WO WIRD DIESES MEDIUM GENUTZT?) ===
if ($action === 'get_usage' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => true, 'usages' => []]);
        exit;
    }
    $fStmt = $pdo->prepare("SELECT filename FROM media WHERE id = ? LIMIT 1");
    $fStmt->execute([$id]);
    $filename = (string)($fStmt->fetchColumn() ?: '');

    $usages = findMediaUsages($pdo, $id, $filename);
    echo json_encode(['success' => true, 'usages' => $usages], JSON_UNESCAPED_UNICODE);
    exit;
}

// === 4. METADATEN UPDATEN (EINZEL- & MEHRFACH-BEARBEITUNG) ===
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
    if (array_key_exists('project_id', $_POST)) {
        $rawPid    = trim((string)$_POST['project_id']);
        $updates[] = 'project_id = ?';
        $params[]  = ($rawPid !== '' && is_numeric($rawPid) && (int)$rawPid > 0) ? (int)$rawPid : null;
    }

    if ($id > 0 && !empty($updates)) {
        $params[] = $id;
        $stmt     = $pdo->prepare('UPDATE media SET ' . implode(', ', $updates) . ' WHERE id = ?');
        $stmt->execute($params);
    }

    echo json_encode(['success' => true]);
    exit;
}

// === 5. MEDIUM LÖSCHEN ===
if ($action === 'delete_media' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);

    $stmt = $pdo->prepare("SELECT filename FROM media WHERE id = ?");
    $stmt->execute([$id]);
    $filename = $stmt->fetchColumn();

    if ($filename) {
        $filepath = __DIR__ . '/../uploads/media/' . $filename;
        if (is_file($filepath)) {
            @unlink($filepath);
        }
        $pdo->prepare("DELETE FROM media WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Medium nicht gefunden.']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Ungültige Aktion.']);
