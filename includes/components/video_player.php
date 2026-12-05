<?php
if (!isset($video_title) || !isset($cover_image)) {
    echo "<p>Fehler: Die Variablen \$video_title oder \$cover_image sind nicht gesetzt.</p>";
    return;
}
$image = get_media($pdo, $cover_image);
$img_src = $image ? '/uploads/media/' . $image['filename'] : '';
?>
<div class="comp-video-player" style="background-image: url('<?php echo htmlspecialchars($img_src); ?>');">
    <div class="video-overlay">
        <div class="play-button">
            <!-- Simples SVG Play Icon -->
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polygon points="5 3 19 12 5 21 5 3"></polygon>
            </svg>
        </div>
        <div class="video-title"><?php echo htmlspecialchars($video_title); ?></div>
    </div>
</div>