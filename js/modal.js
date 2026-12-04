document.addEventListener("DOMContentLoaded", function () {
    var modal = document.getElementById("myModal");
    var closeModal = document.querySelector(".close");
    var addToCartButtons = document.querySelectorAll(".add-to-cart");
    var cartCount = document.getElementById("cart-count");
    var modalAddToCartButton = document.getElementById("modalAddToCart");
    var modalQuantity = document.getElementById("modalQuantity");
    var toast = document.getElementById("store-toast");
    var toastTimer;
    var returnFocusElement = null;

    if (!modal || !closeModal || !cartCount || !modalAddToCartButton || !modalQuantity) {
       console.error("Cart modal is missing required elements.");
       return;
    }

    let selectedProductId = null;
    let selectedTable = null;
    let selectedProductName = "";
    let selectedCsrfToken = "";

    function showMessage(message, isError) {
        if (typeof window.showVaarsaToast === "function") {
            window.showVaarsaToast(message, {
                type: isError ? "error" : "success",
                icon: isError ? "fa-triangle-exclamation" : "fa-basket-shopping",
                actionText: isError ? null : "View Basket →",
                actionUrl: isError ? null : "cart.php"
            });
            return;
        }

        if (!toast) {
            if (isError) console.error(message);
            return;
        }

        toast.textContent = message;
        toast.classList.toggle("is-error", Boolean(isError));
        toast.classList.add("is-visible");
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(function () {
            toast.classList.remove("is-visible", "is-error");
        }, 2600);
    }

    function closeDialog() {
        modal.style.display = "none";
        modal.setAttribute("aria-hidden", "true");
        document.body.style.overflow = "";
        if (returnFocusElement instanceof HTMLElement && returnFocusElement.isConnected) {
            returnFocusElement.focus();
        }
        returnFocusElement = null;
    }

    document.addEventListener("click", function (event) {
        var button = event.target.closest(".add-to-cart");
        if (!button) {
            return;
        }
        event.preventDefault();
        returnFocusElement = button;

        selectedProductId = button.getAttribute("data-id");
        selectedTable = button.getAttribute("data-table");
        selectedCsrfToken = button.getAttribute("data-csrf-token") || "";
        var productImg = button.getAttribute("data-product-img");
        var productName = button.getAttribute("data-product-name");
        var productPrice = button.getAttribute("data-product-price");
        var productRealPrice = button.getAttribute("data-product-real-price");
        selectedProductName = productName || "";

        if (!selectedProductId || !selectedTable || !productImg || !productName || productPrice === null || productRealPrice === null) {
            showMessage("This product is missing required details.", true);
            return;
        }

        document.getElementById("modalImg").src = productImg;
        document.getElementById("modalImg").alt = productName;
        document.getElementById("modalTitle").innerText = productName;
        document.getElementById("modalPrice").innerText = productPrice + " ₹/kg";
        document.getElementById("modalRealPrice").innerText = productRealPrice + " ₹";

        modal.style.display = "flex";
        modal.setAttribute("aria-hidden", "false");
        document.body.style.overflow = "hidden";
        modalQuantity.focus();
    });

    modalAddToCartButton.addEventListener("click", async function () {
        const quantity = Number(modalQuantity.value);
        if (!Number.isSafeInteger(quantity) || quantity < 1 || quantity > 100) {
            modalQuantity.setCustomValidity("Enter a whole quantity between 1 and 100.");
            modalQuantity.reportValidity();
            modalQuantity.setCustomValidity("");
            return;
        }
        if (!selectedProductId || !selectedTable || !selectedCsrfToken) {
            showMessage("Select a product before adding it to your cart.", true);
            return;
        }

        modalAddToCartButton.disabled = true;
        modalAddToCartButton.textContent = "Adding...";
        try {
            const response = await fetch("add_to_cart.php", {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body: new URLSearchParams({
                    id: selectedProductId,
                    table: selectedTable,
                    quantity: String(quantity),
                    csrf_token: selectedCsrfToken
                })
            });
            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || "Unable to add this product to the cart.");
            }

            cartCount.textContent = String(data.cartCount);
            showMessage(`${selectedProductName} added to your cart.`);
            closeDialog();
        } catch (error) {
            console.error("Unable to add product to cart.", error);
            showMessage(error.message || "Unable to add this product to the cart.", true);
        } finally {
            modalAddToCartButton.disabled = false;
            modalAddToCartButton.textContent = "Add to cart";
        }
    });

    closeModal.addEventListener("click", closeDialog);

    modal.addEventListener("click", function (event) {
        if (event.target === modal) closeDialog();
    });
    document.addEventListener("keydown", function (event) {
        if (modal.style.display !== "flex") return;

        if (event.key === "Escape") {
            closeDialog();
            return;
        }

        if (event.key === "Tab") {
            const focusable = Array.from(modal.querySelectorAll(
                "a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex='-1'])"
            )).filter(element => element instanceof HTMLElement && element.getClientRects().length > 0);
            if (focusable.length === 0) {
                event.preventDefault();
                return;
            }
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && (document.activeElement === first || !modal.contains(document.activeElement))) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !modal.contains(document.activeElement))) {
                event.preventDefault();
                first.focus();
            }
        }
    });
});
