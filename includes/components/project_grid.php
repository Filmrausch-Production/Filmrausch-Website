<?php
// includes/components/project_grid.php
// Erwartete Parameter aus dem JSON: $featured_only (Boolean/1/0), $limit (Int)

global $pdo; // Stellt sicher, dass die Datenbankverbindung verfügbar ist
require_once __DIR__ . '/../helpers.php';

// Standardwerte setzen, falls nichts übergeben wurde
$is_featured = !empty($featured_only) ? 1 : 0;
$max_items = (!empty($limit) && (int)$limit > 0) ? (int)$limit : 100;

// Dynamische SQL-Abfrage aufbauen (nur sichtbare Projekte)
$query = "
    SELECT p.*, i.filename as cover_filename 
    FROM projects p 
    LEFT JOIN project_images i ON p.id = i.project_id AND i.is_cover = 1 
    WHERE p.is_visible = 1
";

if ($is_featured) {
    $query .= " AND p.is_featured = 1";
}
$query .= " ORDER BY p.id DESC LIMIT :limit";

$stmt = $pdo->prepare($query);
$stmt->bindValue(':limit', $max_items, PDO::PARAM_INT);
$stmt->execute();
$grid_projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="comp-project-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; padding: 40px 0;">
    <?php if (count($grid_projects) > 0): ?>
        <?php foreach ($grid_projects as $gp):
            $project_title = $gp['title'];
            $project_desc  = truncate_text($gp['description'] ?? '', 100, '...');
            $image_url     = $gp['cover_filename'] ? 'uploads/projects/' . $gp['cover_filename'] : 'assets/img/placeholder.jpg';
            $project_link  = 'project_detail.php?slug=' . $gp['slug'];
            include 'project_card.php';
        ?>
        <?php endforeach; ?>
    <?php else: ?>
        <p style="color: rgba(255,255,255,0.5); font-style: italic;">Aktuell sind hier noch keine Projekte verfügbar.</p>
    <?php endif; ?>
</div>