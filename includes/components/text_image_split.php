<?php
// components/text_image_split.php

if (!isset($title, $content_html, $image_url)) {
    echo "<div style='padding:20px; color:red;'>Fehler: Fehlende Variablen für die Komponente.</div>";
    return;
}
$image = get_media($pdo, $image_url);
$img_src = $image ? '/uploads/media/' . $image['filename'] : '/assets/img/placeholder.jpg';
$alt = $image && $image['alt_text'] ? $image['alt_text'] : htmlspecialchars($image_alt ?? '');
?>
<div class="about-grid">
    <img src="<?php echo htmlspecialchars($img_src); ?>" alt="<?php echo $alt; ?>" class="about-image">
    <div class="about-text">
        <?php if (!empty($title)): ?>
            <h3><?php echo htmlspecialchars($title); ?></h3>
        <?php endif; ?>
        
        <?php echo $content_html; // Der Text im HTML-Format (inkl. <p> Tags) ?>
    </div>
</div>