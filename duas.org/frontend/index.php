<?php
require_once __DIR__.'/includes/db.php';
$pageTitle = 'Home';
$navHome = true;
$beforeContent = '';
$afterContent = '';

require __DIR__.'/includes/header.php';
?>

    <!-- Hero -->
    <section class="hero">
        <h1>Duas &amp; Ziyarat</h1>
        <p>Explore 382 Islamic duas and ziyarat with Arabic text, transliteration, and translation &mdash; scraped from duas.org.</p>
    </section>

    <!-- Search -->
    <div class="search-container">
        <form action="search.php" method="GET" role="search">
            <input type="search" name="q" placeholder="Search duas, ziyarat, sahifa..." aria-label="Search duas">
            <button type="submit">Search</button>
        </form>
    </div>

    <!-- Featured -->
    <div class="section-header">
        <h2>Featured Duas</h2>
    </div>
    <div class="pages-grid">
        <?php
        $featured = getFeaturedPages($pdo, 8);
foreach ($featured as $page) {
    $badgeClass = 'badge-'.strtolower(str_replace(' ', '-', $page['page_type']));
    ?>
            <a href="dua.php?id=<?= (int) $page['id'] ?>" class="page-card">
                <h3><?= h($page['title']) ?></h3>
                <div class="meta">
                    <span><span class="badge <?= h($badgeClass) ?>"><?= h($page['page_type']) ?></span></span>
                    <span><?= h($page['category_name']) ?></span>
                    <span><?= (int) $page['segment_count'] ?> segments</span>
                </div>
            </a>
        <?php } ?>
    </div>

    <!-- Categories -->
    <div class="section-header">
        <h2>Categories</h2>
        <a href="categories.php" class="view-all">View all &rarr;</a>
    </div>
    <div class="categories-grid">
        <?php
    $categories = getCategories($pdo);
foreach ($categories as $cat) {
    ?>
            <a href="categories.php?slug=<?= h($cat['slug']) ?>" class="category-card">
                <h3><?= h($cat['name']) ?></h3>
                <p><?= (int) $cat['page_count'] ?> pages</p>
            </a>
        <?php } ?>
    </div>

<?php
require __DIR__.'/includes/footer.php';
?>
