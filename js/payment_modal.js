const modalTriggers = new Map();
const reducedMotionQuery = window.matchMedia("(prefers-reduced-motion: reduce)");

function showPaymentOptions(productId) {
     const modal = document.getElementById("payment-modal-" + productId);
     const overlay = document.getElementById("modal-overlay");

     if (modal && overlay) {
          modalTriggers.set(String(productId), document.activeElement);
          modal.style.display = "flex"; // Show modal
          overlay.style.display = "block"; // Show overlay
          document.body.classList.add("modal-open");
          document.body.style.overflow = "hidden"; // Disable scrolling
          modal.classList.add("show");
          overlay.classList.add("show");
          modal.setAttribute("aria-hidden", "false");
          const firstFocusable = Array.from(modal.querySelectorAll(
               "a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex='-1'])"
          )).find(element => element instanceof HTMLElement && element.getClientRects().length > 0);
          firstFocusable?.focus();
     } else {
          console.error("Order modal or overlay not found for product: " + productId);
     }
}

function closePaymentOptions(productId) {
     const modal = document.getElementById("payment-modal-" + productId);
     const overlay = document.getElementById("modal-overlay");

     if (modal && overlay) {
          modal.classList.remove("show");
          overlay.classList.remove("show");
          modal.setAttribute("aria-hidden", "true");
          const trigger = modalTriggers.get(String(productId));
          modalTriggers.delete(String(productId));
          if (trigger instanceof HTMLElement && trigger.isConnected) {
               trigger.focus();
          }

          setTimeout(() => {
               modal.style.display = "none";
               overlay.style.display = "none";
               document.body.classList.remove("modal-open");
               document.body.style.overflow = ""; // Restore scrolling
          }, reducedMotionQuery.matches ? 0 : 300);
     } else {
          console.error("Order modal or overlay not found for product: " + productId);
     }
}

const modalOverlay = document.getElementById("modal-overlay");
if (modalOverlay) {
     modalOverlay.addEventListener("click", function () {
          const openModal = document.querySelector(".payment-modal.show");
          if (openModal) {
               closePaymentOptions(openModal.id.replace("payment-modal-", ""));
          }
     });
}

document.addEventListener("keydown", function (event) {
     const openModal = document.querySelector(".payment-modal.show");
     if (!openModal) {
          return;
     }

     if (event.key === "Escape") {
          closePaymentOptions(openModal.id.replace("payment-modal-", ""));
          return;
     }

     if (event.key === "Tab") {
          const focusable = Array.from(openModal.querySelectorAll(
               "a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex='-1'])"
          )).filter(element => element instanceof HTMLElement && element.getClientRects().length > 0);
          if (focusable.length === 0) {
               event.preventDefault();
               return;
          }
          const first = focusable[0];
          const last = focusable[focusable.length - 1];
          if (event.shiftKey && (document.activeElement === first || !openModal.contains(document.activeElement))) {
               event.preventDefault();
               last.focus();
          } else if (!event.shiftKey && (document.activeElement === last || !openModal.contains(document.activeElement))) {
               event.preventDefault();
               first.focus();
          }
     }
});

function adjustModalQty(productId, delta, unitPrice) {
     const qtyInput = document.getElementById('qty-' + productId);
     const totalDisplay = document.getElementById('modal-total-' + productId);
     if (!qtyInput) return;
     let qty = parseInt(qtyInput.value, 10) || 1;
     qty = Math.max(1, Math.min(100, qty + delta));
     qtyInput.value = qty;
     if (totalDisplay) {
          const total = (qty * unitPrice).toFixed(2);
          totalDisplay.textContent = '₹' + Number(total).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
     }
}

