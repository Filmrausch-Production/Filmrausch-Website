<?php
// Benötigt: $btn_text, $btn_link, $is_outline (Boolean, optional)
$style_class = (!empty($is_outline) && $is_outline) ? 'btn-outline' : '';
?>
<div class="comp-cta">
    <a href="<?php echo htmlspecialchars($btn_link); ?>" class="btn <?php echo $style_class; ?> trigger-aperture">
        <?php echo htmlspecialchars($btn_text); ?>
    </a>
</div>