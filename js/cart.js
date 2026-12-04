document.addEventListener("DOMContentLoaded", function () {
     document.querySelectorAll('.remove-btn').forEach(button => {
          button.addEventListener('click', function () {
               let productId = this.getAttribute('data-product-id');

               fetch('remove_cart.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'product_id=' + encodeURIComponent(productId)
               })
                    .then(response => response.json())
                    .then(data => {
                         if (data.success) {
                              // ✅ Remove item row from table without full reload
                              let row = button.closest('tr');
                              row.remove();

                              // ✅ Update total price dynamically
                              let totalAmountElement = document.getElementById('totalAmount');
                              if (totalAmountElement) {
                                   totalAmountElement.textContent = "₹" + data.totalAmount;
                              }

                              // ✅ Show message if cart is empty
                              if (document.querySelectorAll('tbody tr').length === 0) {
                                   document.querySelector('.cart-container').innerHTML = "<h2>Your cart is empty! 🛒</h2>";
                              }
                         } else {
                              alert("Error removing item.");
                         }
                    })
                    .catch(error => console.error("Error:", error));
          });
     });
});
