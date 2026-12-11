<?php
require_once __DIR__ . '/includes/cms_page_loader.php';
/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (renderCmsPageBySlug($pdo, 'datenschutz', true)) {
    exit;
}
$page_title_override = 'Datenschutz';
include __DIR__ . '/includes/header.php';
?>

<main class="subpage-main">
    <h1>Datenschutz</h1>
    <p>Hier entstehen die Datenschutzbestimmungen.</p>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
