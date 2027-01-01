<?php

// Database connection for duas.org frontend (standalone, not Laravel)
// Reads from duas.db (SQLite) in the frontend folder

$dbPath = __DIR__.'/../duas.db';

if (! file_exists($dbPath)) {
    exit('Database file not found: '.$dbPath);
}

try {
    $pdo = new PDO('sqlite:'.$dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    exit('Database connection failed: '.$e->getMessage());
}

// Helper: get all categories
function getCategories($pdo)
{
    $stmt = $pdo->query('SELECT c.*, COUNT(p.id) as page_count 
        FROM categories c 
        LEFT JOIN pages p ON p.category_id = c.id 
        GROUP BY c.id 
        ORDER BY page_count DESC, c.name');

    return $stmt->fetchAll();
}

// Helper: get pages by category
function getPagesByCategory($pdo, $categorySlug, $limit = 50, $offset = 0)
{
    $stmt = $pdo->prepare('SELECT p.*, c.name as category_name 
        FROM pages p 
        JOIN categories c ON p.category_id = c.id 
        WHERE c.slug = ? 
        ORDER BY p.title 
        LIMIT ? OFFSET ?');
    $stmt->execute([$categorySlug, $limit, $offset]);

    return $stmt->fetchAll();
}

// Helper: get a single page by ID
function getPageById($pdo, $id)
{
    $stmt = $pdo->prepare('SELECT p.*, c.name as category_name, c.slug as category_slug 
        FROM pages p 
        JOIN categories c ON p.category_id = c.id 
        WHERE p.id = ?');
    $stmt->execute([$id]);

    return $stmt->fetch();
}

// Helper: get segments for a page
function getSegments($pdo, $pageId)
{
    $stmt = $pdo->prepare('SELECT * FROM segments WHERE page_id = ? ORDER BY segment_order');
    $stmt->execute([$pageId]);

    return $stmt->fetchAll();
}

// Helper: search pages using FTS5
function searchPages($pdo, $query, $limit = 50)
{
    $stmt = $pdo->prepare("
        SELECT p.id, p.title, p.page_type, p.url, p.category_id, p.segment_count,
               c.name as category_name, c.slug as category_slug,
               snippet(pages_fts, 0, '<b>', '</b>', '...', 10) as snippet
        FROM pages_fts 
        JOIN pages p ON p.id = pages_fts.rowid 
        JOIN categories c ON p.category_id = c.id 
        WHERE pages_fts MATCH ? 
        ORDER BY p.title 
        LIMIT ?
    ");
    $stmt->execute([$query, $limit]);
    $rows = $stmt->fetchAll();
    // Snippet contains only our own bold markers from snippet(); escape
    // everything else, then restore the markers for safe highlighting.
    foreach ($rows as &$row) {
        $row['snippet'] = str_replace(
            ['&lt;b&gt;', '&lt;/b&gt;'],
            ['<b>', '</b>'],
            h($row['snippet'])
        );
    }

    return $rows;
}

// Helper: get featured pages (most segments)
function getFeaturedPages($pdo, $limit = 8)
{
    $stmt = $pdo->query("SELECT p.*, c.name as category_name 
        FROM pages p 
        JOIN categories c ON p.category_id = c.id 
        WHERE p.segment_count > 0 
        ORDER BY p.segment_count DESC 
        LIMIT $limit");

    return $stmt->fetchAll();
}

// Helper: get recent pages
function getRecentPages($pdo, $limit = 10)
{
    $stmt = $pdo->query("SELECT p.*, c.name as category_name 
        FROM pages p 
        JOIN categories c ON p.category_id = c.id 
        ORDER BY p.scraped_at DESC 
        LIMIT $limit");

    return $stmt->fetchAll();
}

// Helper: escape HTML
function h($str)
{
    return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}
