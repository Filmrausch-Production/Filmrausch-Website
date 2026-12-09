<?php
require_once __DIR__ . '/includes/db.php';
include __DIR__ . '/includes/header.php';
?>

<style>
    /* Styling NUR für die Test-Umgebung */
    .sandbox-container {
        width: 100%;
        max-width: 1000px;
        margin: 0 auto;
        text-align: left;
    }

    .sandbox-section {
        margin-bottom: 100px;
        border-bottom: 1px dashed rgba(223, 202, 155, 0.2);
        padding-bottom: 60px;
    }

    .sandbox-label {
        color: rgba(255, 255, 255, 0.5);
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 2px;
        margin-bottom: 40px;
        display: inline-block;
        background: rgba(0, 0, 0, 0.5);
        padding: 6px 12px;
        border-radius: 4px;
        border: 1px solid rgba(223, 202, 155, 0.2);
    }
</style>

<main class="subpage-main">
    <div class="sandbox-container">

        <h1 style="color: var(--gold); margin-bottom: 80px; text-align: center; font-family: var(--font-heading);">
            UI Pattern Library
        </h1>

        <!-- 1. PAGE HEADER -->
        <div class="sandbox-section">
            <div class="sandbox-label">1. Page Header (Seitenkopf)</div>
            <?php
            $page_title = "Equipment Rent";
            $page_subtitle = "High-End Kino-Technik für dein nächstes Projekt.";
            include 'includes/components/page_header.php';
            ?>
        </div>

        <!-- 2. STATEMENT BLOCK -->
        <div class="sandbox-section">
            <div class="sandbox-label">2. Statement Block</div>
            <?php
            $title = "Cinematic Storytelling";
            $text = "Wir glauben daran, dass gute Filme nicht durch riesige Budgets, sondern durch starke Visionen entstehen. Von der ersten Idee bis zum Color Grading.";
            include __DIR__ . '/includes/components/statement.php';
            ?>
        </div>

        <!-- 3. TEXT-BILD SPLIT -->
        <div class="sandbox-section">
            <div class="sandbox-label">3. Text-Bild Split</div>
            <?php
            $image_url = "https://images.unsplash.com/photo-1536440136628-849c177e76a1?auto=format&fit=crop&q=80&w=800";
            $image_alt = "Filmrausch am Set";
            $title = "Behind the Lens";
            $content_html = "<p>Hinter Filmrausch Production stehen Shiva und Kaya. Unser Fokus liegt auf der perfekten Symbiose aus organischem Bild und gewaltigem Sounddesign.</p><p>Am Set arbeiten wir professionell, aber immer nahbar und mit einer entspannten Atmosphäre.</p>";
            include 'includes/components/text_image_split.php';
            ?>
        </div>

        <!-- 4. TEXT BLOCK -->
        <div class="sandbox-section">
            <div class="sandbox-label">4. Standard Text Block</div>
            <?php
            $title = "Unsere Vision";
            $content = "Egal ob Werbespot oder Dokumentation – wir fangen die rohe Emotion ein und bringen sie im perfekten Licht auf die Leinwand.\n\nDies ist ein zweiter Absatz, der durch das nl2br im Template automatisch umgebrochen wird.";
            include 'includes/components/text_block.php';
            ?>
        </div>

        <!-- 5. VIDEO PLAYER -->
        <div class="sandbox-section">
            <div class="sandbox-label">5. Video Player (Embed)</div>
            <?php
            $video_url = "#"; // Später der echte iframe-Link
            $cover_image = "https://images.unsplash.com/photo-1485846234645-a62644f84728?auto=format&fit=crop&q=80&w=1200";
            $video_title = "Showreel 2026";
            include 'includes/components/video_player.php';
            ?>
        </div>

        <!-- 6. MEDIA GALLERY -->
        <div class="sandbox-section">
            <div class="sandbox-label">6. Media Gallery (Grid)</div>
            <?php
            $images = [
                "https://images.unsplash.com/photo-1598899134739-24c46f58b8c0?auto=format&fit=crop&q=80&w=600",
                "https://images.unsplash.com/photo-1601506521937-0121a7fc2a6b?auto=format&fit=crop&q=80&w=600",
                "https://images.unsplash.com/photo-1574717024653-61fd2cf4d44d?auto=format&fit=crop&q=80&w=600",
                "https://images.unsplash.com/photo-1598899134739-24c46f58b8c0?auto=format&fit=crop&q=80&w=600",
                "https://images.unsplash.com/photo-1601506521937-0121a7fc2a6b?auto=format&fit=crop&q=80&w=600",
                "https://images.unsplash.com/photo-1574717024653-61fd2cf4d44d?auto=format&fit=crop&q=80&w=600"
            ];
            include __DIR__ . '/includes/components/gallery.php';
            ?>
        </div>

        <!-- 7. PROJECT CARD -->
        <div class="sandbox-section">
            <div class="sandbox-label">7. Project Card (Kachel)</div>
            <!-- Wir geben der Kachel etwas Breite, da sie normal in einem CSS-Grid lebt -->
            <div style="max-width: 350px;">
                <?php
                $project_title = "Neon Nights";
                $project_desc = "Kurzfilm · 2026";
                $image_url = "https://images.unsplash.com/photo-1555680202-c86f0e12f086?auto=format&fit=crop&q=80&w=600";
                $project_link = "#";
                include 'includes/components/project_card.php';
                ?>
            </div>
        </div>

        <!-- 8. TESTIMONIAL -->
        <div class="sandbox-section">
            <div class="sandbox-label">8. Testimonial (Zitat)</div>
            <?php
            $quote = "Das Sounddesign hat unseren Dokumentarfilm auf ein völlig neues Level gehoben. Selten ein Team gesehen, das am Set so professionell und trotzdem so entspannt ist.";
            $author = "Sarah Weber";
            $role = "Regisseurin";
            include 'includes/components/testimonial.php';
            ?>
        </div>

        <!-- 9. CTA BUTTON -->
        <div class="sandbox-section">
            <div class="sandbox-label">9. Call To Action Button</div>
            <?php
            $btn_text = "Lass uns sprechen";
            $btn_link = "#frame-5";
            $is_outline = false; // Setze auf true für die Outline-Version
            include __DIR__ . '/includes/components/cta.php';
            ?>
        </div>

        <!-- 10. KONTAKTFORMULAR -->
        <div class="sandbox-section" style="border-bottom: none;">
            <div class="sandbox-label">10. Kontaktformular</div>
            <?php
            $title = "Projekt anfragen";
            $subTitle = "Erzähl uns von deiner Vision.";
            include 'includes/components/contact_form.php';
            ?>
        </div>

        <!-- 11. PROJECT GRID -->
        <div class="sandbox-section" style="border-bottom: none;">
            <div class="sandbox-label">11. Project Grid</div>
            <?php
            $featured_only = 0;
            $limit = 50;
            include 'includes/components/project_grid.php';
            ?>
        </div>

    </div>
</main>

<?php include 'includes/footer.php'; ?>