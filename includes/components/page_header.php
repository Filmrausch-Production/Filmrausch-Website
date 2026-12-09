<?php
// Benötigt: $page_title, $page_subtitle (optional)
$headerTitle    = isset($page_title) ? (string)$page_title : '';
$headerSubtitle = isset($page_subtitle) ? (string)$page_subtitle : '';
?>
<header class="comp-page-header">
    <h1><?php echo htmlspecialchars($headerTitle, ENT_QUOTES, 'UTF-8'); ?></h1>
    <?php if ($headerSubtitle !== ''): ?>
        <p><?php echo htmlspecialchars($headerSubtitle, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>
</header>