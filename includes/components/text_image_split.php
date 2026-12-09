<?php
// includes/components/text_image_split.php
require_once __DIR__ . '/../helpers.php';

/** @var PDO|null $pdo */
$pdoConn = (isset($pdo) && $pdo instanceof PDO)
    ? $pdo
    : (($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null);

if (!isset($title, $content_html, $image_url)) {
    echo "<div style='padding:20px; color:red;'>Fehler: Fehlende Variablen für die Komponente.</div>";
    return;
}

$image = is_numeric($image_url) ? get_media($pdoConn, $image_url) : null;
if ($image && !empty($image['filename'])) {
    $img_src = '/uploads/media/' . $image['filename'];
} elseif (!is_numeric($image_url) && trim((string)$image_url) !== '') {
    $img_src = trim((string)$image_url);
} else {
    $img_src = '';
}
$alt = ($image && !empty($image['alt_text'])) ? (string)$image['alt_text'] : (string)($image_alt ?? '');
?>
<div class="about-grid">
    <img src="<?php echo htmlspecialchars($img_src, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($alt, ENT_QUOTES, 'UTF-8'); ?>" class="about-image">
    <div class="about-text">
        <?php if (!empty($title)): ?>
            <h3><?php echo htmlspecialchars((string)$title, ENT_QUOTES, 'UTF-8'); ?></h3>
        <?php endif; ?>

        <?php echo $content_html; // Der Text im HTML-Format (inkl. <p> Tags) ?>
    </div>
</div>