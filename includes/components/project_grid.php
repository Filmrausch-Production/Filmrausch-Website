<?php
// includes/components/project_grid.php
// Erwartete Parameter: $featured_only (Boolean/1/0, optional), $limit (Int, optional)

require_once __DIR__ . '/../helpers.php';

/** @var PDO|null $pdo */
$pdoConn = (isset($pdo) && $pdo instanceof PDO)
    ? $pdo
    : (($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null);

if ($pdoConn === null) {
    echo '<p style="color: rgba(255,255,255,0.5); font-style: italic;">Datenbankverbindung nicht verfügbar.</p>';
    return;
}

// Standardwerte setzen, falls nichts übergeben wurde
$is_featured = !empty($featured_only) ? 1 : 0;
$max_items   = (!empty($limit) && (int)$limit > 0) ? (int)$limit : 100;

$query = "SELECT * FROM projects WHERE is_visible = 1";
if ($is_featured) {
    $query .= " AND is_featured = 1";
}
$query .= " ORDER BY id DESC LIMIT :limit";

$stmt = $pdoConn->prepare($query);
$stmt->bindValue(':limit', $max_items, PDO::PARAM_INT);
$stmt->execute();
$grid_projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="comp-project-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 24px; padding: 40px 0;">
    <?php if (count($grid_projects) > 0): ?>
        <?php foreach ($grid_projects as $gp):
            $project_title   = (string)($gp['title'] ?? '');
            $project_desc    = truncate_text($gp['description'] ?? '', 100, '...');
            $poster_image_id = $gp['poster_image_id'] ?? null;
            $cover_image_id  = $gp['cover_image_id'] ?? null;
            $image_url       = $poster_image_id ?: $cover_image_id;
            $release_year    = $gp['release_year'] ?? null;
            $duration        = $gp['duration'] ?? null;
            $category        = $gp['category'] ?? null;
            $gallery_json    = $gp['gallery_json'] ?? null;
            $project_link    = !empty($gp['slug'])
                ? '/screening-room.php?project=' . rawurlencode((string)$gp['slug'])
                : '#';
            include __DIR__ . '/project_card.php';
        endforeach; ?>
    <?php else: ?>
        <p style="color: rgba(255,255,255,0.5); font-style: italic;">Aktuell sind hier noch keine Projekte verfügbar.</p>
    <?php endif; ?>
</div>