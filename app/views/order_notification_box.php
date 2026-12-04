<?php if (isset($notificationRole, $notificationCsrfToken) && in_array($notificationRole, ['customer', 'admin'], true)): ?>
    <section class="order-alerts" data-order-alerts data-role="<?php echo htmlspecialchars($notificationRole, ENT_QUOTES, 'UTF-8'); ?>" data-endpoint="<?php echo htmlspecialchars($notificationEndpoint, ENT_QUOTES, 'UTF-8'); ?>" data-csrf-token="<?php echo htmlspecialchars($notificationCsrfToken, ENT_QUOTES, 'UTF-8'); ?>" aria-labelledby="order-alerts-title">
        <div class="order-alerts__header">
            <div class="order-alerts__heading">
                <span class="order-alerts__eyebrow"><?php echo $notificationRole === 'admin' ? 'LIVE STORE ACTIVITY' : 'YOUR VAARSA UPDATES'; ?></span>
                <h2 id="order-alerts-title"><?php echo $notificationRole === 'admin' ? 'Order & product updates' : 'Order updates'; ?></h2>
                <p><?php echo $notificationRole === 'admin' ? 'Order progress and product catalog changes, in one place.' : 'Follow your order from placement through delivery.'; ?></p>
            </div>
            <div class="order-alerts__actions">
                <span class="order-alerts__unread" data-alerts-count hidden></span>
                <button type="button" class="order-alerts__read-all" data-alerts-read-all>Mark all read</button>
                <button type="button" class="order-alerts__clear-all" data-alerts-clear-all aria-label="Clear all notifications" title="Clear all notifications">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M4 7h16M9 7V4h6v3m3 0-.8 13H6.8L6 7m4 3v6m4-6v6"></path>
                    </svg>
                    <span class="store-visually-hidden">Clear all notifications</span>
                </button>
                <span class="order-alerts__live" aria-label="Refreshes automatically"><span></span> Live</span>
            </div>
        </div>
        <div class="order-alerts__list" data-alerts-list aria-live="polite" aria-busy="true">
            <p class="order-alerts__loading">Loading recent activity…</p>
        </div>
        <p class="order-alerts__error" data-alerts-error role="status" hidden></p>
    </section>
<?php endif; ?>
