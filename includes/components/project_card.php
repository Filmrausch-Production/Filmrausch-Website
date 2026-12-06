<?php
// includes/components/project_card.php
if (!isset($project_title, $project_desc)) {
    echo "<div style='padding:20px; color:red;'>Fehler: Fehlende Variablen für die Projekt-Karte.</div>";
    return;
}

require_once __DIR__ . '/../helpers.php';

$img_src = '';
if (!empty($image_url)) {
    if (is_numeric($image_url)) {
        $image   = get_media($pdo ?? null, $image_url);
        $img_src = $image ? '/uploads/media/' . $image['filename'] : '';
    } else {
        $img_src = (string)$image_url;
    }
}

$short_desc  = truncate_text((string)$project_desc, 110, '...');
$cardClasses = trim('comp-project-card trigger-aperture ' . ($extra_card_classes ?? ''));
?>
<a href="<?php echo htmlspecialchars($project_link ?? '#', ENT_QUOTES, 'UTF-8'); ?>" class="<?php echo htmlspecialchars($cardClasses, ENT_QUOTES, 'UTF-8'); ?>">
    <div class="card-image"<?php echo $img_src !== '' ? ' style="background-image: url(\'' . htmlspecialchars($img_src, ENT_QUOTES, 'UTF-8') . '\');"' : ''; ?>></div>
    <div class="card-overlay">
        <h3><?php echo htmlspecialchars((string)$project_title, ENT_QUOTES, 'UTF-8'); ?></h3>
        <?php if ($short_desc !== ''): ?>
            <p><?php echo htmlspecialchars($short_desc, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>
        <span class="card-play-btn">Projekt ansehen →</span>
    </div>
</a>
