<?php
require_once __DIR__.'/includes/db.php';
$pageTitle = 'About';
$navAbout = true;

$stats = [
    'pages' => $pdo->query('SELECT COUNT(*) FROM pages')->fetchColumn(),
    'segments' => $pdo->query('SELECT COUNT(*) FROM segments')->fetchColumn(),
    'categories' => $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn(),
];

require __DIR__.'/includes/header.php';
?>

    <div class="section-header">
        <h1>About</h1>
    </div>

    <div class="grid-2">
        <div class="about-card">
            <h2>What is this?</h2>
            <p>This is a standalone frontend for browsing Islamic duas and ziyarat scraped from <a href="https://www.duas.org/" target="_blank" rel="noopener">duas.org</a>. It is <strong>not connected to any CMS</strong> &mdash; it reads directly from a local SQLite database.</p>
        </div>
        <div class="about-card">
            <h2>Statistics</h2>
            <ul>
                <li><strong><?= (int) $stats['pages'] ?></strong> pages (duas, ziyarat, sahifa, salawat, taqibat)</li>
                <li><strong><?= (int) $stats['segments'] ?></strong> individual segments (verses/passages)</li>
                <li><strong><?= (int) $stats['categories'] ?></strong> content categories</li>
                <li>Full-text search enabled</li>
            </ul>
        </div>
    </div>

    <div class="about-card">
        <h2>Content Categories</h2>
        <div class="grid-2">
            <?php
            $categories = getCategories($pdo);
foreach ($categories as $cat) {
    ?>
                <a href="categories.php?slug=<?= h($cat['slug']) ?>" class="category-card" style="text-decoration:none; color:inherit;">
                    <h3><?= h($cat['name']) ?></h3>
                    <p><?= (int) $cat['page_count'] ?> pages</p>
                </a>
            <?php } ?>
        </div>
    </div>

    <div class="about-card mt-4">
        <h2>Technical Details</h2>
        <ul>
            <li>Backend: PHP + SQLite (PDO)</li>
            <li>Search: SQLite FTS5 full-text search</li>
            <li>Frontend: HTML5, CSS3, vanilla JavaScript</li>
            <li>Arabic typography: Noto Naskh Arabic & Amiri fonts</li>
            <li>No framework, no build step &mdash; open <code>index.php</code> in any PHP server</li>
        </ul>
    </div>

<?php
require __DIR__.'/includes/footer.php';
?>
