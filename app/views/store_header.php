<?php
require_once __DIR__ . '/../store_notifications.php';
require_once __DIR__ . '/../site_content.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    $conn = isset($db) && ($db instanceof mysqli) ? $db : getDatabaseConnection();
}

$storeHeaderActive = isset($storeHeaderActive) && is_string($storeHeaderActive)
    ? $storeHeaderActive
    : '';
$customerSessionId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$isStoreCustomer = $customerSessionId !== false && $customerSessionId !== null && $customerSessionId > 0;
if ($isStoreCustomer && !is_int($_SESSION['user_id'])) {
    $_SESSION['user_id'] = (int) $customerSessionId;
}
$showOrderNotifications = $isStoreCustomer && storeNotificationSchemaAvailable($conn);
$notificationCsrfToken = $showOrderNotifications ? sessionCsrfToken() : '';
$storeReturnPages = [
    'home' => 'Home.php',
    'shop' => 'shopping.php',
    'about' => 'about.php',
    'contact' => 'contact.php',
    'cart' => 'cart.php',
    'returns' => 'returns.php',
];
$storeReturnTo = $storeReturnPages[$storeHeaderActive] ?? 'Home.php';
$isCurrent = static function (string $page) use ($storeHeaderActive): string {
    return $storeHeaderActive === $page ? ' class="is-active" aria-current="page"' : '';
};

$announcementEnabled = getSiteContent($conn, 'home_announcement_enabled', '1') === '1';
$announcementText = getSiteContent($conn, 'home_announcement_text', 'Pure & Certified Organic Harvest · Fresh seasonal arrivals now available · Free eco-friendly delivery');
$announcementLink = getSiteContent($conn, 'home_announcement_link', 'shopping.php');
?>
<?php if ($announcementEnabled && trim($announcementText) !== ''): ?>
    <aside class="store-announcement-bar" role="complementary" aria-label="Store Announcement">
        <div class="store-announcement-bar__inner">
            <span class="store-announcement-bar__badge"><i class="fa-solid fa-leaf"></i> Vaarsa Fresh</span>
            <?php
            $cleanAnnouncement = str_replace(
                ['┬À', '??', '·', '•'],
                '<span class="store-announcement-sep" aria-hidden="true">&bull;</span>',
                htmlspecialchars($announcementText, ENT_QUOTES, 'UTF-8')
            );
            ?>
            <span class="store-announcement-bar__text"><?= $cleanAnnouncement ?></span>
            <?php if (trim($announcementLink) !== ''): ?>
                <a href="<?= htmlspecialchars($announcementLink, ENT_QUOTES, 'UTF-8') ?>" class="store-announcement-bar__link">Shop Now &rarr;</a>
            <?php endif; ?>
        </div>
    </aside>
<?php endif; ?>
<header class="store-header">
    <div class="store-header__inner">
        <a class="store-brand" href="Home.php" aria-label="Vaarsa home">
            <img src="img/vaarsa-logo.png?v=2" alt="Vaarsa — Roots of trust">
            <span class="store-brand__name">VAARSA <small>Roots of trust</small></span>
        </a>
        <div class="store-header__tools">
            <?php if ($showOrderNotifications): ?>
                <div class="store-notification-control"
                    data-notification-control
                    data-endpoint="notifications.php?role=customer"
                    data-csrf-token="<?php echo htmlspecialchars($notificationCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <button class="store-notification__toggle"
                        type="button"
                        data-notification-toggle
                        aria-expanded="false"
                        aria-controls="store-notification-panel"
                        aria-label="Notifications">
                        <i class="fa-regular fa-bell" aria-hidden="true"></i>
                        <span class="store-notification__label">Notifications</span>
                        <span class="store-notification__badge" data-notification-badge hidden></span>
                    </button>
                    <section class="store-notification__panel"
                        id="store-notification-panel"
                        data-notification-panel
                        aria-label="Recent order updates"
                        hidden>
                        <header class="store-notification__header">
                            <div>
                                <span class="store-notification__eyebrow">YOUR VAARSA UPDATES</span>
                                <h2>Notifications</h2>
                            </div>
                            <button class="store-notification__close"
                                type="button"
                                data-notification-close
                                aria-label="Close notifications">×</button>
                        </header>
                        <div class="store-notification__list"
                            data-notification-list
                            aria-live="polite"
                            aria-busy="true">
                            <p class="store-notification__empty">Loading your updates…</p>
                        </div>
                        <p class="store-notification__error" data-notification-error role="status" hidden></p>
                        <footer class="store-notification__footer">
                            <button type="button" data-notification-read-all disabled>Mark all read</button>
                            <button type="button" class="store-notification__clear-all" data-notification-clear-all aria-label="Clear all notifications" title="Clear all notifications">
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M4 7h16M9 7V4h6v3m3 0-.8 13H6.8L6 7m4 3v6m4-6v6"></path>
                                </svg>
                                <span class="store-visually-hidden">Clear all notifications</span>
                            </button>
                            <a href="my_orders.php">View orders</a>
                        </footer>
                    </section>
                </div>
            <?php endif; ?>
            <button class="store-menu-toggle" type="button" aria-expanded="false" aria-controls="store-navigation" aria-label="Open navigation">
                <i class="fa-solid fa-bars" aria-hidden="true"></i>
            </button>
        </div>
        <nav class="store-nav" id="store-navigation" aria-label="Main navigation">
            <a<?= $isCurrent('home') ?> href="Home.php" aria-label="Home"><i class="fa-solid fa-house" aria-hidden="true"></i><span class="store-nav__label">Home</span></a>
            <a<?= $isCurrent('shop') ?> href="shopping.php" aria-label="Shop"><i class="fa-solid fa-store" aria-hidden="true"></i><span class="store-nav__label">Shop</span></a>
            <a<?= $isCurrent('about') ?> href="about.php" aria-label="Our story"><i class="fa-solid fa-seedling" aria-hidden="true"></i><span class="store-nav__label">Our story</span></a>
            <a<?= $isCurrent('contact') ?> href="contact.php" aria-label="Contact"><i class="fa-regular fa-envelope" aria-hidden="true"></i><span class="store-nav__label">Contact</span></a>
            <a class="store-nav__cart<?= $storeHeaderActive === 'cart' ? ' is-active' : '' ?>" href="cart.php" aria-label="Cart"<?= $storeHeaderActive === 'cart' ? ' aria-current="page"' : '' ?>><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i><span class="store-nav__label">Cart</span><span class="store-nav__count" id="cart-count"><?php echo getCartCount(); ?></span></a>
            <?php if ($isStoreCustomer): ?>
                <a<?= $isCurrent('dashboard') ?> href="customer_dashboard.php" aria-label="Dashboard"><i class="fa-solid fa-gauge-high" aria-hidden="true"></i><span class="store-nav__label">Dashboard</span></a>
                <span class="store-nav__divider" aria-hidden="true"></span>
                <a href="logout.php?switch=1" aria-label="Switch account"><i class="fa-solid fa-arrow-right-arrow-left" aria-hidden="true"></i><span class="store-nav__label">Switch account</span></a>
                <a href="logout.php" aria-label="Log out"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i><span class="store-nav__label">Log out</span></a>
            <?php else: ?>
                <span class="store-nav__divider" aria-hidden="true"></span>
                <a<?= $isCurrent('login') ?> href="login.php?return_to=<?php echo rawurlencode($storeReturnTo); ?>" aria-label="Sign in"><i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i><span class="store-nav__label">Sign in</span></a>
                <a<?= $isCurrent('register') ?> href="register.php?return_to=<?php echo rawurlencode($storeReturnTo); ?>" aria-label="Create account"><i class="fa-solid fa-user-plus" aria-hidden="true"></i><span class="store-nav__label">Create account</span></a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<div class="store-nav-backdrop" id="store-nav-backdrop" aria-hidden="true"></div>
<div id="vaarsa-toast" class="vaarsa-toast" role="status" aria-live="polite" aria-atomic="true">
    <div class="vaarsa-toast__icon" id="vaarsa-toast-icon">
        <i class="fa-solid fa-circle-check"></i>
    </div>
    <div class="vaarsa-toast__body">
        <span class="vaarsa-toast__message" id="vaarsa-toast-msg"></span>
        <a href="cart.php" class="vaarsa-toast__link" id="vaarsa-toast-link">View Basket &rarr;</a>
    </div>
    <button type="button" class="vaarsa-toast__close" id="vaarsa-toast-close" aria-label="Dismiss">&times;</button>
</div>
<script src="js/store-navigation.js?v=20261028.2" defer></script>
<?php if ($showOrderNotifications): ?>
    <script src="js/order-notifications.js?v=20261024.1" defer></script>
<?php endif; ?>
<?php require __DIR__ . '/whatsapp_widget.php'; ?>

