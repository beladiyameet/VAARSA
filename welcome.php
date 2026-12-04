<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/app/site_content.php';

$pageTitle = 'Welcome to Vaarsa — Roots of Trust';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="Welcome to Vaarsa — Certified organic harvest, traditional earth stewardship, and doorstep purity for your everyday pantry.">
    <!-- Website Favicon & Tab Logo -->
    <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="shortcut icon" href="img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="apple-touch-icon" href="img/vaarsa-logo.png?v=2">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/welcome.css?v=20261026.2">
    <link rel="stylesheet" href="css/entry_animation.css?v=20261028.1">
</head>
<body class="welcome-body" data-entry-key="welcome">
<?php
$entryPageKey = 'welcome';
$entryQuote = 'Welcome to the sanctuary of generational purity and sacred doorstep trust.';
require __DIR__ . '/app/views/entry_overlay.php';
?>
    <!-- Top Heritage Bar -->
    <header class="welcome-header">
        <div class="welcome-header__inner">
            <a href="Home.php" class="welcome-header__brand" aria-label="Vaarsa Home">
                <img src="img/vaarsa-logo.png?v=2" alt="Vaarsa — Roots of trust" class="welcome-header__logo">
            </a>
            <nav class="welcome-header__nav" aria-label="Welcome Navigation">
                <a href="Home.php" class="welcome-nav-link"><i class="fa-solid fa-store" aria-hidden="true"></i> Storefront</a>
                <a href="about.php" class="welcome-nav-link"><i class="fa-solid fa-leaf" aria-hidden="true"></i> Our Roots</a>
                <a href="contact.php" class="welcome-nav-link"><i class="fa-solid fa-headset" aria-hidden="true"></i> Concierge</a>
                <a href="Home.php" class="welcome-btn welcome-btn--header">
                    <span>Enter Shop</span>
                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </a>
            </nav>
        </div>
    </header>

    <main class="welcome-main">
        <!-- Hero Section -->
        <section class="welcome-hero">
            <div class="welcome-hero__container">
                <div class="welcome-badge">
                    <i class="fa-solid fa-seedling" aria-hidden="true"></i>
                    <span>Sacred Earth Stewardship &bull; Est. 2026</span>
                </div>
                <h1 class="welcome-hero__title">
                    Where Pure Tradition Meets <br>
                    <span class="welcome-hero__title--highlight">Wholesome Living.</span>
                </h1>
                <p class="welcome-hero__subtitle">
                    Cultivating authentic wellbeing through certified organic harvests, generational Indian soil wisdom, and uncompromising doorstep trust for your everyday pantry.
                </p>

                <div class="welcome-hero__actions">
                    <a href="Home.php" class="welcome-btn welcome-btn--primary">
                        <span>Discover Our Harvest</span>
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </a>
                    <a href="about.php" class="welcome-btn welcome-btn--outline">
                        <i class="fa-solid fa-book-open" aria-hidden="true"></i>
                        <span>Read Our Story</span>
                    </a>
                </div>
            </div>
        </section>

        <!-- Traditional Farm Panoramic Artwork Feature -->
        <section class="welcome-artwork-section" aria-label="Traditional Indian Farm Heritage">
            <div class="welcome-artwork-card">
                <div class="welcome-artwork-wrapper">
                    <img src="img/Website welcome img .png" alt="Traditional Indian organic farming with bullock cart, wheat harvesting, and mountain horizon" class="welcome-artwork-img" loading="eager">
                </div>
                <div class="welcome-artwork-strip">
                    <div class="welcome-artwork-pill">
                        <i class="fa-solid fa-wheat-awn" aria-hidden="true"></i>
                        <span>Traditional Crop Harvest</span>
                    </div>
                    <div class="welcome-artwork-pill">
                        <i class="fa-solid fa-sun" aria-hidden="true"></i>
                        <span>Zero Chemical Sprays</span>
                    </div>
                    <div class="welcome-artwork-pill">
                        <i class="fa-solid fa-cow" aria-hidden="true"></i>
                        <span>Cruelty-Free Farming</span>
                    </div>
                    <div class="welcome-artwork-pill">
                        <i class="fa-solid fa-truck-fast" aria-hidden="true"></i>
                        <span>Eco-Friendly Delivery</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Three Purity Pillars -->
        <section class="welcome-pillars" aria-label="Core Brand Pillars">
            <div class="welcome-pillars__grid">
                <article class="welcome-pillar-card">
                    <div class="welcome-pillar-card__icon">
                        <i class="fa-solid fa-certificate" aria-hidden="true"></i>
                    </div>
                    <h2>100% Certified Organic</h2>
                    <p>
                        Every grain, nut, and spice is laboratory-tested for purity. Zero synthetic pesticides, chemical fertilizers, or artificial preservatives ever touch our pantry.
                    </p>
                </article>

                <article class="welcome-pillar-card">
                    <div class="welcome-pillar-card__icon">
                        <i class="fa-solid fa-hand-holding-heart" aria-hidden="true"></i>
                    </div>
                    <h2>Generational Stewardship</h2>
                    <p>
                        Partnering directly with local farmers in Gujarat and across India. We champion traditional heritage methods that replenish our mother earth for generations to come.
                    </p>
                </article>

                <article class="welcome-pillar-card">
                    <div class="welcome-pillar-card__icon">
                        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                    </div>
                    <h2>Doorstep Trust Verified</h2>
                    <p>
                        Experience true peace of mind with Cash on Delivery safe inspection, dedicated WhatsApp support, and tamper-evident eco-friendly packaging.
                    </p>
                </article>
            </div>
        </section>

        <!-- Final Invitation Banner -->
        <section class="welcome-invitation" aria-label="Join The Sanctuary">
            <div class="welcome-invitation__inner">
                <span class="welcome-invitation__eyebrow">Your Table Deserves Pure Truth</span>
                <h2>Bring home the timeless goodness of organic living.</h2>
                <p>Explore our cold-pressed oils, premium almonds, heritage flours, and pure pantry treasures.</p>
                <a href="Home.php" class="welcome-btn welcome-btn--cta">
                    <span>Enter The Vaarsa Shop</span>
                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </a>
            </div>
        </section>
    </main>

    <!-- Heritage Footer -->
    <footer class="welcome-footer">
        <div class="welcome-footer__inner">
            <div class="welcome-footer__left">
                <span>&copy; <?= date('Y') ?> Vaarsa Organic Living &bull; Roots of Trust.</span>
                <span class="welcome-footer__sub">Gujarat, India &bull; Traditional Earth Stewardship</span>
            </div>
            <div class="welcome-footer__right">
                <a href="Home.php">Storefront</a>
                <span>&bull;</span>
                <a href="shopping.php">Products</a>
                <span>&bull;</span>
                <a href="about.php">Our Roots</a>
                <span>&bull;</span>
                <a href="contact.php">Support</a>
                <span>&bull;</span>
                <a href="login.php">Sign In</a>
                <span>&bull;</span>
                <button type="button" class="vaarsa-replay-btn" data-replay-entry="welcome" title="Replay Welcome Entry Animation">
                    <i class="fa-solid fa-rotate-right" aria-hidden="true"></i>
                    <span>Replay Intro</span>
                </button>
            </div>
        </div>
    </footer>
    <script src="js/entry_animation.js?v=20261028.1"></script>
</body>
</html>
