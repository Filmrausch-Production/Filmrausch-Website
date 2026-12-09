<?php
// Benötigt: $quote, $author, $role (optional)
$quoteText  = isset($quote) ? (string)$quote : '';
$authorName = isset($author) ? (string)$author : '';
$authorRole = isset($role) ? (string)$role : '';
?>
<blockquote class="comp-testimonial">
    <div class="quote-mark">"</div>
    <p class="quote-text"><?php echo nl2br(htmlspecialchars($quoteText, ENT_QUOTES, 'UTF-8')); ?></p>
    <cite class="quote-author">
        <strong><?php echo htmlspecialchars($authorName, ENT_QUOTES, 'UTF-8'); ?></strong>
        <?php if ($authorRole !== ''): ?><br><span><?php echo htmlspecialchars($authorRole, ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
    </cite>
</blockquote>