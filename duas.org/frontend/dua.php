<?php
require_once __DIR__.'/includes/db.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (! $id) {
    header('Location: ./');
    exit;
}

$page = getPageById($pdo, $id);
if (! $page) {
    http_response_code(404);
    require __DIR__.'/includes/header.php';
    ?>
    <div class="no-results">
        <h1>Dua Not Found</h1>
        <p>The requested dua or ziyarat could not be found.</p>
        <a href="./" style="color: var(--color-primary); text-decoration: underline;">Return to Home</a>
    </div>
    <?php
    require __DIR__.'/includes/footer.php';
    exit;
}

$pageTitle = h($page['title']);
$segments = getSegments($pdo, $id);

require __DIR__.'/includes/header.php';
?>

    <!-- Dua Header -->
    <header class="dua-header">
        <div class="meta">
            <span><span class="badge badge-dua"><?= h($page['page_type']) ?></span></span>
            <span><?= h($page['category_name']) ?></span>
            <span><?= (int) $page['segment_count'] ?> segments</span>
            <span><?= h($page['url']) ?></span>
        </div>
        <h1><?= h($page['title']) ?></h1>
        <?php if ($page['arabic_text']) { ?>
            <div class="description"><?= nl2br(h($page['arabic_text'])) ?></div>
        <?php } ?>
        <?php if ($page['reference']) { ?>
            <p style="font-size:0.85rem; color:var(--color-text-muted); margin-top:8px;"><strong>Reference:</strong> <?= h($page['reference']) ?></p>
        <?php } ?>
    </header>

    <!-- Segments -->
    <section class="dua-content">
        <?php if ($segments) { ?>
            <h2 style="margin-bottom:16px; color:var(--color-text); font-size:1.1rem;">Segments (<?= count($segments) ?>)</h2>
            <div class="segments-list">
                <?php foreach ($segments as $seg) { ?>
                    <div class="segment">
                        <span class="segment-number"><?= (int) ($seg['segment_order'] + 1) ?></span>
                        <?php if ($seg['arabic']) { ?>
                            <div class="arabic-text"><?= h($seg['arabic']) ?></div>
                        <?php } ?>
                        <?php if ($seg['transliteration']) { ?>
                            <div class="transliteration"><?= h($seg['transliteration']) ?></div>
                        <?php } ?>
                        <?php if ($seg['translation']) { ?>
                            <div class="translation"><?= h($seg['translation']) ?></div>
                        <?php } ?>
                        <?php if (! $seg['arabic'] && ! $seg['transliteration'] && ! $seg['translation']) { ?>
                            <p style="color:var(--color-text-muted); font-style:italic;"><?= h($seg['full_text']) ?></p>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
        <?php } elseif ($page['full_text']) { ?>
            <div class="segments-list">
                <div class="segment">
                    <div style="white-space:pre-wrap; font-family:var(--font-arabic); font-size:1.25rem; line-height:2; direction:rtl; text-align:right;"><?= h($page['full_text']) ?></div>
                </div>
            </div>
        <?php } else { ?>
            <p style="color:var(--color-text-muted);">No detailed content available for this entry.</p>
        <?php } ?>
    </section>

    <div class="mt-4 text-center">
        <a href="./" style="color:var(--color-primary); text-decoration:none;">&larr; Back to Home</a>
    </div>

<?php
require __DIR__.'/includes/footer.php';
?>
