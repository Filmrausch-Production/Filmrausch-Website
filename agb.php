<?php
require_once __DIR__ . '/includes/cms_page_loader.php';
/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (renderCmsPageBySlug($pdo, 'agb', true)) {
    exit;
}
$page_title_override = 'AGB';
include __DIR__ . '/includes/header.php';
?>

<main class="subpage-main">
    <h1>AGB</h1>
    <p>Hier entstehen die Allgemeinen Geschäftsbedingungen.</p>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
