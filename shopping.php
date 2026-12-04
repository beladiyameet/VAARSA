<?php
include 'config.php';
require_once __DIR__ . '/app/catalog.php';
require_once __DIR__ . '/app/wishlist.php';
require_once __DIR__ . '/app/reviews.php';
app_session_start();

$csrfToken = sessionCsrfToken();
$userId = isset($_SESSION['user_id']) && is_int($_SESSION['user_id']) && $_SESSION['user_id'] > 0
    ? $_SESSION['user_id']
    : null;
$isStoreCustomer = $userId !== null;
$wishlistAvailable = wishlistSchemaAvailable($conn);
$userWishlistIds = ($isStoreCustomer && $wishlistAvailable)
    ? getUserWishlistProductIds($conn, $userId)
    : [];

$reviewSuccess = is_string($_SESSION['review_success'] ?? null) ? $_SESSION['review_success'] : '';
$reviewError = is_string($_SESSION['review_error'] ?? null) ? $_SESSION['review_error'] : '';
unset($_SESSION['review_success'], $_SESSION['review_error']);

// Read search, filter, sort, and pagination criteria
$searchQuery = trim((string) ($_GET['search'] ?? ($_GET['q'] ?? '')));
$sectionParam = trim((string) ($_GET['section'] ?? 'all'));
$minPriceParam = isset($_GET['min_price']) && is_numeric($_GET['min_price']) && (float) $_GET['min_price'] >= 0
    ? (float) $_GET['min_price']
    : null;
$maxPriceParam = isset($_GET['max_price']) && is_numeric($_GET['max_price']) && (float) $_GET['max_price'] >= 0
    ? (float) $_GET['max_price']
    : null;
if ($minPriceParam !== null && $maxPriceParam !== null && $maxPriceParam < $minPriceParam) {
    $temp = $minPriceParam;
    $minPriceParam = $maxPriceParam;
    $maxPriceParam = $temp;
}
$sortParam = trim((string) ($_GET['sort'] ?? 'featured'));
$pageParam = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1;
if ($pageParam < 1) {
    $pageParam = 1;
}
$perPage = 6;

// Parameterized Query Conditions
$conditions = [
    'p.is_active = 1',
    "p.display_location IN ('shopping', 'both')",
];
$params = [];
$types = '';

if ($searchQuery !== '') {
    $conditions[] = '(s.name LIKE ? OR p.name LIKE ?)';
    $searchTerm = '%' . $searchQuery . '%';
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= 'ss';
}

if ($sectionParam !== 'all' && in_array($sectionParam, ['product', 'product_2'], true)) {
    $conditions[] = 'p.home_section = ?';
    $params[] = $sectionParam;
    $types .= 's';
}

if ($minPriceParam !== null) {
    $conditions[] = 'p.price >= ?';
    $params[] = $minPriceParam;
    $types .= 'd';
}

if ($maxPriceParam !== null) {
    $conditions[] = 'p.price <= ?';
    $params[] = $maxPriceParam;
    $types .= 'd';
}

$whereClause = implode(' AND ', $conditions);

// Sorting allowlist
$orderBy = match ($sortParam) {
    'price_asc', 'price-low' => 'p.price ASC, s.id ASC',
    'price_desc', 'price-high' => 'p.price DESC, s.id ASC',
    'name_asc', 'name' => 's.name ASC, s.id ASC',
    default => 's.id ASC',
};

// Count Query for Pagination
$countSql = "SELECT COUNT(*)
             FROM shopping s
             JOIN catalog_product_map m ON m.shopping_id = s.id
             JOIN products p ON p.id = m.product_id
             WHERE {$whereClause}";
$countStmt = $conn->prepare($countSql);
if ($types !== '') {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalItems = (int) ($countStmt->get_result()->fetch_row()[0] ?? 0);
$countStmt->close();

$totalPages = max(1, (int) ceil($totalItems / $perPage));
if ($pageParam > $totalPages && $totalItems > 0) {
    $pageParam = $totalPages;
}
$offset = ($pageParam - 1) * $perPage;

// Items Query
$dataSql = "SELECT s.*, p.id AS canonical_product_id, p.price AS canonical_price, p.real_price AS canonical_real_price, p.home_section
            FROM shopping s
            JOIN catalog_product_map m ON m.shopping_id = s.id
            JOIN products p ON p.id = m.product_id
            WHERE {$whereClause}
            ORDER BY {$orderBy}
            LIMIT ? OFFSET ?";
$dataStmt = $conn->prepare($dataSql);
$dataTypes = $types . 'ii';
$dataParams = array_merge($params, [$perPage, $offset]);
$dataStmt->bind_param($dataTypes, ...$dataParams);
$dataStmt->execute();
$shopItems = $dataStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$dataStmt->close();

// Fetch Benefits and Descriptions for all items
$benefitsResult = $conn->query("SELECT * FROM shopping_benefits");
$descriptionsResult = $conn->query("SELECT * FROM shopping_description");
$benefitsById = array_column($benefitsResult ? $benefitsResult->fetch_all(MYSQLI_ASSOC) : [], null, 'id');
$descriptionsById = array_column($descriptionsResult ? $descriptionsResult->fetch_all(MYSQLI_ASSOC) : [], null, 'id');

// Session: Recently Viewed Products
if (!isset($_SESSION['recently_viewed']) || !is_array($_SESSION['recently_viewed'])) {
    $_SESSION['recently_viewed'] = [];
}
foreach ($shopItems as $item) {
    $prodId = (int) ($item['canonical_product_id'] ?? 0);
    if ($prodId > 0 && !in_array($prodId, $_SESSION['recently_viewed'], true)) {
        array_unshift($_SESSION['recently_viewed'], $prodId);
    }
}
$_SESSION['recently_viewed'] = array_slice($_SESSION['recently_viewed'], 0, 6);

// Query Recently Viewed products for showcase
$recentlyViewedProducts = [];
if (!empty($_SESSION['recently_viewed'])) {
    $placeholders = implode(',', array_fill(0, count($_SESSION['recently_viewed']), '?'));
    $rvTypes = str_repeat('i', count($_SESSION['recently_viewed']));
    $rvStmt = $conn->prepare("SELECT id, name, price, product_img FROM products WHERE id IN ({$placeholders}) AND is_active = 1");
    if ($rvStmt) {
        $rvStmt->bind_param($rvTypes, ...$_SESSION['recently_viewed']);
        $rvStmt->execute();
        $recentlyViewedProducts = $rvStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $rvStmt->close();
    }
}

// Query Related Products (Curated Organic Pairings)
$displayedIds = array_map(static fn($item) => (int) ($item['canonical_product_id'] ?? 0), $shopItems);
$displayedIds = array_values(array_filter($displayedIds, static fn($id) => $id > 0));
$relatedProducts = [];
if (!empty($displayedIds)) {
    $notInPlaceholders = implode(',', array_fill(0, count($displayedIds), '?'));
    $relTypes = str_repeat('i', count($displayedIds));
    $relStmt = $conn->prepare("SELECT id, name, price, product_img, home_section FROM products WHERE is_active = 1 AND display_location IN ('shopping', 'both') AND id NOT IN ({$notInPlaceholders}) ORDER BY id ASC LIMIT 4");
    if ($relStmt) {
        $relStmt->bind_param($relTypes, ...$displayedIds);
        $relStmt->execute();
        $relatedProducts = $relStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $relStmt->close();
    }
}
if (empty($relatedProducts)) {
    $relRes = $conn->query("SELECT id, name, price, product_img, home_section FROM products WHERE is_active = 1 AND display_location IN ('shopping', 'both') LIMIT 4");
    if ($relRes) {
        $relatedProducts = $relRes->fetch_all(MYSQLI_ASSOC);
    }
}

function shopFilterUrl(array $overrides = []): string
{
    $current = $_GET;
    foreach ($overrides as $k => $v) {
        if ($v === null) {
            unset($current[$k]);
        } else {
            $current[$k] = $v;
        }
    }
    return 'shopping.php?' . http_build_query($current);
}

$hasActiveFilters = ($searchQuery !== '' || ($sectionParam !== 'all' && $sectionParam !== '') || $minPriceParam !== null || $maxPriceParam !== null || $sortParam !== 'featured');
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop organic essentials | Vaarsa</title>
    <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/comman.css?v=20261021.6">
    <link rel="stylesheet" href="css/unpkg.com_aos@3.0.0-beta.6_dist_aos.css">
    <link rel="stylesheet" href="css/app.css?v=20261016.4">
    <link rel="stylesheet" href="css/shopping.css?v=<?php echo filemtime(__DIR__ . '/css/shopping.css'); ?>">
    <link rel="stylesheet" href="css/store-header.css?v=<?php echo filemtime(__DIR__ . '/css/store-header.css'); ?>">
    <style>
        /* Artisanal Category Pills & Segmented Filter Bar */
        .shopping-page .shopping-category-pills {
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
            margin: 0 0 18px !important;
            padding: 6px !important;
            background: #ffffff !important;
            border: 1px solid var(--shop-line, #e2dbc8) !important;
            border-radius: 999px !important;
            box-shadow: 0 4px 14px rgba(44, 48, 31, 0.05) !important;
            flex-wrap: wrap !important;
            list-style: none !important;
        }

        .shopping-page .shop-pill {
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
            padding: 8px 18px !important;
            border-radius: 999px !important;
            background: transparent !important;
            border: 1px solid transparent !important;
            color: var(--shop-ink, #293326) !important;
            font-size: 13.5px !important;
            font-weight: 700 !important;
            text-decoration: none !important;
            cursor: pointer !important;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1) !important;
        }

        .shopping-page .shop-pill i {
            color: var(--shop-gold, #bc862f) !important;
            font-size: 13px !important;
            transition: color 0.2s ease !important;
        }

        .shopping-page .shop-pill:hover {
            background: #f7eed8 !important;
            color: var(--shop-green-dark, #263e27) !important;
            transform: translateY(-1px) !important;
        }

        .shopping-page .shop-pill.is-active {
            background: var(--shop-green, #354a2b) !important;
            border-color: var(--shop-green-dark, #263e27) !important;
            color: #ffffff !important;
            box-shadow: 0 4px 14px rgba(53, 74, 43, 0.28) !important;
        }

        .shopping-page .shop-pill.is-active i {
            color: #fce8bd !important;
        }

        .shopping-page .shopping-active-tags-bar {
            display: flex !important;
            align-items: center !important;
            gap: 10px !important;
            margin: -16px 0 28px !important;
            padding: 10px 16px !important;
            background: #fffdf7 !important;
            border: 1px dashed var(--shop-line, #e2dbc8) !important;
            border-radius: 10px !important;
            flex-wrap: wrap !important;
        }

        .shopping-page .shop-filter-tag {
            display: inline-flex !important;
            align-items: center !important;
            gap: 6px !important;
            padding: 5px 12px !important;
            border-radius: 6px !important;
            background: #edf0e4 !important;
            border: 1px solid #d5dec6 !important;
            color: var(--shop-green-dark, #263e27) !important;
            font-size: 12px !important;
            font-weight: 700 !important;
            text-decoration: none !important;
            transition: all 0.15s ease !important;
        }

        .shopping-page .shop-filter-tag:hover {
            background: #fee2e2 !important;
            border-color: #fca5a5 !important;
            color: #991b1b !important;
        }

        .shopping-page .shopping-search-clear {
            position: absolute !important;
            right: 12px !important;
            color: var(--shop-muted, #666) !important;
            font-size: 20px !important;
            line-height: 1 !important;
            text-decoration: none !important;
            cursor: pointer !important;
        }
        .shopping-page .shopping-search-clear:hover {
            color: #dc2626 !important;
        }
    </style>
</head>

<body class="shopping-page">
    <div id="modal-overlay" class="modal-overlay" style="display:none;"></div>
    <?php
    $storeHeaderActive = 'shop';
    require __DIR__ . '/app/views/store_header.php';
    ?>

    <main data-aos="fade-up">
        <section class="shopping-intro">
            <p class="shopping-intro__eyebrow">From the earth, with care</p>
            <h1>Goodness for your everyday table.</h1>
            <p>Explore thoughtfully chosen organic essentials, rooted in nature and made for daily living.</p>
        </section>

        <div class="containar-1">
            <?php if ($reviewSuccess !== ''): ?>
                <div style="background:#dcfce7; border:1px solid #86efac; color:#166534; padding:14px 18px; border-radius:8px; margin-bottom:20px; font-weight:600; display:flex; align-items:center; gap:10px;">
                    <i class="fa-solid fa-circle-check" style="font-size:18px;"></i> <?php echo htmlspecialchars($reviewSuccess, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>
            <?php if ($reviewError !== ''): ?>
                <div style="background:#fee2e2; border:1px solid #fca5a5; color:#991b1b; padding:14px 18px; border-radius:8px; margin-bottom:20px; font-weight:600; display:flex; align-items:center; gap:10px;">
                    <i class="fa-solid fa-circle-exclamation" style="font-size:18px;"></i> <?php echo htmlspecialchars($reviewError, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>
            <!-- Category Filter Pills Navigation -->
            <nav class="shopping-category-pills" aria-label="Harvest categories">
                <a href="<?php echo htmlspecialchars(shopFilterUrl(['section' => null, 'page' => null]), ENT_QUOTES, 'UTF-8'); ?>"
                   class="shop-pill <?php echo ($sectionParam === 'all' || $sectionParam === '') ? 'is-active' : ''; ?>">
                    <i class="fa-solid fa-wheat-awn"></i> All Collections
                </a>
                <a href="<?php echo htmlspecialchars(shopFilterUrl(['section' => 'product', 'page' => null]), ENT_QUOTES, 'UTF-8'); ?>"
                   class="shop-pill <?php echo $sectionParam === 'product' ? 'is-active' : ''; ?>">
                    <i class="fa-solid fa-seedling"></i> Everyday Essentials
                </a>
                <a href="<?php echo htmlspecialchars(shopFilterUrl(['section' => 'product_2', 'page' => null]), ENT_QUOTES, 'UTF-8'); ?>"
                   class="shop-pill <?php echo $sectionParam === 'product_2' ? 'is-active' : ''; ?>">
                    <i class="fa-solid fa-crown"></i> Heritage Harvest
                </a>
            </nav>

            <!-- Search & Sort Controls -->
            <form method="GET" action="shopping.php" class="shopping-toolbar" role="search" aria-label="Product search and filter toolbar">
                <div class="shopping-search">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="search" name="search" placeholder="Search organic harvest (e.g. Almond, Ghee, Spices)..." value="<?php echo htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8'); ?>" autocomplete="off">
                    <?php if ($searchQuery !== ''): ?>
                        <a href="<?php echo htmlspecialchars(shopFilterUrl(['search' => null, 'page' => null]), ENT_QUOTES, 'UTF-8'); ?>" class="shopping-search-clear" title="Clear keyword">&times;</a>
                    <?php endif; ?>
                </div>
                <div class="shopping-toolbar__actions">
                    <?php if ($sectionParam !== 'all' && $sectionParam !== ''): ?>
                        <input type="hidden" name="section" value="<?php echo htmlspecialchars($sectionParam, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php endif; ?>
                    <?php if ($minPriceParam !== null): ?>
                        <input type="hidden" name="min_price" value="<?php echo (int) $minPriceParam; ?>">
                    <?php endif; ?>
                    <?php if ($maxPriceParam !== null): ?>
                        <input type="hidden" name="max_price" value="<?php echo (int) $maxPriceParam; ?>">
                    <?php endif; ?>
                    <div class="shopping-sort">
                        <select name="sort" onchange="this.form.submit()" aria-label="Sort products">
                            <option value="featured" <?php echo $sortParam === 'featured' ? 'selected' : ''; ?>>Featured Harvest</option>
                            <option value="price_asc" <?php echo in_array($sortParam, ['price_asc', 'price-low'], true) ? 'selected' : ''; ?>>Price: Low to High</option>
                            <option value="price_desc" <?php echo in_array($sortParam, ['price_desc', 'price-high'], true) ? 'selected' : ''; ?>>Price: High to Low</option>
                            <option value="name_asc" <?php echo in_array($sortParam, ['name_asc', 'name'], true) ? 'selected' : ''; ?>>Name: A to Z</option>
                        </select>
                    </div>
                    <button type="submit" class="shopping-filter-btn"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                </div>
            </form>

            <!-- Price Range Filter & Active Pills Bar -->
            <div class="shopping-filter-bar">
                <form method="GET" action="shopping.php" class="shopping-price-filter">
                    <?php if ($searchQuery !== ''): ?><input type="hidden" name="search" value="<?php echo htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8'); ?>"><?php endif; ?>
                    <?php if ($sectionParam !== 'all' && $sectionParam !== ''): ?><input type="hidden" name="section" value="<?php echo htmlspecialchars($sectionParam, ENT_QUOTES, 'UTF-8'); ?>"><?php endif; ?>
                    <?php if ($sortParam !== 'featured'): ?><input type="hidden" name="sort" value="<?php echo htmlspecialchars($sortParam, ENT_QUOTES, 'UTF-8'); ?>"><?php endif; ?>
                    <span><i class="fa-solid fa-tag"></i> Price Range:</span>
                    <div class="shopping-price-input-wrap">
                        <span>₹</span>
                        <input type="number" name="min_price" placeholder="Min" min="0" step="10" value="<?php echo $minPriceParam !== null ? (int) $minPriceParam : ''; ?>">
                    </div>
                    <span>–</span>
                    <div class="shopping-price-input-wrap">
                        <span>₹</span>
                        <input type="number" name="max_price" placeholder="Max" min="0" step="10" value="<?php echo $maxPriceParam !== null ? (int) $maxPriceParam : ''; ?>">
                    </div>
                    <button type="submit" class="shopping-filter-btn">Apply</button>
                </form>
                <div>
                    <?php if ($hasActiveFilters): ?>
                        <a href="shopping.php" class="shopping-clear-filters"><i class="fa-solid fa-rotate-left"></i> Reset all filters</a>
                    <?php else: ?>
                        <span style="font-size:12.5px; color:var(--shop-muted);">Showing <?php echo count($shopItems); ?> of <?php echo $totalItems; ?> essentials</span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Active Filter Badges Bar -->
            <?php if ($hasActiveFilters): ?>
                <div class="shopping-active-tags-bar">
                    <span class="shopping-active-label"><i class="fa-solid fa-sliders"></i> Active Filters:</span>
                    <?php if ($searchQuery !== ''): ?>
                        <a href="<?php echo htmlspecialchars(shopFilterUrl(['search' => null, 'page' => null]), ENT_QUOTES, 'UTF-8'); ?>" class="shop-filter-tag" title="Remove keyword filter">
                            Search: "<?php echo htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8'); ?>" <i class="fa-solid fa-xmark"></i>
                        </a>
                    <?php endif; ?>
                    <?php if ($sectionParam === 'product'): ?>
                        <a href="<?php echo htmlspecialchars(shopFilterUrl(['section' => null, 'page' => null]), ENT_QUOTES, 'UTF-8'); ?>" class="shop-filter-tag" title="Remove collection filter">
                            Everyday Essentials <i class="fa-solid fa-xmark"></i>
                        </a>
                    <?php elseif ($sectionParam === 'product_2'): ?>
                        <a href="<?php echo htmlspecialchars(shopFilterUrl(['section' => null, 'page' => null]), ENT_QUOTES, 'UTF-8'); ?>" class="shop-filter-tag" title="Remove collection filter">
                            Heritage Harvest <i class="fa-solid fa-xmark"></i>
                        </a>
                    <?php endif; ?>
                    <?php if ($minPriceParam !== null || $maxPriceParam !== null): ?>
                        <a href="<?php echo htmlspecialchars(shopFilterUrl(['min_price' => null, 'max_price' => null, 'page' => null]), ENT_QUOTES, 'UTF-8'); ?>" class="shop-filter-tag" title="Remove price filter">
                            ₹<?php echo (int)($minPriceParam ?? 0); ?> – ₹<?php echo (int)($maxPriceParam ?? 10000); ?> <i class="fa-solid fa-xmark"></i>
                        </a>
                    <?php endif; ?>
                    <?php if ($sortParam !== 'featured'): ?>
                        <a href="<?php echo htmlspecialchars(shopFilterUrl(['sort' => null, 'page' => null]), ENT_QUOTES, 'UTF-8'); ?>" class="shop-filter-tag" title="Reset sort">
                            Sort: <?php echo match($sortParam) { 'price_asc', 'price-low' => 'Price (Low to High)', 'price_desc', 'price-high' => 'Price (High to Low)', 'name_asc', 'name' => 'Name (A to Z)', default => 'Custom' }; ?> <i class="fa-solid fa-xmark"></i>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Products Catalog -->
            <?php if (!empty($shopItems)): ?>
                <?php foreach ($shopItems as $row): ?>
                    <?php
                    $catalogProduct = catalogProduct($conn, 'shopping', (int) $row['id']);
                    $isPurchasable = $catalogProduct !== null;
                    $shopName = htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8');
                    $shopImage = htmlspecialchars(catalogDisplayImagePath((string) $row['product_img']), ENT_QUOTES, 'UTF-8');
                    $canonicalProductId = (int) ($row['canonical_product_id'] ?? 0);
                    $isSaved = in_array($canonicalProductId, $userWishlistIds, true);

                    $benefitLines = [];
                    foreach (['li1', 'li2', 'li3', 'li4', 'li5'] as $field) {
                        $line = trim((string) ($benefitsById[$row['id']][$field] ?? ''));
                        if ($line !== '') {
                            $benefitLines[] = $line;
                        }
                    }
                    $descriptionLines = [];
                    foreach (['li1', 'li2', 'li3'] as $field) {
                        $line = trim((string) ($descriptionsById[$row['id']][$field] ?? ''));
                        if ($line !== '') {
                            $descriptionLines[] = $line;
                        }
                    }
                    ?>
                    <div class="section-1" data-aos="zoom-in">
                        <div class="part-1 w-50">
                            <div class="img-part">
                                <button type="button" class="shopping-save-button store-save-button <?php echo $isSaved ? 'is-active' : ''; ?>"
                                        aria-label="<?php echo $isSaved ? 'Remove from saved' : 'Save to wishlist'; ?>"
                                        data-product-id="<?php echo $canonicalProductId; ?>">
                                    <i class="fa-<?php echo $isSaved ? 'solid' : 'regular'; ?> fa-heart" aria-hidden="true"></i>
                                </button>
                                <h3><?php echo $shopName; ?></h3>
                                <div class="harvest-img-box js-zoom-trigger"
                                     data-zoom-img="<?php echo $shopImage; ?>"
                                     data-zoom-title="<?php echo $shopName; ?>"
                                     data-zoom-price="<?php echo $isPurchasable ? '₹' . number_format((float) $catalogProduct['price'], 2) : 'Unavailable'; ?>"
                                     data-zoom-stock="<?php echo $isPurchasable ? 'In Stock · Pure Organic' : 'Currently Unavailable'; ?>"
                                     tabindex="0"
                                     role="button"
                                     aria-label="Zoom <?php echo $shopName; ?> image">
                                    <img src="<?php echo $shopImage; ?>" alt="<?php echo $shopName; ?>" loading="lazy">
                                    <span class="harvest-zoom-badge"><i class="fa-solid fa-magnifying-glass-plus"></i> Inspect</span>
                                </div>
                            </div>
                        </div>

                        <div class="part-2 w-50">
                            <div class="prat-2-content">
                                <span class="shopping-stock-badge <?php echo $isPurchasable ? 'in-stock' : 'unavailable'; ?>">
                                    <i class="fa-solid fa-<?php echo $isPurchasable ? 'circle-check' : 'circle-xmark'; ?>"></i>
                                    <?php echo $isPurchasable ? 'In Stock · Pure Organic' : 'Currently Unavailable'; ?>
                                </span>
                                <h2><?php echo $shopName; ?></h2>
                                <?php
                                $reviewStats = reviewSchemaAvailable($conn) ? getProductReviewsSummary($conn, $canonicalProductId) : ['avg_rating' => 5.0, 'total_reviews' => 0];
                                ?>
                                <div class="product-rating-badge" style="display:inline-flex; align-items:center; gap:6px; margin: 3px 0 8px; font-size:13.5px; color:#b45309; font-weight:600;">
                                    <button type="button" class="js-open-product-reviews" 
                                            data-product-id="<?php echo $canonicalProductId; ?>" 
                                            data-product-name="<?php echo htmlspecialchars($shopName, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-product-img="<?php echo htmlspecialchars($shopImage, ENT_QUOTES, 'UTF-8'); ?>"
                                            style="background:none; border:none; padding:2px 4px; border-radius:4px; cursor:pointer; display:inline-flex; align-items:center; gap:5px; color:#b45309; font-weight:600; font-size:13px; text-decoration:none;"
                                            title="Click to view reviews & ratings for <?php echo htmlspecialchars($shopName, ENT_QUOTES, 'UTF-8'); ?>">
                                        <span style="color:#f59e0b;"><i class="fa-solid fa-star"></i></span>
                                        <span><?php echo number_format((float) $reviewStats['avg_rating'], 1); ?></span>
                                        <span style="color:var(--shop-muted); font-weight:normal; text-decoration:underline;">(<?php echo (int) $reviewStats['total_reviews']; ?> <?php echo (int) $reviewStats['total_reviews'] === 1 ? 'review' : 'reviews'; ?>)</span>
                                    </button>
                                </div>
                                <div class="shopping-price-wrap">
                                <?php if ($isPurchasable): ?>
                                    <span class="shopping-price-current">₹<?php echo number_format((float) $catalogProduct['price'], 2); ?></span>
                                    <?php if ((float) ($row['canonical_real_price'] ?? 0) > (float) $catalogProduct['price']): ?>
                                        <del class="shopping-price-mrp">₹<?php echo number_format((float) $row['canonical_real_price'], 2); ?></del>
                                        <?php
                                        $realP = (float) $row['canonical_real_price'];
                                        $curP = (float) $catalogProduct['price'];
                                        $savePct = round((($realP - $curP) / $realP) * 100);
                                        if ($savePct > 0): ?>
                                            <span class="shopping-price-discount"><?php echo $savePct; ?>% OFF</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="product-unavailable"><i class="fa-solid fa-circle-exclamation"></i> Price unavailable pending verification</span>
                                <?php endif; ?>
                                </div>

                                <div class="product-content">
                                    <?php if ($benefitLines !== []): ?>
                                        <h2>Benefits</h2>
                                        <ul>
                                            <?php foreach ($benefitLines as $benefitLine): ?>
                                                <li><?php echo htmlspecialchars($benefitLine, ENT_QUOTES, 'UTF-8'); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>

                                    <?php if ($descriptionLines !== []): ?>
                                        <h2>Description</h2>
                                        <ul>
                                            <?php foreach ($descriptionLines as $descriptionLine): ?>
                                                <li><?php echo htmlspecialchars($descriptionLine, ENT_QUOTES, 'UTF-8'); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>

                                <div class="botton-shopping" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                                    <?php if ($isPurchasable): ?>
                                        <button type="button" class="btn" onclick="showPaymentOptions(<?php echo (int) $row['id']; ?>)">
                                            <i class="fa-solid fa-cart-shopping"></i> &nbsp; Buy now
                                        </button>
                                        <button type="button" class="btn-card-add-cart" onclick="quickAddToCart(<?php echo (int) $row['id']; ?>, 'shopping', '<?php echo addslashes($shopName); ?>')" title="Add <?php echo $shopName; ?> to your basket">
                                            <i class="fa-solid fa-plus"></i> Add to Cart
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="btn" disabled aria-disabled="true">Unavailable</button>
                                    <?php endif; ?>
                                    <button type="button" class="js-open-product-reviews" 
                                            data-product-id="<?php echo $canonicalProductId; ?>" 
                                            data-product-name="<?php echo htmlspecialchars($shopName, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-product-img="<?php echo htmlspecialchars($shopImage, ENT_QUOTES, 'UTF-8'); ?>"
                                            style="padding:10px 14px; font-size:13px; border-radius:6px; background:#fffdf7; border:1px solid #d5ccb6; color:#263e27; cursor:pointer; font-weight:600; display:inline-flex; align-items:center; gap:6px;">
                                        <i class="fa-solid fa-star" style="color:#f59e0b;"></i> Reviews
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if ($isPurchasable): ?>
                        <?php $priceFloat = (float) $catalogProduct['price']; ?>
                        <div id="payment-modal-<?php echo (int) $row['id']; ?>" class="payment-modal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="payment-modal-title-<?php echo (int) $row['id']; ?>">
                            <div class="payment-modal-content">
                                <button type="button" class="close" aria-label="Close order dialog" onclick="closePaymentOptions(<?php echo (int) $row['id']; ?>)">&times;</button>
                                <div class="payment-modal-header">
                                    <span class="modal-badge"><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Quick Checkout</span>
                                    <h2 id="payment-modal-title-<?php echo (int) $row['id']; ?>">Confirm Your Order</h2>
                                </div>

                                <div class="modal-product-card">
                                    <img src="<?php echo $shopImage; ?>" alt="<?php echo $shopName; ?>" class="modal-product-img">
                                    <div class="modal-product-info">
                                        <h3 class="modal-product-title"><?php echo $shopName; ?></h3>
                                        <div class="modal-product-tag"><i class="fa-solid fa-leaf" aria-hidden="true"></i> 100% Organic</div>
                                        <div class="modal-product-price">₹<?php echo number_format($priceFloat, 2); ?></div>
                                    </div>
                                </div>

                                <form action="payment.php" method="POST" class="modal-order-form">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="product_id" value="<?php echo (int) $row['id']; ?>">
                                    <input type="hidden" name="product_table" value="shopping">

                                    <div class="modal-qty-row">
                                        <label for="qty-<?php echo (int) $row['id']; ?>">Quantity</label>
                                        <div class="modal-qty-control">
                                            <button type="button" class="qty-btn" aria-label="Decrease quantity" onclick="adjustModalQty(<?php echo (int) $row['id']; ?>, -1, <?php echo $priceFloat; ?>)">−</button>
                                            <input type="number" id="qty-<?php echo (int) $row['id']; ?>" name="quantity" value="1" min="1" max="100" readonly class="modal-qty-input">
                                            <button type="button" class="qty-btn" aria-label="Increase quantity" onclick="adjustModalQty(<?php echo (int) $row['id']; ?>, 1, <?php echo $priceFloat; ?>)">+</button>
                                        </div>
                                    </div>

                                    <div class="modal-payment-preview">
                                        <div class="modal-payment-method">
                                            <div class="modal-pm-icon"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i></div>
                                            <div class="modal-pm-details">
                                                <strong>Cash on Delivery (COD)</strong>
                                                <p>Pay comfortably upon doorstep delivery</p>
                                            </div>
                                        </div>
                                        <div class="modal-shipping-pill"><i class="fa-solid fa-truck-fast"></i> Free Delivery</div>
                                    </div>

                                    <button type="submit" name="payment_method" value="cod" class="btn-modal-checkout">
                                        <i class="fa-solid fa-lock" aria-hidden="true"></i>
                                        <span>Proceed to Delivery • <strong id="modal-total-<?php echo (int) $row['id']; ?>">₹<?php echo number_format($priceFloat, 2); ?></strong></span>
                                    </button>
                                </form>

                                <div class="modal-trust-strip">
                                    <span><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> 100% Secure</span>
                                    <span><i class="fa-solid fa-box-open" aria-hidden="true"></i> Pure Organic</span>
                                    <span><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Easy Returns</span>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <nav class="shopping-pagination" aria-label="Product pagination">
                        <?php if ($pageParam > 1): ?>
                            <a href="<?php echo htmlspecialchars(shopFilterUrl(['page' => $pageParam - 1]), ENT_QUOTES, 'UTF-8'); ?>" aria-label="Previous page">« Previous</a>
                        <?php else: ?>
                            <span class="is-disabled" aria-hidden="true">« Previous</span>
                        <?php endif; ?>

                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <?php if ($p === $pageParam): ?>
                                <span class="is-current" aria-current="page"><?php echo $p; ?></span>
                            <?php else: ?>
                                <a href="<?php echo htmlspecialchars(shopFilterUrl(['page' => $p]), ENT_QUOTES, 'UTF-8'); ?>"><?php echo $p; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($pageParam < $totalPages): ?>
                            <a href="<?php echo htmlspecialchars(shopFilterUrl(['page' => $pageParam + 1]), ENT_QUOTES, 'UTF-8'); ?>" aria-label="Next page">Next »</a>
                        <?php else: ?>
                            <span class="is-disabled" aria-hidden="true">Next »</span>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>

            <?php else: ?>
                <div style="background:#fff; border:1px solid var(--shop-line); border-radius:16px; padding:48px 24px; text-align:center; margin:32px 0;">
                    <i class="fa-solid fa-leaf fa-3x" style="color:var(--shop-gold); margin-bottom:14px; display:inline-block;"></i>
                    <h2 style="font-family:Georgia,serif; color:var(--shop-green-dark); margin:0 0 8px;">No matching essentials found</h2>
                    <p style="color:var(--shop-muted); margin:0 0 16px;">Try adjusting your keyword search or price filter range.</p>
                    <a href="shopping.php" class="btn" style="text-decoration:none;"><i class="fa-solid fa-rotate-left"></i> View All Essentials</a>
                </div>
            <?php endif; ?>

            <!-- Recently Viewed Essentials -->
            <?php if (!empty($recentlyViewedProducts)): ?>
                <section class="shopping-recents-section" data-aos="fade-up">
                    <div class="shopping-recents-heading">
                        <span class="shopping-intro__eyebrow"><i class="fa-solid fa-clock-rotate-left"></i> Revisit your favorites</span>
                        <h2>Recently Viewed Essentials</h2>
                        <p>Items you explored during your visit.</p>
                    </div>
                    <div class="shopping-recents-grid">
                        <?php foreach ($recentlyViewedProducts as $rvProduct): ?>
                            <div class="shopping-recent-card">
                                <img src="<?php echo htmlspecialchars(catalogDisplayImagePath((string) $rvProduct['product_img']), ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($rvProduct['name'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy">
                                <strong><?php echo htmlspecialchars($rvProduct['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span>₹<?php echo number_format((float) $rvProduct['price'], 2); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Related Essentials / Curated Pairings -->
            <?php if (!empty($relatedProducts)): ?>
                <section class="shopping-recents-section" data-aos="fade-up" style="margin-top:42px;">
                    <div class="shopping-recents-heading">
                        <span class="shopping-intro__eyebrow"><i class="fa-solid fa-wand-magic-sparkles"></i> Curated Pairings</span>
                        <h2>Related Organic Essentials</h2>
                        <p>Thoughtfully paired selections that complement your everyday table.</p>
                    </div>
                    <div class="shopping-recents-grid">
                        <?php foreach ($relatedProducts as $relProduct): ?>
                            <div class="shopping-recent-card">
                                <img src="<?php echo htmlspecialchars(catalogDisplayImagePath((string) $relProduct['product_img']), ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($relProduct['name'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy">
                                <strong><?php echo htmlspecialchars($relProduct['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span>₹<?php echo number_format((float) $relProduct['price'], 2); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </main>

    <footer class="shopping-footer" data-aos="zoom-in">
        <div class="footer">Rooted in nature. Chosen with care.</div>
    </footer>

    <script src="js/payment_modal.js?v=20261126.3"></script>
    <script src="js/unpkg.com_aos@3.0.0-beta.6_dist_aos.js"></script>
    <script>
        AOS.init({ offset: 120, duration: 850 });

        // Wishlist Toggle Handler on Shopping Page
                async function quickAddToCart(productId, table, productName) {
            const csrfToken = <?php echo json_encode($csrfToken); ?>;
            const qtyInput = document.getElementById('qty-' + productId);
            const quantity = qtyInput ? (parseInt(qtyInput.value, 10) || 1) : 1;

            try {
                const res = await fetch('add_to_cart.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        id: String(productId),
                        table: table,
                        quantity: String(quantity),
                        csrf_token: csrfToken
                    })
                });
                const data = await res.json();
                if (data.success) {
                    const badge = document.getElementById('cart-count');
                    if (badge) badge.textContent = String(data.cartCount);
                    if (typeof closePaymentOptions === 'function') {
                        closePaymentOptions(productId);
                    }
                    if (typeof window.showVaarsaToast === 'function') {
                        window.showVaarsaToast(quantity + 'x ' + productName + ' added to your basket.', {
                            icon: 'fa-basket-shopping',
                            actionText: 'View Basket →',
                            actionUrl: 'cart.php'
                        });
                    }
                } else {
                    if (typeof window.showVaarsaToast === 'function') {
                        window.showVaarsaToast(data.message || 'Could not add to cart.', { type: 'error' });
                    }
                }
            } catch (err) {
                if (typeof window.showVaarsaToast === 'function') {
                    window.showVaarsaToast('Network error while updating cart.', { type: 'error' });
                }
            }
        }

        document.querySelectorAll('.shopping-save-button').forEach(function(btn) {
            btn.addEventListener('click', async function(e) {
                e.stopPropagation();
                const productId = Number(btn.dataset.productId);
                if (!productId) return;

                const csrfToken = <?php echo json_encode($csrfToken); ?>;
                const isLoggedIn = <?php echo $isStoreCustomer ? 'true' : 'false'; ?>;

                if (!isLoggedIn) {
                    // Guest localStorage fallback
                    let guestWishlist = [];
                    try {
                        guestWishlist = JSON.parse(localStorage.getItem('vaarsa_guest_wishlist') || '[]');
                    } catch (err) {}
                    const idx = guestWishlist.indexOf(productId);
                    const icon = btn.querySelector('i');
                    if (idx > -1) {
                        guestWishlist.splice(idx, 1);
                        btn.classList.remove('is-active');
                        if (icon) { icon.classList.remove('fa-solid'); icon.classList.add('fa-regular'); }
                    } else {
                        guestWishlist.push(productId);
                        btn.classList.add('is-active');
                        if (icon) { icon.classList.remove('fa-regular'); icon.classList.add('fa-solid'); }
                    }
                    localStorage.setItem('vaarsa_guest_wishlist', JSON.stringify(guestWishlist));
                    return;
                }

                try {
                    const response = await fetch('wishlist_action.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            action: 'toggle',
                            product_id: productId,
                            csrf_token: csrfToken
                        })
                    });
                    const data = await response.json();
                    if (data.success) {
                        const icon = btn.querySelector('i');
                        if (data.is_saved) {
                            btn.classList.add('is-active');
                            if (icon) { icon.classList.remove('fa-regular'); icon.classList.add('fa-solid'); }
                            if (typeof window.showVaarsaToast === 'function') {
                                window.showVaarsaToast('Saved to your organic wishlist.', { icon: 'fa-heart', type: 'success' });
                            }
                        } else {
                            btn.classList.remove('is-active');
                            if (icon) { icon.classList.remove('fa-solid'); icon.classList.add('fa-regular'); }
                            if (typeof window.showVaarsaToast === 'function') {
                                window.showVaarsaToast('Removed from your wishlist.', { icon: 'fa-heart-crack', type: 'info' });
                            }
                        }
                    }
                } catch (err) {
                    console.error('Wishlist toggle error:', err);
                }
            });
        });

        // ── Product Reviews & Ratings Modal Script ─────────────────
        const starLabels = {
            1: '★☆☆☆☆ (1/5 Poor)',
            2: '★★☆☆☆ (2/5 Below Expectations)',
            3: '★★★☆☆ (3/5 Average)',
            4: '★★★★☆ (4/5 Very Good Quality)',
            5: '★★★★★ (5/5 Excellent Quality)'
        };

        function closeShopReviewsModal() {
            const modal = document.getElementById('shop-reviews-modal');
            if (modal) {
                modal.style.display = 'none';
                modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
            }
        }

        async function openShopReviewsModal(productId, productName) {
            const modal = document.getElementById('shop-reviews-modal');
            if (!modal) return;
            document.getElementById('shop-reviews-modal-title').textContent = productName;
            const pidInput = document.getElementById('modal-review-pid');
            if (pidInput) pidInput.value = productId;

            const listEl = document.getElementById('modal-reviews-list');
            listEl.innerHTML = '<div style="text-align:center; padding:18px; color:#77776b; font-size:13px;"><i class="fa-solid fa-spinner fa-spin"></i> Loading verified reviews...</div>';

            modal.style.display = 'flex';
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';

            try {
                const res = await fetch('get_product_reviews.php?product_id=' + encodeURIComponent(productId));
                const data = await res.json();
                if (data.success) {
                    const avg = Number(data.summary.avg_rating || 5.0).toFixed(1);
                    const total = Number(data.summary.total_reviews || 0);
                    document.getElementById('modal-score-avg').textContent = avg;
                    document.getElementById('modal-score-total').textContent = total + (total === 1 ? ' review' : ' reviews');

                    const starCount = Math.round(avg);
                    let starStr = '';
                    for (let s = 1; s <= 5; s++) starStr += (s <= starCount ? '★' : '☆');
                    document.getElementById('modal-score-stars').textContent = starStr;

                    if (data.reviews && data.reviews.length > 0) {
                        let html = '';
                        data.reviews.forEach(r => {
                            let rStars = '';
                            for (let rs = 1; rs <= 5; rs++) rStars += (rs <= r.rating ? '★' : '☆');
                            html += `
                                <div style="background:#fff; border:1px solid #e8e2d2; border-radius:8px; padding:12px; font-size:13px;">
                                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                                        <div style="font-weight:700; color:#162a18;">
                                            ${escapeHtml(r.author_name)}
                                            <span style="font-size:10.5px; background:#dcfce7; color:#166534; padding:2px 6px; border-radius:4px; margin-left:6px; font-weight:600;"><i class="fa-solid fa-circle-check"></i> Verified Buyer</span>
                                        </div>
                                        <div style="color:#f59e0b; font-size:12px;">${rStars}</div>
                                    </div>
                                    <div style="font-weight:600; color:#293326; margin-bottom:3px;">${escapeHtml(r.headline)}</div>
                                    <div style="color:#4b5563; font-size:12.5px; line-height:1.4;">${escapeHtml(r.review_text)}</div>
                                    <small style="color:#9ca3af; font-size:11px; display:block; margin-top:4px;">${escapeHtml(r.created_at)}</small>
                                </div>
                            `;
                        });
                        listEl.innerHTML = html;
                    } else {
                        listEl.innerHTML = '<div style="text-align:center; padding:18px; color:#77776b; font-size:13px;"><i class="fa-regular fa-star" style="color:#bc862f; font-size:20px; display:block; margin-bottom:6px;"></i>No reviews yet for this harvest. Be the first to share your experience!</div>';
                    }
                }
            } catch (e) {
                listEl.innerHTML = '<div style="text-align:center; padding:16px; color:#dc2626; font-size:13px;">Could not load reviews at this time.</div>';
            }
        }

        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str || '';
            return div.innerHTML;
        }

        document.querySelectorAll('.js-open-product-reviews').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const pid = this.getAttribute('data-product-id');
                const pname = this.getAttribute('data-product-name');
                openShopReviewsModal(pid, pname);
            });
        });

        // Star picker click handling
        document.querySelectorAll('.star-pick').forEach(star => {
            star.addEventListener('click', function() {
                const val = parseInt(this.getAttribute('data-val'), 10);
                const input = document.getElementById('modal-review-rating-input');
                if (input) input.value = val;

                document.querySelectorAll('.star-pick').forEach(s => {
                    const sVal = parseInt(s.getAttribute('data-val'), 10);
                    s.style.color = sVal <= val ? '#f59e0b' : '#d1d5db';
                });
                const label = document.getElementById('modal-star-text');
                if (label && starLabels[val]) {
                    label.textContent = starLabels[val];
                }
            });
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeShopReviewsModal();
            }
        });
    </script>

    <!-- ── Customer Ratings & Reviews Modal ────────────────────── -->
    <div id="shop-reviews-modal" style="display:none; position:fixed; inset:0; z-index:9999; align-items:center; justify-content:center; padding:16px;" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="shop-reviews-modal-title">
        <div class="shop-reviews-overlay" style="position:fixed; inset:0; background:rgba(22, 42, 24, 0.65); backdrop-filter:blur(3px);" onclick="closeShopReviewsModal()"></div>
        <div class="shop-reviews-dialog" style="position:relative; z-index:10; background:#fffdf7; border:1px solid #e6decb; border-radius:12px; width:100%; max-width:640px; max-height:90vh; overflow-y:auto; box-shadow:0 20px 40px rgba(22, 42, 24, 0.2); padding:24px;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:16px; border-bottom:1px solid #f0ebe0; padding-bottom:12px;">
                <div>
                    <span style="font-size:11.5px; font-weight:700; color:#bc862f; text-transform:uppercase; letter-spacing:0.08em; display:block;">Verified Customer Ratings</span>
                    <h2 id="shop-reviews-modal-title" style="margin:2px 0 0; font-size:22px; color:#162a18; font-family:Georgia, serif;">Product Reviews</h2>
                </div>
                <button type="button" onclick="closeShopReviewsModal()" style="background:none; border:none; font-size:26px; line-height:1; color:#77776b; cursor:pointer; padding:4px;" aria-label="Close dialog">&times;</button>
            </div>

            <!-- Aggregate Score Card -->
            <div id="modal-review-scorecard" style="display:flex; align-items:center; gap:20px; background:#faf8f2; border:1px solid #e2ddd0; border-radius:8px; padding:16px; margin-bottom:20px;">
                <div style="text-align:center; min-width:90px;">
                    <div id="modal-score-avg" style="font-size:36px; font-weight:800; color:#162a18; line-height:1; font-family:Georgia, serif;">5.0</div>
                    <div id="modal-score-stars" style="color:#f59e0b; font-size:14px; margin:4px 0;">★★★★★</div>
                    <small id="modal-score-total" style="color:#77776b; font-size:12px;">0 reviews</small>
                </div>
                <div style="flex:1; border-left:1px solid #e8e2d4; padding-left:16px;">
                    <div style="font-size:13px; color:#293326; line-height:1.4;">
                        <strong>100% Genuine Organic Feedback</strong><br>
                        <span style="color:#77776b; font-size:12px;">Only authentic customer experiences from verified purchases and our natural community.</span>
                    </div>
                </div>
            </div>

            <!-- Customer Reviews List -->
            <div style="margin-bottom:24px;">
                <h3 style="font-size:16px; color:#162a18; margin:0 0 12px; font-family:Georgia, serif; display:flex; align-items:center; gap:8px;">
                    <i class="fa-solid fa-comments" style="color:#bc862f;"></i> Customer Testimonials
                </h3>
                <div id="modal-reviews-list" style="display:flex; flex-direction:column; gap:12px; max-height:240px; overflow-y:auto; padding-right:4px;">
                    <div style="text-align:center; padding:20px; color:#77776b; font-size:13.5px;">Loading verified reviews...</div>
                </div>
            </div>

            <!-- Leave a Review Section -->
            <div style="background:#f7f5ed; border:1px solid #e2ddd0; border-radius:8px; padding:18px;">
                <h3 style="font-size:16px; color:#162a18; margin:0 0 12px; font-family:Georgia, serif; display:flex; align-items:center; gap:8px;">
                    <i class="fa-solid fa-pen-nib" style="color:#1e3822;"></i> Share Your Experience
                </h3>

                <?php if ($isStoreCustomer): ?>
                    <form method="POST" action="submit_review.php" id="modal-review-form">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="product_id" id="modal-review-pid" value="0">
                        <input type="hidden" name="return_to" value="shopping.php">
                        <input type="hidden" name="rating" id="modal-review-rating-input" value="5">

                        <div style="margin-bottom:12px;">
                            <label style="display:block; font-size:12.5px; font-weight:700; color:#293326; margin-bottom:5px;">Your Star Rating *</label>
                            <div id="modal-star-picker" style="display:inline-flex; gap:6px; font-size:24px; color:#f59e0b; cursor:pointer;">
                                <span class="star-pick" data-val="1">★</span>
                                <span class="star-pick" data-val="2">★</span>
                                <span class="star-pick" data-val="3">★</span>
                                <span class="star-pick" data-val="4">★</span>
                                <span class="star-pick" data-val="5">★</span>
                            </div>
                            <span id="modal-star-text" style="font-size:12.5px; font-weight:600; color:#92400e; margin-left:10px;">★★★★★ (5/5 Excellent Quality)</span>
                        </div>

                        <div style="margin-bottom:12px;">
                            <label for="modal-review-headline" style="display:block; font-size:12.5px; font-weight:700; color:#293326; margin-bottom:4px;">Headline *</label>
                            <input type="text" name="headline" id="modal-review-headline" placeholder="e.g. Exceptional pure taste & natural aroma!" required maxlength="150" style="width:100%; padding:9px 12px; border-radius:6px; border:1px solid #d5ccb6; background:#fff; font-size:13.5px; box-sizing:border-box;">
                        </div>

                        <div style="margin-bottom:14px;">
                            <label for="modal-review-text" style="display:block; font-size:12.5px; font-weight:700; color:#293326; margin-bottom:4px;">Your Comments *</label>
                            <textarea name="review_text" id="modal-review-text" rows="3" placeholder="Share how this organic harvest met your expectations..." required minlength="10" maxlength="2000" style="width:100%; padding:9px 12px; border-radius:6px; border:1px solid #d5ccb6; background:#fff; font-size:13.5px; box-sizing:border-box; font-family:inherit;"></textarea>
                        </div>

                        <button type="submit" class="btn" style="width:100%; padding:11px 18px; font-size:14px; font-weight:700; background:#1e3822; color:#fff; border:none; border-radius:6px; cursor:pointer;">
                            <i class="fa-solid fa-paper-plane"></i> Publish Customer Review
                        </button>
                    </form>
                <?php else: ?>
                    <div style="text-align:center; padding:12px;">
                        <p style="margin:0 0 10px; font-size:13.5px; color:#556b2f;">Sign in to your Vaarsa account to submit a verified rating &amp; review.</p>
                        <a href="login.php?return_to=shopping.php" class="btn" style="display:inline-block; padding:9px 20px; font-size:13px; font-weight:700; text-decoration:none;">
                            <i class="fa-solid fa-arrow-right-to-bracket"></i> Sign In to Review
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <!-- ── Artisanal Product Lightbox & Image Zoom Modal ────────── -->
    <div id="harvest-lightbox-modal" class="harvest-lightbox" aria-hidden="true" style="display:none;">
        <div class="harvest-lightbox__backdrop" onclick="closeProductLightbox()"></div>
        <div class="harvest-lightbox__panel" role="dialog" aria-modal="true" aria-labelledby="lightbox-title">
            <button type="button" class="harvest-lightbox__close" onclick="closeProductLightbox()" aria-label="Close image zoom">&times;</button>
            <div class="harvest-lightbox__stage">
                <div class="harvest-lightbox__media-box" id="lightbox-media-box">
                    <img id="lightbox-img" src="" alt="Harvest Preview" class="harvest-lightbox__img">
                </div>
                <div class="harvest-lightbox__zoom-hint">
                    <i class="fa-solid fa-wand-magic-sparkles"></i> Move cursor over image to inspect authentic organic grain & harvest purity
                </div>
            </div>
            <div class="harvest-lightbox__details">
                <span class="harvest-lightbox__stock-tag" id="lightbox-stock">In Stock · Pure Organic</span>
                <h3 id="lightbox-title" class="harvest-lightbox__title">Organic Harvest</h3>
                <div class="harvest-lightbox__price" id="lightbox-price">₹0.00</div>
                <p class="harvest-lightbox__desc">Grown with regenerative farming traditions in fertile organic soil. 100% natural, chemical-free harvest packed under hygienic artisanal care.</p>
                <div class="harvest-lightbox__guarantees">
                    <span><i class="fa-solid fa-certificate"></i> Certified Organic</span>
                    <span><i class="fa-solid fa-seedling"></i> Zero Additives</span>
                    <span><i class="fa-solid fa-truck-fast"></i> Safe Packaging</span>
                </div>
            </div>
        </div>
    </div>

    <script>
        function openProductLightbox(imgSrc, title, price, stock) {
            const modal = document.getElementById('harvest-lightbox-modal');
            const imgEl = document.getElementById('lightbox-img');
            const titleEl = document.getElementById('lightbox-title');
            const priceEl = document.getElementById('lightbox-price');
            const stockEl = document.getElementById('lightbox-stock');

            if (imgEl) imgEl.src = imgSrc;
            if (titleEl) titleEl.textContent = title;
            if (priceEl) priceEl.textContent = price;
            if (stockEl) stockEl.textContent = stock;

            if (modal) {
                modal.style.display = 'flex';
                modal.classList.add('is-open');
                modal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
            }
        }

        function closeProductLightbox() {
            const modal = document.getElementById('harvest-lightbox-modal');
            if (modal) {
                modal.classList.remove('is-open');
                modal.setAttribute('aria-hidden', 'true');
                modal.style.display = 'none';
                document.body.style.overflow = '';
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.js-zoom-trigger').forEach(function(trigger) {
                trigger.addEventListener('click', function(e) {
                    e.preventDefault();
                    const img = this.getAttribute('data-zoom-img');
                    const title = this.getAttribute('data-zoom-title');
                    const price = this.getAttribute('data-zoom-price');
                    const stock = this.getAttribute('data-zoom-stock');
                    openProductLightbox(img, title, price, stock);
                });
                trigger.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        this.click();
                    }
                });
            });

            // Interactive mouse-move magnification inside lightbox
            const mediaBox = document.getElementById('lightbox-media-box');
            const zoomImg = document.getElementById('lightbox-img');
            if (mediaBox && zoomImg) {
                mediaBox.addEventListener('mousemove', function(e) {
                    const rect = mediaBox.getBoundingClientRect();
                    const x = ((e.clientX - rect.left) / rect.width) * 100;
                    const y = ((e.clientY - rect.top) / rect.height) * 100;
                    zoomImg.style.transformOrigin = x + '% ' + y + '%';
                    zoomImg.style.transform = 'scale(1.85)';
                });
                mediaBox.addEventListener('mouseleave', function() {
                    zoomImg.style.transform = 'scale(1)';
                    zoomImg.style.transformOrigin = 'center center';
                });
            }

            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    closeProductLightbox();
                }
            });
        });
    </script>
</body>

</html>