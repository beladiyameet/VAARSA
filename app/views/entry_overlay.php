<?php
/**
 * Vaarsa — Roots of Trust
 * One-Time Entry Experience Overlay Partial
 *
 * Variables expected:
 *   $entryPageKey  string  'welcome' | 'home'
 *   $entryQuote    string  (optional quote/greeting)
 */

declare(strict_types=1);

$entryPageKey = $entryPageKey ?? 'welcome';
$isHome = ($entryPageKey === 'home');

if (!isset($entryQuote)) {
    $entryQuote = $isHome
        ? 'Step into the marketplace of wholesome farm harvests and certified pantry purity.'
        : 'Welcome to the sanctuary of generational purity and sacred doorstep trust.';
}

$entryPillText = $isHome
    ? 'Doorstep Organic Store &bull; Est. 2026'
    : 'Sacred Earth Stewardship &bull; Est. 2026';
?>
<!-- Immediate Anti-Flicker Script for Returning Session Visitors -->
<script>
    (function () {
        try {
            var key = 'vaarsa_entry_<?= htmlspecialchars($entryPageKey, ENT_QUOTES, 'UTF-8') ?>';
            var isReplay = window.location.search.indexOf('replay=1') !== -1 || window.location.search.indexOf('replay_entry=1') !== -1;
            if (window.sessionStorage && window.sessionStorage.getItem(key) === '1' && !isReplay) {
                document.documentElement.classList.add('vaarsa-entry-skip-immediate');
            }
        } catch (_) {}
    })();
</script>

<!-- Full-Screen One-Time Animated Entry Overlay -->
<div id="vaarsa-entry-overlay" class="vaarsa-entry-overlay" aria-hidden="false" role="dialog" aria-label="Welcome to Vaarsa">
    <div class="vaarsa-entry-backdrop" aria-hidden="true">
        <div class="vaarsa-entry-glow"></div>
        <div class="vaarsa-entry-ring"></div>
        <div class="vaarsa-entry-particles">
            <span class="particle p1"><i class="fa-solid fa-leaf"></i></span>
            <span class="particle p2"><i class="fa-solid fa-seedling"></i></span>
            <span class="particle p3"><i class="fa-solid fa-wheat-awn"></i></span>
            <span class="particle p4"><i class="fa-solid fa-leaf"></i></span>
            <span class="particle p5"><i class="fa-solid fa-sun"></i></span>
            <span class="particle p6"><i class="fa-solid fa-seedling"></i></span>
        </div>
    </div>

    <div class="vaarsa-entry-modal">
        <button type="button" class="vaarsa-entry-skip" id="vaarsa-entry-skip" aria-label="Skip introduction">
            <span>Skip</span>
            <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
            <span class="vaarsa-entry-skip-hint">Esc</span>
        </button>

        <div class="vaarsa-entry-emblem">
            <div class="vaarsa-entry-emblem__halo"></div>
            <div class="vaarsa-entry-emblem__ring"></div>
            <img src="img/vaarsa-logo.png?v=2" alt="Vaarsa — Roots of Trust" class="vaarsa-entry-logo">
        </div>

        <div class="vaarsa-entry-pill">
            <i class="fa-solid fa-seedling" aria-hidden="true"></i>
            <span><?= $entryPillText ?></span>
        </div>

        <div class="vaarsa-entry-title">
            <span class="vaarsa-entry-title__name">VAARSA</span>
            <span class="vaarsa-entry-title__tagline">Roots of Trust &bull; 100% Certified Organic</span>
        </div>

        <div class="vaarsa-entry-divider" aria-hidden="true">
            <span class="line"></span>
            <i class="fa-solid fa-wheat-awn icon"></i>
            <span class="line"></span>
        </div>

        <p class="vaarsa-entry-quote">
            &ldquo;<?= htmlspecialchars($entryQuote, ENT_QUOTES, 'UTF-8') ?>&rdquo;
        </p>

        <div class="vaarsa-entry-progress-wrap" aria-hidden="true">
            <div class="vaarsa-entry-progress-bar" id="vaarsa-entry-progress"></div>
        </div>
    </div>
</div>
