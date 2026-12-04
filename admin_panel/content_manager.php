<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/site_content.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';

$csrfToken = sessionCsrfToken('admin_csrf_token');
$adminActor = is_string($_SESSION['admin_email'] ?? null) ? $_SESSION['admin_email'] : 'admin';
$successMessage = null;
$errorMessage = null;

$activeTab = trim((string) ($_GET['tab'] ?? 'home'));
if (!in_array($activeTab, ['home', 'about', 'contact'], true)) {
    $activeTab = 'home';
}

// Handle Save Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_content'])) {
    $submittedToken = $_POST['csrf_token'] ?? null;
    if (!isValidSessionCsrfToken($submittedToken, 'admin_csrf_token')) {
        $errorMessage = 'Your security session expired. Please refresh and try again.';
    } else {
        $tabSubmitted = trim((string) ($_POST['active_tab'] ?? 'home'));

        if ($tabSubmitted === 'home') {
            $announcementEnabled = isset($_POST['home_announcement_enabled']) ? '1' : '0';
            $items = [
                'home_announcement_enabled' => $announcementEnabled,
                'home_announcement_text' => trim((string) ($_POST['home_announcement_text'] ?? '')),
                'home_announcement_link' => trim((string) ($_POST['home_announcement_link'] ?? 'shopping.php')),
                'home_hero_eyebrow' => trim((string) ($_POST['home_hero_eyebrow'] ?? '')),
                'home_hero_heading' => trim((string) ($_POST['home_hero_heading'] ?? '')),
                'home_hero_subtitle' => trim((string) ($_POST['home_hero_subtitle'] ?? '')),
                'home_hero_note' => trim((string) ($_POST['home_hero_note'] ?? '')),
                'home_hero_button_text' => trim((string) ($_POST['home_hero_button_text'] ?? 'Explore the collection')),
                'home_products_eyebrow' => trim((string) ($_POST['home_products_eyebrow'] ?? '')),
                'home_products_heading' => trim((string) ($_POST['home_products_heading'] ?? '')),
                'home_products_subtitle' => trim((string) ($_POST['home_products_subtitle'] ?? '')),
            ];

            if (setSiteContentBatch($conn, $items)) {
                logAdminActivity($conn, $adminActor, 'site_content_updated', 'page_content', null, "Admin updated Home page banner and hero text");
                $successMessage = "Home page content and announcement settings updated successfully! Changes are live on the storefront.";
            } else {
                $errorMessage = "Failed to update Home page content. Please try again.";
            }
        } elseif ($tabSubmitted === 'about') {
            $items = [
                'about_hero_eyebrow' => trim((string) ($_POST['about_hero_eyebrow'] ?? '')),
                'about_hero_heading' => trim((string) ($_POST['about_hero_heading'] ?? '')),
                'about_hero_subtitle' => trim((string) ($_POST['about_hero_subtitle'] ?? '')),
                'about_range_eyebrow' => trim((string) ($_POST['about_range_eyebrow'] ?? '')),
                'about_range_heading' => trim((string) ($_POST['about_range_heading'] ?? '')),
                'about_range_subtitle' => trim((string) ($_POST['about_range_subtitle'] ?? '')),
            ];

            $batchOk = setSiteContentBatch($conn, $items);

            // Update story cards in about_1 table
            $story1H1 = trim((string) ($_POST['story1_h1'] ?? ''));
            $story1Title = trim((string) ($_POST['story1_title'] ?? ''));
            $story1Desc = trim((string) ($_POST['story1_desc'] ?? ''));

            $story2H1 = trim((string) ($_POST['story2_h1'] ?? ''));
            $story2Title = trim((string) ($_POST['story2_title'] ?? ''));
            $story2Desc = trim((string) ($_POST['story2_desc'] ?? ''));

            if ($story1H1 !== '') {
                $stmt1 = $conn->prepare("UPDATE about_1 SET h1 = ?, title = ?, description = ? WHERE id = 1");
                $stmt1->bind_param('sss', $story1H1, $story1Title, $story1Desc);
                $stmt1->execute();
                $stmt1->close();
            }

            if ($story2H1 !== '') {
                $stmt2 = $conn->prepare("UPDATE about_1 SET h1 = ?, title = ?, description = ? WHERE id = 2");
                $stmt2->bind_param('sss', $story2H1, $story2Title, $story2Desc);
                $stmt2->execute();
                $stmt2->close();
            }

            if ($batchOk) {
                logAdminActivity($conn, $adminActor, 'site_content_updated', 'page_content', null, "Admin updated About page story and copy");
                $successMessage = "About page story and content updated successfully! Changes are live on the storefront.";
            } else {
                $errorMessage = "Failed to update About page content.";
            }
        } elseif ($tabSubmitted === 'contact') {
            $email = trim((string) ($_POST['contact_email'] ?? ''));
            $phone = trim((string) ($_POST['contact_phone'] ?? ''));
            $address = trim((string) ($_POST['contact_address'] ?? ''));

            $items = [
                'contact_hero_badge' => trim((string) ($_POST['contact_hero_badge'] ?? '')),
                'contact_hero_heading' => trim((string) ($_POST['contact_hero_heading'] ?? '')),
                'contact_hero_subtitle' => trim((string) ($_POST['contact_hero_subtitle'] ?? '')),
                'contact_email' => $email,
                'contact_phone' => $phone,
                'contact_address' => $address,
                'contact_hours' => trim((string) ($_POST['contact_hours'] ?? '')),
                'contact_response_time' => trim((string) ($_POST['contact_response_time'] ?? '')),
            ];

            $batchOk = setSiteContentBatch($conn, $items);
            if ($email !== '' && $phone !== '') {
                syncContactLegacyTable($conn, $email, $phone, $address);
            }

            if ($batchOk) {
                logAdminActivity($conn, $adminActor, 'site_content_updated', 'page_content', null, "Admin updated Contact page details, phone and email");
                $successMessage = "Contact page information, phone number, and support email updated successfully!";
            } else {
                $errorMessage = "Failed to update Contact page details.";
            }
        }
    }
}

// Fetch current content values
$homeContent = getSiteContentSection($conn, 'home');
$aboutContent = getSiteContentSection($conn, 'about');
$contactContent = getSiteContentSection($conn, 'contact');

// Fetch stories from about_1
$aboutStories = [];
$resStories = $conn->query("SELECT id, h1, title, description FROM about_1 ORDER BY id ASC LIMIT 2");
if ($resStories) {
    while ($row = $resStories->fetch_assoc()) {
        $aboutStories[(int) $row['id']] = $row;
    }
    $resStories->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Website Content Management — Vaarsa Admin</title>
    <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/app.css?v=20261024.4">
    <link rel="stylesheet" href="../css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css?v=20261026.6">
</head>
<body class="admin-page">
    <header class="admin-toolbar" role="banner">
        <a class="admin-brand" href="dashboard.php" aria-label="Vaarsa Admin Dashboard">
            <img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa">
            <span>ADMIN DESK</span>
        </a>
        <nav aria-label="Admin Navigation">
            <a href="dashboard.php"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>
            <a href="view_orders.php"><i class="fa-solid fa-receipt"></i> Orders</a>
            <a href="inventory_ledger.php"><i class="fa-solid fa-boxes-stacked"></i> Stock</a>
            <a href="view_users.php"><i class="fa-solid fa-users"></i> Users</a>
            <a href="content_manager.php" aria-current="page"><i class="fa-solid fa-pen-to-square"></i> Edit Pages</a>

            <div class="admin-nav-dropdown">
                <button type="button" class="admin-nav-dropdown-trigger" aria-haspopup="true">
                    <i class="fa-solid fa-sliders"></i> Operations <i class="fa-solid fa-chevron-down" style="font-size:10px; margin-left:2px;"></i>
                </button>
                <div class="admin-nav-dropdown-menu">
                         <a href="reports.php"><i class="fa-solid fa-chart-line"></i> Sales &amp; Profit</a>
                         <a href="coupons.php"><i class="fa-solid fa-ticket"></i> Coupons &amp; Discounts</a>
                         <a href="reviews.php"><i class="fa-solid fa-star"></i> Customer Reviews</a>
                         <a href="system_health.php"><i class="fa-solid fa-server"></i> System Health &amp; Backup</a>
                         <a href="admin_users.php"><i class="fa-solid fa-user-shield"></i> Admin Staff &amp; Roles</a>
                         <a href="email_monitor.php"><i class="fa-solid fa-envelope-open-text"></i> Email Monitor</a>
                         <a href="catalog_links.php"><i class="fa-solid fa-tags"></i> Shop Links</a>
                         <a href="view_contact_messages.php"><i class="fa-solid fa-envelope"></i> Inquiries</a>
                         <a href="audit_logs.php"><i class="fa-solid fa-clock-rotate-left"></i> Audit Logs</a>
                    </div>
            </div>

            <a href="../Home.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Store</a>
            <a href="logout.php" class="admin-logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> Sign out</a>
        </nav>
    </header>

    <main class="admin-content" role="main">
        <div class="admin-page-heading">
            <div>
                <span class="admin-kicker"><i class="fa-solid fa-feather-pointed"></i> Storefront Content CMS</span>
                <h1>Website Content &amp; Page Editor</h1>
                <p>Directly customize copy, announcements, titles, and contact information for user-facing pages.</p>
            </div>
            <div>
                <?php
                $previewUrl = '../Home.php';
                if ($activeTab === 'about') $previewUrl = '../about.php';
                if ($activeTab === 'contact') $previewUrl = '../contact.php';
                ?>
                <a href="<?= $previewUrl ?>" target="_blank" rel="noopener" class="button" style="background:#f7f5ed; color:var(--adm-primary); border:1px solid var(--adm-line);">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i> View Live <?= ucfirst($activeTab) ?> Page
                </a>
            </div>
        </div>

        <?php if ($successMessage): ?>
            <p role="status" class="admin-notice"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <?php if ($errorMessage): ?>
            <p role="alert" class="error"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <!-- CMS Tab Navigation -->
        <nav class="admin-cms-tabs" aria-label="Content Sections">
            <a href="content_manager.php?tab=home" id="tab-home" class="admin-cms-tab <?= $activeTab === 'home' ? 'is-active' : '' ?>">
                <i class="fa-solid fa-house"></i> Home Page &amp; Announcement
            </a>
            <a href="content_manager.php?tab=about" id="tab-about" class="admin-cms-tab <?= $activeTab === 'about' ? 'is-active' : '' ?>">
                <i class="fa-solid fa-seedling"></i> About &amp; Brand Story
            </a>
            <a href="content_manager.php?tab=contact" id="tab-contact" class="admin-cms-tab <?= $activeTab === 'contact' ? 'is-active' : '' ?>">
                <i class="fa-solid fa-address-book"></i> Contact &amp; Support Info
            </a>
        </nav>

        <?php if ($activeTab === 'home'): ?>
            <!-- ── Home Page Editor ──────────────────────────────────── -->
            <form method="POST" action="content_manager.php?tab=home">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="active_tab" value="home">

                <!-- Announcement Ticker -->
                <div class="admin-cms-card">
                    <div class="admin-cms-card-header">
                        <h2><i class="fa-solid fa-bullhorn"></i> Top Announcement Banner</h2>
                        <p>A prominent promotional ticker banner displayed at the very top of the storefront.</p>
                    </div>

                    <div class="admin-field-group">
                        <div class="admin-switch-wrap" style="margin-bottom:16px;">
                            <label class="admin-switch" for="ann-enable">
                                <input type="checkbox" id="ann-enable" name="home_announcement_enabled" value="1" <?= ($homeContent['home_announcement_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                                <span class="admin-slider"></span>
                            </label>
                            <label for="ann-enable" style="margin:0; cursor:pointer;">
                                <strong>Enable Announcement Bar on Storefront</strong>
                            </label>
                        </div>
                    </div>

                    <div class="admin-field-group">
                        <label for="ann-text">Announcement Message</label>
                        <input type="text" id="ann-text" name="home_announcement_text" value="<?= htmlspecialchars($homeContent['home_announcement_text'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. Free shipping on orders over ₹499 · Use code VAARSA" required>
                    </div>

                    <div class="admin-field-group">
                        <label for="ann-link">Link Target URL <span class="label-hint">e.g. shopping.php or about.php</span></label>
                        <input type="text" id="ann-link" name="home_announcement_link" value="<?= htmlspecialchars($homeContent['home_announcement_link'] ?? 'shopping.php', ENT_QUOTES, 'UTF-8') ?>" placeholder="shopping.php">
                    </div>
                </div>

                <!-- Hero Section -->
                <div class="admin-cms-card">
                    <div class="admin-cms-card-header">
                        <h2><i class="fa-solid fa-image"></i> Home Hero Banner Copy</h2>
                        <p>The primary welcoming headline and introduction displayed on the homepage slideshow.</p>
                    </div>

                    <div class="admin-field-group">
                        <label for="hero-eyebrow">Eyebrow Kicker</label>
                        <input type="text" id="hero-eyebrow" name="home_hero_eyebrow" value="<?= htmlspecialchars($homeContent['home_hero_eyebrow'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-field-group">
                        <label for="hero-heading">Main Headline <span class="label-hint">Line breaks will render as title breaks</span></label>
                        <textarea id="hero-heading" name="home_hero_heading" rows="2" required><?= htmlspecialchars($homeContent['home_hero_heading'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div class="admin-field-group">
                        <label for="hero-sub">Subtitle Description</label>
                        <textarea id="hero-sub" name="home_hero_subtitle" rows="3" required><?= htmlspecialchars($homeContent['home_hero_subtitle'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div class="admin-field-group">
                        <label for="hero-note">Bottom Motto / Slogan</label>
                        <input type="text" id="hero-note" name="home_hero_note" value="<?= htmlspecialchars($homeContent['home_hero_note'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-field-group">
                        <label for="hero-btn">Button Text</label>
                        <input type="text" id="hero-btn" name="home_hero_button_text" value="<?= htmlspecialchars($homeContent['home_hero_button_text'] ?? 'Explore the collection', ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                </div>

                <!-- Products Catalog Section Heading -->
                <div class="admin-cms-card">
                    <div class="admin-cms-card-header">
                        <h2><i class="fa-solid fa-basket-shopping"></i> Product Section Introduction</h2>
                        <p>The introductory header displayed above the catalog products grid on the home page.</p>
                    </div>

                    <div class="admin-field-group">
                        <label for="prod-eyebrow">Section Eyebrow</label>
                        <input type="text" id="prod-eyebrow" name="home_products_eyebrow" value="<?= htmlspecialchars($homeContent['home_products_eyebrow'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="admin-field-group">
                        <label for="prod-heading">Section Title</label>
                        <input type="text" id="prod-heading" name="home_products_heading" value="<?= htmlspecialchars($homeContent['home_products_heading'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-field-group">
                        <label for="prod-sub">Section Description</label>
                        <textarea id="prod-sub" name="home_products_subtitle" rows="2"><?= htmlspecialchars($homeContent['home_products_subtitle'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                </div>

                <div style="margin-top:20px; display:flex; gap:12px;">
                    <button type="submit" name="save_content" class="button" style="padding:12px 28px; font-size:15px; font-family:inherit; cursor:pointer;">
                        <i class="fa-solid fa-floppy-disk"></i> Save Home Page Content
                    </button>
                </div>
            </form>

        <?php elseif ($activeTab === 'about'): ?>
            <!-- ── About Page Editor ─────────────────────────────────── -->
            <form method="POST" action="content_manager.php?tab=about">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="active_tab" value="about">

                <!-- Hero Section -->
                <div class="admin-cms-card">
                    <div class="admin-cms-card-header">
                        <h2><i class="fa-solid fa-seedling"></i> About Hero &amp; Brand Philosophy</h2>
                        <p>The opening statement visitors see on the Our Story page.</p>
                    </div>

                    <div class="admin-field-group">
                        <label for="about-eyebrow">Eyebrow</label>
                        <input type="text" id="about-eyebrow" name="about_hero_eyebrow" value="<?= htmlspecialchars($aboutContent['about_hero_eyebrow'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-field-group">
                        <label for="about-heading">Hero Headline</label>
                        <input type="text" id="about-heading" name="about_hero_heading" value="<?= htmlspecialchars($aboutContent['about_hero_heading'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-field-group">
                        <label for="about-sub">Hero Subtitle</label>
                        <textarea id="about-sub" name="about_hero_subtitle" rows="3" required><?= htmlspecialchars($aboutContent['about_hero_subtitle'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                </div>

                <!-- Story 1 -->
                <?php $s1 = $aboutStories[1] ?? ['h1' => '', 'title' => '', 'description' => '']; ?>
                <div class="admin-cms-card">
                    <div class="admin-cms-card-header">
                        <h2><i class="fa-solid fa-book-open"></i> Story Section 01</h2>
                        <p>The first narrative pillar describing your heritage and origins.</p>
                    </div>

                    <div class="admin-field-group">
                        <label for="s1-h1">Story 1 Headline</label>
                        <input type="text" id="s1-h1" name="story1_h1" value="<?= htmlspecialchars($s1['h1'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-field-group">
                        <label for="s1-title">Story 1 Subheading / Lead</label>
                        <input type="text" id="s1-title" name="story1_title" value="<?= htmlspecialchars($s1['title'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="admin-field-group">
                        <label for="s1-desc">Story 1 Full Paragraph</label>
                        <textarea id="s1-desc" name="story1_desc" rows="5"><?= htmlspecialchars($s1['description'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                </div>

                <!-- Story 2 -->
                <?php $s2 = $aboutStories[2] ?? ['h1' => '', 'title' => '', 'description' => '']; ?>
                <div class="admin-cms-card">
                    <div class="admin-cms-card-header">
                        <h2><i class="fa-solid fa-leaf"></i> Story Section 02</h2>
                        <p>The second narrative pillar describing natural farming and pure organic standards.</p>
                    </div>

                    <div class="admin-field-group">
                        <label for="s2-h1">Story 2 Headline</label>
                        <input type="text" id="s2-h1" name="story2_h1" value="<?= htmlspecialchars($s2['h1'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-field-group">
                        <label for="s2-title">Story 2 Subheading / Lead</label>
                        <input type="text" id="s2-title" name="story2_title" value="<?= htmlspecialchars($s2['title'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="admin-field-group">
                        <label for="s2-desc">Story 2 Full Paragraph</label>
                        <textarea id="s2-desc" name="story2_desc" rows="5"><?= htmlspecialchars($s2['description'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                </div>

                <div style="margin-top:20px; display:flex; gap:12px;">
                    <button type="submit" name="save_content" class="button" style="padding:12px 28px; font-size:15px; font-family:inherit; cursor:pointer;">
                        <i class="fa-solid fa-floppy-disk"></i> Save About Page Content
                    </button>
                </div>
            </form>

        <?php elseif ($activeTab === 'contact'): ?>
            <!-- ── Contact Page Editor ───────────────────────────────── -->
            <form method="POST" action="content_manager.php?tab=contact">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="active_tab" value="contact">

                <div class="admin-cms-card">
                    <div class="admin-cms-card-header">
                        <h2><i class="fa-solid fa-headset"></i> Contact Hero Header</h2>
                        <p>The greeting and badge displayed at the top of the Contact Us page.</p>
                    </div>

                    <div class="admin-field-group">
                        <label for="c-badge">Hero Badge</label>
                        <input type="text" id="c-badge" name="contact_hero_badge" value="<?= htmlspecialchars($contactContent['contact_hero_badge'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-field-group">
                        <label for="c-heading">Hero Headline</label>
                        <input type="text" id="c-heading" name="contact_hero_heading" value="<?= htmlspecialchars($contactContent['contact_hero_heading'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-field-group">
                        <label for="c-sub">Hero Subtitle</label>
                        <textarea id="c-sub" name="contact_hero_subtitle" rows="3" required><?= htmlspecialchars($contactContent['contact_hero_subtitle'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                </div>

                <div class="admin-cms-card">
                    <div class="admin-cms-card-header">
                        <h2><i class="fa-solid fa-address-card"></i> Official Customer Support Details</h2>
                        <p>These details are displayed on the Contact page and embedded in order receipts.</p>
                    </div>

                    <div class="admin-field-group">
                        <label for="c-email">Customer Support Email</label>
                        <input type="email" id="c-email" name="contact_email" value="<?= htmlspecialchars($contactContent['contact_email'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-field-group">
                        <label for="c-phone">Direct Call &amp; WhatsApp Mobile</label>
                        <input type="text" id="c-phone" name="contact_phone" value="<?= htmlspecialchars($contactContent['contact_phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-field-group">
                        <label for="c-addr">Physical Store / Office Address</label>
                        <textarea id="c-addr" name="contact_address" rows="3" required><?= htmlspecialchars($contactContent['contact_address'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div class="admin-field-group">
                        <label for="c-hours">Business Working Hours</label>
                        <input type="text" id="c-hours" name="contact_hours" value="<?= htmlspecialchars($contactContent['contact_hours'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="admin-field-group">
                        <label for="c-resp">Response Time Guarantee</label>
                        <input type="text" id="c-resp" name="contact_response_time" value="<?= htmlspecialchars($contactContent['contact_response_time'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </div>

                <div style="margin-top:20px; display:flex; gap:12px;">
                    <button type="submit" name="save_content" class="button" style="padding:12px 28px; font-size:15px; font-family:inherit; cursor:pointer;">
                        <i class="fa-solid fa-floppy-disk"></i> Save Contact Page Content
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </main>
</body>
</html>
