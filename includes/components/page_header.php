<?php
// Benötigt: $page_title, $page_subtitle (optional)
?>
<header class="comp-page-header">
    <h1><?php echo htmlspecialchars($page_title); ?></h1>
    <?php if (!empty($page_subtitle)): ?>
        <p><?php echo htmlspecialchars($page_subtitle); ?></p>
    <?php endif; ?>
</header>