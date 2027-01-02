<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Thank You | Jessie Cane</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../../assets/css/shared.css" />
  <link rel="stylesheet" href="css/customer_dashboard.css" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    .thank-you-container {
      min-height: 80vh;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 40px 20px;
      text-align: center;
    }
    .thank-you-icon {
      font-size: 80px;
      color: #146B33;
      margin-bottom: 20px;
    }
    .thank-you-title {
      font-size: 36px;
      font-weight: 700;
      color: #2E5D47;
      margin-bottom: 15px;
    }
    .thank-you-message {
      font-size: 18px;
      color: #666;
      margin-bottom: 30px;
      max-width: 600px;
    }
    .order-info {
      background: #f8f5e9;
      padding: 20px;
      border-radius: 10px;
      margin-bottom: 30px;
      max-width: 500px;
    }
    .order-info h3 {
      color: #2E5D47;
      margin-bottom: 10px;
    }
    .order-number {
      font-size: 24px;
      font-weight: 700;
      color: #146B33;
    }
    .action-buttons {
      display: flex;
      gap: 15px;
      flex-wrap: wrap;
      justify-content: center;
    }
    .btn {
      padding: 12px 30px;
      border-radius: 8px;
      text-decoration: none;
      font-weight: 600;
      transition: all 0.3s;
      display: inline-block;
    }
    .btn-primary {
      background: #146B33;
      color: white;
    }
    .btn-primary:hover {
      background: #0f4f26;
    }
    .btn-secondary {
      background: #f0f0f0;
      color: #2E5D47;
    }
    .btn-secondary:hover {
      background: #e0e0e0;
    }
  </style>
  <link rel="stylesheet" href="../../assets/css/responsive.css">
</head>
<body>
  <!-- HEADER -->
  <header>
    <div class="left-header">
      <img src="../../assets/images/logo.png" id="drink_logo" alt="Jessie Cane Logo" onerror="this.style.display='none'">
    </div>
    <div class="right-header">
      <a href="../index.php" class="nav-btn">Portal</a>
      <a href="customer_dashboard.php" class="nav-btn">Home</a>
      <a href="drinks.php" class="nav-btn">Menu</a>
      <a href="profile.php" class="nav-btn">Profile</a>
      <a href="inquiry.php" class="nav-btn">Inquiry</a>
    </div>
  </header>

  <div class="thank-you-container">
    <div class="thank-you-icon">
      <i class="fas fa-clock" aria-hidden="true"></i>
    </div>
    <h1 class="thank-you-title">Payment status</h1>
    <p class="thank-you-message" role="status">
      Open your order history to check your payment status.
    </p>
    
    <?php
    $orderId = $_GET['order'] ?? '';
    if ($orderId):
    ?>
    <div class="order-info">
      <h3>Order Number</h3>
      <div class="order-number"><?php echo htmlspecialchars($orderId); ?></div>
      <p style="margin-top: 15px; color: #666; font-size: 14px;">
        You can track your order status in your profile.
      </p>
    </div>
    <?php endif; ?>
    
    <div class="action-buttons">
      <a href="customer_dashboard.php" class="btn btn-primary">
        <i class="fas fa-home"></i> Back to Home
      </a>
      <a href="drinks.php" class="btn btn-secondary">
        <i class="fas fa-shopping-cart"></i> Order More
      </a>
    </div>
  </div>

  <script src="../../assets/js/api-helper.js"></script>
  <script>
    (async function verifyPayment() {
      const order = new URLSearchParams(location.search).get('order');
      if (!order) return;
      const message = document.querySelector('.thank-you-message');
      message.textContent = 'Checking your payment…';
      try {
        const response = await fetch('../../api/api/payments/gcash-verify.php?order_id=' + encodeURIComponent(order), {cache:'no-store'});
        const result = await response.json();
        if (result.success && result.data?.payment_method === 'simulator' && result.data.order_id === order) {
          const outcome = result.data.payment_status;
          document.querySelector('.thank-you-title').textContent = 'Simulation · ' + outcome;
          document.querySelector('.thank-you-icon i').className = outcome === 'Paid' ? 'fas fa-check-circle' : 'fas fa-info-circle';
          message.textContent = 'Demo total ₱' + Number(result.data.amount).toFixed(2) + '. No real charge or pickup.';
          return;
        }
        if (response.ok && result.success && result.data?.status === 'Paid' &&
            result.data.payment_status === 'Paid' && result.data.order_id === order) {
          document.querySelector('.thank-you-icon i').className = 'fas fa-check-circle';
          document.querySelector('.thank-you-title').textContent = 'Thank you for your order!';
          message.textContent = 'Test payment confirmed. No real charge or pickup.';
          const user = JSON.parse(sessionStorage.getItem('currentUser') || '{}');
          const key = (user.email || user.username || 'guest').toLowerCase();
          localStorage.removeItem('saved_cart_' + encodeURIComponent(key));
          return;
        }
      } catch (error) {
        console.warn('Could not verify payment',error);
      }
      message.textContent = 'Test payment pending. Refresh in a moment or check your order history. No real charge was made.';
    })();
  </script>
</body>
</html>

