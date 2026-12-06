<?php
// includes/components/project_credits.php

$rawCredits = $credits_data ?? [];
if (is_string($rawCredits)) {
    $trimmed = trim($rawCredits);
    $decoded = $trimmed !== '' ? json_decode($trimmed, true) : [];
    $rawCredits = is_array($decoded) ? $decoded : [];
}

$parsedCredits = [];
if (is_array($rawCredits)) {
    foreach ($rawCredits as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $role = trim((string)($entry['role'] ?? ''));
        $name = trim((string)($entry['name'] ?? ''));
        if ($role !== '' || $name !== '') {
            $parsedCredits[] = ['role' => $role, 'name' => $name];
        }
    }
}

if (empty($parsedCredits)) {
    return;
}

$creditsClasses = trim('comp-project-credits hod-list ' . ($extra_credits_classes ?? ''));
?>
<div class="<?php echo htmlspecialchars($creditsClasses, ENT_QUOTES, 'UTF-8'); ?>">
    <?php foreach ($parsedCredits as $item): ?>
        <div class="credit-entry">
            <?php if ($item['role'] !== ''): ?>
                <strong><?php echo htmlspecialchars($item['role'], ENT_QUOTES, 'UTF-8'); ?><?php echo $item['name'] !== '' ? ':' : ''; ?></strong>
            <?php endif; ?>
            <?php if ($item['name'] !== ''): ?>
                <span><?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
