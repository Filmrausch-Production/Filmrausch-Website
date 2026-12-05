<?php
// includes/components/text_block.php
// Benötigt: $title (String), $content (String)
?>
<div class="comp-text-block">
    <?php if (!empty($title)): ?>
        <h2><?php echo htmlspecialchars($title); ?></h2>
    <?php endif; ?>

    <?php if (!empty($content)): ?>
        <div class="comp-text-content">
            <?php echo nl2br(htmlspecialchars($content)); ?>
        </div>
    <?php endif; ?>
</div>