<?php
// components/project_card.php
if (!isset($project_title, $project_desc, $image_url)) {
    echo "<div style='padding:20px; color:red;'>Fehler: Fehlende Variablen für die Komponente.</div>";
    return;
}
$image = get_media($pdo, $image_url);
$img_src = $image ? '/uploads/media/' . $image['filename'] : '';
?>
<a href="<?php echo htmlspecialchars($project_link ?? '#'); ?>" class="project-card trigger-aperture" style="background-image: url('<?php echo htmlspecialchars($img_src); ?>'); text-decoration: none;">
    <div class="project-title">
        <?php echo htmlspecialchars($project_title); ?>
        <div class="project-desc"><?php echo htmlspecialchars($project_desc); ?></div>
    </div>
</a>