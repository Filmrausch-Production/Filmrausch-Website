<?php
// admin/dashboard.php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/db.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;

$pagesTotal     = 0;
$pagesOnline    = 0;
$projectsTotal  = 0;
$projectsCut    = 0;
$mediaTotal     = 0;

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $pagesTotal    = (int)$pdo->query("SELECT COUNT(*) FROM pages")->fetchColumn();
        $pagesOnline   = (int)$pdo->query("SELECT COUNT(*) FROM pages WHERE is_visible = 1")->fetchColumn();
        $projectsTotal = (int)$pdo->query("SELECT COUNT(*) FROM projects")->fetchColumn();
        $projectsCut   = (int)$pdo->query("SELECT COUNT(*) FROM projects WHERE is_featured = 1")->fetchColumn();
        $mediaTotal    = (int)$pdo->query("SELECT COUNT(*) FROM media")->fetchColumn();
    } catch (Throwable $e) {
    }
}

include 'includes/admin_header.php';
?>

<div class="admin-container">
    <header class="admin-header admin-header-flex">
        <div>
            <h1 class="admin-page-title">Willkommen zurück, <?php echo htmlspecialchars(!empty($_SESSION['admin_display_name']) ? $_SESSION['admin_display_name'] : ($_SESSION['admin_user'] ?? 'Admin'), ENT_QUOTES, 'UTF-8'); ?></h1>
            <p class="td-muted" style="margin-top: 6px;">Deine zentrale Steuerung für Seiten, visuelle Layouts, Filmprojekte und Medien.</p>
        </div>
        <a href="../index.php" target="_blank" rel="noopener noreferrer" class="admin-btn-outline">↗ Live-Website ansehen</a>
    </header>

    <!-- KENNZAHLEN -->
    <div class="dashboard-stats-grid">
        <div class="stat-card">
            <span class="stat-value"><?php echo $pagesTotal; ?></span>
            <span class="stat-label">Seiten gesamt (<?php echo $pagesOnline; ?> Online)</span>
        </div>
        <div class="stat-card">
            <span class="stat-value"><?php echo $projectsTotal; ?></span>
            <span class="stat-label">Filmprojekte im Portfolio</span>
        </div>
        <div class="stat-card">
            <span class="stat-value"><?php echo $projectsCut; ?></span>
            <span class="stat-label">Markierte „Selected Cuts“ ★</span>
        </div>
        <div class="stat-card">
            <span class="stat-value"><?php echo $mediaTotal; ?></span>
            <span class="stat-label">Dateien in der Medienbibliothek</span>
        </div>
    </div>

    <!-- SCHNELLZUGRIFFE -->
    <div class="dashboard-actions-grid">
        <div class="quick-card">
            <div>
                <h3>📄 Seiten &amp; Page Builder</h3>
                <p>Gestalte Unterseiten und Vollbild-Showcases frei per Drag &amp; Drop inklusive Query Loops, Karussells und PopUps.</p>
            </div>
            <div>
                <a href="manage_pages.php" class="admin-btn">Seiten verwalten</a>
            </div>
        </div>

        <div class="quick-card">
            <div>
                <h3>🎬 Projekte (Portfolio)</h3>
                <p>Pflege deine Filme mit Hochformat-Postern, 16:9-Covern, Szenen-Galerien, Credits, Laufzeiten und Kategorien.</p>
            </div>
            <div>
                <a href="manage_projects.php" class="admin-btn">Projekte öffnen</a>
            </div>
        </div>

        <div class="quick-card">
            <div>
                <h3>🖼️ Medienbibliothek</h3>
                <p>Lade Bilder hoch, vergib SEO-Alt-Texte und organisiere Stills, Poster und Hintergründe zentral.</p>
            </div>
            <div>
                <button type="button" class="admin-btn-outline" onclick="openStandaloneMediaLibrary()">Mediathek öffnen</button>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/admin_footer.php'; ?>
