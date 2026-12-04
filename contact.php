<?php
include 'config.php';
if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id']) || $_SESSION['user_id'] < 1) {
  $_SESSION['contact_login_notice'] = 'Please sign in before contacting us.';
  redirect(customerLoginUrl('contact.php'));
}
$customerStatement = $conn->prepare('SELECT id FROM users WHERE id = ?');
$customerStatement->bind_param('i', $_SESSION['user_id']);
$customerStatement->execute();
$customerExists = $customerStatement->get_result()->num_rows === 1;
$customerStatement->close();
if (!$customerExists) {
  unset($_SESSION['user_id'], $_SESSION['username']);
  $_SESSION['contact_login_notice'] = 'Please sign in before contacting us.';
  redirect(customerLoginUrl('contact.php'));
}

if (
  !isset($_SESSION['contact_form_nonce']) ||
  !is_string($_SESSION['contact_form_nonce']) ||
  preg_match('/\A[a-f0-9]{64}\z/', $_SESSION['contact_form_nonce']) !== 1
) {
  $_SESSION['contact_form_nonce'] = bin2hex(random_bytes(32));
}
$contactFormNonce = $_SESSION['contact_form_nonce'];
$csrfToken = sessionCsrfToken();
require_once __DIR__ . '/app/site_content.php';

$contactHeroBadge = getSiteContent($conn, 'contact_hero_badge', 'Dedicated Customer Care');
$contactHeroHeading = getSiteContent($conn, 'contact_hero_heading', 'We Would Love to Hear from You');
$contactHeroSubtitle = getSiteContent($conn, 'contact_hero_subtitle', "Have questions about your order, our organic harvesting process, or need wholesale assistance?\nSend us a message and our support team will reach out promptly.");

$contactEmail = getSiteContent($conn, 'contact_email', 'care@vaarsaorganic.com');
$contactPhone = getSiteContent($conn, 'contact_phone', '+91 98765 43210');
$contactAddress = getSiteContent($conn, 'contact_address', "Vaarsa Organic Estate, Farm Road 12\nNear Green Valley, Gujarat 382010, India");
$contactHours = getSiteContent($conn, 'contact_hours', 'Monday – Saturday: 9:00 AM – 7:00 PM IST');
$contactGuarantee = getSiteContent($conn, 'contact_response_time', 'Average response time: < 4 hours');

$sql1 = "SELECT * FROM contact";
$result1 = $conn->query($sql1);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta http-equiv="X-UA-Compatible" content="IE=edge" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Contact Us — Vaarsa</title>
  <meta name="description" content="Get in touch with the Vaarsa organic customer care team.">
  <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
  <link rel="stylesheet" href="css/comman.css?v=20261021.6">
  <link rel="stylesheet" href="css/app.css?v=20261016.4">
  <link rel="stylesheet" href="css/all.min.css">
  <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
  <link rel="stylesheet" href="css/contact.css?v=20261026.2">

  <script>
    function ContactUs(event) {
      const name = document.getElementById("Yourname").value.trim();
      const mobile = document.getElementById("No").value.trim();
      const email = document.getElementById("Email").value.trim();
      const message = document.getElementById("Message").value.trim();

      if (!name || !mobile || !email || !message) {
        alert("Please fill in all required fields.");
        return false;
      }

      const cleanDigits = mobile.replace(/\D/g, "");
      if (cleanDigits.length < 7 || cleanDigits.length > 15) {
        alert("Please enter a valid phone number containing 7 to 15 digits.");
        return false;
      }

      if (!/\S+@\S+\.\S+/.test(email)) {
        alert("Please enter a valid email address.");
        return false;
      }

      if (message.length > 100) {
        alert("Message must be 100 characters or less.");
        return false;
      }

      return true;
    }
  </script>
</head>

<body class="contact-page">
  <?php
  $storeHeaderActive = 'contact';
  require __DIR__ . '/app/views/store_header.php';
  ?>

  <main class="contact-main">
    <!-- ── Hero Banner ─────────────────────────────────────────── -->
    <section class="contact-hero" aria-labelledby="contact-hero-heading">
      <div class="contact-hero__inner">
        <span class="contact-badge">
          <i class="fa-solid fa-headset" aria-hidden="true"></i> <?= htmlspecialchars($contactHeroBadge, ENT_QUOTES, 'UTF-8') ?>
        </span>
        <h1 id="contact-hero-heading"><?= htmlspecialchars($contactHeroHeading, ENT_QUOTES, 'UTF-8') ?></h1>
        <p>
          <?= nl2br(htmlspecialchars($contactHeroSubtitle, ENT_QUOTES, 'UTF-8')) ?>
        </p>
      </div>
    </section>

    <!-- ── Main 2-Column Layout ─────────────────────────────────── -->
    <section class="contact-layout" aria-label="Contact information and message form">
      <!-- Left Column: Contact Channels & Farm Details -->
      <aside class="contact-details">
        <div class="contact-info-card">
          <span class="card-eyebrow"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Reach Out</span>
          <h2 class="card-title">Contact Information</h2>

          <div class="contact-channels-list">
            <div class="contact-channel-item">
              <div class="channel-icon" aria-hidden="true">
                <i class="fa-solid fa-location-dot"></i>
              </div>
              <div class="channel-info">
                <h3>Farm & Store Address</h3>
                <p><?= nl2br(htmlspecialchars($contactAddress, ENT_QUOTES, 'UTF-8')) ?></p>
                <span class="channel-hint">Open for visits by appointment</span>
              </div>
            </div>

            <?php if (!empty($contactEmail)): ?>
              <div class="contact-channel-item">
                <div class="channel-icon" aria-hidden="true">
                  <i class="fa-solid fa-envelope"></i>
                </div>
                <div class="channel-info">
                  <h3>Customer Support Email</h3>
                  <p><a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></a></p>
                  <span class="channel-hint"><?= htmlspecialchars($contactGuarantee, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
              </div>
            <?php endif; ?>

            <?php if (!empty($contactPhone)): ?>
              <div class="contact-channel-item">
                <div class="channel-icon" aria-hidden="true">
                  <i class="fa-solid fa-phone"></i>
                </div>
                <div class="channel-info">
                  <h3>Direct Call & WhatsApp</h3>
                  <p><a href="tel:<?= htmlspecialchars($contactPhone, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($contactPhone, ENT_QUOTES, 'UTF-8') ?></a></p>
                  <span class="channel-hint"><?= htmlspecialchars($contactHours, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Trust & Promise Box -->
        <div class="contact-perks-card">
          <div class="contact-perk-item">
            <i class="fa-solid fa-seedling" aria-hidden="true"></i>
            <span>100% Certified Chemical-Free & Pure Organic</span>
          </div>
          <div class="contact-perk-item">
            <i class="fa-solid fa-box" aria-hidden="true"></i>
            <span>Tamper-Evident Food Grade Glass Jars</span>
          </div>
          <div class="contact-perk-item">
            <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
            <span>Guaranteed Purity & Fair Trade Farmer Direct</span>
          </div>
        </div>
      </aside>

      <!-- Right Column: Message Form -->
      <section class="contact-form-card" aria-labelledby="contact-form-heading">
        <span class="card-eyebrow"><i class="fa-solid fa-message" aria-hidden="true"></i> Online Inquiry</span>
        <h2 id="contact-form-heading" class="card-title">Send Us a Message</h2>
        <p class="contact-form-intro">Fill out the details below and an organic care specialist will get back to you shortly.</p>

        <?php if (!empty($_SESSION['contact_success'])): ?>
          <div class="form-message form-message--success" role="status">
            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
            <span><?php echo htmlspecialchars($_SESSION['contact_success'], ENT_QUOTES, 'UTF-8'); unset($_SESSION['contact_success']); ?></span>
          </div>
          <?php if (!empty($_SESSION['contact_submission_summary'])): ?>
            <?php $summary = $_SESSION['contact_submission_summary']; unset($_SESSION['contact_submission_summary']); ?>
            <div style="background:#f7fbf8; border:1px solid #86efac; border-radius:10px; padding:18px; margin:16px 0 24px; box-shadow:0 4px 12px rgba(22, 128, 61, 0.08);">
              <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px; border-bottom:1px solid #dcfce7; padding-bottom:8px;">
                <strong style="color:#166534; font-size:14px;"><i class="fa-solid fa-paper-plane"></i> Inquiry Sent Successfully</strong>
                <span style="font-size:11.5px; color:#4b5563;"><?= htmlspecialchars($summary['submitted_at'], ENT_QUOTES, 'UTF-8') ?></span>
              </div>
              <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:10px; font-size:13px; color:#374151; margin-bottom:12px;">
                <div><span style="color:#6b7280; font-size:11.5px; display:block;">Sender Name:</span> <strong><?= htmlspecialchars($summary['name'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                <div><span style="color:#6b7280; font-size:11.5px; display:block;">Reply-To Email:</span> <strong><?= htmlspecialchars($summary['email'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                <div><span style="color:#6b7280; font-size:11.5px; display:block;">Contact Phone:</span> <strong><?= htmlspecialchars($summary['phone'], ENT_QUOTES, 'UTF-8') ?></strong></div>
              </div>
              <div style="background:#ffffff; border:1px solid #e5e7eb; border-radius:6px; padding:10px 14px; font-size:13px; color:#1f2937; margin-bottom:12px;">
                <span style="color:#6b7280; font-size:11px; display:block; font-weight:700; text-transform:uppercase;">Your Message:</span>
                <em>"<?= htmlspecialchars($summary['message'], ENT_QUOTES, 'UTF-8') ?>"</em>
              </div>
              <div style="font-size:12px; color:#166534; display:flex; align-items:center; gap:6px;">
                <i class="fa-solid fa-clock"></i> Our customer care team typically responds within 4 business hours.
              </div>
            </div>
          <?php endif; ?>
        <?php elseif (!empty($_SESSION['contact_error'])): ?>
          <div class="form-message form-message--error" role="alert">
            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
            <span><?php echo htmlspecialchars($_SESSION['contact_error'], ENT_QUOTES, 'UTF-8'); unset($_SESSION['contact_error']); ?></span>
          </div>
        <?php endif; ?>

        <form class="contact-form" action="Registration.php" method="post" onsubmit="return ContactUs(event)">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
          <input type="hidden" name="contact_form_nonce" value="<?php echo htmlspecialchars($contactFormNonce, ENT_QUOTES, 'UTF-8'); ?>">

          <div class="contact-form-field">
            <label for="Yourname"><i class="fa-solid fa-user" aria-hidden="true"></i> Your Name</label>
            <input type="text" id="Yourname" name="yourname" placeholder="e.g. Priyansh Sharma" maxlength="255" autocomplete="name" required>
          </div>

          <div class="contact-form-field">
            <label for="No"><i class="fa-solid fa-phone" aria-hidden="true"></i> Mobile Number</label>
            <input type="tel" id="No" name="number" inputmode="numeric" placeholder="e.g. 9876543210" pattern="[+0-9\s\(\)\-]{7,20}" maxlength="20" autocomplete="tel" required>
            <div class="field-footer">
              <span id="contact-phone-hint">Enter 7 to 15 digits</span>
              <span id="contact-phone-counter"></span>
            </div>
          </div>

          <div class="contact-form-field">
            <label for="Email"><i class="fa-solid fa-envelope" aria-hidden="true"></i> Email Address</label>
            <input type="email" id="Email" name="email" placeholder="e.g. yourname@example.com" maxlength="50" autocomplete="email" required>
          </div>

          <div class="contact-form-field">
            <label for="Message"><i class="fa-solid fa-comment-dots" aria-hidden="true"></i> Your Message</label>
            <textarea id="Message" name="message" placeholder="How can we assist you with our organic products or your order?" rows="4" maxlength="100" required></textarea>
            <div class="field-footer">
              <span>Maximum 100 characters</span>
              <span id="msg-char-counter">0 / 100</span>
            </div>
          </div>

          <button class="contact-submit" type="submit">
            <span>Send Message</span>
            <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
          </button>
        </form>
      </section>
    </section>
  </main>

  <!-- Frequently Asked Questions (FAQ) Section -->
  <section class="contact-faq-section" style="max-width:1100px; margin:40px auto 60px; padding:0 24px;">
    <div style="text-align:center; margin-bottom:32px;">
      <span style="font-size:11px; font-weight:800; color:#bc862f; text-transform:uppercase; letter-spacing:0.12em;"><i class="fa-solid fa-circle-question"></i> Common Inquiries</span>
      <h2 style="font-family:Georgia,serif; font-size:30px; color:#162a18; margin:6px 0 8px;">Frequently Asked Questions</h2>
      <p style="color:#52604f; font-size:14.5px; margin:0;">Quick answers regarding our organic certifications, doorstep delivery, returns, and Cash on Delivery.</p>
    </div>

    <div class="faq-accordion" style="display:flex; flex-direction:column; gap:14px; max-width:860px; margin:0 auto;">
      <details class="faq-item" style="background:#fff; border:1px solid #e1e7d9; border-radius:12px; padding:18px 22px; cursor:pointer; box-shadow:0 2px 10px rgba(0,0,0,0.03);">
        <summary style="font-weight:700; color:#162a18; font-size:15.5px; list-style:none; display:flex; justify-content:space-between; align-items:center;">
          <span><i class="fa-solid fa-leaf" style="color:#1b5e39; margin-right:8px;"></i> How is Vaarsa harvest guaranteed 100% certified organic?</span>
          <i class="fa-solid fa-chevron-down" style="font-size:12px; color:#78836d;"></i>
        </summary>
        <p style="margin:12px 0 0; font-size:14px; line-height:1.6; color:#4a5548;">
          All our products are sourced directly from certified organic farmers who practice sustainable, chemical-free, and pesticide-free cultivation. Each batch undergoes stringent quality and purity testing before packaging.
        </p>
      </details>

      <details class="faq-item" style="background:#fff; border:1px solid #e1e7d9; border-radius:12px; padding:18px 22px; cursor:pointer; box-shadow:0 2px 10px rgba(0,0,0,0.03);">
        <summary style="font-weight:700; color:#162a18; font-size:15.5px; list-style:none; display:flex; justify-content:space-between; align-items:center;">
          <span><i class="fa-solid fa-truck-fast" style="color:#1b5e39; margin-right:8px;"></i> What are the delivery charges and delivery times?</span>
          <i class="fa-solid fa-chevron-down" style="font-size:12px; color:#78836d;"></i>
        </summary>
        <p style="margin:12px 0 0; font-size:14px; line-height:1.6; color:#4a5548;">
          Orders of ₹499 or more qualify for <strong>FREE Delivery</strong> across India. For orders below ₹499, a nominal standard fee of ₹49 applies. Orders are typically dispatched within 24 hours and delivered within 2–4 business days.
        </p>
      </details>

      <details class="faq-item" style="background:#fff; border:1px solid #e1e7d9; border-radius:12px; padding:18px 22px; cursor:pointer; box-shadow:0 2px 10px rgba(0,0,0,0.03);">
        <summary style="font-weight:700; color:#162a18; font-size:15.5px; list-style:none; display:flex; justify-content:space-between; align-items:center;">
          <span><i class="fa-solid fa-hand-holding-dollar" style="color:#1b5e39; margin-right:8px;"></i> How does Cash on Delivery (COD) work?</span>
          <i class="fa-solid fa-chevron-down" style="font-size:12px; color:#78836d;"></i>
        </summary>
        <p style="margin:12px 0 0; font-size:14px; line-height:1.6; color:#4a5548;">
          You only pay once your package arrives safely at your doorstep! Our courier partners accept cash or UPI/QR code payment at the time of delivery. No advance online payment is required.
        </p>
      </details>

      <details class="faq-item" style="background:#fff; border:1px solid #e1e7d9; border-radius:12px; padding:18px 22px; cursor:pointer; box-shadow:0 2px 10px rgba(0,0,0,0.03);">
        <summary style="font-weight:700; color:#162a18; font-size:15.5px; list-style:none; display:flex; justify-content:space-between; align-items:center;">
          <span><i class="fa-solid fa-rotate-left" style="color:#1b5e39; margin-right:8px;"></i> What is your 7-day return and replacement policy?</span>
          <i class="fa-solid fa-chevron-down" style="font-size:12px; color:#78836d;"></i>
        </summary>
        <p style="margin:12px 0 0; font-size:14px; line-height:1.6; color:#4a5548;">
          If an item arrives damaged, incorrect, or with broken packaging, you can file a request from our dedicated <a href="returns.php" style="color:#1b5e39; font-weight:700;">Returns &amp; Replacements Hub</a> or your <strong>My Orders</strong> dashboard within 7 days of delivery. Our support team will process a fresh replacement dispatch or full refund promptly.
        </p>
      </details>

      <details class="faq-item" style="background:#fff; border:1px solid #e1e7d9; border-radius:12px; padding:18px 22px; cursor:pointer; box-shadow:0 2px 10px rgba(0,0,0,0.03);">
        <summary style="font-weight:700; color:#162a18; font-size:15.5px; list-style:none; display:flex; justify-content:space-between; align-items:center;">
          <span><i class="fa-solid fa-headset" style="color:#1b5e39; margin-right:8px;"></i> How do I contact live WhatsApp customer support?</span>
          <i class="fa-solid fa-chevron-down" style="font-size:12px; color:#78836d;"></i>
        </summary>
        <p style="margin:12px 0 0; font-size:14px; line-height:1.6; color:#4a5548;">
          You can click the floating green WhatsApp button on the bottom right of any page to initiate a direct conversation with our dedicated care team during working hours (9 AM – 7 PM IST).
        </p>
      </details>
    </div>
  </section>

  <footer class="contact-footer">
    <p>
      <strong>VAARSA</strong> — Rooted in Nature. Chosen with Care. &copy; <?= date('Y'); ?> All rights reserved.
    </p>
  </footer>

  <script>
    document.addEventListener('DOMContentLoaded', function () {
      const phoneInput = document.getElementById('No');
      const phoneCounter = document.getElementById('contact-phone-counter');
      const phoneHint = document.getElementById('contact-phone-hint');
      const msgInput = document.getElementById('Message');
      const msgCounter = document.getElementById('msg-char-counter');

      if (phoneInput) {
        phoneInput.addEventListener('input', function () {
          phoneInput.value = phoneInput.value.replace(/[^0-9+\s()-]/g, '');
          const digits = phoneInput.value.replace(/\D/g, '');
          if (digits.length === 0) {
            phoneCounter.textContent = '';
            phoneHint.style.color = '';
            phoneHint.textContent = 'Enter 7 to 15 digits';
          } else if (digits.length < 7) {
            phoneCounter.textContent = digits.length + '/15 digits';
            phoneCounter.style.color = '#c62828';
            phoneHint.style.color = '#c62828';
            phoneHint.textContent = 'Min 7 digits required';
          } else if (digits.length > 15) {
            phoneCounter.textContent = digits.length + '/15 digits';
            phoneCounter.style.color = '#c62828';
            phoneHint.style.color = '#c62828';
            phoneHint.textContent = 'Max 15 digits allowed';
          } else {
            phoneCounter.textContent = digits.length + ' digits ✓';
            phoneCounter.style.color = '#1b5e39';
            phoneHint.style.color = '#1b5e39';
            phoneHint.textContent = 'Valid contact number';
          }
        });
      }

      if (msgInput && msgCounter) {
        msgInput.addEventListener('input', function () {
          const len = msgInput.value.length;
          msgCounter.textContent = len + ' / 100';
          if (len >= 95) {
            msgCounter.style.color = '#c62828';
          } else {
            msgCounter.style.color = '';
          }
        });
      }
    });
  </script>
</body>

</html>
<?php
$conn->close();
?>