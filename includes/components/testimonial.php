<?php
// Benötigt: $quote, $author, $role (optional)
?>
<blockquote class="comp-testimonial">
    <div class="quote-mark">"</div>
    <p class="quote-text"><?php echo nl2br(htmlspecialchars($quote)); ?></p>
    <cite class="quote-author">
        <strong><?php echo htmlspecialchars($author); ?></strong>
        <?php if (!empty($role)): ?><br><span><?php echo htmlspecialchars($role); ?></span><?php endif; ?>
    </cite>
</blockquote>