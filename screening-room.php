<?php
require_once __DIR__ . '/includes/cms_page_loader.php';
/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (renderCmsPageBySlug($pdo, 'screening-room', true)) {
    exit;
}
$page_title_override = 'Screening Room';
include __DIR__ . '/includes/header.php';
?>

<main class="subpage-main">
    <h1>Screening Room</h1>
    <p>Hier entsteht die Übersicht aller Projekte.</p>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
