<?php
include 'config.php';
require_once __DIR__ . '/app/site_content.php';

$sql = "SELECT * FROM about_1";
$result = $conn->query($sql);
$sql2 = "SELECT * FROM about_left";
$result2 = $conn->query($sql2);
$sql3 = "SELECT * FROM about_right";
$result3 = $conn->query($sql3);

// Dynamic site content from Admin CMS
$aboutHeroEyebrow = getSiteContent($conn, 'about_hero_eyebrow', 'Vaarsa · Roots of trust');
$aboutHeroTitle = getSiteContent($conn, 'about_hero_heading', 'Goodness that begins at the roots.');
$aboutHeroSubtitle = getSiteContent($conn, 'about_hero_subtitle', 'Thoughtfully sourced organic essentials, with care in every choice and goodness for your everyday table.');

$aboutRangeEyebrow = getSiteContent($conn, 'about_range_eyebrow', 'Selected with care');
$aboutRangeHeading = getSiteContent($conn, 'about_range_heading', 'A thoughtful range for everyday living.');
$aboutRangeSubtitle = getSiteContent($conn, 'about_range_subtitle', 'Explore the wholesome essentials Vaarsa brings together for your home.');
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta http-equiv="X-UA-Compatible" content="IE=edge" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Our story | Vaarsa</title>
  <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
  <link rel="stylesheet" href="css/all.min.css" />
  <link rel="stylesheet" href="css/comman.css?v=20261021.6">
  <link rel="stylesheet" href="css/app.css?v=20261016.4">
  <link rel="stylesheet" href="css/about.css?v=20261016" />
  <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
</head>

<body class="about-page">
  <?php
  $storeHeaderActive = 'about';
  require __DIR__ . '/app/views/store_header.php';
  ?>

  <main>
    <section class="about-hero">
      <div class="about-hero__inner">
        <p class="about-eyebrow"><?= htmlspecialchars($aboutHeroEyebrow, ENT_QUOTES, 'UTF-8') ?></p>
        <h1><?= nl2br(htmlspecialchars($aboutHeroTitle, ENT_QUOTES, 'UTF-8')) ?></h1>
        <p><?= htmlspecialchars($aboutHeroSubtitle, ENT_QUOTES, 'UTF-8') ?></p>
      </div>
    </section>

    <section class="about-stories" aria-label="Our story">
      <?php
      if ($result->num_rows > 0) {
        $storyIndex = 0;
        while ($row = $result->fetch_assoc()) {
          $storyIndex++;
          $heading = str_ireplace(['Prakrushi', 'Prakrishi'], 'Vaarsa', $row['h1']);
          $title = str_ireplace(['Prakrushi', 'Prakrishi'], 'Vaarsa', $row['title'] ?? '');
          $description = str_ireplace(['Prakrushi', 'Prakrishi'], 'Vaarsa', $row['description'] ?? '');
          echo '<article class="about-story-card">';
          echo '<span class="about-story-card__number">' . sprintf('%02d', $storyIndex) . '</span>';
          echo '<div class="about-story-card__content">';
          echo '<h2>' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</h2>';
          if ($title !== '') {
            echo '<p class="about-story-card__lead">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</p>';
          }
          if ($description !== '') {
            echo '<p>' . htmlspecialchars($description, ENT_QUOTES, 'UTF-8') . '</p>';
          }
          echo '</div></article>';
        }
      } else {
        echo '<p class="about-empty">Our story is being prepared. Please visit again soon.</p>';
      }
      ?>
    </section>

    <section class="about-range" aria-labelledby="about-range-heading">
      <div class="about-range__intro">
        <p class="about-eyebrow"><?= htmlspecialchars($aboutRangeEyebrow, ENT_QUOTES, 'UTF-8') ?></p>
        <h2 id="about-range-heading"><?= htmlspecialchars($aboutRangeHeading, ENT_QUOTES, 'UTF-8') ?></h2>
        <p><?= htmlspecialchars($aboutRangeSubtitle, ENT_QUOTES, 'UTF-8') ?></p>
      </div>
      <div class="about-range__content">
        <div class="about-range__categories">
          <?php
          $categories = [];
          if ($result2->num_rows > 0) {
            while ($row2 = $result2->fetch_assoc()) {
              $categories[] = $row2['content'];
            }
          }
          if ($result3->num_rows > 0) {
            while ($row3 = $result3->fetch_assoc()) {
              $categories[] = $row3['content'];
            }
          }
          if ($categories) {
            echo '<ul>';
            foreach ($categories as $category) {
              echo '<li><i class="fa-solid fa-leaf" aria-hidden="true"></i><span>' . htmlspecialchars(trim($category), ENT_QUOTES, 'UTF-8') . '</span></li>';
            }
            echo '</ul>';
          } else {
            echo '<p class="about-empty">Our product range will be listed here soon.</p>';
          }
          ?>
        </div>
        <aside class="about-certification">
          <img src="img/organic-badge-freeimg-1.png" alt="Organic product badge" width="190" height="190" loading="lazy">
          <div>
            <h3>Certified organic products</h3>
            <p>Honouring nature through thoughtful sourcing and a more mindful way of living.</p>
          </div>
        </aside>
      </div>
    </section>
  </main>

  <footer class="about-footer">
    <div class="about-footer__inner">
      <div>
        <p class="about-eyebrow">Rooted in nature. Chosen with care.</p>
        <h2>Bring a little more goodness to your table.</h2>
      </div>
      <a class="about-footer__link" href="shopping.php">Explore the shop <span aria-hidden="true">→</span></a>
    </div>
  </footer>

</body>

</html>