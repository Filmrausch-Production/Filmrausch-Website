<?php
// Benötigt: $btn_text, $btn_link, $is_outline (Boolean, optional)
$ctaLink     = isset($btn_link) ? (string)$btn_link : '#';
$ctaText     = isset($btn_text) ? (string)$btn_text : 'Mehr erfahren';
$style_class = !empty($is_outline) ? 'btn-outline' : '';
?>
<div class="comp-cta">
    <a href="<?php echo htmlspecialchars($ctaLink, ENT_QUOTES, 'UTF-8'); ?>" class="btn <?php echo $style_class; ?> trigger-aperture">
        <?php echo htmlspecialchars($ctaText, ENT_QUOTES, 'UTF-8'); ?>
    </a>
</div>