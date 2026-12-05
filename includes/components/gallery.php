<?php
// components/gallery.php
if (!isset($images) || !is_array($images)) {
    echo "<p>Keine Bilder für die Galerie verfügbar.</p>";
    return;
}
$gallery_ids = is_string($images) ? json_decode($images, true) : $images;
$media_items = get_media_multiple($pdo, $gallery_ids);
?>
<?php if (!empty($title)): ?>
    <h2><?php echo htmlspecialchars($title); ?></h2>
<?php endif; ?>
<?php if (!empty($subTitle)): ?>
    <p><?php echo htmlspecialchars($subTitle); ?></p>
<?php endif; ?>
<div class="carousel-container" style="display: flex; gap: 20px; overflow-x: auto; padding: 20px 0;">
    <?php foreach ($media_items as $item): ?>
        <div class="project-card" style="background-image: url('/uploads/media/<?php echo htmlspecialchars($item['filename']); ?>');"></div>
    <?php endforeach; ?>
</div>