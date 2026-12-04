<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/admin_reporting.php';
require_once dirname(__DIR__) . '/app/account_security.php';
require_once dirname(__DIR__) . '/app/email_templates.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';

$csrfToken = sessionCsrfToken('admin_csrf_token');
$escapedCsrfToken = htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8');

$replySuccess = is_string($_SESSION['reply_success'] ?? null) ? $_SESSION['reply_success'] : '';
$replyError = is_string($_SESSION['reply_error'] ?? null) ? $_SESSION['reply_error'] : '';
unset($_SESSION['reply_success'], $_SESSION['reply_error']);

// Handle Reply Action (In-system dispatch + DB logging)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_reply') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!isValidSessionCsrfToken($submittedToken, 'admin_csrf_token')) {
        $_SESSION['reply_error'] = 'Security validation failed (CSRF token mismatch). Please refresh.';
        header('Location: view_contact_messages.php');
        exit;
    }

    $inquiryId = filter_var($_POST['inquiry_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
    $replyEmail = trim((string) ($_POST['reply_email'] ?? ''));
    $replySubject = trim((string) ($_POST['reply_subject'] ?? 'Regarding your inquiry to Vaarsa'));
    $replyBody = trim((string) ($_POST['reply_body'] ?? ''));
    $sendViaSmtp = isset($_POST['send_smtp']) && $_POST['send_smtp'] === '1';

    if ($inquiryId <= 0 || $replyBody === '') {
        $_SESSION['reply_error'] = 'Please provide an inquiry ID and reply message.';
        header('Location: view_contact_messages.php');
        exit;
    }

    $adminActor = is_string($_SESSION['admin_email'] ?? null) ? $_SESSION['admin_email'] : 'admin';

    $smtpAttempted = false;
    $smtpDelivered = false;
    if ($sendViaSmtp && filter_var($replyEmail, FILTER_VALIDATE_EMAIL)) {
        $smtpAttempted = true;
        $htmlContent = renderBrandedEmailHtml(
            $replySubject,
            'Response to your inquiry from Vaarsa',
            '<div style="font-size:15px; line-height:1.6; color:#293326;"><p>' . nl2br(htmlspecialchars($replyBody, ENT_QUOTES, 'UTF-8')) . '</p></div>',
            'http://localhost/Online%20product%20selling%20system/contact.php',
            'Visit Customer Desk'
        );
        $smtpDelivered = appAuthSendEmail($replyEmail, $replySubject, $replyBody, $htmlContent);
    }

    // Save reply record in database
    $stmt = $conn->prepare("UPDATE contact_form SET reply_message = ?, replied_at = NOW(), replied_by = ?, reply_status = 'replied' WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param('ssi', $replyBody, $adminActor, $inquiryId);
        $stmt->execute();
        $stmt->close();
    }

    if (function_exists('logAdminActivity')) {
        logAdminActivity(
            $conn,
            $adminActor,
            'contact_inquiry_replied',
            'contact_form',
            $inquiryId,
            "Admin replied to inquiry #{$inquiryId} ({$replyEmail})" . ($smtpDelivered ? ' via SMTP email' : ' and saved reply note')
        );
    }

    if ($smtpAttempted) {
        if ($smtpDelivered) {
            $_SESSION['reply_success'] = "Reply email successfully sent to {$replyEmail} and marked as Replied!";
        } else {
            $_SESSION['reply_success'] = "Reply record saved for {$replyEmail}. (Direct SMTP was attempted; you can also click 'Open in Gmail' or 'WhatsApp' for instant 1-click web dispatch).";
        }
    } else {
        $_SESSION['reply_success'] = "Reply record saved successfully and inquiry marked as Replied!";
    }

    header('Location: view_contact_messages.php');
    exit;
}

$accountingSchemaAvailable = adminReportingSchemaAvailable($conn);
$countResult = $conn->query('SELECT COUNT(*) AS total FROM contact_form');
$messageCount = (int) $countResult->fetch_assoc()['total'];
$result = $conn->query('SELECT id, name, mobile_number, email, message, reply_message, replied_at, replied_by, reply_status FROM contact_form ORDER BY id DESC');
?>
<!DOCTYPE html>
<html lang="en">
<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1">
     <title>Contact Messages | Vaarsa Admin</title>
     <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
     <link rel="preconnect" href="https://fonts.googleapis.com">
     <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
     <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
     <link rel="stylesheet" href="../css/app.css?v=20261024.4">
     <link rel="stylesheet" href="../css/all.min.css">
     <link rel="stylesheet" href="../css/admin.css?v=20261026.8">
</head>
<body class="admin-page">
     <header class="admin-toolbar" role="banner">
          <a class="admin-brand" href="dashboard.php" aria-label="Vaarsa Admin Dashboard"><img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa"><span>ADMIN DESK</span></a>
          <nav aria-label="Admin navigation">
               <a href="dashboard.php"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>
               <a href="view_orders.php"><i class="fa-solid fa-receipt"></i> Orders</a>
               <a href="inventory_ledger.php"><i class="fa-solid fa-boxes-stacked"></i> Stock</a>
               <a href="view_users.php"><i class="fa-solid fa-users"></i> Users</a>
               <a href="content_manager.php"><i class="fa-solid fa-pen-to-square"></i> Edit Pages</a>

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
                         <a href="view_contact_messages.php" class="is-active"><i class="fa-solid fa-envelope"></i> Inquiries</a>
                         <a href="audit_logs.php"><i class="fa-solid fa-clock-rotate-left"></i> Audit Logs</a>
                    </div>
               </div>

               <a href="../Home.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Store</a>
               <a href="logout.php" class="admin-logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> Sign out</a>
          </nav>
     </header>
     <main class="admin-content">
          <?php if ($replySuccess !== ''): ?>
               <div style="background:#dcfce7; border:1px solid #86efac; color:#166534; padding:14px 18px; border-radius:8px; margin-bottom:20px; font-weight:600; display:flex; align-items:center; gap:10px;">
                    <i class="fa-solid fa-circle-check" style="font-size:18px;"></i> <?= htmlspecialchars($replySuccess, ENT_QUOTES, 'UTF-8') ?>
               </div>
          <?php endif; ?>
          <?php if ($replyError !== ''): ?>
               <div style="background:#fee2e2; border:1px solid #fca5a5; color:#991b1b; padding:14px 18px; border-radius:8px; margin-bottom:20px; font-weight:600; display:flex; align-items:center; gap:10px;">
                    <i class="fa-solid fa-circle-exclamation" style="font-size:18px;"></i> <?= htmlspecialchars($replyError, ENT_QUOTES, 'UTF-8') ?>
               </div>
          <?php endif; ?>

          <div class="admin-page-heading">
               <div>
                    <p class="admin-kicker"><i class="fa-solid fa-envelope-open-text"></i> Store inbox</p>
                    <h1>Contact messages</h1>
                    <p>Inquiries submitted through the customer contact page. Click <strong>Reply</strong> to email or message customers directly.</p>
               </div>
               <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <div class="admin-contact-count">
                         <strong><?= $messageCount ?></strong>
                         <span><?= $messageCount === 1 ? 'message received' : 'messages received' ?></span>
                    </div>
                    <a href="dashboard.php" class="button"><i class="fa-solid fa-arrow-left"></i> Dashboard</a>
               </div>
          </div>
          <?php if ($messageCount === 0): ?>
               <div class="admin-contact-empty">
                    <i class="fa-solid fa-inbox fa-3x" style="color:#94a3b8; margin-bottom:14px; display:inline-block;"></i>
                    <h2>Your inbox is clear</h2>
                    <p>New customer contact form submissions will appear here.</p>
               </div>
          <?php else: ?>
               <div class="admin-table-wrap">
                    <table class="admin-table">
                         <thead>
                              <tr>
                                   <th scope="col" style="width: 170px;">Sender</th>
                                   <th scope="col" style="width: 210px;">Email</th>
                                   <th scope="col" style="width: 150px;">Phone</th>
                                   <th scope="col">Message &amp; Reply Status</th>
                                   <th scope="col" style="width: 130px;">Action</th>
                              </tr>
                         </thead>
                         <tbody>
                              <?php while ($row = $result->fetch_assoc()): ?>
                                   <?php
                                   $isReplied = ($row['reply_status'] ?? '') === 'replied';
                                   $senderName = htmlspecialchars($row['name'] ?? '', ENT_QUOTES, 'UTF-8');
                                   $senderEmail = htmlspecialchars($row['email'] ?? '', ENT_QUOTES, 'UTF-8');
                                   $senderPhone = htmlspecialchars($row['mobile_number'] ?? '', ENT_QUOTES, 'UTF-8');
                                   $inquiryMsg = htmlspecialchars($row['message'] ?? '', ENT_QUOTES, 'UTF-8');
                                   $replyMsg = htmlspecialchars($row['reply_message'] ?? '', ENT_QUOTES, 'UTF-8');
                                   ?>
                                   <tr>
                                        <td data-label="Sender">
                                             <strong class="admin-sender-name">
                                                  <i class="fa-solid fa-circle-user" style="color:#64748b;"></i>
                                                  <?= $senderName ?>
                                             </strong>
                                        </td>
                                        <td data-label="Email">
                                             <?php if (!empty($row['email'])): ?>
                                                  <a class="admin-chip-link admin-chip-link--email" href="mailto:<?= $senderEmail ?>" title="Click to compose email">
                                                       <i class="fa-regular fa-envelope"></i>
                                                       <span><?= $senderEmail ?></span>
                                                  </a>
                                             <?php else: ?>
                                                  <span style="color:var(--adm-muted); font-size:12px;">Not provided</span>
                                             <?php endif; ?>
                                        </td>
                                        <td data-label="Phone">
                                             <?php if (!empty($row['mobile_number'])): ?>
                                                  <a class="admin-chip-link admin-chip-link--phone" href="tel:<?= $senderPhone ?>">
                                                       <i class="fa-solid fa-phone"></i>
                                                       <span><?= $senderPhone ?></span>
                                                  </a>
                                             <?php else: ?>
                                                  <span style="color:var(--adm-muted); font-size:12px;">Not provided</span>
                                             <?php endif; ?>
                                        </td>
                                        <td data-label="Message Content">
                                             <div class="admin-message-card">
                                                  <i class="fa-solid fa-quote-left"></i>
                                                  <span><?= nl2br($inquiryMsg) ?></span>
                                             </div>
                                             <?php if ($isReplied): ?>
                                                  <div style="margin-top: 8px; padding: 7px 12px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; font-size: 12px; color: #166534;">
                                                       <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2px;">
                                                            <strong><i class="fa-solid fa-check-double"></i> Replied by <?= htmlspecialchars($row['replied_by'] ?? 'Admin', ENT_QUOTES, 'UTF-8') ?>:</strong>
                                                            <span style="color:#15803d; font-size:11px;"><?= htmlspecialchars($row['replied_at'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                                                       </div>
                                                       <span style="color:#14532d;"><?= nl2br($replyMsg) ?></span>
                                                  </div>
                                             <?php endif; ?>
                                        </td>
                                        <td data-label="Action">
                                             <div class="admin-table-actions">
                                                  <button type="button" 
                                                          class="button js-open-reply-modal <?= $isReplied ? '' : 'button--primary' ?>" 
                                                          data-id="<?= (int) $row['id'] ?>"
                                                          data-name="<?= $senderName ?>"
                                                          data-email="<?= $senderEmail ?>"
                                                          data-phone="<?= $senderPhone ?>"
                                                          data-message="<?= $inquiryMsg ?>"
                                                          data-reply="<?= $replyMsg ?>"
                                                          data-replied="<?= $isReplied ? '1' : '0' ?>"
                                                          title="Reply to <?= $senderName ?>">
                                                       <i class="fa-solid fa-reply"></i> <?= $isReplied ? 'View / Re-reply' : 'Reply' ?>
                                                  </button>
                                             </div>
                                        </td>
                                   </tr>
                              <?php endwhile; ?>
                         </tbody>
                    </table>
               </div>
          <?php endif; ?>
     </main>

     <!-- ── Interactive Reply Modal ──────────────────────────────── -->
     <div id="reply-modal" class="admin-modal" aria-hidden="true" role="dialog" aria-labelledby="reply-modal-title">
          <div class="admin-modal__overlay" onclick="closeReplyModal()"></div>
          <div class="admin-modal__dialog">
               <div class="admin-modal__header">
                    <div>
                         <span style="font-size:11px; font-weight:700; color:#bc862f; text-transform:uppercase; letter-spacing:0.08em; display:block;">Customer Communication</span>
                         <h3 id="reply-modal-title"><i class="fa-solid fa-reply" style="color:var(--adm-primary);"></i> Reply to Customer</h3>
                    </div>
                    <button type="button" class="admin-modal__close" onclick="closeReplyModal()" aria-label="Close dialog">&times;</button>
               </div>

               <!-- Sender & Inquiry Summary -->
               <div style="background:#fdfcf9; border:1px solid #e8e2d4; border-radius:8px; padding:14px; margin-bottom:16px;">
                    <div style="display:flex; flex-wrap:wrap; gap:16px; margin-bottom:10px; font-size:13px;">
                         <div><strong style="color:var(--adm-muted);">Name:</strong> <span id="modal-sender-name" style="font-weight:700; color:var(--adm-primary);"></span></div>
                         <div><strong style="color:var(--adm-muted);">Email:</strong> <span id="modal-sender-email" style="font-weight:600;"></span></div>
                         <div><strong style="color:var(--adm-muted);">Phone:</strong> <span id="modal-sender-phone" style="font-weight:600;"></span></div>
                    </div>
                    <div>
                         <strong style="color:var(--adm-muted); font-size:12px; display:block; margin-bottom:3px;">Customer Inquiry:</strong>
                         <div id="modal-original-message" class="admin-inquiry-quote" style="margin:0;"></div>
                    </div>
               </div>

               <!-- Instant 1-Click Launchers -->
               <div style="margin-bottom:18px;">
                    <strong style="display:block; font-size:12px; text-transform:uppercase; color:var(--adm-muted); margin-bottom:8px; letter-spacing:0.05em;">
                         <i class="fa-solid fa-bolt" style="color:#bc862f;"></i> Instant 1-Click Browser Options
                    </strong>
                    <div class="admin-quick-reply-row" style="margin-bottom:0; padding-bottom:14px;">
                         <a id="btn-quick-gmail" href="#" target="_blank" rel="noopener" class="admin-quick-btn admin-quick-btn--gmail">
                              <i class="fa-brands fa-google"></i> Open in Gmail Web
                         </a>
                         <a id="btn-quick-whatsapp" href="#" target="_blank" rel="noopener" class="admin-quick-btn admin-quick-btn--whatsapp" style="display:none;">
                              <i class="fa-brands fa-whatsapp"></i> Chat on WhatsApp
                         </a>
                         <a id="btn-quick-mailto" href="#" class="admin-quick-btn admin-quick-btn--default">
                              <i class="fa-regular fa-envelope"></i> Open Mail App
                         </a>
                    </div>
               </div>

               <!-- Official In-System Reply Form -->
               <form method="POST" action="view_contact_messages.php">
                    <input type="hidden" name="csrf_token" value="<?= $escapedCsrfToken ?>">
                    <input type="hidden" name="action" value="send_reply">
                    <input type="hidden" name="inquiry_id" id="modal-inquiry-id" value="0">
                    <input type="hidden" name="reply_email" id="modal-form-email" value="">

                    <div style="margin-bottom:12px;">
                         <label for="modal-reply-subject" style="display:block; font-size:13px; font-weight:700; color:var(--adm-text); margin-bottom:4px;">Email Subject *</label>
                         <input type="text" name="reply_subject" id="modal-reply-subject" required style="width:100%; padding:9px 12px; border:1px solid var(--adm-line); border-radius:6px; font-size:13.5px; box-sizing:border-box;">
                    </div>

                    <div style="margin-bottom:12px;">
                         <label for="modal-reply-body" style="display:block; font-size:13px; font-weight:700; color:var(--adm-text); margin-bottom:4px;">Reply Message *</label>
                         <textarea name="reply_body" id="modal-reply-body" rows="5" required minlength="5" style="width:100%; padding:9px 12px; border:1px solid var(--adm-line); border-radius:6px; font-size:13.5px; box-sizing:border-box; font-family:inherit;"></textarea>
                    </div>

                    <div style="margin-bottom:16px;">
                         <label style="font-size:13px; display:inline-flex; align-items:center; gap:8px; cursor:pointer;">
                              <input type="checkbox" name="send_smtp" value="1" checked>
                              <span>Send official branded email to customer via store mailer</span>
                         </label>
                    </div>

                    <div style="display:flex; justify-content:flex-end; gap:10px;">
                         <button type="button" class="button" onclick="closeReplyModal()">Cancel</button>
                         <button type="submit" class="button button--primary"><i class="fa-solid fa-paper-plane"></i> Send &amp; Save Reply</button>
                    </div>
               </form>
          </div>
     </div>

     <script>
          const replyModal = document.getElementById('reply-modal');

          function openReplyModal(data) {
               if (!replyModal) return;
               document.getElementById('modal-inquiry-id').value = data.id;
               document.getElementById('modal-form-email').value = data.email;
               document.getElementById('modal-sender-name').textContent = data.name || 'Customer';
               document.getElementById('modal-sender-email').textContent = data.email || 'Not provided';
               document.getElementById('modal-sender-phone').textContent = data.phone || 'Not provided';
               document.getElementById('modal-original-message').textContent = data.message || '(Empty message)';

               const subject = 'Regarding your inquiry to Vaarsa Store';
               document.getElementById('modal-reply-subject').value = subject;

               const defaultGreeting = data.reply && data.reply.trim() !== ''
                    ? data.reply
                    : `Hello ${data.name || 'there'},\n\nThank you for contacting Vaarsa Organic Store!\n\nRegarding your inquiry: "${data.message || ''}"\n\n`;
               
               document.getElementById('modal-reply-body').value = defaultGreeting;

               // Update instant 1-click links
               const gmailUrl = 'https://mail.google.com/mail/?view=cm&fs=1&to=' + encodeURIComponent(data.email) + '&su=' + encodeURIComponent(subject) + '&body=' + encodeURIComponent(defaultGreeting);
               document.getElementById('btn-quick-gmail').href = gmailUrl;

               const mailtoUrl = 'mailto:' + encodeURIComponent(data.email) + '?subject=' + encodeURIComponent(subject) + '&body=' + encodeURIComponent(defaultGreeting);
               document.getElementById('btn-quick-mailto').href = mailtoUrl;

               const whatsappBtn = document.getElementById('btn-quick-whatsapp');
               if (data.phone && data.phone.trim() !== '') {
                    let cleanPhone = data.phone.replace(/[^0-9]/g, '');
                    if (cleanPhone.length === 10) cleanPhone = '91' + cleanPhone;
                    const waText = `Hello ${data.name || ''}, regarding your message to Vaarsa: "${data.message || ''}"`;
                    whatsappBtn.href = 'https://api.whatsapp.com/send?phone=' + cleanPhone + '&text=' + encodeURIComponent(waText);
                    whatsappBtn.style.display = 'inline-flex';
               } else {
                    whatsappBtn.style.display = 'none';
               }

               // Live update quick links as the admin types in the textarea
               document.getElementById('modal-reply-body').oninput = function() {
                    const currentText = this.value;
                    const curSubject = document.getElementById('modal-reply-subject').value;
                    document.getElementById('btn-quick-gmail').href = 'https://mail.google.com/mail/?view=cm&fs=1&to=' + encodeURIComponent(data.email) + '&su=' + encodeURIComponent(curSubject) + '&body=' + encodeURIComponent(currentText);
                    document.getElementById('btn-quick-mailto').href = 'mailto:' + encodeURIComponent(data.email) + '?subject=' + encodeURIComponent(curSubject) + '&body=' + encodeURIComponent(currentText);
               };

               replyModal.classList.add('is-open');
               replyModal.setAttribute('aria-hidden', 'false');
               document.body.style.overflow = 'hidden';
          }

          function closeReplyModal() {
               if (!replyModal) return;
               replyModal.classList.remove('is-open');
               replyModal.setAttribute('aria-hidden', 'true');
               document.body.style.overflow = '';
          }

          document.addEventListener('DOMContentLoaded', function() {
               document.querySelectorAll('.js-open-reply-modal').forEach(btn => {
                    btn.addEventListener('click', function() {
                         const data = {
                              id: this.getAttribute('data-id'),
                              name: this.getAttribute('data-name'),
                              email: this.getAttribute('data-email'),
                              phone: this.getAttribute('data-phone'),
                              message: this.getAttribute('data-message'),
                              reply: this.getAttribute('data-reply')
                         };
                         openReplyModal(data);
                    });
               });
          });

          document.addEventListener('keydown', function(e) {
               if (e.key === 'Escape') {
                    closeReplyModal();
               }
          });
     </script>
</body>
</html>
