<?php

declare(strict_types=1);

require_once __DIR__ . '/../site_content.php';

$waEnabled = getSiteContent($conn, 'home_whatsapp_enabled', '1') === '1';
$waNumber = preg_replace('/\D/', '', (string) getSiteContent($conn, 'home_whatsapp_number', '919876543210'));
$waMessage = (string) getSiteContent($conn, 'home_whatsapp_message', 'Hello Vaarsa Support, I have an inquiry about my organic harvest order.');

if ($waEnabled && $waNumber !== ''):
    $waUrl = 'https://wa.me/' . $waNumber . '?text=' . rawurlencode($waMessage);
?>
<!-- Vaarsa Live WhatsApp Support Floating Widget -->
<aside class="vaarsa-whatsapp-widget" aria-label="Customer Support">
    <a href="<?= htmlspecialchars($waUrl, ENT_QUOTES, 'UTF-8') ?>"
       class="vaarsa-whatsapp-btn"
       target="_blank"
       rel="noopener noreferrer"
       aria-label="Chat with Vaarsa Support on WhatsApp"
       title="Chat with Vaarsa Support on WhatsApp">
        <span class="vaarsa-whatsapp-tooltip">Chat with us</span>
        <svg class="vaarsa-whatsapp-icon" viewBox="0 0 32 32" width="30" height="30" fill="currentColor" aria-hidden="true">
            <path d="M16 2a13.9 13.9 0 0 0-12 20.9L2 30l7.3-1.9A13.9 13.9 0 1 0 16 2zm0 25.5a11.5 11.5 0 0 1-5.9-1.6l-.4-.2-4.4 1.1 1.2-4.3-.3-.4A11.6 11.6 0 1 1 16 27.5zm6.4-8.7c-.3-.2-2-1-2.3-1.1-.3-.1-.5-.2-.7.2-.2.3-.8 1.1-1 1.3-.2.2-.4.2-.7 0a9.2 9.2 0 0 1-2.7-1.7 10.2 10.2 0 0 1-1.9-2.3c-.2-.3 0-.5.2-.7l.5-.6c.2-.2.2-.4.3-.6 0-.2 0-.4-.1-.6s-.7-1.7-1-2.3c-.3-.6-.6-.5-.8-.5h-.7c-.2 0-.6.1-.9.4s-1.2 1.2-1.2 2.8 1.2 3.2 1.4 3.4c.2.3 2.4 3.7 5.9 5.2.8.4 1.5.6 2 .7.8.3 1.6.2 2.2.1.7-.1 2-.8 2.3-1.6.3-.8.3-1.5.2-1.6-.1-.1-.3-.2-.6-.4z"/>
        </svg>
    </a>
</aside>
<style>
.vaarsa-whatsapp-widget {
    position: fixed;
    bottom: 24px;
    right: 24px;
    z-index: 1040;
    margin: 0;
    padding: 0;
    pointer-events: none;
}
.vaarsa-whatsapp-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 54px;
    height: 54px;
    border-radius: 50%;
    background: #25D366;
    color: #ffffff !important;
    text-decoration: none;
    box-shadow: 0 4px 18px rgba(37, 211, 102, 0.45);
    transition: transform 0.22s ease, box-shadow 0.22s ease;
    position: relative;
    pointer-events: auto;
}
.vaarsa-whatsapp-btn:hover {
    transform: scale(1.08);
    box-shadow: 0 8px 24px rgba(37, 211, 102, 0.6);
    color: #ffffff;
}
.vaarsa-whatsapp-tooltip {
    position: absolute;
    right: calc(100% + 12px);
    background: #1e3822;
    color: #fff;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
    opacity: 0;
    pointer-events: none;
    transform: translateX(8px);
    transition: opacity 0.2s ease, transform 0.2s ease;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    font-family: Arial, sans-serif;
}
.vaarsa-whatsapp-btn:hover .vaarsa-whatsapp-tooltip {
    opacity: 1;
    transform: translateX(0);
}
@media (max-width: 768px) {
    .vaarsa-whatsapp-widget {
        bottom: 18px;
        right: 18px;
    }
    .vaarsa-whatsapp-btn {
        width: 48px;
        height: 48px;
    }
    .vaarsa-whatsapp-icon {
        width: 26px;
        height: 26px;
    }
    .vaarsa-whatsapp-tooltip {
        display: none;
    }
}
</style>
<?php endif; ?>
