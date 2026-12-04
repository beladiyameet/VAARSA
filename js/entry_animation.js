/**
 * Vaarsa — Roots of Trust
 * One-Time Entry Animation Controller
 * Handles Welcome Page and Home Page entrance lifecycle
 */

(function () {
  'use strict';

  function initEntryAnimation() {
    var overlay = document.getElementById('vaarsa-entry-overlay');
    if (!overlay) return;

    var pageKey = document.body.dataset.entryKey || (window.location.pathname.indexOf('welcome') !== -1 ? 'welcome' : 'home');
    var storageKey = 'vaarsa_entry_' + pageKey;
    var searchParams = new URLSearchParams(window.location.search);
    var isReplay = searchParams.get('replay') === '1' || searchParams.get('replay_entry') === '1';

    var hasSeen = false;
    try {
      hasSeen = window.sessionStorage.getItem(storageKey) === '1';
    } catch (_) {
      hasSeen = false;
    }

    // If already seen and not explicitly requesting a replay, dismiss immediately without animation
    if (hasSeen && !isReplay) {
      document.documentElement.classList.add('vaarsa-entry-skip-immediate');
      if (overlay.parentNode) {
        overlay.parentNode.removeChild(overlay);
      }
      document.body.classList.add('vaarsa-page-entered');
      return;
    }

    // Lock body scroll while splash entrance is playing
    var originalOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    var hasDismissed = false;
    var autoTimer = null;

    function dismissEntry(immediate) {
      if (hasDismissed) return;
      hasDismissed = true;

      if (autoTimer) {
        clearTimeout(autoTimer);
        autoTimer = null;
      }

      try {
        window.sessionStorage.setItem(storageKey, '1');
      } catch (_) {}

      document.body.style.overflow = originalOverflow || '';
      document.body.classList.add('vaarsa-page-entered');

      if (immediate) {
        overlay.style.display = 'none';
        if (overlay.parentNode) {
          overlay.parentNode.removeChild(overlay);
        }
        window.dispatchEvent(new CustomEvent('vaarsa:entry-complete', { detail: { pageKey: pageKey, immediate: true } }));
        return;
      }

      overlay.classList.add('is-leaving');
      window.dispatchEvent(new CustomEvent('vaarsa:entry-complete', { detail: { pageKey: pageKey, immediate: false } }));

      setTimeout(function () {
        overlay.style.display = 'none';
        if (overlay.parentNode) {
          overlay.parentNode.removeChild(overlay);
        }
      }, 700);
    }

    // Skip button
    var skipBtn = document.getElementById('vaarsa-entry-skip');
    if (skipBtn) {
      skipBtn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        dismissEntry(false);
      });
    }

    // Keyboard support: Escape key skips
    function handleKeydown(e) {
      if (e.key === 'Escape' || e.keyCode === 27) {
        window.removeEventListener('keydown', handleKeydown);
        dismissEntry(false);
      }
    }
    window.addEventListener('keydown', handleKeydown);

    // Auto-dismiss after 2.3 seconds
    autoTimer = setTimeout(function () {
      dismissEntry(false);
    }, 2300);

    // Global replay helper for easy testing / re-viewing
    window.replayVaarsaEntryAnimation = function () {
      try {
        window.sessionStorage.removeItem(storageKey);
      } catch (_) {}
      var url = new URL(window.location.href);
      url.searchParams.set('replay', '1');
      window.location.href = url.toString();
    };
  }

  // Bind any elements requesting replay
  document.addEventListener('click', function (e) {
    var trigger = e.target.closest('[data-replay-entry]');
    if (trigger) {
      e.preventDefault();
      var key = trigger.getAttribute('data-replay-entry') || (window.location.pathname.indexOf('welcome') !== -1 ? 'welcome' : 'home');
      try {
        window.sessionStorage.removeItem('vaarsa_entry_' + key);
      } catch (_) {}
      var url = new URL(window.location.href);
      url.searchParams.set('replay', '1');
      window.location.href = url.toString();
    }
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initEntryAnimation);
  } else {
    initEntryAnimation();
  }
})();
