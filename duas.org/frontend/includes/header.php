<!DOCTYPE html>
<html lang="en" dir="auto">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? h($pageTitle).' - Duas.org' : 'Duas.org' ?></title>
    <meta name="description" content="Islamic duas, ziyarat, and supplications scraped from duas.org">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Amiri:ital@0;1&family=Noto+Naskh+Arabic:wght@400;700&family=Inter:wght@300;400;500;600;700&family=Oxanium:wght@500;600;700;800&family=Bruno+Ace+SC&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="js/vendor/lenis.css">
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="site-header">
        <div class="container header-inner">
            <a href="./" class="logo">Duas.org</a>
            <nav class="main-nav">
                <a href="./" <?= isset($navHome) && $navHome ? 'class="active"' : '' ?>>Home</a>
                <a href="categories.php" <?= isset($navCategories) && $navCategories ? 'class="active"' : '' ?>>Categories</a>
                <a href="search.php" <?= isset($navSearch) && $navSearch ? 'class="active"' : '' ?>>Search</a>
                <a href="about.php" <?= isset($navAbout) && $navAbout ? 'class="active"' : '' ?>>About</a>
            </nav>
            <div class="mobile-menu-btn" id="mobileMenuBtn">&#9776;</div>
        </div>
    </header>

    <div class="mobile-menu-overlay" id="mobileMenuOverlay"></div>
    <div class="mobile-menu" id="mobileMenu">
        <div class="mobile-menu-header">
            <span>Menu</span>
            <button class="mobile-menu-close" onclick="toggleMobileMenu()">&#10006;</button>
        </div>
        <div class="mobile-menu-inner">
            <a href="./" onclick="toggleMobileMenu()">Home</a>
            <a href="categories.php" onclick="toggleMobileMenu()">Categories</a>
            <a href="search.php" onclick="toggleMobileMenu()">Search</a>
            <a href="about.php" onclick="toggleMobileMenu()">About</a>
        </div>
    </div>

    <main class="container main-content" role="main" id="main">
        <?= isset($beforeContent) ? $beforeContent : '' ?>
