<?php
// includes/components/project_card.php
if (!isset($project_title)) {
    echo "<div style='padding:20px; color:red;'>Fehler: Fehlender Projekttitel für die Projekt-Karte.</div>";
    return;
}

require_once __DIR__ . '/../helpers.php';

/** @var PDO|null $pdo */
$pdoConn = (isset($pdo) && $pdo instanceof PDO)
    ? $pdo
    : (($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null);

// 1. Bildquelle auflösen: Primär Poster (Hochformat), Fallback auf Cover (16:9) oder direkte URL
$img_src        = '';
$primaryMediaId = !empty($poster_image_id) ? $poster_image_id : ($cover_image_id ?? ($image_url ?? null));

if (!empty($primaryMediaId)) {
    if (is_numeric($primaryMediaId)) {
        $media   = get_media($pdoConn, $primaryMediaId);
        $img_src = $media ? '/uploads/media/' . $media['filename'] : '';
    } else {
        $img_src = (string)$primaryMediaId;
    }
}

// Falls Poster gewählt war, aber die Mediendatei nicht mehr existiert -> zusätzlich Cover prüfen
if ($img_src === '' && !empty($poster_image_id) && !empty($cover_image_id) && is_numeric($cover_image_id)) {
    $fallbackMedia = get_media($pdoConn, $cover_image_id);
    if ($fallbackMedia) {
        $img_src = '/uploads/media/' . $fallbackMedia['filename'];
    }
}

// 2. Kompakte Meta-Zeile wie auf index.php aufbauen ("2025 • 15 Min • Dokumentarfilm")
$metaParts = [];
if (!empty($release_year) && is_numeric($release_year)) {
    $metaParts[] = (int)$release_year;
}
if (!empty($duration) && is_numeric($duration) && (int)$duration > 0) {
    $metaParts[] = (int)$duration . ' Min';
} elseif (!empty($duration) && !is_numeric($duration)) {
    $metaParts[] = trim((string)$duration);
}
if (!empty($category) && trim((string)$category) !== '') {
    $metaParts[] = trim((string)$category);
}

$metaLine = implode(' • ', $metaParts);

// Fallback für statische Aufrufe (z. B. Sandbox), die nur ein kurzes $project_meta oder kurzes $project_desc übergeben
if ($metaLine === '' && !empty($project_meta)) {
    $metaLine = trim((string)$project_meta);
} elseif ($metaLine === '' && !empty($project_desc) && strlen((string)$project_desc) <= 45) {
    $metaLine = trim((string)$project_desc);
}

// 3. Szenenbilder-Galerie für die Desktop-Hover-Diashow auflösen
$galleryUrls = [];
if (!empty($gallery_json) && $pdoConn !== null) {
    $rawIds = is_array($gallery_json) ? $gallery_json : json_decode((string)$gallery_json, true);
    if (is_array($rawIds) && !empty($rawIds)) {
        $galleryItems = get_media_multiple($pdoConn, $rawIds);
        foreach ($galleryItems as $gItem) {
            if (!empty($gItem['filename'])) {
                $galleryUrls[] = '/uploads/media/' . $gItem['filename'];
            }
        }
    }
}

$useAperture  = isset($project_use_aperture) ? (bool)$project_use_aperture : true;
$disableLink  = !empty($project_disable_link);
$extraAttrs   = isset($project_extra_attrs) ? (string)$project_extra_attrs : '';
$cardClasses  = trim('comp-project-card ' . ($useAperture ? 'trigger-aperture ' : '') . ($extra_card_classes ?? ''));
$galleryAttr  = !empty($galleryUrls)
    ? ' data-gallery="' . htmlspecialchars(json_encode($galleryUrls, JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') . '"'
    : '';
$bgStyle      = $img_src !== ''
    ? ' style="background-image: url(\'' . htmlspecialchars($img_src, ENT_QUOTES, 'UTF-8') . '\');"'
    : '';
$defaultBgAttr = $img_src !== ''
    ? ' data-default-bg="' . htmlspecialchars($img_src, ENT_QUOTES, 'UTF-8') . '"'
    : '';
?>
<?php if ($disableLink): ?>
<div class="<?php echo htmlspecialchars($cardClasses, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $galleryAttr; ?>>
    <div class="card-image"<?php echo $defaultBgAttr . $bgStyle; ?>></div>
    <div class="project-card-caption">
        <div class="project-card-title"><?php echo htmlspecialchars((string)$project_title, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php if ($metaLine !== ''): ?>
            <div class="project-card-meta"><?php echo htmlspecialchars($metaLine, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
    </div>
</div>
<?php else: ?>
<a href="<?php echo htmlspecialchars($project_link ?? '#', ENT_QUOTES, 'UTF-8'); ?>" class="<?php echo htmlspecialchars($cardClasses, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $galleryAttr . $extraAttrs; ?>>
    <div class="card-image"<?php echo $defaultBgAttr . $bgStyle; ?>></div>
    <div class="project-card-caption">
        <div class="project-card-title"><?php echo htmlspecialchars((string)$project_title, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php if ($metaLine !== ''): ?>
            <div class="project-card-meta"><?php echo htmlspecialchars($metaLine, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
    </div>
</a>
<?php endif; ?>
