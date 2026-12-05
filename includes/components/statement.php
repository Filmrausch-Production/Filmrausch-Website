<?php
// components/statement.php
if (!isset($title, $text)) {
    echo "<div style='padding:20px; color:red;'>Fehler: Fehlende Variablen für die Komponente.</div>";
    return;
}
?>
<div class="statement-block" style="text-align: center; max-width: 800px; margin: 0 auto; padding: 4rem 20px;">
    <?php if (!empty($title)): ?>
        <h2><?php echo htmlspecialchars($title); ?></h2>
    <?php endif; ?>

    <?php if (!empty($text)): ?>
        <p><?php echo nl2br(htmlspecialchars($text)); ?></p>
    <?php endif; ?>
</div>