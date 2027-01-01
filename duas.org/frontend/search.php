<?php
require_once __DIR__.'/includes/db.php';

$pageTitle = 'Search';
$navSearch = true;

$query = trim(filter_input(INPUT_GET, 'q', FILTER_SANITIZE_SPECIAL_CHARS) ?: '');
$results = [];
$error = '';

if ($query !== '') {
    try {
        // FTS5 queries need special handling for quotes
        $ftsQuery = $query;
        $results = searchPages($pdo, $ftsQuery, 100);
    } catch (PDOException $e) {
        $error = 'Search error. Try simpler terms.';
    }
}

require __DIR__.'/includes/header.php';
?>

    <div class="section-header">
        <h1>Search</h1>
    </div>

    <div class="search-container">
        <form action="search.php" method="GET" role="search">
            <input type="search" name="q" value="<?= h($query) ?>" placeholder="Search duas, ziyarat, sahifa..." aria-label="Search duas">
            <button type="submit">Search</button>
        </form>
    </div>

    <?php if ($error) { ?>
        <div class="no-results"><p><?= h($error) ?></p></div>
    <?php } elseif ($query !== '') { ?>
        <div class="section-header" style="margin-top:32px;">
            <h2>Results <?= ! empty($query) ? 'for "<span style="color:var(--color-primary);">'.h($query).'</span>"' : '' ?></h2>
        </div>
        <?php if (empty($results)) { ?>
            <div class="no-results">
                <p>No results found for "<?= h($query) ?>"</p>
                <p style="margin-top:12px; font-size:0.9rem;">Try searching with different keywords or browse <a href="categories.php" style="color:var(--color-primary); text-decoration:underline;">categories</a>.</p>
            </div>
        <?php } else { ?>
            <p style="margin-bottom:16px; color:var(--color-text-muted);">
                Found <?= count($results) ?> result<?= count($results) !== 1 ? 's' : '' ?>
            </p>
            <div class="search-results">
                <?php foreach ($results as $r) {
                    $badgeClass = 'badge-'.strtolower(str_replace(' ', '-', $r['page_type']));
                    ?>
                    <div class="search-result-item">
                        <a href="dua.php?id=<?= (int) $r['id'] ?>" style="text-decoration:none; color:inherit;">
                            <h3><?= h($r['title']) ?></h3>
                        </a>
                        <div class="meta">
                            <span><span class="badge <?= h($badgeClass) ?>"><?= h($r['page_type']) ?></span></span>
                            <span><?= h($r['category_name']) ?></span>
                            <span><?= (int) $r['segment_count'] ?> segments</span>
                        </div>
                        <?php if (! empty($r['snippet'])) { ?>
                            <div class="snippet"><?= $r['snippet'] ?></div>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
        <?php } ?>
    <?php } else { ?>
        <div style="margin-top:48px; text-align:center; color:var(--color-text-muted);">
            <p>Enter a search term above to find duas, ziyarat, and supplications.</p>
        </div>
    <?php } ?>

<?php
require __DIR__.'/includes/footer.php';
?>
