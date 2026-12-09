<?php
// includes/components/gallery.php
require_once __DIR__ . '/../helpers.php';

/** @var PDO|null $pdo */
$pdoConn = (isset($pdo) && $pdo instanceof PDO)
    ? $pdo
    : (($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null);

if (!isset($images)) {
    echo "<p>Keine Bilder für die Galerie verfügbar.</p>";
    return;
}

$rawList = is_string($images) ? json_decode($images, true) : $images;
if (!is_array($rawList) || empty($rawList)) {
    echo "<p>Keine Bilder für die Galerie verfügbar.</p>";
    return;
}

// Unterstützt sowohl Media-IDs aus der Mediathek als auch direkte Bild-URLs (z. B. Sandbox)
$numericIds = [];
$directUrls = [];
foreach ($rawList as $entry) {
    if (is_numeric($entry) && (int)$entry > 0) {
        $numericIds[] = (int)$entry;
    } elseif (is_string($entry) && trim($entry) !== '') {
        $directUrls[] = trim($entry);
    }
}

$resolvedUrls = [];
if (!empty($numericIds)) {
    foreach (get_media_multiple($pdoConn, $numericIds) as $item) {
        if (!empty($item['filename'])) {
            $resolvedUrls[] = '/uploads/media/' . $item['filename'];
        }
    }
}
$resolvedUrls = array_merge($resolvedUrls, $directUrls);
?>
<?php if (!empty($title)): ?>
    <h2><?php echo htmlspecialchars((string)$title, ENT_QUOTES, 'UTF-8'); ?></h2>
<?php endif; ?>
<?php if (!empty($subTitle)): ?>
    <p><?php echo htmlspecialchars((string)$subTitle, ENT_QUOTES, 'UTF-8'); ?></p>
<?php endif; ?>
<div class="comp-gallery" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 18px; padding: 20px 0;">
    <?php foreach ($resolvedUrls as $imgUrl): ?>
        <img src="<?php echo htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="" loading="lazy" style="width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 6px;">
    <?php endforeach; ?>
</div>