<?php
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__) . '/catalog.php';
require_once dirname(__DIR__) . '/store_notifications.php';
require_once dirname(__DIR__) . '/services/catalog_search.php';
require_once dirname(__DIR__) . '/wishlist.php';
require_once dirname(__DIR__) . '/site_content.php';
require_once dirname(__DIR__) . '/reviews.php';

function storefrontEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$csrfToken = sessionCsrfToken();
$userId = isset($_SESSION['user_id']) && is_int($_SESSION['user_id']) && $_SESSION['user_id'] > 0
    ? $_SESSION['user_id']
    : null;
$isStoreCustomer = $userId !== null;
$wishlistAvailable = wishlistSchemaAvailable($conn);
$userWishlistIds = ($isStoreCustomer && $wishlistAvailable)
    ? getUserWishlistProductIds($conn, $userId)
    : [];

// Read search and filter criteria from GET parameters
$searchQuery = trim((string) ($_GET['search'] ?? ($_GET['q'] ?? '')));
$sectionFilter = trim((string) ($_GET['section'] ?? 'all'));
$minPriceParam = isset($_GET['min_price']) && is_numeric($_GET['min_price']) ? (float) $_GET['min_price'] : null;
$maxPriceParam = isset($_GET['max_price']) && is_numeric($_GET['max_price']) ? (float) $_GET['max_price'] : null;
$sortParam = trim((string) ($_GET['sort'] ?? 'featured'));
$pageParam = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1;

$searchCriteria = [
    'search' => $searchQuery,
    'section' => $sectionFilter,
    'min_price' => $minPriceParam,
    'max_price' => $maxPriceParam,
    'sort' => $sortParam,
    'page' => $pageParam,
    'per_page' => 6,
    'location' => 'home',
];

$searchResult = catalogSearchProducts($conn, $searchCriteria);
$productGroups = $searchResult['items'];
$appliedFilters = $searchResult['applied_filters'];

if (!isset($_SESSION['recently_viewed']) || !is_array($_SESSION['recently_viewed'])) {
    $_SESSION['recently_viewed'] = [];
}
foreach ($productGroups as $pItem) {
    $pId = (int) ($pItem['id'] ?? 0);
    if ($pId > 0 && !in_array($pId, $_SESSION['recently_viewed'], true)) {
        array_unshift($_SESSION['recently_viewed'], $pId);
    }
}
$_SESSION['recently_viewed'] = array_slice($_SESSION['recently_viewed'], 0, 6);

// Respond with JSON if requested via AJAX
if (isset($_GET['format']) && $_GET['format'] === 'json') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $mappedItems = array_map(function ($product) use ($conn, $csrfToken, $userWishlistIds) {
        $catalogProduct = catalogProduct($conn, 'products', (int) $product['id']);
        $imageSource = catalogDisplayImagePath((string) $product['product_img']);
        $displayPrice = $catalogProduct === null ? null : (float) $catalogProduct['price'];
        $isSaved = in_array((int) $product['id'], $userWishlistIds, true);

        return [
            'id' => (int) $product['id'],
            'legacy_id' => $product['legacy_id'] ?? $product['id'],
            'legacy_table' => $product['legacy_table'] ?? 'products',
            'name' => $product['name'],
            'price' => $displayPrice,
            'real_price' => (float) $product['real_price'],
            'image' => $imageSource,
            'image_url' => $imageSource,
            'home_section' => $product['home_section'],
            'is_available' => $catalogProduct !== null,
            'is_saved' => $isSaved,
            'csrf_token' => $csrfToken,
        ];
    }, $searchResult['items']);

    echo json_encode([
        'success' => true,
        'items' => $mappedItems,
        'total_items' => $searchResult['total_items'],
        'current_page' => $searchResult['current_page'],
        'per_page' => $searchResult['per_page'],
        'total_pages' => $searchResult['total_pages'],
        'has_next' => $searchResult['has_next'],
        'has_prev' => $searchResult['has_prev'],
        'applied_filters' => $appliedFilters,
        'authenticated' => $isStoreCustomer,
    ]);
    exit();
}

$showOrderNotifications = $isStoreCustomer && storeNotificationSchemaAvailable($conn);

$servicesResult = $conn->query('SELECT service_image, service_name, details FROM services ORDER BY id');
if (!$servicesResult) {
    throw new RuntimeException('Unable to load store services: ' . $conn->error);
}
$services = $servicesResult->fetch_all(MYSQLI_ASSOC);
$servicesResult->free();

$heroSlides = [
    [
        'image_url' => 'img/vaarsa-slider-01.png',
        'alt' => 'Vaarsa walnut kernels, natural honey, and pistachios',
    ],
    [
        'image_url' => 'img/vaarsa-slider-02.png',
        'alt' => 'Vaarsa red chilli powder, honey, flax seeds, and raisins',
    ],
    [
        'image_url' => 'img/vaarsa-slider-03.png',
        'alt' => 'Vaarsa cashews, turmeric powder, Gir cow ghee, and almonds',
    ],
    [
        'image_url' => 'img/vaarsa-slider-04.png',
        'alt' => 'Overhead arrangement of Vaarsa almonds, Gir cow ghee, and spices',
    ],
];

// Dynamic site content from Admin CMS
$heroEyebrow = getSiteContent($conn, 'home_hero_eyebrow', 'Goodness, grown naturally');
$heroTitle = getSiteContent($conn, 'home_hero_heading', "Good food starts\nwith good choices.");
$heroSubtitle = getSiteContent($conn, 'home_hero_subtitle', 'Everyday organic essentials, chosen with care and delivered to your door.');
$heroBtnText = getSiteContent($conn, 'home_hero_button_text', 'Explore the collection');
$heroNote = getSiteContent($conn, 'home_hero_note', 'Thoughtfully sourced. Made for better living.');

$prodEyebrow = getSiteContent($conn, 'home_products_eyebrow', 'From our pantry to yours');
$prodHeading = getSiteContent($conn, 'home_products_heading', 'Shop our favourites');
$prodSubtitle = getSiteContent($conn, 'home_products_subtitle', 'Simple ingredients and feel-good staples for your everyday table.');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#23472e">
    <meta name="description" content="Shop thoughtfully sourced organic pantry essentials, spices, nuts, and more.">
    <title>Vaarsa | Roots of trust</title>
    <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/comman.css?v=20261021.6">
    <link rel="stylesheet" href="css/Home.css?v=20261021.6">
    <link rel="stylesheet" href="css/storefront.css?v=20261024.11">
    <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
    <link rel="stylesheet" href="css/entry_animation.css?v=20261028.1">
</head>
<body class="storefront" data-entry-key="home">
    <?php
    $entryPageKey = 'home';
    $entryQuote = 'Step into the marketplace of wholesome farm harvests and certified pantry purity.';
    require __DIR__ . '/entry_overlay.php';
    ?>
    <?php
    $storeHeaderActive = 'home';
    require __DIR__ . '/store_header.php';
    ?>

    <main>
        <section class="store-hero" aria-label="Featured Vaarsa products">
            <div class="store-hero__slides">
                <?php foreach ($heroSlides as $index => $slide): ?>
                    <div class="store-hero__slide<?php echo $index === 0 ? ' is-active' : ''; ?>"
                        aria-hidden="<?php echo $index === 0 ? 'false' : 'true'; ?>"
                        role="group"
                        aria-roledescription="slide"
                        aria-label="<?php echo ($index + 1) . ' of ' . count($heroSlides); ?>">
                        <img class="store-hero__image"
                            src="<?php echo storefrontEscape(catalogDisplayImagePath((string) ($slide['image_url'] ?? ''))); ?>"
                            alt="<?php echo storefrontEscape((string) ($slide['alt'] ?? 'Vaarsa featured pantry products')); ?>"
                            <?php echo $index === 0 ? 'fetchpriority="high"' : 'loading="lazy"'; ?>>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="store-hero__content">
                <span class="store-eyebrow"><i class="fa-solid fa-leaf" aria-hidden="true"></i> <?php echo storefrontEscape($heroEyebrow); ?></span>
                <h1><?php echo nl2br(storefrontEscape($heroTitle)); ?></h1>
                <p><?php echo storefrontEscape($heroSubtitle); ?></p>
                <a class="store-button store-button--light" href="#products"><?php echo storefrontEscape($heroBtnText); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>
            <div class="store-hero__note"><i class="fa-solid fa-seedling" aria-hidden="true"></i> <?php echo storefrontEscape($heroNote); ?></div>
            <?php if (count($heroSlides) > 1): ?>
                <div class="store-hero__controls" aria-label="Featured products slideshow controls">
                    <button class="store-hero__arrow" type="button" data-slide-direction="-1" aria-label="Previous slide">&lsaquo;</button>
                    <div class="store-hero__pagination">
                        <?php foreach ($heroSlides as $index => $_slide): ?>
                            <button class="store-hero__dot<?php echo $index === 0 ? ' is-active' : ''; ?>"
                                type="button"
                                data-slide-index="<?php echo $index; ?>"
                                aria-label="Show slide <?php echo $index + 1; ?>"
                                aria-current="<?php echo $index === 0 ? 'true' : 'false'; ?>"></button>
                        <?php endforeach; ?>
                    </div>
                    <button class="store-hero__arrow" type="button" data-slide-direction="1" aria-label="Next slide">&rsaquo;</button>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($services): ?>
            <section class="store-benefits" aria-label="Our promises">
                <?php foreach ($services as $service): ?>
                    <article class="store-benefit">
                        <span class="store-benefit__icon"><i class="<?php echo storefrontEscape($service['service_image']); ?>" aria-hidden="true"></i></span>
                        <div>
                            <h2><?php echo storefrontEscape($service['service_name']); ?></h2>
                            <p><?php echo storefrontEscape($service['details']); ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <section class="store-products" id="products"
            data-user-logged-in="<?php echo $isStoreCustomer ? 'true' : 'false'; ?>"
            data-csrf-token="<?php echo storefrontEscape($csrfToken); ?>"
            data-total-items="<?php echo (int) $searchResult['total_items']; ?>"
            data-total-pages="<?php echo (int) $searchResult['total_pages']; ?>"
            data-current-page="<?php echo (int) $searchResult['current_page']; ?>">
            <div class="store-section-heading">
                <div>
                    <span class="store-eyebrow"><?php echo storefrontEscape($prodEyebrow); ?></span>
                    <h2><?php echo storefrontEscape($prodHeading); ?></h2>
                    <p><?php echo storefrontEscape($prodSubtitle); ?></p>
                </div>
                <span class="store-product-count" id="total-count-badge"><?php echo (int) $searchResult['total_items']; ?> products</span>
            </div>
            <?php if (!$isStoreCustomer): ?>
                <aside class="store-welcome-strip" id="store-welcome-strip" aria-label="Welcome to Vaarsa">
                    <div class="store-welcome-strip__content">
                        <div class="store-welcome-strip__brand" aria-hidden="true">
                            <img src="img/vaarsa-logo.png?v=2" alt="Vaarsa Logo" class="store-welcome-strip__logo">
                        </div>
                        <div class="store-welcome-strip__text">
                            <div class="store-welcome-strip__meta">
                                <span class="store-welcome-tag"><i class="fa-solid fa-leaf" aria-hidden="true"></i> Guest Pantry Tour</span>
                                <span class="store-welcome-perk"><i class="fa-solid fa-tag" aria-hidden="true"></i> Promo code: <strong>VAARSA10</strong></span>
                            </div>
                            <div class="store-welcome-strip__msg">
                                <strong>Welcome to Vaarsa! Feel free to explore our pantry.</strong>
                                <span>Surf all organic products, recipes &amp; reviews. Sign in when you wish to save favorites or place an order.</span>
                            </div>
                        </div>
                    </div>
                    <div class="store-welcome-strip__actions">
                        <a href="login.php?return_to=Home.php" class="store-welcome-btn store-welcome-btn--primary"><i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i> Sign In</a>
                        <a href="register.php?return_to=Home.php" class="store-welcome-btn store-welcome-btn--secondary"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Join Free</a>
                        <button type="button" class="store-welcome-strip__close" id="btn-close-welcome-strip" aria-label="Dismiss welcome message" title="Dismiss">
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                        </button>
                    </div>
                </aside>
            <?php endif; ?>

            <div class="store-toolbar" role="search" aria-label="Product search and filters">
                <div class="store-search-wrap">
                    <label class="store-search">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <span class="store-visually-hidden">Search products</span>
                        <input type="search" id="product-search" name="search" placeholder="Search products..." value="<?php echo storefrontEscape($searchQuery); ?>" autocomplete="off">
                    </label>
                    <div id="search-autocomplete" class="store-search-autocomplete" hidden aria-live="polite"></div>
                </div>
                <div class="store-toolbar__actions">
                    <label class="store-sort">
                        <span class="store-visually-hidden">Sort products</span>
                        <select id="product-sort" name="sort">
                            <option value="featured"<?php echo $appliedFilters['sort'] === 'featured' ? ' selected' : ''; ?>>Featured</option>
                            <option value="price-low"<?php echo $appliedFilters['sort'] === 'price_asc' ? ' selected' : ''; ?>>Price: low to high</option>
                            <option value="price-high"<?php echo $appliedFilters['sort'] === 'price_desc' ? ' selected' : ''; ?>>Price: high to low</option>
                            <option value="name"<?php echo $appliedFilters['sort'] === 'name_asc' ? ' selected' : ''; ?>>Name: A to Z</option>
                        </select>
                    </label>
                    <button class="store-saved-toggle" type="button" id="saved-toggle" aria-pressed="false">
                        <i class="fa-regular fa-heart" aria-hidden="true"></i>
                        <span>Saved</span>
                        <span class="store-saved-count" id="saved-count"><?php echo count($userWishlistIds); ?></span>
                    </button>
                </div>
            </div>

            <div class="store-filter-bar">
                <div class="store-filter-group" role="group" aria-label="Filter by collection">
                    <span class="store-filter-label"><i class="fa-solid fa-layer-group" aria-hidden="true"></i> Collection:</span>
                    <button type="button" class="store-filter-pill<?php echo $sectionFilter === 'all' ? ' is-active' : ''; ?>" data-section="all">All</button>
                    <button type="button" class="store-filter-pill<?php echo $sectionFilter === 'product' ? ' is-active' : ''; ?>" data-section="product">Pantry Essentials</button>
                    <button type="button" class="store-filter-pill<?php echo $sectionFilter === 'product_2' ? ' is-active' : ''; ?>" data-section="product_2">Sweeteners &amp; Ghee</button>
                </div>
                <div class="store-price-filter" role="group" aria-label="Filter by price">
                    <span class="store-filter-label"><i class="fa-solid fa-tag" aria-hidden="true"></i> Price:</span>
                    <div class="store-price-input-wrap">
                        <span class="store-price-prefix">₹</span>
                        <input type="number" id="price-min" name="min_price" class="store-price-input" placeholder="Min" min="0" max="5000" step="10" value="<?php echo $minPriceParam !== null ? (int) $minPriceParam : ''; ?>">
                    </div>
                    <span>–</span>
                    <div class="store-price-input-wrap">
                        <span class="store-price-prefix">₹</span>
                        <input type="number" id="price-max" name="max_price" class="store-price-input" placeholder="Max" min="0" max="5000" step="10" value="<?php echo $maxPriceParam !== null ? (int) $maxPriceParam : ''; ?>">
                    </div>
                    <button type="button" id="price-apply-btn" class="store-price-btn">Apply</button>
                </div>
            </div>

            <div class="store-active-filters" id="active-filters-bar" <?php echo ($searchQuery === '' && $sectionFilter === 'all' && $minPriceParam === null && $maxPriceParam === null) ? 'hidden' : ''; ?>>
                <?php if ($searchQuery !== ''): ?>
                    <span class="store-active-badge">Search: &ldquo;<?php echo storefrontEscape($searchQuery); ?>&rdquo; <button type="button" class="store-active-badge__remove" data-clear="search" aria-label="Clear search filter">&times;</button></span>
                <?php endif; ?>
                <?php if ($sectionFilter === 'product'): ?>
                    <span class="store-active-badge">Collection: Pantry Essentials <button type="button" class="store-active-badge__remove" data-clear="section" aria-label="Clear collection filter">&times;</button></span>
                <?php elseif ($sectionFilter === 'product_2'): ?>
                    <span class="store-active-badge">Collection: Sweeteners &amp; Ghee <button type="button" class="store-active-badge__remove" data-clear="section" aria-label="Clear collection filter">&times;</button></span>
                <?php endif; ?>
                <?php if ($minPriceParam !== null || $maxPriceParam !== null): ?>
                    <span class="store-active-badge">Price: ₹<?php echo (int) ($minPriceParam ?? 0); ?> – ₹<?php echo (int) ($maxPriceParam ?? 5000); ?> <button type="button" class="store-active-badge__remove" data-clear="price" aria-label="Clear price filter">&times;</button></span>
                <?php endif; ?>
                <button type="button" class="store-clear-all-btn" id="clear-all-filters">Clear all</button>
            </div>

            <p class="store-results-status" id="results-status" aria-live="polite">
                Showing <?php echo count($productGroups); ?> of <?php echo (int) $searchResult['total_items']; ?> products
            </p>

            <div class="store-product-grid" id="product-grid">
                <?php foreach ($productGroups as $product): ?>
                    <?php
                    $catalogProduct = catalogProduct($conn, 'products', (int) $product['id']);
                    $imageSource = catalogDisplayImagePath((string) $product['product_img']);
                    $displayPrice = $catalogProduct === null ? null : (float) $catalogProduct['price'];
                    $isSaved = in_array((int) $product['id'], $userWishlistIds, true);
                    ?>
                    <article class="store-product-card"
                        data-name="<?php echo storefrontEscape($product['name']); ?>"
                        data-price="<?php echo $displayPrice === null ? '' : storefrontEscape($displayPrice); ?>"
                        data-id="<?php echo storefrontEscape($product['legacy_id'] ?? $product['id']); ?>"
                        data-product-id="<?php echo (int) $product['id']; ?>"
                        data-table="<?php echo storefrontEscape($product['legacy_table'] ?? 'products'); ?>"
                        data-section="<?php echo storefrontEscape($product['home_section']); ?>">
                        <div class="store-product-card__image-wrap">
                            <img class="store-product-card__image" src="<?php echo storefrontEscape($imageSource); ?>" alt="<?php echo storefrontEscape($product['name']); ?>" loading="lazy">
                            <button class="store-save-button" type="button"
                                aria-label="<?php echo $isSaved ? 'Remove ' . storefrontEscape($product['name']) . ' from saved' : 'Save ' . storefrontEscape($product['name']); ?>"
                                aria-pressed="<?php echo $isSaved ? 'true' : 'false'; ?>"
                                data-product-id="<?php echo (int) $product['id']; ?>">
                                <i class="fa-<?php echo $isSaved ? 'solid' : 'regular'; ?> fa-heart" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="store-product-card__body">
                            <span class="store-product-card__tag"><i class="fa-solid fa-leaf" aria-hidden="true"></i> <?php echo $product['home_section'] === 'product_2' ? 'Sweeteners &amp; Ghee' : 'Pantry favourite'; ?></span>
                            <h3><?php echo storefrontEscape($product['name']); ?></h3>
                            <?php
                            $cardReviewStats = reviewSchemaAvailable($conn) ? getProductReviewsSummary($conn, (int) $product['id']) : ['avg_rating' => 5.0, 'total_reviews' => 0];
                            ?>
                            <div class="product-rating-badge" style="display:inline-flex; align-items:center; gap:5px; margin:2px 0 6px; font-size:12.5px; color:#b45309; font-weight:600;">
                                <span style="color:#f59e0b;"><i class="fa-solid fa-star"></i></span>
                                <span><?php echo number_format((float) $cardReviewStats['avg_rating'], 1); ?></span>
                                <span style="color:var(--store-muted, #71717a); font-weight:normal; font-size:11.5px;">(<?php echo (int) $cardReviewStats['total_reviews']; ?>)</span>
                            </div>
                            <div class="store-product-card__price">
                                <?php if ($catalogProduct !== null): ?>
                                    <strong>₹<?php echo storefrontEscape($catalogProduct['price']); ?></strong>
                                <?php else: ?>
                                    <strong>Currently unavailable</strong>
                                <?php endif; ?>
                                <?php if ($catalogProduct !== null && (float) $product['real_price'] > $displayPrice): ?>
                                    <del>₹<?php echo storefrontEscape($product['real_price']); ?></del>
                                <?php endif; ?>
                            </div>
                            <?php if ($catalogProduct !== null): ?>
                                <button class="store-button store-button--product add-to-cart"
                                    type="button"
                                    data-id="<?php echo storefrontEscape($product['id']); ?>"
                                    data-table="products"
                                    data-csrf-token="<?php echo storefrontEscape($csrfToken); ?>"
                                    data-product-img="<?php echo storefrontEscape($imageSource); ?>"
                                    data-product-name="<?php echo storefrontEscape($product['name']); ?>"
                                    data-product-price="<?php echo storefrontEscape($catalogProduct['price']); ?>"
                                    data-product-real-price="<?php echo storefrontEscape($product['real_price']); ?>">
                                    <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Add to cart
                                </button>
                            <?php else: ?>
                                <button class="store-button store-button--product" type="button" disabled aria-disabled="true">Unavailable</button>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="store-empty-state" id="empty-results" <?php echo !empty($productGroups) ? 'hidden' : ''; ?>>
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <h3>No matching products</h3>
                <p>Try adjusting your search, removing price filters, or switching collections.</p>
                <button type="button" class="store-button store-button--product" id="empty-reset-btn" style="margin-top: 14px;">Reset filters</button>
            </div>

            <?php if ($searchResult['total_pages'] > 1): ?>
                <nav class="store-pagination-container" id="product-pagination" aria-label="Product catalog pagination">
                    <div class="store-pagination">
                        <button type="button" class="store-pagination__btn store-pagination__prev" data-page="<?php echo $searchResult['current_page'] - 1; ?>" <?php echo !$searchResult['has_prev'] ? 'disabled aria-disabled="true"' : ''; ?>>
                            <i class="fa-solid fa-chevron-left" aria-hidden="true"></i> &nbsp; Prev
                        </button>
                        <?php for ($p = 1; $p <= $searchResult['total_pages']; $p++): ?>
                            <button type="button" class="store-pagination__btn<?php echo $p === $searchResult['current_page'] ? ' is-active' : ''; ?>" data-page="<?php echo $p; ?>" aria-current="<?php echo $p === $searchResult['current_page'] ? 'page' : 'false'; ?>">
                                <?php echo $p; ?>
                            </button>
                        <?php endfor; ?>
                        <button type="button" class="store-pagination__btn store-pagination__next" data-page="<?php echo $searchResult['current_page'] + 1; ?>" <?php echo !$searchResult['has_next'] ? 'disabled aria-disabled="true"' : ''; ?>>
                            Next &nbsp; <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="store-pagination-info" id="pagination-info">
                        Page <?php echo $searchResult['current_page']; ?> of <?php echo $searchResult['total_pages']; ?> (<?php echo $searchResult['total_items']; ?> total items)
                    </div>
                </nav>
            <?php else: ?>
                <nav class="store-pagination-container" id="product-pagination" aria-label="Product catalog pagination" hidden></nav>
            <?php endif; ?>
        </section>

        <section class="store-bottom-banner" aria-label="Store Invitation">
            <div class="store-bottom-banner__inner">
                <div class="store-bottom-banner__text">
                    <span class="store-bottom-banner__eyebrow"><i class="fa-solid fa-leaf" aria-hidden="true"></i> A Little Better, Every Day</span>
                    <h2 class="store-bottom-banner__title">Bring home the pure goodness of nature.</h2>
                    <p class="store-bottom-banner__sub">Hand-harvested, chemical-free pantry treasures delivered with traditional care directly to your doorstep.</p>
                </div>
                <div class="store-bottom-banner__action">
                    <a class="store-bottom-banner__btn" href="shopping.php">
                        <span>Discover Our Harvest</span>
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
        </section>
    </main>

    <footer class="store-footer" role="contentinfo">
        <div class="store-footer__inner">
            <div class="store-footer__top">
                <!-- Brand & Mission Column -->
                <div class="store-footer__col store-footer__col--brand">
                    <a class="store-footer__brand-link" href="Home.php" aria-label="Vaarsa Home">
                        <div class="store-footer__logo-seal">
                            <img src="img/vaarsa-logo.png?v=2" alt="Vaarsa — Roots of trust" class="store-footer__logo">
                        </div>
                    </a>
                    <span class="store-footer__brand-eyebrow">Pure Organic Heritage &bull; Est. 2026</span>
                    <p class="store-footer__tagline">
                        Rooted in traditional earth stewardship, harvested with reverence. Vaarsa delivers pure, certified organic nutrition directly from conscious Indian farms to your family table.
                    </p>
                    <div class="store-footer__social-group">
                        <span class="store-footer__social-label">Connect With Our Farm Sanctuary</span>
                        <div class="store-footer__socials" aria-label="Social media channels">
                            <a href="https://facebook.com/vaarsa.organic" target="_blank" rel="noopener noreferrer" class="store-social-btn store-social-btn--facebook" aria-label="Follow Vaarsa on Facebook" title="Follow on Facebook">
                                <i class="fa-brands fa-facebook-f" aria-hidden="true"></i>
                            </a>
                            <a href="https://instagram.com/vaarsa.organic" target="_blank" rel="noopener noreferrer" class="store-social-btn store-social-btn--instagram" aria-label="Follow Vaarsa on Instagram" title="Follow on Instagram">
                                <i class="fa-brands fa-instagram" aria-hidden="true"></i>
                            </a>
                            <a href="https://wa.me/919876543210" target="_blank" rel="noopener noreferrer" class="store-social-btn store-social-btn--whatsapp" aria-label="Chat with Vaarsa on WhatsApp" title="Live WhatsApp Concierge">
                                <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Pure Collections Column -->
                <div class="store-footer__col">
                    <h4 class="store-footer__heading">Organic Harvest</h4>
                    <ul class="store-footer__links">
                        <li><a href="Home.php">Home Sanctuary</a></li>
                        <li><a href="shopping.php">Full Organic Catalog</a></li>
                        <li><a href="shopping.php?section=product">Everyday Essentials</a></li>
                        <li><a href="shopping.php?section=product_2">Heritage Harvest</a></li>
                        <li><a href="cart.php">Shopping Cart &amp; Promos</a></li>
                    </ul>
                </div>

                <!-- Customer Care Column -->
                <div class="store-footer__col">
                    <h4 class="store-footer__heading">Customer Sanctuary</h4>
                    <ul class="store-footer__links">
                        <li><a href="customer_dashboard.php">Account Dashboard</a></li>
                        <li><a href="my_orders.php">Track Order History</a></li>
                        <li><a href="returns.php">Returns &amp; Replacements</a></li>
                        <li><a href="contact.php#faq">Frequently Asked Questions</a></li>
                        <li><a href="contact.php">Direct Concierge Support</a></li>
                    </ul>
                </div>

                <!-- Newsletter & Purity Trust Column -->
                <div class="store-footer__col store-footer__col--newsletter">
                    <h4 class="store-footer__heading">The Harvest Circle</h4>
                    <div class="store-footer__newsletter">
                        <p class="store-footer__newsletter-desc">
                            Subscribe for seasonal harvest bulletins, ancestral wellness recipes &amp; an instant <strong>10% welcome coupon</strong>.
                        </p>
                        <form class="store-footer__newsletter-form" onsubmit="event.preventDefault(); var btn=this.querySelector('button'); btn.innerHTML='✓ Joined!'; btn.style.background='#25d366'; alert('Welcome to the Vaarsa Harvest Circle! Your 10% welcome voucher code is: VAARSA10'); this.reset();">
                            <input type="email" id="newsletter-email" name="newsletter_email" placeholder="Your email address..." required aria-label="Email address for newsletter" autocomplete="email">
                            <button type="submit" aria-label="Subscribe to newsletter">
                                <span>Join</span>
                                <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                            </button>
                        </form>
                    </div>

                    <div class="store-footer__trust-cards">
                        <div class="store-footer__trust-card">
                            <div class="store-footer__trust-icon">
                                <i class="fa-solid fa-certificate" aria-hidden="true"></i>
                            </div>
                            <div class="store-footer__trust-text">
                                <strong>100% Certified Organic</strong>
                                <span>Laboratory purity tested, zero chemicals</span>
                            </div>
                        </div>
                        <div class="store-footer__trust-card">
                            <div class="store-footer__trust-icon">
                                <i class="fa-solid fa-shield-heart" aria-hidden="true"></i>
                            </div>
                            <div class="store-footer__trust-text">
                                <strong>Doorstep Verification</strong>
                                <span>Inspect before you pay with Cash on Delivery</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bottom Copyright & Trust Strip -->
            <div class="store-footer__bottom">
                <div class="store-footer__bottom-left">
                    <span class="store-footer__copyright">&copy; <?php echo date('Y'); ?> Vaarsa Organic Living. Roots of Trust. All rights reserved.</span>
                    <span class="store-footer__origin">Gujarat, India &bull; Traditional soil wisdom &amp; honest harvest</span>
                </div>
                <div class="store-footer__guarantee-tags">
                    <span><i class="fa-solid fa-truck-fast" aria-hidden="true"></i> Eco-Friendly Delivery</span>
                    <span class="store-footer__sep">&bull;</span>
                    <span><i class="fa-solid fa-seedling" aria-hidden="true"></i> 100% Chemical-Free</span>
                    <span class="store-footer__sep">&bull;</span>
                    <span><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i> Doorstep COD Safe</span>
                    <span class="store-footer__sep">&bull;</span>
                    <button type="button" class="vaarsa-replay-btn" data-replay-entry="home" title="Replay Home Entry Animation">
                        <i class="fa-solid fa-rotate-right" aria-hidden="true"></i>
                        <span>Replay Intro</span>
                    </button>
                </div>
            </div>
        </div>
    </footer>

    <div id="myModal" class="modal store-cart-modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle" aria-hidden="true">
        <div class="main-modal-container">
            <div class="modal-content">
                <button class="close" type="button" aria-label="Close dialog">&times;</button>
                <div class="modal-container d-flex">
                    <div class="modal-section">
                        <div class="img-part"><img id="modalImg" src="" alt="" width="100%" height="auto"></div>
                        <div class="modala-contant-part">
                            <header>
                                <h2 id="modalTitle"></h2>
                                <span class="d-block"><span id="modalPrice"></span> <del id="modalRealPrice"></del></span>
                            </header>
                            <main>
                                <label for="modalQuantity">Quantity</label>
                                <input type="number" id="modalQuantity" value="1" min="1" max="100" step="1">
                                <button id="modalAddToCart" class="btn" type="button">Add to cart</button>
                            </main>
                            <p class="store-modal-note"><i class="fa-solid <?php echo $isStoreCustomer ? 'fa-truck' : 'fa-circle-check'; ?>" aria-hidden="true"></i> <?php echo $isStoreCustomer ? 'Fresh picks, packed with care.' : 'No account needed to add this item. Sign in at checkout.'; ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="store-toast" id="store-toast" role="status" aria-live="polite"></div>

    <script src="js/storefront.js"></script>
    <script src="js/entry_animation.js?v=20261028.1"></script>
    <script src="js/modal.js?v=20261126.1"></script>
    <script src="js/slider.js?v=20261022.2"></script>
</body>
</html>
