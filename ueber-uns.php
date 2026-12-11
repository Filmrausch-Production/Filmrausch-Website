<?php
require_once __DIR__ . '/includes/cms_page_loader.php';
/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (renderCmsPageBySlug($pdo, 'ueber-uns', true)) {
    exit;
}
$page_title_override = 'Über uns';
include __DIR__ . '/includes/header.php';
?>

<main class="subpage-main">
    <h1>Über uns</h1>
    <p>Hier entsteht die ausführliche Seite über Shiva &amp; Kaya.</p>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
