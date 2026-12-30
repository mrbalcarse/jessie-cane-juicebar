<?php
function ensureTwoFATable($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS cashier_login_2fa (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cashier_id INT NOT NULL,
        cashier_email VARCHAR(120) NOT NULL,
        branch VARCHAR(40) NOT NULL,
        otp_code VARCHAR(10) NOT NULL,
        status ENUM('pending','used','expired') NOT NULL DEFAULT 'pending',
        attempts INT NOT NULL DEFAULT 0,
        admin_seen TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME NOT NULL,
        verified_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $conn->query($sql);
}

function resolveBranchByEmail($email, $conn) {

    if ($conn && !$conn->connect_error) {
        $checkStmt = $conn->prepare("SELECT branch_id FROM cashiers WHERE email = ?");
        if ($checkStmt) {
            $checkStmt->bind_param("s", $email);
            $checkStmt->execute();
            if (method_exists($checkStmt, 'get_result')) {
                $checkResult = $checkStmt->get_result();
                if ($checkRow = $checkResult->fetch_assoc()) {
                    $checkStmt->close();
                    return ((int)$checkRow['branch_id'] === 1) ? 'fairview' : 'sjdm';
                }
            }
            $checkStmt->close();
        }
    }

    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ob_start();
    error_reporting(0);
    ini_set('display_errors', 0);
    header('Content-Type: application/json');

    $conn = null;
    require __DIR__ . '/../db_connect.php';
    if (!$conn || $conn->connect_error) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Database unavailable.']);
        exit;
    }

    ensureTwoFATable($conn);

    $action = isset($_POST['action']) ? trim($_POST['action']) : 'init_login';

    try {
        if ($action === 'verify_2fa') {
            $requestId = isset($_POST['request_id']) ? (int)$_POST['request_id'] : 0;
            $otp = isset($_POST['otp']) ? trim($_POST['otp']) : '';
            if ($requestId <= 0 || $otp === '') {
                ob_clean();
                echo json_encode(['success' => false, 'message' => 'OTP verification data is required.']);
                exit;
            }

            $stmt = $conn->prepare("SELECT * FROM cashier_login_2fa WHERE id = ? LIMIT 1");
            $stmt->bind_param("i", $requestId);
            $stmt->execute();
            $result = method_exists($stmt, 'get_result') ? $stmt->get_result() : null;
            $request = $result ? $result->fetch_assoc() : null;
            $stmt->close();

            if (!$request || $request['status'] !== 'pending') {
                ob_clean();
                echo json_encode(['success' => false, 'message' => '2FA request is no longer valid.']);
                exit;
            }
            if (strtotime($request['expires_at']) < time()) {
                $expireStmt = $conn->prepare("UPDATE cashier_login_2fa SET status = 'expired' WHERE id = ?");
                $expireStmt->bind_param("i", $requestId);
                $expireStmt->execute();
                $expireStmt->close();
                ob_clean();
                echo json_encode(['success' => false, 'message' => 'OTP expired. Please login again.']);
                exit;
            }
            if ((int)$request['attempts'] >= 5) {
                ob_clean();
                echo json_encode(['success' => false, 'message' => 'Too many attempts. Please login again.']);
                exit;
            }
            if (!hash_equals($request['otp_code'], $otp)) {
                $attemptStmt = $conn->prepare("UPDATE cashier_login_2fa SET attempts = attempts + 1 WHERE id = ?");
                $attemptStmt->bind_param("i", $requestId);
                $attemptStmt->execute();
                $attemptStmt->close();
                ob_clean();
                echo json_encode(['success' => false, 'message' => 'Invalid OTP code.']);
                exit;
            }

            $cashierStmt = $conn->prepare("SELECT cashier_id, email, firstname, lastname FROM cashiers WHERE cashier_id = ? LIMIT 1");
            $cashierId = (int)$request['cashier_id'];
            $cashierStmt->bind_param("i", $cashierId);
            $cashierStmt->execute();
            $cashierResult = method_exists($cashierStmt, 'get_result') ? $cashierStmt->get_result() : null;
            $cashier = $cashierResult ? $cashierResult->fetch_assoc() : null;
            $cashierStmt->close();
            if (!$cashier) {
                ob_clean();
                echo json_encode(['success' => false, 'message' => 'Cashier account not found.']);
                exit;
            }

            $usedStmt = $conn->prepare("UPDATE cashier_login_2fa SET status = 'used', verified_at = NOW(), admin_seen = 1 WHERE id = ?");
            $usedStmt->bind_param("i", $requestId);
            $usedStmt->execute();
            $usedStmt->close();

            if (session_status() !== PHP_SESSION_ACTIVE) session_start();
            session_regenerate_id(true);
            $_SESSION['cashier_logged_in'] = true;
            $_SESSION['cashier_id'] = (int)$cashier['cashier_id'];
            $_SESSION['cashier_email'] = $cashier['email'];
            $_SESSION['cashier_branch'] = $request['branch'];
            $_SESSION['cashier_role'] = 'cashier';

            require_once __DIR__ . '/../../api/utils/auth-helpers.php';
            $token = generateToken($cashier['cashier_id'], 'cashier');

            ob_clean();
            echo json_encode([
                'success' => true,
                'branch' => $request['branch'],
                'token' => $token,
                'cashier' => [
                    'id' => (int)$cashier['cashier_id'],
                    'email' => $cashier['email'],
                    'role' => 'cashier',
                    'branch' => $request['branch']
                ]
            ]);
            exit;
        }

        // init_login
        $email = isset($_POST['email']) ? trim($_POST['email']) : '';
        $password = isset($_POST['password']) ? $_POST['password'] : '';
        if ($email === '' || $password === '') {
            ob_clean();
            echo json_encode(['success' => false, 'message' => 'Please fill in all fields.']);
            exit;
        }

        $branch = resolveBranchByEmail($email, $conn);
        if (!$branch) {
            ob_clean();
            echo json_encode(['success' => false, 'message' => 'Access denied: Invalid cashier account.']);
            exit;
        }

        $stmt = $conn->prepare("SELECT * FROM cashiers WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = method_exists($stmt, 'get_result') ? $stmt->get_result() : null;
        $cashier = $result ? $result->fetch_assoc() : null;
        $stmt->close();
        if (!$cashier) {
            ob_clean();
            echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
            exit;
        }

        $passwordValid = password_verify($password, $cashier['password']);
        if (!$passwordValid) {
            ob_clean();
            echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
            exit;
        }

        // Expire old pending requests for this cashier.
        $expireOldStmt = $conn->prepare("UPDATE cashier_login_2fa SET status = 'expired' WHERE cashier_id = ? AND status = 'pending'");
        $cashierId = (int)$cashier['cashier_id'];
        $expireOldStmt->bind_param("i", $cashierId);
        $expireOldStmt->execute();
        $expireOldStmt->close();

        $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $insertStmt = $conn->prepare("
            INSERT INTO cashier_login_2fa (cashier_id, cashier_email, branch, otp_code, status, attempts, admin_seen, expires_at)
            VALUES (?, ?, ?, ?, 'pending', 0, 0, DATE_ADD(NOW(), INTERVAL 5 MINUTE))
        ");
        $insertStmt->bind_param("isss", $cashierId, $cashier['email'], $branch, $otp);
        $insertStmt->execute();
        $requestId = $insertStmt->insert_id;
        $insertStmt->close();

        ob_clean();
        echo json_encode([
            'success' => true,
            'requires_2fa' => true,
            'request_id' => $requestId,
            'message' => '2FA code generated. Admin has been notified.'
        ]);
        exit;
    } catch (Throwable $e) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Cashier Login | Jessie Cane</title>
  <link rel="stylesheet" href="../../assets/css/shared.css">
  <link rel="stylesheet" href="css/auth.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
  <style>
    body { background-color: #fffde9; margin: 0; padding: 0; }
    
    /* Unified theme - Purple gradient for unified cashier portal */
    .cashier-branding {
      background: linear-gradient(135deg, #6B21A8, #A855F7);
      color: white;
      padding: 20px;
      border-radius: 12px;
      margin-bottom: 20px;
      text-align: center;
    }
    .cashier-branding h2 { margin: 0; font-size: 22px; }
    .cashier-branding p { margin: 8px 0 0 0; font-size: 14px; opacity: 0.9; }
    .cashier-branding .branch-info {
      margin-top: 12px;
      padding-top: 12px;
      border-top: 1px solid rgba(255,255,255,0.2);
      font-size: 13px;
    }
    .cashier-branding .branch-badges {
      display: flex;
      justify-content: center;
      gap: 10px;
      margin-top: 10px;
    }
    .cashier-branding .branch-badge {
      background: rgba(255,255,255,0.2);
      padding: 5px 12px;
      border-radius: 20px;
      font-size: 11px;
      font-weight: 600;
    }
    .cashier-branding .branch-badge.fairview { background: rgba(30, 58, 138, 0.8); }
    .cashier-branding .branch-badge.sjdm { background: rgba(217, 119, 6, 0.8); }
    
    .forgot-password { text-align: center; margin-top: 10px; }
    .forgot-password a { color: #A855F7; text-decoration: none; font-size: 14px; }
    .forgot-password a:hover { text-decoration: underline; }
    
    :root { 
      --header-bg: #6B21A8; 
      --header-text: #FAF9F4; 
      --header-accent: #A855F7; 
    }
    
    header, .navbar { background-color: var(--header-bg) !important; color: var(--header-text) !important; }
    .nav-btn, .navbar a { color: var(--header-text) !important; }
    .nav-btn::after, .navbar a::after { background-color: var(--header-accent) !important; }
    
    .modal-overlay { 
      position: fixed; inset: 0; 
      background: rgba(0,0,0,.45); 
      display: none; 
      align-items: center; 
      justify-content: center; 
      z-index: 1200; 
      backdrop-filter: blur(3px); 
    }
    .modal { 
      background: #fffef9; 
      border-radius: 16px; 
      width: min(520px, 92vw); 
      box-shadow: 0 18px 48px rgba(0,0,0,.18); 
      border: 1px solid rgba(0,0,0,.06); 
      overflow: hidden;
    }
    .modal__header { 
      background: linear-gradient(135deg, var(--header-bg), var(--header-accent)); 
      color: #fff; 
      padding: 14px 18px; 
      display:flex; 
      justify-content: space-between; 
      align-items:center; 
    }
    .modal__body { padding: 18px; color: #1f2937; font-size: 14px; }
    .btn-modal { border: 0; border-radius: 10px; padding: 10px 16px; font-weight: 700; cursor:pointer; }
    .btn-modal--primary { background: linear-gradient(135deg, var(--header-bg), var(--header-accent)); color:#fff; }
    
    /* Login button with unified purple theme */
    .btn-main {
      background: linear-gradient(135deg, #6B21A8, #A855F7) !important;
    }
    .btn-main:hover {
      background: linear-gradient(135deg, #7c3aed, #c084fc) !important;
    }
    
    /* Success modal */
    .modal--success .modal__header {
      background: linear-gradient(135deg, #059669, #10B981);
    }
    .branch-redirect-info {
      text-align: center;
      padding: 15px;
    }
    .branch-redirect-info i {
      font-size: 48px;
      margin-bottom: 15px;
    }
    .branch-redirect-info.fairview i { color: #1E3A8A; }
    .branch-redirect-info.sjdm i { color: #D97706; }
    .branch-redirect-info h4 { margin: 10px 0 5px; font-size: 18px; }
    .branch-redirect-info p { margin: 0; color: #666; }
    
    .loading-spinner {
      display: inline-block;
      width: 20px;
      height: 20px;
      border: 2px solid rgba(255,255,255,0.3);
      border-radius: 50%;
      border-top-color: #fff;
      animation: spin 1s ease-in-out infinite;
      margin-right: 8px;
    }
    @keyframes spin {
      to { transform: rotate(360deg); }
    }

    .otp-notice {
      margin-top: 10px;
      padding: 10px 12px;
      border-radius: 10px;
      font-size: 12px;
      background: #ecfdf3;
      border: 1px solid #10b981;
      color: #065f46;
      display: none;
    }
  </style>
  <link rel="stylesheet" href="../../assets/css/responsive.css">
</head>
<body class="staff-login">
  <header>
    <div class="left-header">
      <img src="../../assets/images/logo.png" alt="Jessie Cane Logo" onerror="this.style.display='none'">
      <span id="portalTitle" style="font-size: 18px; font-weight: bold;">Jessie Cane Cashier Portal</span>
    </div>
    <div class="right-header">
      <a href="../index.php" class="nav-btn">Back to Portal</a>
      <a href="login_cashier.php" class="nav-btn active">Login</a>
    </div>
  </header>

  <main>
    <div class="login-container">
      <div class="cashier-branding" id="cashierBranding">
        <h2><i class="fas fa-cash-register"></i> CASHIER LOGIN</h2>
        <p>Unified Cashier Portal</p>
        <div class="branch-info">
          <span>Supported Branches:</span>
          <div class="branch-badges">
            <span class="branch-badge fairview"><i class="fas fa-store"></i> SM Fairview</span>
            <span class="branch-badge sjdm"><i class="fas fa-store"></i> SM San Jose del Monte</span>
          </div>
        </div>
      </div>

      <form class="auth-form" id="cashierLoginForm">
        <label for="email">Email</label>
        <input type="email" id="email" autocomplete="username" placeholder="Enter your branch email" required>

        <label for="password">Password</label>
        <div class="password-wrapper">
          <input type="password" id="password" autocomplete="current-password" placeholder="Enter your password" required>
          <button type="button" class="password-toggle" id="togglePassword" aria-label="Show password" aria-controls="password"><i class="fas fa-eye"></i></button>
        </div>

        <div id="otp-section" style="display:none;">
          <label for="otp">2FA Code (from Admin)</label>
          <input type="text" id="otp" autocomplete="one-time-code" aria-describedby="otp-notice" placeholder="Enter 6-digit code" inputmode="numeric" maxlength="6">
        </div>
        <div id="otp-notice" class="otp-notice" role="status"></div>

        <button type="submit" class="btn-main" id="loginBtn">
          <i class="fas fa-sign-in-alt"></i> Log In
        </button>

        <div class="forgot-password">
          <a href="#" id="forgotPasswordLink">Forgot Password?</a>
        </div>
      </form>
    </div>
  </main>

  <!-- Forgot Password Modal -->
  <div class="modal-overlay" id="forgotModal">
    <div class="modal">
      <div class="modal__header">
        <h3><i class="fas fa-key"></i> Password Assistance</h3>
        <button id="forgotClose" aria-label="Close" style="background:none;border:0;color:#fff;font-size:20px;">&times;</button>
      </div>
      <div class="modal__body">
        Please contact the <strong>system administrator</strong> to reset your password.<br><br>
        Email <strong>support@jessiecane.com</strong> or call <strong>+63 912 345 6789</strong>.
      </div>
      <div style="padding: 0 18px 18px 18px; text-align:right;">
        <button class="btn-modal btn-modal--primary" id="forgotOk">OK</button>
      </div>
    </div>
  </div>

  <!-- Error Modal -->
  <div class="modal-overlay" id="errorModal">
    <div class="modal">
      <div class="modal__header">
        <h3><i class="fas fa-triangle-exclamation"></i> Login Error</h3>
        <button id="errorClose" aria-label="Close" style="background:none;border:0;color:#fff;font-size:20px;">&times;</button>
      </div>
      <div class="modal__body" id="errorMessage">Invalid email or password!</div>
    </div>
  </div>

  <!-- Success/Redirect Modal -->
  <div class="modal-overlay" id="successModal">
    <div class="modal modal--success">
      <div class="modal__header">
        <h3><i class="fas fa-check-circle"></i> Login Successful</h3>
      </div>
      <div class="modal__body">
        <div class="branch-redirect-info" id="branchRedirectInfo">
          <i class="fas fa-store"></i>
          <h4 id="branchName">Loading...</h4>
          <p>Redirecting to your branch dashboard...</p>
        </div>
      </div>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const form = document.getElementById('cashierLoginForm');
      const forgotModal = document.getElementById('forgotModal');
      const forgotClose = document.getElementById('forgotClose');
      const forgotOk = document.getElementById('forgotOk');
      const forgotLink = document.getElementById('forgotPasswordLink');
      const errorModal = document.getElementById('errorModal');
      const errorClose = document.getElementById('errorClose');
      const errorMessage = document.getElementById('errorMessage');
      const successModal = document.getElementById('successModal');
      const branchRedirectInfo = document.getElementById('branchRedirectInfo');
      const branchName = document.getElementById('branchName');
      const togglePassword = document.getElementById('togglePassword');
      const passwordInput = document.getElementById('password');
      const loginBtn = document.getElementById('loginBtn');
      const otpSection = document.getElementById('otp-section');
      const otpInput = document.getElementById('otp');
      const otpNotice = document.getElementById('otp-notice');
      let pending2FARequestId = null;

      // Branch display names and redirect URLs
      const branchConfig = {
        fairview: {
          name: 'SM Fairview',
          url: '../cashier_fairview/cashier.php',
          color: '#1E3A8A'
        },
        sjdm: {
          name: 'SM San Jose del Monte',
          url: '../cashier_sjdm/cashier.php',
          color: '#D97706'
        }
      };


      function setTwoFactorMode(enabled) {
        form.closest('.login-container').classList.toggle('verifying', enabled);
        if (enabled) {
          otpSection.style.display = 'block';
          otpInput.required = true;
          requestAnimationFrame(() => otpInput.focus());
          loginBtn.innerHTML = '<i class="fas fa-shield-halved"></i> Verify 2FA';
        } else {
          otpSection.style.display = 'none';
          otpInput.required = false;
          otpInput.value = '';
          otpNotice.style.display = 'none';
          otpNotice.textContent = '';
          pending2FARequestId = null;
          loginBtn.innerHTML = '<i class="fas fa-sign-in-alt"></i> Log In';
        }
      }

      // 🔐 Login Handler
      form.addEventListener('submit', async function(e) {
        e.preventDefault();
        const email = document.getElementById('email').value.trim();
        const password = passwordInput.value;
        const otp = otpInput.value.trim();


        // Show loading state
        loginBtn.disabled = true;
        loginBtn.innerHTML = '<span class="loading-spinner"></span> Logging in...';

        try {
          const formData = new FormData();
          if (pending2FARequestId) {
            formData.append('action', 'verify_2fa');
            formData.append('request_id', pending2FARequestId);
            formData.append('otp', otp);
          } else {
            formData.append('action', 'init_login');
            formData.append('email', email);
            formData.append('password', password);
          }

          const response = await fetch('login_cashier.php', { method: 'POST', body: formData });
          
          if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
          }
          
          const text = await response.text();
          let data;
          try {
            data = JSON.parse(text);
          } catch (e) {
            console.error('Invalid JSON response:', text);
            throw new Error('Invalid server response. Check console for details.');
          }

          if (data.success && data.requires_2fa) {
            pending2FARequestId = data.request_id;
            setTwoFactorMode(true);
            otpNotice.textContent = 'Ask the administrator for your six-digit code.';
            otpNotice.style.display = 'block';
            resetLoginButton();
            return;
          }


          if (data.success) {
            setTwoFactorMode(false);
            // Store user data
            localStorage.setItem('isLoggedIn', 'true');
            localStorage.setItem('currentUser', JSON.stringify(data.cashier));
            sessionStorage.setItem('isLoggedIn', 'true');
            sessionStorage.setItem('currentUser', JSON.stringify(data.cashier));
            // Store token for API authentication
            if (data.token) {
              localStorage.setItem('token', data.token);
              sessionStorage.setItem('token', data.token);
            }
            
            // Get branch config
            const branch = branchConfig[data.branch];
            
            // Show success modal with branch info
            branchRedirectInfo.className = 'branch-redirect-info ' + data.branch;
            branchName.textContent = branch.name;
            branchRedirectInfo.querySelector('i').style.color = branch.color;
            successModal.style.display = 'flex';
            
            // Redirect after 1.5 seconds
            setTimeout(() => {
              window.location.href = branch.url;
            }, 1500);
          } else {
            openErrorModal(data.message || 'Invalid email or password!');
            resetLoginButton();
          }
        } catch (err) {
          console.error('Login error:', err);
          openErrorModal('Server error: ' + (err.message || 'Please try again later.'));
          resetLoginButton();
        }
      });

      function resetLoginButton() {
        loginBtn.disabled = false;
        if (pending2FARequestId) {
          loginBtn.innerHTML = '<i class="fas fa-shield-halved"></i> Verify 2FA';
        } else {
          loginBtn.innerHTML = '<i class="fas fa-sign-in-alt"></i> Log In';
        }
      }

      // Forgot password modal
      function openForgot() { forgotModal.style.display = 'flex'; }
      function closeForgot() { forgotModal.style.display = 'none'; }
      forgotLink.addEventListener('click', e => { e.preventDefault(); openForgot(); });
      forgotClose.addEventListener('click', closeForgot);
      forgotOk.addEventListener('click', closeForgot);
      forgotModal.addEventListener('click', e => { if (e.target === forgotModal) closeForgot(); });

      // Error modal
      function openErrorModal(msg) { errorMessage.textContent = msg; errorModal.style.display = 'flex'; }
      errorClose.addEventListener('click', () => errorModal.style.display = 'none');
      errorModal.addEventListener('click', e => { if (e.target === errorModal) errorModal.style.display = 'none'; });

      // Password toggle
      togglePassword.addEventListener('click', function() {
        const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
        passwordInput.setAttribute('type', type);
        togglePassword.setAttribute('aria-label', type === 'text' ? 'Hide password' : 'Show password');
        const icon = togglePassword.querySelector('i');
        icon.classList.toggle('fa-eye');
        icon.classList.toggle('fa-eye-slash');
      });
    });
  </script>
</body>
</html>

