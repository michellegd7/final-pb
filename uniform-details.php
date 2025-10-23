<?php
session_name('customer');
include 'database.php';
session_start();
if (!isset($_SESSION['username'])) {
  header("Location: login.php");
  exit();
}

$orderSuccess = isset($_GET['order']) && $_GET['order'] === 'success';
$school_id = isset($_GET['school_id']) ? intval($_GET['school_id']) : 0;
$user = $_SESSION['username'];

$query = "SELECT * FROM uniform_options WHERE school_id = ?";
$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "i", $school_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$uniforms = [];
while ($row = mysqli_fetch_assoc($result)) {
  $uniforms[] = $row;
}

// PayPal Configuration
define('PAYPAL_CLIENT_ID', 'Ad0jyZPG1bHR0wscGdYQqlX7AKF-Xr_F6JCKcJere-ZQRhC0PoDeH5_4InO2DrFV17eMD2byS6tPtvhp');
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <title>Uniform Options</title>
  <link rel="stylesheet" href="uniform-details.css" />

  <!-- PayPal SDK - USD currency for testing -->
  <script src="https://www.paypal.com/sdk/js?client-id=<?= PAYPAL_CLIENT_ID ?>&buyer-country=US&currency=USD&components=buttons&enable-funding=venmo,paylater,card"></script>
</head>

<body>
  <div class="container">
    <h2>Choose Your Uniform</h2>

    <?php if ($orderSuccess): ?>
      <div class="success">✅ Order placed successfully!</div>
      <a href="uni_offered.php" class="back">⬅️ Back</a>
    <?php endif; ?>

    <?php if (!empty($uniforms)): ?>
      <form method="POST" action="submit-order.php" id="order-form">
        <label>Uniform Type</label>
        <select name="uniform_type" id="uniform-select" onchange="updateSizes()">
          <?php foreach ($uniforms as $uniform): ?>
            <option value="<?= htmlspecialchars($uniform['uniform_name']) ?>"
              data-id="<?= $uniform['id'] ?>"
              data-sizes="<?= htmlspecialchars($uniform['available_sizes']) ?>"
              data-price-xs="<?= $uniform['price_xs'] ?>"
              data-price-s="<?= $uniform['price_s'] ?>"
              data-price-m="<?= $uniform['price_m'] ?>"
              data-price-l="<?= $uniform['price_l'] ?>"
              data-price-xl="<?= $uniform['price_xl'] ?>"
              data-stock-xs="<?= $uniform['stock_xs'] ?>"
              data-stock-s="<?= $uniform['stock_s'] ?>"
              data-stock-m="<?= $uniform['stock_m'] ?>"
              data-stock-l="<?= $uniform['stock_l'] ?>"
              data-stock-xl="<?= $uniform['stock_xl'] ?>">
              <?= htmlspecialchars($uniform['uniform_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <label>Size</label>
        <select name="size" id="size-select" onchange="updatePrice()"></select>
        <div class="stock-info" id="stock-info"></div>

        <label>Quantity</label>
        <div class="quantity-selector">
          <button type="button" class="qty-btn" id="qty-minus" onclick="changeQty(-1)">−</button>
          <input type="number" name="quantity" id="qty-input" class="qty-input" value="1" min="1" max="99" readonly>
          <button type="button" class="qty-btn" id="qty-plus" onclick="changeQty(1)">+</button>
        </div>

        <label>Price per Item</label>
        <div class="price-display-box">
          <span class="price-label">₱</span>
          <span class="price" id="price-display">0.00</span>
        </div>

        <div id="custom-size" style="display: none;">
          <label>Custom Measurements</label>
          <input type="text" name="custom_size" placeholder="e.g., Chest: 34in, Waist: 28in">
          <div class="custom-dp-note">
            <strong>Note:</strong> For custom orders, a fixed downpayment of ₱500.00 is required. Final price will be determined after measurements review.
          </div>
        </div>

        <!-- Downpayment -->
        <div class="downpayment-box" id="downpayment-box">
          <h4>Downpayment</h4>
          <div class="btn-group" id="dp-btn-group">
            <button type="button" class="active" id="dp-full" onclick="setDP('full', event)">Full</button>
            <button type="button" id="dp-50" onclick="setDP('50', event)">50%</button>
          </div>

          <div class="breakdown">
            <div class="row">
              <span>Total Amount:</span>
              <span id="totalAmount">₱0.00</span>
            </div>
            <div class="row">
              <span>Downpayment:</span>
              <span id="dp-amount">₱0.00</span>
            </div>
            <div class="row">
              <span>Balance:</span>
              <span id="balance">₱0.00</span>
            </div>
          </div>
        </div>

        <!-- Payment Method -->
        <div class="payment-box">
          <label>Payment Method</label>
          <div class="payment-option" id="pay-cash-option" onclick="selectPay('cash')">
            <input type="radio" name="payment_method" value="cash" id="pay-cash" required>
            <span>💵 Cash</span>
          </div>
          <div class="payment-option" id="pay-paypal-option" onclick="selectPay('paypal')">
            <input type="radio" name="payment_method" value="paypal" id="pay-paypal" required>
            <span>💳 PayPal</span>
          </div>
        </div>

        <!-- PayPal Button Container -->
        <div id="paypal-button-container" style="display: none; margin-top: 20px;"></div>

        <!-- Hidden fields for submit-order.php -->
        <input type="hidden" name="selected_price" id="selected-price" value="0.00">
        <input type="hidden" name="downpayment" id="downpayment-input" value="0.00">
        <input type="hidden" name="school_id" value="<?= $school_id ?>">
        <input type="hidden" name="uniform_id" id="uniform-id-input" value="0">
        <input type="hidden" name="paypal_order_id" id="paypal-order-id" value="">
        <input type="hidden" name="paypal_payer_id" id="paypal-payer-id" value="">

        <button type="submit" id="submit-btn">Submit Order</button>
      </form>
    <?php else: ?>
      <p>No uniforms available.</p>
    <?php endif; ?>
  </div>

  <script>
    let currentPrice = 0;
    let currentStock = 0;
    let dpType = 'full';
    let isOutOfStock = false;
    let isCustomSize = false;
    let currentUniformId = 0;
    let paypalButtonsRendered = false;
    const CUSTOM_DOWNPAYMENT = 500.00;
    const PHP_TO_USD = 0.018; // Approximate conversion rate (1 PHP = 0.018 USD)

    function changeQty(change) {
      if (isOutOfStock || isCustomSize) return;

      const input = document.getElementById('qty-input');
      let qty = parseInt(input.value) || 1;
      qty += change;
      if (qty < 1) qty = 1;
      if (qty > currentStock) qty = currentStock;
      if (qty > 99) qty = 99;
      input.value = qty;
      updateBreakdown();

      // Re-render PayPal buttons if active with new amount
      if (document.getElementById('pay-paypal').checked) {
        paypalButtonsRendered = false;
        renderPayPalButtons();
      }
    }

    function updateSizes() {
      const uniformSelect = document.getElementById('uniform-select');
      const selectedOption = uniformSelect.options[uniformSelect.selectedIndex];

      currentUniformId = parseInt(selectedOption.getAttribute('data-id')) || 0;
      document.getElementById('uniform-id-input').value = currentUniformId;

      const sizesStr = selectedOption.getAttribute('data-sizes');
      const sizes = sizesStr.split(',').map(s => s.trim());

      const sizeSelect = document.getElementById('size-select');
      sizeSelect.innerHTML = '';

      sizes.forEach(size => {
        const priceAttr = 'data-price-' + size.toLowerCase();
        const stockAttr = 'data-stock-' + size.toLowerCase();
        const price = parseFloat(selectedOption.getAttribute(priceAttr)) || 0;
        const stock = parseInt(selectedOption.getAttribute(stockAttr)) || 0;

        const opt = document.createElement('option');
        opt.value = size;
        opt.textContent = size + ' - ₱' + price.toFixed(2);
        opt.setAttribute('data-price', price);
        opt.setAttribute('data-stock', stock);

        if (stock === 0) {
          opt.textContent += ' (Out of Stock)';
          opt.disabled = true;
        }

        sizeSelect.appendChild(opt);
      });

      const custom = document.createElement('option');
      custom.value = 'custom';
      custom.textContent = 'Customize';
      custom.setAttribute('data-price', '0');
      custom.setAttribute('data-stock', '999');
      sizeSelect.appendChild(custom);

      updatePrice();
    }

    function updatePrice() {
      const select = document.getElementById('size-select');
      const opt = select.options[select.selectedIndex];
      const size = select.value;

      isCustomSize = (size === 'custom');

      if (isCustomSize) {
        document.getElementById('custom-size').style.display = 'block';
        currentPrice = 0;
        currentStock = 999;
        isOutOfStock = false;
        document.getElementById('dp-btn-group').style.display = 'none';
      } else {
        document.getElementById('custom-size').style.display = 'none';
        document.getElementById('dp-btn-group').style.display = 'flex';
        currentPrice = parseFloat(opt.getAttribute('data-price')) || 0;
        currentStock = parseInt(opt.getAttribute('data-stock')) || 0;
        isOutOfStock = currentStock === 0;
      }

      const stockInfo = document.getElementById('stock-info');
      if (!isCustomSize) {
        if (currentStock === 0) {
          stockInfo.textContent = '⚠️ Out of Stock';
          stockInfo.className = 'stock-info out-of-stock';
        } else if (currentStock < 5) {
          stockInfo.textContent = '⚠️ Only ' + currentStock + ' items left in stock';
          stockInfo.className = 'stock-info low-stock';
        } else {
          stockInfo.textContent = currentStock + ' items available';
          stockInfo.className = 'stock-info';
        }
      } else {
        stockInfo.textContent = '';
      }

      const qtyInput = document.getElementById('qty-input');
      if (isOutOfStock) {
        qtyInput.value = 0;
        qtyInput.max = 0;
      } else if (isCustomSize) {
        qtyInput.value = 1;
        qtyInput.max = 99;
      } else {
        qtyInput.value = 1;
        qtyInput.max = Math.min(currentStock, 99);
      }

      document.getElementById('qty-minus').disabled = isOutOfStock || isCustomSize;
      document.getElementById('qty-plus').disabled = isOutOfStock || isCustomSize;

      if (!isCustomSize) {
        document.getElementById('dp-full').disabled = isOutOfStock;
        document.getElementById('dp-50').disabled = isOutOfStock;
      }

      const cashOption = document.getElementById('pay-cash-option');
      const paypalOption = document.getElementById('pay-paypal-option');
      const cashRadio = document.getElementById('pay-cash');
      const paypalRadio = document.getElementById('pay-paypal');

      if (isOutOfStock) {
        cashOption.classList.add('disabled');
        paypalOption.classList.add('disabled');
        cashRadio.disabled = true;
        paypalRadio.disabled = true;
      } else {
        cashOption.classList.remove('disabled');
        paypalOption.classList.remove('disabled');
        cashRadio.disabled = false;
        paypalRadio.disabled = false;
      }

      const submitBtn = document.getElementById('submit-btn');
      if (isOutOfStock) {
        submitBtn.textContent = 'Out of Stock';
        submitBtn.disabled = true;
        submitBtn.classList.add('out-of-stock-btn');
      } else {
        submitBtn.textContent = 'Submit Order';
        submitBtn.disabled = false;
        submitBtn.classList.remove('out-of-stock-btn');
      }

      const priceDisplay = document.getElementById('price-display');
      const selectedPriceInput = document.getElementById('selected-price');

      if (isCustomSize) {
        priceDisplay.textContent = 'To be determined';
        priceDisplay.style.color = '#666';
        selectedPriceInput.value = '0';
      } else {
        priceDisplay.textContent = currentPrice.toFixed(2);
        priceDisplay.style.color = '#2a9d8f';
        selectedPriceInput.value = currentPrice.toFixed(2);
      }

      updateBreakdown();
    }

    function setDP(type, event) {
      if (isOutOfStock || isCustomSize) return;
      event.preventDefault();
      const buttons = document.querySelectorAll('.btn-group button');
      for (let i = 0; i < buttons.length; i++) {
        buttons[i].classList.remove('active');
      }
      event.target.classList.add('active');
      dpType = type;
      updateBreakdown();

      // Re-render PayPal buttons if active with new amount
      if (document.getElementById('pay-paypal').checked) {
        paypalButtonsRendered = false;
        renderPayPalButtons();
      }
    }

    function updateBreakdown() {
      if (isCustomSize) {
        document.getElementById('totalAmount').textContent = 'To be determined';
        document.getElementById('dp-amount').textContent = '₱' + CUSTOM_DOWNPAYMENT.toFixed(2);
        document.getElementById('balance').textContent = 'To be determined';
        document.getElementById('downpayment-input').value = CUSTOM_DOWNPAYMENT.toFixed(2);
        return;
      }

      if (isOutOfStock) {
        document.getElementById('totalAmount').textContent = '₱0.00';
        document.getElementById('dp-amount').textContent = '₱0.00';
        document.getElementById('balance').textContent = '₱0.00';
        document.getElementById('downpayment-input').value = '0.00';
        return;
      }

      const qty = parseInt(document.getElementById('qty-input').value) || 0;
      const totalAmount = currentPrice * qty;

      let dp = 0;
      if (dpType === 'full') {
        dp = totalAmount;
      } else if (dpType === '50') {
        dp = totalAmount * 0.5;
      }

      const balance = totalAmount - dp;

      document.getElementById('totalAmount').textContent = '₱' + totalAmount.toFixed(2);
      document.getElementById('dp-amount').textContent = '₱' + dp.toFixed(2);
      document.getElementById('balance').textContent = '₱' + balance.toFixed(2);
      document.getElementById('downpayment-input').value = dp.toFixed(2);
    }

    function selectPay(method) {
      if (isOutOfStock) return;
      const options = document.querySelectorAll('.payment-option');
      for (let i = 0; i < options.length; i++) {
        options[i].classList.remove('selected');
      }
      const radio = document.getElementById('pay-' + method);
      radio.checked = true;
      radio.closest('.payment-option').classList.add('selected');
      updatePaymentUI();
    }

    function updatePaymentUI() {
      const paypalRadio = document.getElementById('pay-paypal');
      const paypalContainer = document.getElementById('paypal-button-container');
      const submitBtn = document.getElementById('submit-btn');

      if (paypalRadio.checked && !isOutOfStock) {
        paypalContainer.style.display = 'block';
        submitBtn.style.display = 'none';

        if (!paypalButtonsRendered) {
          renderPayPalButtons();
        }
      } else {
        paypalContainer.style.display = 'none';
        submitBtn.style.display = 'block';
      }
    }

    function renderPayPalButtons() {
      const container = document.getElementById('paypal-button-container');
      container.innerHTML = '';

      const downpaymentPHP = parseFloat(document.getElementById('downpayment-input').value);

      if (downpaymentPHP <= 0) {
        container.innerHTML = '<p style="color: red;">Invalid payment amount. Please select a valid size and quantity.</p>';
        return;
      }

      // Convert PHP to USD for PayPal
      const downpaymentUSD = (downpaymentPHP * PHP_TO_USD).toFixed(2);

      paypal.Buttons({
        style: {
          layout: 'vertical',
          color: 'blue',
          shape: 'rect',
          label: 'paypal'
        },

        createOrder: function(data, actions) {
          return actions.order.create({
            purchase_units: [{
              amount: {
                currency_code: 'USD',
                value: downpaymentUSD
              },
              description: 'School Uniform Order - Downpayment (₱' + downpaymentPHP.toFixed(2) + ' PHP)'
            }]
          });
        },

        onApprove: function(data, actions) {
          return actions.order.capture().then(function(details) {
            // Store PayPal transaction details
            document.getElementById('paypal-order-id').value = data.orderID;
            document.getElementById('paypal-payer-id').value = details.payer.payer_id;

            // Show processing message
            container.innerHTML = '<div style="text-align: center; padding: 20px; background: #d4edda; border: 1px solid #c3e6cb; border-radius: 5px; color: #155724;"><strong>✓ Payment Successful!</strong><br>Processing your order...</div>';

            // Submit the form
            setTimeout(function() {
              document.getElementById('order-form').submit();
            }, 1000);
          });
        },

        onError: function(err) {
          console.error('PayPal Error:', err);
          container.innerHTML = '<div style="text-align: center; padding: 20px; background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 5px; color: #721c24;"><strong>✗ Payment Failed</strong><br>Please try again or select Cash payment.</div>';
        },

        onCancel: function(data) {
          container.innerHTML = '<div style="text-align: center; padding: 20px; background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 5px; color: #856404;"><strong>Payment Cancelled</strong><br>You can try again when ready.</div>';
        }
      }).render('#paypal-button-container');

      paypalButtonsRendered = true;
    }

    document.getElementById('order-form').addEventListener('submit', function(e) {
      const paypalRadio = document.getElementById('pay-paypal');

      // Prevent submission if PayPal is selected but not completed
      if (paypalRadio.checked && !document.getElementById('paypal-order-id').value) {
        e.preventDefault();
        alert('Please complete PayPal payment first.');
        return false;
      }

      if (isOutOfStock) {
        e.preventDefault();
        alert('This item is currently out of stock. Please select a different size or uniform.');
        return false;
      }

      if (isCustomSize) {
        const customSizeInput = document.querySelector('input[name="custom_size"]');
        if (!customSizeInput.value.trim()) {
          e.preventDefault();
          alert('Please enter your custom measurements before submitting.');
          customSizeInput.focus();
          return false;
        }
      }
    });

    // Initialize on page load
    updateSizes();
  </script>

  <style>
    .price-display-box {
      display: flex;
      align-items: baseline;
      gap: 5px;
      padding: 15px;
      background: #f8f9fa;
      border: 2px solid #e9ecef;
      border-radius: 8px;
      margin-bottom: 20px;
    }

    .price-label {
      font-size: 24px;
      font-weight: 600;
      color: #2a9d8f;
    }

    .price {
      font-size: 32px;
      font-weight: 700;
      color: #2a9d8f;
    }

    .payment-option {
      cursor: pointer;
      padding: 15px;
      border: 2px solid #ddd;
      border-radius: 8px;
      margin-bottom: 10px;
      transition: all 0.3s;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .payment-option:hover:not(.disabled) {
      border-color: #2a9d8f;
      background: #f0f9f8;
    }

    .payment-option.selected {
      border-color: #2a9d8f;
      background: #e6f7f5;
    }

    .payment-option.disabled {
      opacity: 0.5;
      cursor: not-allowed;
      background: #f5f5f5;
    }

    .payment-option input[type="radio"] {
      width: 20px;
      height: 20px;
      cursor: pointer;
    }

    .payment-option span {
      font-size: 16px;
      font-weight: 500;
    }
  </style>
</body>

</html>