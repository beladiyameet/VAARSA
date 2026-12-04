<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/helpers.php';
app_session_start();
$cartCount = getCartCount();
?>
<div class="cart">
     <a href="cart.php" class="cart-link">🛒 Cart <span id="cart-count"><?php echo $cartCount; ?></span></a>
</div>
