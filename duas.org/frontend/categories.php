<?php
require_once __DIR__.'/includes/db.php';

$pageTitle = 'Categories';
$navCategories = true;

$slug = filter_input(INPUT_GET, 'slug', FILTER_SANITIZE_SPECIAL_CHARS);
$limit = 50;
$page = max(1, filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1);
$offset = ($page - 1) * $limit;

$category = null;
$pages = [];

if ($slug) {
    // Get category info
    $stmt = $pdo->prepare('SELECT c.*, COUNT(p.id) as page_count
        FROM categories c
        LEFT JOIN pages p ON p.category_id = c.id
        WHERE c.slug = ?
        GROUP BY c.id');
    $stmt->execute([$slug]);
    $category = $stmt->fetch();

    if (! $category) {
        http_response_code(404);
        require __DIR__.'/includes/header.php';
        ?>
        <div class="no-results">
            <h1>Category Not Found</h1>
            <p>The requested category could not be found.</p>
            <a href="categories.php" style="color: var(--color-primary); text-decoration: underline;">View All Categories</a>
        </div>
        <?php
        require __DIR__.'/includes/footer.php';
        exit;
    }

    $pages = getPagesByCategory($pdo, $slug, $limit, $offset);

    // Count total for pagination
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM pages p JOIN categories c ON p.category_id = c.id WHERE c.slug = ?');
    $countStmt->execute([$slug]);
    $totalPages = ceil($countStmt->fetchColumn() / $limit);
} else {
    // Show all categories with page counts
    $categories = getCategories($pdo);
}

require __DIR__.'/includes/header.php';
?>

    <div class="section-header">
        <h1><?= $category ? h($category['name']) : 'Categories' ?></h1>
        <?php if (! $category) { ?>
            <a href="./" style="color:var(--color-primary); text-decoration:none;">&larr; Home</a>
        <?php } ?>
    </div>

    <?php if ($category) { ?>
        <?php if (empty($pages)) { ?>
            <div class="no-results">
                <p>No duas found in this category yet.</p>
            </div>
        <?php } else { ?>
            <p style="margin-bottom:24px; color:var(--color-text-muted);">
                <?= (int) $category['page_count'] ?> pages &mdash; showing <?= $offset + 1 ?> to <?= min($offset + $limit, (int) $category['page_count']) ?>
            </p>
            <div class="pages-grid">
                <?php foreach ($pages as $p) {
                    $badgeClass = 'badge-'.strtolower(str_replace(' ', '-', $p['page_type']));
                    ?>
                    <a href="dua.php?id=<?= (int) $p['id'] ?>" class="page-card">
                        <h3><?= h($p['title']) ?></h3>
                        <div class="meta">
                            <span><span class="badge <?= h($badgeClass) ?>"><?= h($p['page_type']) ?></span></span>
                            <span><?= (int) $p['segment_count'] ?> segments</span>
                        </div>
                    </a>
                <?php } ?>
            </div>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1) { ?>
                <div style="margin-top:32px; display:flex; gap:8px; justify-content:center; flex-wrap:wrap;">
                    <?php if ($page > 1) { ?>
                        <a href="?slug=<?= h($slug) ?>&page=<?= ($page - 1) ?>" style="padding:8px 14px; border:1px solid var(--color-border); border-radius:var(--radius-md); text-decoration:none; color:var(--color-text);">Prev</a>
                    <?php } ?>
                    <span style="padding:8px 14px; font-size:0.9rem; color:var(--color-text-muted);">Page <?= (int) $page ?> of <?= (int) $totalPages ?></span>
                    <?php if ($page < $totalPages) { ?>
                        <a href="?slug=<?= h($slug) ?>&page=<?= ($page + 1) ?>" style="padding:8px 14px; border:1px solid var(--color-border); border-radius:var(--radius-md); text-decoration:none; color:var(--color-text);">Next</a>
                    <?php } ?>
                </div>
            <?php } ?>
        <?php } ?>
    <?php } else { ?>
        <div class="categories-grid">
            <?php foreach ($categories as $cat) { ?>
                <a href="categories.php?slug=<?= h($cat['slug']) ?>" class="category-card">
                    <h3><?= h($cat['name']) ?></h3>
                    <p><?= (int) $cat['page_count'] ?> pages</p>
                </a>
            <?php } ?>
        </div>
    <?php } ?>

<?php
require __DIR__.'/includes/footer.php';
?>
