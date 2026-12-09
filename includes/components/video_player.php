<?php
// includes/components/video_player.php
require_once __DIR__ . '/../helpers.php';

/** @var PDO|null $pdo */
$pdoConn = (isset($pdo) && $pdo instanceof PDO)
    ? $pdo
    : (($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null);

if (!isset($video_title) || !isset($cover_image)) {
    echo "<p>Fehler: Die Variablen \$video_title oder \$cover_image sind nicht gesetzt.</p>";
    return;
}

$image = is_numeric($cover_image) ? get_media($pdoConn, $cover_image) : null;
if ($image && !empty($image['filename'])) {
    $img_src = '/uploads/media/' . $image['filename'];
} elseif (!is_numeric($cover_image) && trim((string)$cover_image) !== '') {
    $img_src = trim((string)$cover_image);
} else {
    $img_src = '';
}
?>
<div class="comp-video-player" style="background-image: url('<?php echo htmlspecialchars($img_src, ENT_QUOTES, 'UTF-8'); ?>');">
    <div class="video-overlay">
        <div class="play-button">
            <!-- Simples SVG Play Icon -->
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polygon points="5 3 19 12 5 21 5 3"></polygon>
            </svg>
        </div>
        <div class="video-title"><?php echo htmlspecialchars((string)$video_title, ENT_QUOTES, 'UTF-8'); ?></div>
    </div>
</div>