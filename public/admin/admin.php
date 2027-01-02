<?php
/**
 * ADMIN DASHBOARD WITH INTEGRATED ANALYTICS
 * All analytics calculations and data retrieval built into this file
 */

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict'
]);
session_start();

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'db-credentials.php';

// Handle cashier 2FA notifications API requests
if (isset($_GET['security_api'])) {
    if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }

    header('Content-Type: application/json');

    $jc = jessiecane_db_config();
    $host = $jc['host'];
    $port = (int) $jc['port'];
    $db_name = $jc['name'];
    $username = $jc['user'];
    $password = $jc['password'];

    try {
        $conn = new PDO(
            "mysql:host=" . $host . ";port=" . $port . ";dbname=" . $db_name . ";charset=utf8mb4",
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ] + jcPdoOptions()
        );
        $conn->exec("CREATE TABLE IF NOT EXISTS cashier_login_2fa (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $action = $_GET['action'] ?? 'list_2fa';
        if ($action === 'list_2fa') {
            $stmt = $conn->query("
                SELECT id, cashier_email, branch, otp_code, status, attempts, admin_seen, created_at, expires_at
                FROM cashier_login_2fa
                ORDER BY id DESC
                LIMIT 20
            ");
            $rows = $stmt->fetchAll();
            $pendingCount = 0;
            foreach ($rows as $r) {
                if ($r['status'] === 'pending' && strtotime($r['expires_at']) >= time()) {
                    $pendingCount++;
                }
            }

            // Mark currently pending rows as seen once fetched by admin dashboard.
            $conn->exec("UPDATE cashier_login_2fa SET admin_seen = 1 WHERE admin_seen = 0 AND status = 'pending'");

            echo json_encode([
                'success' => true,
                'pending_count' => $pendingCount,
                'rows' => $rows
            ]);
            exit;
        }

        if ($action === 'delete_2fa') {
            $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
            if ($id <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid id']);
                exit;
            }

            $stmt = $conn->prepare("DELETE FROM cashier_login_2fa WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode([
                'success' => true,
                'deleted' => $stmt->rowCount() > 0
            ]);
            exit;
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// Handle analytics API requests
if (isset($_GET['analytics_api'])) {
    if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }

    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    
    // Database connection
    $jc = jessiecane_db_config();
    $host = $jc['host'];
    $port = (int) $jc['port'];
    $db_name = $jc['name'];
    $username = $jc['user'];
    $password = $jc['password'];
    
    try {
        $conn = new PDO(
            "mysql:host=" . $host . ";port=" . $port . ";dbname=" . $db_name . ";charset=utf8mb4",
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ] + jcPdoOptions()
        );
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Database connection error']);
        exit;
    }
    
    $action = $_GET['action'] ?? 'dashboard';
    $month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
    $year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
    $rawBranch = $_GET['branch'] ?? 'all';
    $requestedBranch = is_array($rawBranch) ? 'all' : (string) $rawBranch;
    $allowedBranches = ['SM Fairview', 'SM San Jose del Monte'];
    $selectedBranch = in_array($requestedBranch, $allowedBranches, true) ? $requestedBranch : 'all';
    $branchCondition = $selectedBranch !== 'all' ? ' AND branch = ?' : '';
    $branchParams = $selectedBranch !== 'all' ? [$selectedBranch] : [];

    $execBranchStmt = static function (PDOStatement $stmt, array $branchParams): void {
        if ($branchParams !== []) {
            $stmt->execute($branchParams);
        } else {
            $stmt->execute();
        }
    };
    
    try {
        // Auto-detect latest month with data ONLY if user didn't select one
        if (!isset($_GET['month']) || !isset($_GET['year'])) {
            $stmt = $conn->prepare("
                SELECT DATE_FORMAT(MAX(created_at), '%Y-%m') as latest_month
                FROM orders
                WHERE created_at IS NOT NULL AND created_at != '0000-00-00 00:00:00'
            ");
            $stmt->execute();
            $latestMonthRow = $stmt->fetch();
            
            if ($latestMonthRow && $latestMonthRow['latest_month']) {
                $latestMonth = $latestMonthRow['latest_month'];
                list($year, $month) = explode('-', $latestMonth);
                $year = (int)$year;
                $month = (int)$month;
            }
        }
        
        $monthStart = "$year-" . str_pad($month, 2, '0', STR_PAD_LEFT) . "-01";
        $monthEnd = date('Y-m-t', strtotime($monthStart));
        
        switch ($action) {
            case 'dashboard':
                // Initialize variables
                $monthStats = [];
                $topProducts = [];
                $dailyTrend = [];
                $channelsData = [];
                $branchChannelsData = [];
                $totalDrinksData = ['total_drinks' => 0];
                $todayStats = [];
                $todayByBranch = [];
                $growthPercent = 0;
                $suggestedDrink = null;
                $hasData = false;
                
                // 1. Month Revenue and Order Count (COMPLETED ORDERS ONLY)
                $stmt = $conn->prepare("
                    SELECT 
                        COUNT(*) as total_orders,
                        COALESCE(SUM(total), 0) as total_revenue,
                        COALESCE(AVG(total), 0) as avg_order_value
                    FROM orders
                    WHERE DATE(created_at) >= ? AND DATE(created_at) <= ? AND order_status = 'Completed'" . $branchCondition . "
                ");
                $stmt->execute(array_merge([$monthStart, $monthEnd], $branchParams));
                $monthStats = $stmt->fetch();
                
                // 2. Top Selling Products (COMPLETED ORDERS ONLY)
                $stmt = $conn->prepare("
                    SELECT 
                        oi.product_name as name,
                        SUM(oi.quantity) as quantity,
                        SUM(oi.price * oi.quantity) as revenue
                    FROM order_items oi
                    JOIN orders o ON oi.order_id = o.id
                    WHERE DATE(o.created_at) >= ? AND DATE(o.created_at) <= ? AND o.order_status = 'Completed'" . $branchCondition . "
                    GROUP BY oi.product_name
                    ORDER BY quantity DESC
                    LIMIT 10
                ");
                $stmt->execute(array_merge([$monthStart, $monthEnd], $branchParams));
                $topProducts = $stmt->fetchAll();
                
                // 3. Daily Revenue Trend (COMPLETED ORDERS ONLY)
                $stmt = $conn->prepare("
                    SELECT 
                        DATE(created_at) as date,
                        COUNT(*) as daily_orders,
                        COALESCE(SUM(total), 0) as revenue
                    FROM orders
                    WHERE DATE(created_at) >= ? AND DATE(created_at) <= ? AND order_status = 'Completed'" . $branchCondition . "
                    GROUP BY DATE(created_at)
                    ORDER BY date ASC
                ");
                $stmt->execute(array_merge([$monthStart, $monthEnd], $branchParams));
                $dailyTrend = $stmt->fetchAll();
                
                // 4. Order Source Breakdown (COMPLETED ORDERS ONLY) - ALL CHANNELS
                $stmt = $conn->prepare("
                    SELECT 
                        order_type as type,
                        COUNT(*) as count,
                        COALESCE(SUM(total), 0) as revenue
                    FROM orders
                    WHERE DATE(created_at) >= ? AND DATE(created_at) <= ? AND order_status = 'Completed'" . $branchCondition . "
                    GROUP BY order_type
                ");
                $stmt->execute(array_merge([$monthStart, $monthEnd], $branchParams));
                $channelsData = $stmt->fetchAll();
                
                // 5. Per-Branch Channel Breakdown (COMPLETED ORDERS ONLY)
                $stmt = $conn->prepare("
                    SELECT 
                        branch,
                        order_type as type,
                        COUNT(*) as count,
                        COALESCE(SUM(total), 0) as revenue
                    FROM orders
                    WHERE DATE(created_at) >= ? AND DATE(created_at) <= ? AND order_status = 'Completed'" . $branchCondition . "
                    GROUP BY branch, order_type
                    ORDER BY branch, order_type
                ");
                $stmt->execute(array_merge([$monthStart, $monthEnd], $branchParams));
                $branchChannelsData = $stmt->fetchAll();
                
                // 6. Total Drinks Sold (COMPLETED ORDERS ONLY)
                $stmt = $conn->prepare("
                    SELECT COALESCE(SUM(quantity), 0) as total_drinks
                    FROM order_items oi
                    JOIN orders o ON oi.order_id = o.id
                    WHERE DATE(o.created_at) >= ? AND DATE(o.created_at) <= ? AND o.order_status = 'Completed'" . $branchCondition . "
                ");
                $stmt->execute(array_merge([$monthStart, $monthEnd], $branchParams));
                $totalDrinksData = $stmt->fetch();
                
                // 7. Growth vs Last Month (COMPLETED ORDERS ONLY)
                $lastMonthStart = date('Y-m-01', strtotime("$year-$month-01 -1 month"));
                $lastMonthEnd = date('Y-m-t', strtotime($lastMonthStart));
                
                $stmt = $conn->prepare("SELECT COALESCE(SUM(total), 0) as total_revenue FROM orders WHERE DATE(created_at) >= ? AND DATE(created_at) <= ? AND order_status = 'Completed'" . $branchCondition);
                $stmt->execute(array_merge([$lastMonthStart, $lastMonthEnd], $branchParams));
                $lastMonthRevenue = $stmt->fetch()['total_revenue'];
                
                $currentMonthRevenue = $monthStats['total_revenue'];
                $growthPercent = $lastMonthRevenue > 0 ? 
                    round((($currentMonthRevenue - $lastMonthRevenue) / $lastMonthRevenue) * 100, 1) : 0;
                
                // 8. Today's Stats (all non-cancelled orders placed today — matches cashier dashboard)
                // Use CURDATE() so "today" follows MySQL session calendar (avoids PHP vs DB date skew).
                $todayActiveClause = "DATE(created_at) = CURDATE() AND (order_status IS NULL OR LOWER(TRIM(order_status)) NOT IN ('cancelled','canceled'))";
                $stmt = $conn->prepare("
                    SELECT 
                        COUNT(*) as total_orders,
                        COALESCE(SUM(total), 0) as total_revenue,
                        COALESCE(AVG(total), 0) as avg_order_value
                    FROM orders
                    WHERE " . $todayActiveClause . $branchCondition . "
                ");
                $execBranchStmt($stmt, $branchParams);
                $todayStats = $stmt->fetch();

                // 8b. Today channel mix (for walk-in / digital share on dashboard spark cards)
                $stmt = $conn->prepare("
                    SELECT 
                        order_type as type,
                        COUNT(*) as count,
                        COALESCE(SUM(total), 0) as revenue
                    FROM orders
                    WHERE " . $todayActiveClause . $branchCondition . "
                    GROUP BY order_type
                ");
                $execBranchStmt($stmt, $branchParams);
                $todayChannels = $stmt->fetchAll();
                
                // 9. Today by Branch (same active filter)
                $stmt = $conn->prepare("
                    SELECT 
                        branch,
                        COUNT(*) as order_count,
                        COALESCE(SUM(total), 0) as total_revenue
                    FROM orders
                    WHERE " . $todayActiveClause . $branchCondition . "
                    GROUP BY branch
                ");
                $execBranchStmt($stmt, $branchParams);
                $todayByBranch = $stmt->fetchAll();

                // 9b. Today totals across BOTH branches (for the three header cards — independent of branch filter)
                $stmt = $conn->prepare("
                    SELECT 
                        COUNT(*) as total_orders,
                        COALESCE(SUM(total), 0) as total_revenue,
                        COALESCE(AVG(total), 0) as avg_order_value
                    FROM orders
                    WHERE " . $todayActiveClause . "
                ");
                $execBranchStmt($stmt, []);
                $todayStatsAll = $stmt->fetch();

                $stmt = $conn->prepare("
                    SELECT 
                        branch,
                        COUNT(*) as order_count,
                        COALESCE(SUM(total), 0) as total_revenue
                    FROM orders
                    WHERE " . $todayActiveClause . "
                    GROUP BY branch
                ");
                $execBranchStmt($stmt, []);
                $todayByBranchAll = $stmt->fetchAll();
                
                // 10. Suggested Drink (Random from top 5 products)
                $suggestedDrink = null;
                if (!empty($topProducts) && count($topProducts) > 0) {
                    // Get top 5 products
                    $topFive = array_slice($topProducts, 0, 5);
                    // Pick random one
                    $suggestedDrink = $topFive[array_rand($topFive)];
                }
                
                // 11. Check if month has data
                $hasData = (int)$monthStats['total_orders'] > 0;
                
                echo json_encode([
                    'success' => true,
                    'month' => $month,
                    'year' => $year,
                    'branch_filter' => $selectedBranch,
                    'has_data' => $hasData,
                    'month_stats' => $monthStats,
                    'top_products' => $topProducts,
                    'daily_trend' => $dailyTrend,
                    'channels' => $channelsData,
                    'branch_channels' => $branchChannelsData,
                    'total_drinks' => $totalDrinksData['total_drinks'],
                    'today_stats' => $todayStats,
                    'today_stats_all' => $todayStatsAll,
                    'today_channels' => $todayChannels,
                    'today_by_branch' => $todayByBranch,
                    'today_by_branch_all' => $todayByBranchAll,
                    'growth_percent' => $growthPercent,
                    'suggested_drink' => $suggestedDrink
                ]);
                break;
                
            case 'today':
                // Legacy endpoint (kept for bookmarks/tools). The admin UI reads today from action=dashboard only.
                $today = date('Y-m-d');
                $todayActiveClause = "DATE(created_at) = ? AND (order_status IS NULL OR LOWER(TRIM(order_status)) NOT IN ('cancelled','canceled'))";
                $todayParams = array_merge([$today], $branchParams);

                $stmt = $conn->prepare("
                    SELECT 
                        branch,
                        COUNT(*) as order_count,
                        COALESCE(SUM(total), 0) as total_revenue
                    FROM orders
                    WHERE " . $todayActiveClause . $branchCondition . "
                    GROUP BY branch
                ");
                $stmt->execute($todayParams);
                $todayByBranch = $stmt->fetchAll();

                $stmt = $conn->prepare("
                    SELECT 
                        COUNT(*) as total_orders,
                        COALESCE(SUM(total), 0) as total_revenue
                    FROM orders
                    WHERE " . $todayActiveClause . $branchCondition . "
                ");
                $stmt->execute($todayParams);
                $todayTotal = $stmt->fetch();
                if (!is_array($todayTotal)) {
                    $todayTotal = ['total_orders' => 0, 'total_revenue' => 0];
                }

                $todayByBranchMap = [];
                foreach ($todayByBranch as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $bk = isset($row['branch']) ? trim((string) $row['branch']) : '';
                    if ($bk === '') {
                        $bk = 'Unknown branch';
                    }
                    $todayByBranchMap[$bk] = [
                        'orders' => (int) ($row['order_count'] ?? 0),
                        'revenue' => (float) ($row['total_revenue'] ?? 0)
                    ];
                }

                echo json_encode([
                    'success' => true,
                    'branch_filter' => $selectedBranch,
                    'by_branch' => $todayByBranchMap,
                    'total' => [
                        'orders' => (int) ($todayTotal['total_orders'] ?? 0),
                        'revenue' => (float) ($todayTotal['total_revenue'] ?? 0)
                    ]
                ]);
                break;

            case 'today_details':
                $todayActiveClauseO = "DATE(o.created_at) = CURDATE() AND (o.order_status IS NULL OR LOWER(TRIM(o.order_status)) NOT IN ('cancelled','canceled'))";
                $stmt = $conn->prepare("
                    SELECT
                        o.id as order_db_id,
                        o.order_id,
                        o.customer_name,
                        o.branch,
                        o.total,
                        o.order_status,
                        o.created_at,
                        COALESCE(SUM(oi.quantity), 0) as total_items
                    FROM orders o
                    LEFT JOIN order_items oi ON oi.order_id = o.id
                    WHERE " . $todayActiveClauseO . $branchCondition . "
                    GROUP BY o.id, o.order_id, o.customer_name, o.branch, o.total, o.order_status, o.created_at
                    ORDER BY o.created_at DESC
                ");
                $execBranchStmt($stmt, $branchParams);
                $rows = $stmt->fetchAll();

                $orders = array_map(function ($row) {
                    return [
                        'order_db_id' => (int)$row['order_db_id'],
                        'id' => $row['order_id'] ?: ('ORD-' . $row['order_db_id']),
                        'customerName' => $row['customer_name'] ?: 'Guest',
                        'branch' => $row['branch'] ?: '',
                        'total' => (float)$row['total'],
                        'status' => $row['order_status'] ?: 'Completed',
                        'date' => $row['created_at'] ?: '',
                        'total_items' => (int)$row['total_items']
                    ];
                }, $rows);

                echo json_encode([
                    'success' => true,
                    'branch_filter' => $selectedBranch,
                    'orders' => $orders
                ]);
                break;
                
            case 'test':
                // Diagnostic test endpoint (COMPLETED ORDERS ONLY)
                $stmt = $conn->query("SELECT COUNT(*) as total_orders, COALESCE(SUM(total), 0) as total_revenue FROM orders WHERE order_status = 'Completed'");
                $totalStats = $stmt->fetch();
                
                $stmt = $conn->query("SELECT order_id, customer_name, branch, total, order_status, created_at FROM orders WHERE order_status = 'Completed' ORDER BY created_at DESC LIMIT 10");
                $recentOrders = $stmt->fetchAll();
                
                $stmt = $conn->query("SELECT oi.product_name, SUM(oi.quantity) as qty, COUNT(*) as orders FROM order_items oi JOIN orders o ON oi.order_id = o.id WHERE o.order_status = 'Completed' GROUP BY oi.product_name ORDER BY qty DESC LIMIT 10");
                $topProducts = $stmt->fetchAll();
                
                $stmt = $conn->query("SELECT branch, COUNT(*) as orders, COALESCE(SUM(total), 0) as revenue FROM orders WHERE order_status = 'Completed' GROUP BY branch");
                $branchBreakdown = $stmt->fetchAll();
                
                $stmt = $conn->query("SELECT COUNT(*) as count, COALESCE(SUM(total), 0) as revenue FROM orders WHERE DATE(created_at) = CURDATE() AND order_status = 'Completed'");
                $todayStats = $stmt->fetch();
                
                echo json_encode([
                    'success' => true,
                    'status' => 'Database connection successful - showing COMPLETED ORDERS ONLY',
                    'current_date' => date('Y-m-d H:i:s'),
                    'today_date' => date('Y-m-d'),
                    'total_stats' => $totalStats,
                    'recent_orders' => $recentOrders,
                    'top_products' => $topProducts,
                    'branch_breakdown' => $branchBreakdown,
                    'today_stats' => $todayStats
                ]);
                break;
                
            default:
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid action']);
                break;
        }
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Database Error: ' . $e->getMessage(),
            'code' => $e->getCode()
        ]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Error: ' . $e->getMessage(),
            'code' => $e->getCode()
        ]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Fatal Error: ' . $e->getMessage(),
            'code' => $e->getCode()
        ]);
    }
    
    exit;
}

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Jessie Cane - Admin Dashboard</title>
  <link rel="stylesheet" href="css/admin.css?v=2">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Pacifico&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
  <style>
    /* Dashboard chart responsiveness overrides */
    #dashboard .cd-charts-row,
    #dashboard .cd-line-card,
    #dashboard .cd-chart-card {
      height: auto !important;
      max-height: none !important;
      min-height: 0 !important;
      overflow: visible !important;
    }

    #dashboard .cd-chart-container {
      position: relative;
      width: 100%;
      height: clamp(280px, 42vh, 480px) !important;
      min-height: 280px !important;
      max-height: none !important;
      overflow: visible !important;
    }

    #db-revenue-line-chart {
      width: 100% !important;
      height: 100% !important;
      max-height: none !important;
      display: block !important;
    }

    /* Keep donut charts responsive inside their cards */
    #dashboard .card canvas[id^="db-donut-chart"] {
      width: min(100%, 240px) !important;
      height: auto !important;
      max-width: 240px !important;
      max-height: none !important;
      display: block !important;
      margin: 0 auto !important;
    }

    #dashboard > div {
      margin-bottom: 20px !important;
    }

    .cd-traffic-row {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 12px;
      margin-bottom: 12px;
    }

    .cd-traffic-card {
      max-height: none !important;
      overflow: visible !important;
      min-width: 0;
    }

    .cd-no-data-note {
      display: none;
      margin-top: 10px;
      padding: 8px 10px;
      border-radius: 8px;
      background: #f8f9fa;
      color: #6b6b6b;
      font-size: 12px;
      border: 1px dashed #d9d9d9;
    }

    @media (max-width: 768px) {
      #dashboard .cd-chart-container {
        height: clamp(260px, 48vh, 380px) !important;
        min-height: 260px !important;
      }

      .cd-traffic-row {
        grid-template-columns: 1fr;
      }
    }
  </style>
  <link rel="stylesheet" href="../../assets/css/responsive.css">
  <script defer src="../../assets/js/staff-navigation.js"></script>
</head>
<body>
  <div class="app">

    <!-- PURPOSE: Sidebar navigation — primary dashboard navigation links and logout control -->
    <aside class="sidebar" id="admin-sidebar" aria-label="Main Navigation">
      <div>
        <div class="brand">
          <!-- Logo -->
          <img src="../../assets/images/logo_green.png" alt="Jessie Cane Logo" onerror="this.style.display='none'">
          <div>
            <h1>Jessie Cane <span class="admin-accent">Admin</span></h1>
            <p style="font-size:12px;">Administrative Dashboard</p>
          </div>
        </div>

        <nav class="nav" id="nav">
          <a href="../index.php"><i class="fa-solid fa-arrow-left"></i><span>Back to Portal</span></a>
          <a href="#" class="active" data-section="dashboard"><i class="fa-solid fa-gauge-high"></i><span>Dashboard</span></a>
          <a href="#" data-section="menu-management"><i class="fa-solid fa-utensils"></i><span>Menu Management</span></a>
          <a href="#" data-section="drink-stocks"><i class="fa-solid fa-mug-hot"></i><span>Drink Stocks</span></a>
          <a href="#" data-section="sales-report"><i class="fa-solid fa-chart-line"></i><span>Sales Report</span></a>
          <a href="#" data-section="profile"><i class="fa-solid fa-user"></i><span>Profile</span></a>
        </nav>
      </div>

      <div class="bottom">
        <div style="display:flex;gap:10px;align-items:center;flex-direction:column;">
          <div style="font-size:12px;color:var(--muted);text-align:center;">
            Signed in as <strong style="color:var(--green-700)" id="admin-name">Admin User</strong>
          </div>
          <button class="logout-btn" id="logout-btn">
            <i class="fa-solid fa-right-from-bracket"></i> Logout
          </button>
        </div>
      </div>
    </aside>

    <!-- PURPOSE: Main content area — houses topbar, grid of dashboard cards (orders, inventory, reports, etc.) -->
    <main class="main">
      <header class="topbar">
        <div class="page-title">
          <h2 id="page-title">Dashboard</h2>
          <p class="muted">Admin Portal • Manage menu, reports, and system overview</p>
        </div>
        <div style="display:flex;align-items:center;gap:12px;">
        </div>
      </header>

      <section class="grid">

        <!-- Dashboard Section -->
        <div class="content-section active" id="dashboard">

          <!-- ══════════════════════════════════════════════════
               ANALYTICS HEADER BAR
          ══════════════════════════════════════════════════ -->
          <div class="cd-topbar" style="margin-bottom:12px;">
            <div>
              <h3 class="cd-title" style="font-size:20px;">Jessie Cane — Admin Overview</h3>
              <p class="cd-subtitle">Consolidated analytics · SM Fairview &amp; SM San Jose del Monte</p>
            </div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
              <div style="display:flex;align-items:center;gap:8px;">
                <label for="month-selector" style="font-size:13px;color:#666;font-weight:500;">View Month:</label>
                <input type="month" id="month-selector" style="padding:8px 12px;border:1px solid #ddd;border-radius:6px;font-size:13px;font-family:var(--font-primary);">
              </div>
              <div style="display:flex;align-items:center;gap:8px;">
                <label for="branch-selector" style="font-size:13px;color:#666;font-weight:500;">Branch:</label>
                <select id="branch-selector" style="padding:8px 12px;border:1px solid #ddd;border-radius:6px;font-size:13px;font-family:var(--font-primary);min-width:200px;">
                  <option value="all" selected>Consolidated</option>
                  <option value="SM Fairview">SM Fairview</option>
                  <option value="SM San Jose del Monte">SM San Jose del Monte</option>
                </select>
              </div>
              <button class="btn btn--outline" id="db-refresh-btn" onclick="refreshDashboardCharts()" style="gap:6px;"><i class="fa-solid fa-rotate-right"></i> Refresh</button>
            </div>
          </div>

          <!-- ══════════════════════════════════════════════════
               HERO — Current Month Revenue + 3 Metric Pills
          ══════════════════════════════════════════════════ -->
          <div class="cd-hero" style="margin-bottom:12px;">
            <div class="cd-hero-left">
              <p class="cd-hero-label">Current Month Revenue — March 2026</p>
              <div class="cd-hero-amount">₱210,480</div>
              <div class="cd-hero-pills">
                <div class="cd-pill">
                  <div class="cd-pill-icon" style="background:#2E7D32;"><i class="fa-solid fa-cart-shopping"></i></div>
                  <div>
                    <div class="cd-pill-val">1,284</div>
                    <div class="cd-pill-lbl">Total Orders</div>
                  </div>
                </div>
                <div class="cd-pill">
                  <div class="cd-pill-icon" style="background:#6B4E9E;"><i class="fa-solid fa-peso-sign"></i></div>
                  <div>
                    <div class="cd-pill-val">₱164.00</div>
                    <div class="cd-pill-lbl">Avg Order Value</div>
                  </div>
                </div>
                <div class="cd-pill">
                  <div class="cd-pill-icon" style="background:#F57C00;"><i class="fa-solid fa-trophy"></i></div>
                  <div>
                    <div class="cd-pill-val" style="font-size:15px;">Calamansi Cane</div>
                    <div class="cd-pill-lbl">Top Drink This Month</div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="card col-12" style="margin-bottom:12px;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
              <h3 style="margin:0;"><i class="fa-solid fa-shield-halved"></i> Cashier 2FA Login Notifications</h3>
              <span id="admin-2fa-pending-badge" style="background:#ef4444;color:#fff;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;">0 pending</span>
            </div>
            <div id="admin-2fa-list" style="margin-top:12px;font-size:13px;color:#444;">
              No 2FA login requests yet.
            </div>
          </div>

          <!-- ══════════════════════════════════════════════════
               CHARTS ROW — Line (full width)
          ══════════════════════════════════════════════════ -->
          <div class="cd-charts-row">
            <div class="cd-chart-card cd-line-card">
              <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                <div>
                  <div style="font-weight:800;font-size:15px;color:#1a3c26;margin-bottom:2px;">Revenue Performance Analytics</div>
                  <div style="font-size:11px;color:#999;margin:0;"><span id="chart-month-label">March 2026</span> · Completed orders only</div>
                </div>
              </div>
              <div class="cd-chart-container">
                <canvas id="db-revenue-line-chart"></canvas>
              </div>
              <div class="cd-no-data-note" id="no-data-revenue-note">No completed-order revenue data available for the selected month.</div>
            </div>
          </div>

          <!-- ══════════════════════════════════════════════════
               TRAFFIC / CHANNELS BREAKDOWN (CONSOLIDATED)
          ══════════════════════════════════════════════════ -->
          <div class="cd-traffic-row">
            <!-- Consolidated Traffic/Channels -->
            <div class="card cd-traffic-card">
              <div style="font-weight:800;font-size:15px;color:#1a3c26;margin-bottom:4px;">Overall Order Channels</div>
              <div style="font-size:12px;color:#6b6b6b;margin-bottom:16px;">All completed orders · Both branches combined</div>
              <canvas id="db-donut-chart-overall" width="160" height="160" style="display:block;margin:0 auto;width:160px;height:160px;"></canvas>
              <div class="cd-donut-legend" id="legend-overall" style="margin-top:16px;">
                <div class="cd-legend-item"><span class="cd-legend-dot" style="background:#2E7D32;"></span><span>Online Orders</span><strong>45%</strong></div>
                <div class="cd-legend-item"><span class="cd-legend-dot" style="background:#F57C00;"></span><span>Walk-in</span><strong>55%</strong></div>
              </div>
              <div class="cd-no-data-note" id="no-data-overall">No channel data available for this period.</div>
            </div>

            <!-- SM Fairview Traffic/Channels -->
            <div class="card cd-traffic-card">
              <div style="font-weight:800;font-size:15px;color:#1a3c26;margin-bottom:4px;">SM Fairview Order Sales Channels</div>
              <div style="font-size:12px;color:#6b6b6b;margin-bottom:16px;">Completed orders · Fairview location</div>
              <canvas id="db-donut-chart-fairview" width="160" height="160" style="display:block;margin:0 auto;width:160px;height:160px;"></canvas>
              <div class="cd-donut-legend" id="legend-fairview" style="margin-top:16px;">
                <div class="cd-legend-item"><span class="cd-legend-dot" style="background:#2E7D32;"></span><span>Online Orders</span><strong>45%</strong></div>
                <div class="cd-legend-item"><span class="cd-legend-dot" style="background:#F57C00;"></span><span>Walk-in</span><strong>55%</strong></div>
              </div>
              <div class="cd-no-data-note" id="no-data-fairview">No channel data available for this period.</div>
            </div>

            <!-- SM San Jose del Monte Traffic/Channels -->
            <div class="card cd-traffic-card">
              <div style="font-weight:800;font-size:15px;color:#1a3c26;margin-bottom:4px;">SM San Jose del Monte Sales Channels</div>
              <div style="font-size:12px;color:#6b6b6b;margin-bottom:16px;">Completed orders · SJDM location</div>
              <canvas id="db-donut-chart-sjdm" width="160" height="160" style="display:block;margin:0 auto;width:160px;height:160px;"></canvas>
              <div class="cd-donut-legend" id="legend-sjdm" style="margin-top:16px;">
                <div class="cd-legend-item"><span class="cd-legend-dot" style="background:#2E7D32;"></span><span>Online Orders</span><strong>45%</strong></div>
                <div class="cd-legend-item"><span class="cd-legend-dot" style="background:#F57C00;"></span><span>Walk-in</span><strong>55%</strong></div>
              </div>
              <div class="cd-no-data-note" id="no-data-sjdm">No channel data available for this period.</div>
            </div>
          </div>

          <!-- ══════════════════════════════════════════════════
               4 LARGE KPI CARDS
          ══════════════════════════════════════════════════ -->
          <div class="cd-kpi-row" style="margin-bottom:12px;">
            <div class="cd-kpi-card cd-kpi--green">
              <div class="cd-kpi-label">Total Revenue</div>
              <div class="cd-kpi-value">₱210,480</div>
              <div class="cd-kpi-sub">Completed orders</div>
              <div class="cd-kpi-bars-wrap"><canvas id="db-bar-revenue"></canvas></div>
            </div>
            <div class="cd-kpi-card cd-kpi--purple">
              <div class="cd-kpi-label">Total Drinks Sold</div>
              <div class="cd-kpi-value">3,842</div>
              <div class="cd-kpi-sub">Completed orders</div>
              <div class="cd-kpi-bars-wrap"><canvas id="db-bar-drinks"></canvas></div>
            </div>
            <div class="cd-kpi-card cd-kpi--orange">
              <div class="cd-kpi-label">Top Selling Drink</div>
              <div class="cd-kpi-value" style="font-size:22px;line-height:1.15;">Calamansi Cane</div>
              <div class="cd-kpi-sub">542 orders this month · ₱89–₱119</div>
              <div class="cd-kpi-bars-wrap"><canvas id="db-bar-top"></canvas></div>
            </div>
            <div class="cd-kpi-card cd-kpi--blue">
              <div class="cd-kpi-label">Online Orders Share</div>
              <div class="cd-kpi-value" style="font-size:22px;line-height:1.15;">0%</div>
              <div class="cd-kpi-sub">No completed online orders this month</div>
              <div class="cd-kpi-bars-wrap"><canvas id="db-bar-online-share"></canvas></div>
            </div>
          </div>

          <!-- ══════════════════════════════════════════════════
               HORIZONTAL BAR CHART — TOP SELLING ITEMS
          ══════════════════════════════════════════════════ -->
          <div class="cd-top-items-card">
            <div class="cd-top-items-title">Top Selling Items (Ranked)</div>
            <div class="cd-top-items-subtitle">Highest to lowest completed orders for this month</div>
            <div class="cd-top-items-chart-wrap">
              <canvas id="db-top-items-horizontal"></canvas>
            </div>
            <div class="cd-top-items-no-data" id="no-data-top-items">No top-selling item data available for the selected month.</div>
          </div>

          <!-- ══════════════════════════════════════════════════
               4 SPARKLINE CARDS
          ══════════════════════════════════════════════════ -->
          <div class="cd-spark-row" style="margin-bottom:12px;">
            <div class="cd-spark-card">
              <div style="display:flex;justify-content:space-between;align-items:flex-start;">
                <span class="cd-spark-label">Revenue Today</span>
              </div>
              <div class="cd-spark-value">₱8,450</div>
              <div class="cd-spark-canvas-wrap"><canvas id="db-spark-revenue"></canvas></div>
            </div>
            <div class="cd-spark-card">
              <div style="display:flex;justify-content:space-between;align-items:flex-start;">
                <span class="cd-spark-label">Orders Today</span>
              </div>
              <div class="cd-spark-value">64</div>
              <div class="cd-spark-canvas-wrap"><canvas id="db-spark-orders"></canvas></div>
            </div>
            <div class="cd-spark-card">
              <div style="display:flex;justify-content:space-between;align-items:flex-start;">
                <span class="cd-spark-label">Avg Order Value</span>
              </div>
              <div class="cd-spark-value">₱164.00</div>
              <div class="cd-spark-canvas-wrap"><canvas id="db-spark-avg"></canvas></div>
            </div>
            <div class="cd-spark-card">
              <div style="display:flex;justify-content:space-between;align-items:flex-start;">
                <span class="cd-spark-label">Walk-in Share</span>
              </div>
              <div class="cd-spark-value">38%</div>
              <div class="cd-spark-canvas-wrap"><canvas id="db-spark-repeat"></canvas></div>
            </div>
          </div>


          <!-- ══════════════════════════════════════════════════
               TODAY'S ORDER QUICK STATS (live counts)
          ══════════════════════════════════════════════════ -->
          <div style="margin-top:12px;display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:12px;">
            <div class="card stat-card stat--sjdm" id="sm-sjdm-card">
              <h3>Today's Orders · SJDM</h3>
              <div style="font-size:36px;font-weight:800;color:#fff;" id="sm-sjdm-count">0</div>
            </div>
            <div class="card stat-card stat--fairview" id="sm-fairview-card">
              <h3>Today's Orders · Fairview</h3>
              <div style="font-size:36px;font-weight:800;color:#fff;" id="sm-fairview-count">0</div>
            </div>
            <div class="card stat-card stat--total" id="total-orders-card">
              <h3>Today's Total Orders</h3>
              <div style="font-size:36px;font-weight:800;color:#fff;" id="total-orders-count">0</div>
            </div>
          </div>

          <!-- ══════════════════════════════════════════════════
               ANNOUNCEMENTS
          ══════════════════════════════════════════════════ -->
          <div style="margin-top:12px;display:grid;grid-template-columns:repeat(3,1fr);gap:12px;">
            <div class="card">
              <h3>Post Announcement</h3>
              <form id="announcement-form" style="margin-top:12px;">
                <div style="margin-bottom:16px;">
                  <label style="display:block;margin-bottom:4px;font-size:13px;color:var(--green-700);font-weight:600;">Announcement Title:</label>
                  <input type="text" id="announcement-title" placeholder="Enter announcement title"
                    style="width:100%;padding:10px;border-radius:8px;border:1px solid rgba(0,0,0,0.1);font-size:13px;font-family:var(--font-primary);">
                </div>
                <div style="margin-bottom:16px;">
                  <label style="display:block;margin-bottom:4px;font-size:13px;color:var(--green-700);font-weight:600;">Announcement Content:</label>
                  <textarea id="announcement-content" rows="4" placeholder="Enter announcement content"
                    style="width:100%;padding:10px;border-radius:8px;border:1px solid rgba(0,0,0,0.1);font-size:13px;font-family:var(--font-primary);resize:vertical;"></textarea>
                </div>
                <button type="submit" class="btn btn--primary" style="width:100%;">
                  <i class="fa-solid fa-bullhorn"></i> Post Announcement
                </button>
              </form>
            </div>
            <div class="card">
              <h3>Recent Announcements</h3>
              <div id="announcements-list" style="margin-top:12px;max-height:400px;overflow-y:auto;">
              </div>
            </div>
            <div class="card">
              <h3>Out of Stock Notifications</h3>
              <div id="out-of-stock-list" style="margin-top:12px;max-height:400px;overflow-y:auto;">
              </div>
            </div>
          </div>

        </div>


        <!-- Menu Management Section -->
        <div class="content-section" id="menu-management" style="display:none;">
          <div class="card col-12">
            <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
              <button id="add-item-btn" class="btn btn--primary">
                <i class="fa-solid fa-plus-circle"></i>
                Add New Item
              </button>
              
              <button id="edit-menu-btn" class="btn btn--outline">
                <i class="fa-solid fa-pen-to-square"></i>
                Edit Current Menu
              </button>
            </div>

            <div style="margin-bottom:24px;">
              <h3 style="border-bottom:2px solid var(--bg-light);padding-bottom:8px;">Current Menu Items View</h3>
              
              <div id="menu-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:18px;margin-top:18px;">
                <!-- Menu items will be dynamically inserted here -->
              </div>
              
              <p id="no-menu-message" style="text-align:center;color:var(--muted);margin-top:24px;font-size:14px;display:none;">
                No menu items available yet. Please click "Add New Item" to begin!
              </p>
            </div>
          </div>
        </div>

        <!-- Drink stock by branch (Fairview vs SJDM) -->
        <div class="content-section" id="drink-stocks" style="display:none;">
          <div class="ds-stack">
            <div class="ds-hero card col-12">
              <div class="ds-hero__text">
                <h3 class="ds-hero__title">Drink stock</h3>
                <p class="ds-hero__sub">Fairview and SJDM are independent. Toggles post a branch announcement for cashiers. Same-browser updates sync automatically.</p>
              </div>
              <div class="ds-hero__chips">
                <span class="ds-chip ds-chip--fv"><i class="fa-solid fa-leaf"></i> Fairview</span>
                <span class="ds-chip ds-chip--sj"><i class="fa-solid fa-store"></i> SJDM</span>
              </div>
            </div>
            <div class="ds-table-card card col-12">
              <div class="ds-table-head">
                <span><i class="fa-solid fa-list"></i> Menu items</span>
              </div>
              <div class="table-wrapper ds-table-scroll">
                <table class="ds-stock-table" aria-label="Drink availability by branch">
                  <thead>
                    <tr>
                      <th scope="col">Drink</th>
                      <th scope="col"><span class="ds-th-branch ds-th-branch--fv">SM Fairview</span><span class="ds-th-hint">In stock?</span></th>
                      <th scope="col"><span class="ds-th-branch ds-th-branch--sj">SM San Jose del Monte</span><span class="ds-th-hint">In stock?</span></th>
                    </tr>
                  </thead>
                  <tbody id="admin-drink-stock-tbody">
                    <tr><td colspan="3" class="muted">Loading…</td></tr>
                  </tbody>
                </table>
              </div>
            </div>
            <p class="ds-footnote">Stored in <code>jessieDrinkStockStatus</code> (per branch). Customers see stock after choosing a branch on the menu page.</p>
          </div>
        </div>

        <!-- Profile Management Section -->
        <div class="content-section" id="profile" style="display:none;">
          <div class="card col-12">
            <div class="mb-6 p-4" style="background:#d1fae5;border-left:4px solid #10b981;color:#065f46;border-radius:8px;padding:14px 16px;">
              <p style="font-weight:bold;margin:0 0 4px 0;">Profile Management</p>
              <p style="margin:0;font-size:13px;">Update your admin account details</p>
            </div>
            
            <div class="grid" style="gap:18px;">
              <!-- Target account selector -->
              <div class="card col-12">
                <h3>Target Account</h3>
                <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;margin-top:12px;">
                  <div style="min-width:240px;">
                    <label style="display:block;margin-bottom:4px;font-size:13px;color:var(--green-700);font-weight:600;">Select Account</label>
                    <select id="account-target" style="width:100%;padding:10px;border-radius:8px;border:1px solid rgba(0,0,0,0.1);font-size:13px;font-family:var(--font-primary);cursor:pointer;">
                      <option value="admin">Administrator</option>
                      <option value="cashier_fairview">Cashier - SM Fairview</option>
                      <option value="cashier_sjdm">Cashier - SM San Jose del Monte</option>
                    </select>
                  </div>
                  <div style="flex:1;min-width:260px;">
                    <label style="display:block;margin-bottom:4px;font-size:13px;color:var(--green-700);font-weight:600;">Current Email</label>
                    <input type="email" id="current-email" readonly
                      style="width:100%;padding:10px;border-radius:8px;border:1px solid rgba(0,0,0,0.1);font-size:13px;font-family:var(--font-primary);background:#f5f5f5;">
                  </div>
                </div>
              </div>
              <!-- Change Email -->
              <div class="card col-6">
                <h3>Change Email</h3>
                <form id="change-email-form" style="margin-top:12px;">
                  <div style="margin-bottom:16px;">
                    <label style="display:block;margin-bottom:4px;font-size:13px;color:var(--green-700);font-weight:600;">New Email:</label>
                    <input type="email" id="new-email" placeholder="Enter new email" required
                      style="width:100%;padding:10px;border-radius:8px;border:1px solid rgba(0,0,0,0.1);font-size:13px;font-family:var(--font-primary);">
                  </div>
                  <div style="margin-bottom:16px;">
                    <label style="display:block;margin-bottom:4px;font-size:13px;color:var(--green-700);font-weight:600;">Confirm New Email:</label>
                    <input type="email" id="confirm-email" placeholder="Confirm new email" required
                      style="width:100%;padding:10px;border-radius:8px;border:1px solid rgba(0,0,0,0.1);font-size:13px;font-family:var(--font-primary);">
                  </div>
                  <button type="submit" class="btn btn--primary" style="width:100%;">
                    <i class="fa-solid fa-envelope"></i> Update Email
                  </button>
                </form>
              </div>
              
              <!-- Change Password -->
              <div class="card col-6">
                <h3>Change Password</h3>
                <form id="change-password-form" style="margin-top:12px;">
                  <div style="margin-bottom:16px;">
                    <label style="display:block;margin-bottom:4px;font-size:13px;color:var(--green-700);font-weight:600;">Current Password:</label>
                    <div style="position:relative;">
                      <input type="password" id="current-password" placeholder="Enter current password" required
                        style="width:100%;padding:10px 40px 10px 10px;border-radius:8px;border:1px solid rgba(0,0,0,0.1);font-size:13px;font-family:var(--font-primary);">
                      <button type="button" id="toggle-admin-current-password" aria-label="Show/Hide password" 
                        style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:transparent;border:none;color:var(--green-700);cursor:pointer;font-size:16px;">
                        <i class="fa-solid fa-eye"></i>
                      </button>
                    </div>
                  </div>
                  <div style="margin-bottom:16px;">
                    <label style="display:block;margin-bottom:4px;font-size:13px;color:var(--green-700);font-weight:600;">New Password:</label>
                    <div style="position:relative;">
                      <input type="password" id="new-password" placeholder="Enter new password" required
                        style="width:100%;padding:10px 40px 10px 10px;border-radius:8px;border:1px solid rgba(0,0,0,0.1);font-size:13px;font-family:var(--font-primary);">
                      <button type="button" id="toggle-admin-new-password" aria-label="Show/Hide password" 
                        style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:transparent;border:none;color:var(--green-700);cursor:pointer;font-size:16px;">
                        <i class="fa-solid fa-eye"></i>
                      </button>
                    </div>
                  </div>
                  <div style="margin-bottom:16px;">
                    <label style="display:block;margin-bottom:4px;font-size:13px;color:var(--green-700);font-weight:600;">Confirm New Password:</label>
                    <div style="position:relative;">
                      <input type="password" id="confirm-password" placeholder="Confirm new password" required
                        style="width:100%;padding:10px 40px 10px 10px;border-radius:8px;border:1px solid rgba(0,0,0,0.1);font-size:13px;font-family:var(--font-primary);">
                      <button type="button" id="toggle-admin-confirm-password" aria-label="Show/Hide password" 
                        style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:transparent;border:none;color:var(--green-700);cursor:pointer;font-size:16px;">
                        <i class="fa-solid fa-eye"></i>
                      </button>
                    </div>
                  </div>
                  <button type="submit" class="btn btn--primary" style="width:100%;">
                    <i class="fa-solid fa-lock"></i> Update Password
                  </button>
                </form>
              </div>
            </div>
          </div>
        </div>

        <!-- Sales Report Section -->
        <div class="content-section" id="sales-report" style="display:none;">
          <div class="card col-12">
            <div class="mb-6 p-4" style="background:#e0e7ff;border-left:4px solid #6366f1;color:#3730a3;border-radius:8px;padding:14px 16px;">
              <p style="font-weight:bold;margin:0 0 4px 0;">Sales Report</p>
              <p style="margin:0;font-size:13px;">Consolidated and per-branch sales analytics</p>
            </div>

            <!-- Tabs -->
            <div class="card col-12" style="padding:0;">
              <div id="sales-tabs" style="display:flex;gap:8px;border-bottom:2px solid var(--bg-light);padding:8px 8px 0 8px;flex-wrap:wrap;">
                <button class="btn btn--outline small sales-tab active" data-tab="tab-consolidated" title="Overall view with live cashier dashboard">
                  <i class="fa-solid fa-layer-group"></i> Consolidated
                </button>
                <button class="btn btn--outline small sales-tab" data-tab="tab-daily">
                  <i class="fa-solid fa-calendar-day"></i> Daily
                </button>
                <button class="btn btn--outline small sales-tab" data-tab="tab-weekly">
                  <i class="fa-solid fa-calendar-week"></i> Weekly
                </button>
                <button class="btn btn--outline small sales-tab" data-tab="tab-monthly">
                  <i class="fa-solid fa-calendar-days"></i> Monthly
                </button>
                <button class="btn btn--outline small sales-tab" data-tab="tab-walkin">
                  <i class="fa-solid fa-person-walking"></i> Walk-in
                </button>
                <button class="btn btn--outline small sales-tab" data-tab="tab-online">
                  <i class="fa-solid fa-globe"></i> Online Customers
                </button>
                <button class="btn btn--outline small sales-tab" data-tab="tab-best-sellers">
                  <i class="fa-solid fa-chart-column"></i> Best Sellers
                </button>
              </div>

              <!-- Tab Panels -->
              <div id="tab-panels" style="padding:12px;">
                <!-- Consolidated Panel — Live Cashier Dashboard iframe -->
                <div id="tab-consolidated" class="sales-tab-panel" style="display:block;">
                  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;gap:12px;flex-wrap:wrap;">
                    <h3 style="margin:0;">Cashier Dashboard (Consolidated)</h3>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                      <div style="position:relative;display:flex;align-items:center;">
                        <i class="fa-solid fa-search" style="position:absolute;left:12px;color:var(--muted);font-size:14px;pointer-events:none;z-index:1;"></i>
                        <input type="text" id="consolidated-search-input" placeholder="Search by Order ID or Customer..."
                          style="padding:10px 38px 10px 38px;border-radius:10px;border:1px solid rgba(0,0,0,0.1);font-size:13px;font-family:var(--font-primary);width:280px;min-width:200px;background:#fff;">
                        <button id="clear-search-btn" type="button" style="position:absolute;right:8px;background:none;border:none;color:var(--muted);cursor:pointer;padding:4px;display:none;z-index:2;font-size:14px;" title="Clear search">
                          <i class="fa-solid fa-times-circle"></i>
                        </button>
                      </div>
                      <button id="refresh-cashier-dashboard-btn" class="btn btn--outline" title="Refresh dashboard" style="display:inline-flex;align-items:center;gap:8px;">
                        <i class="fa-solid fa-rotate-right"></i> Refresh
                      </button>
                    </div>
                  </div>
                  <iframe id="cashier-dashboard-iframe" src="../cashier_fairview/cashier.php?adminView=1" title="Cashier Dashboard (Consolidated)"
                    style="width:calc(100% + 36px);height:70vh;border:0;border-radius:12px;box-shadow:var(--shadow);margin-left:-18px;"></iframe>
                  <p style="font-size:12px;color:var(--muted);margin-top:8px;">
                    <i class="fa-solid fa-info-circle"></i> Click refresh to load the latest data.
                  </p>
                </div>

                <!-- Daily Sales Panel -->
                <div id="tab-daily" class="sales-tab-panel" style="display:none;">
                  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;gap:8px;flex-wrap:wrap;">
                    <h3 style="margin:0;">Daily Sales (Completed Orders Only)</h3>
                    <div style="display:flex;gap:8px;align-items:center;">
                      <input type="date" id="daily-date-input" style="padding:8px 10px;border-radius:8px;border:1px solid rgba(0,0,0,0.1);font-size:13px;" />
                      <button id="refresh-daily-btn" class="btn btn--outline" title="Refresh daily report"><i class="fa-solid fa-rotate-right"></i> Refresh</button>
                    </div>
                  </div>
                  <div class="card col-12">
                    <h4 style="margin:0 0 8px 0;">SM San Jose del Monte</h4>
                    <div id="daily-table-sjdm" class="table-wrapper"></div>
                    <div id="daily-total-sjdm" style="margin-top:8px;font-weight:700;color:var(--green-700);"></div>
                  </div>
                  <div class="card col-12" style="margin-top:16px;">
                    <h4 style="margin:0 0 8px 0;">SM Fairview</h4>
                    <div id="daily-table-fairview" class="table-wrapper"></div>
                    <div id="daily-total-fairview" style="margin-top:8px;font-weight:700;color:var(--green-700);"></div>
                  </div>
                  <div class="card col-12" style="margin-top:16px;">
                    <h4 style="margin:0 0 8px 0;">Consolidated</h4>
                    <div id="daily-table-consolidated" class="table-wrapper"></div>
                  </div>
                  <div class="card col-12" style="background:#f9fafb;">
                    <h4 style="margin:0 0 8px 0;">Consolidated Total</h4>
                    <div id="daily-total-consolidated" style="font-weight:800;color:var(--green-700);"></div>
                  </div>
                </div>

                <!-- Weekly Panel -->
                <div id="tab-weekly" class="sales-tab-panel" style="display:none;">
                  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;gap:8px;flex-wrap:wrap;">
                    <h3 style="margin:0;">Weekly Sales (Completed)</h3>
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                      <button id="refresh-weekly-btn" class="btn btn--outline" title="Refresh report"><i class="fa-solid fa-rotate-right"></i> Refresh</button>
                    </div>
                  </div>
                  <div class="card col-12" style="background:#f9fafb;">
                    <h4 style="margin:0 0 8px 0;">This Week</h4>
                    <div class="card col-12"><h5 style="margin:0 0 8px 0;">SM San Jose del Monte</h5><div id="weekly-table-sjdm"></div><div id="weekly-total-sjdm" style="margin-top:8px;font-weight:700;color:var(--green-700);"></div></div>
                    <div class="card col-12" style="margin-top:16px;"><h5 style="margin:0 0 8px 0;">SM Fairview</h5><div id="weekly-table-fairview"></div><div id="weekly-total-fairview" style="margin-top:8px;font-weight:700;color:var(--green-700);"></div></div>
                    <div class="card col-12" style="margin-top:16px;"><h5 style="margin:0 0 8px 0;">Consolidated</h5><div id="weekly-table-consolidated"></div><div id="weekly-total-consolidated" style="margin-top:8px;font-weight:800;color:var(--green-700);"></div></div>
                  </div>
                </div>

                <!-- Monthly Panel -->
                <div id="tab-monthly" class="sales-tab-panel" style="display:none;">
                  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;gap:8px;flex-wrap:wrap;">
                    <h3 style="margin:0;">Monthly Sales (Completed)</h3>
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                      <button id="refresh-monthly-btn" class="btn btn--outline" title="Refresh report"><i class="fa-solid fa-rotate-right"></i> Refresh</button>
                    </div>
                  </div>
                  <div class="card col-12" style="background:#f9fafb;">
                    <h4 style="margin:0 0 8px 0;">This Month</h4>
                    <div class="card col-12"><h5 style="margin:0 0 8px 0;">SM San Jose del Monte</h5><div id="monthly-table-sjdm"></div><div id="monthly-total-sjdm" style="margin-top:8px;font-weight:700;color:var(--green-700);"></div></div>
                    <div class="card col-12" style="margin-top:16px;"><h5 style="margin:0 0 8px 0;">SM Fairview</h5><div id="monthly-table-fairview"></div><div id="monthly-total-fairview" style="margin-top:8px;font-weight:700;color:var(--green-700);"></div></div>
                    <div class="card col-12" style="margin-top:16px;"><h5 style="margin:0 0 8px 0;">Consolidated</h5><div id="monthly-table-consolidated"></div><div id="monthly-total-consolidated" style="margin-top:8px;font-weight:800;color:var(--green-700);"></div></div>
                  </div>
                </div>

                <!-- Walk-in Panel -->
                <div id="tab-walkin" class="sales-tab-panel" style="display:none;">
                  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;gap:8px;flex-wrap:wrap;">
                    <h3 style="margin:0;">Walk-in Orders</h3>
                    <button id="refresh-walkin-btn" class="btn btn--outline" title="Refresh">
                      <i class="fa-solid fa-rotate-right"></i> Refresh
                    </button>
                  </div>
                  <div class="card col-12"><h4 style="margin:0 0 8px 0;">All Walk-in Orders</h4><div id="walkin-table"></div></div>
                </div>

                <!-- Online Customers Panel -->
                <div id="tab-online" class="sales-tab-panel" style="display:none;">
                  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;gap:8px;flex-wrap:wrap;">
                    <h3 style="margin:0;">Online Customers</h3>
                    <button id="refresh-online-btn" class="btn btn--outline" title="Refresh">
                      <i class="fa-solid fa-rotate-right"></i> Refresh
                    </button>
                  </div>
                  <div class="card col-12"><h4 style="margin:0 0 8px 0;">All Online Orders</h4><div id="online-table"></div></div>
                </div>

                <!-- Best Sellers Panel -->
                <div id="tab-best-sellers" class="sales-tab-panel" style="display:none;">
                  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;gap:8px;flex-wrap:wrap;">
                    <h3 style="margin:0;">Best Selling Drinks</h3>
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                      <button id="refresh-best-sellers-btn" class="btn btn--outline" title="Refresh best sellers"><i class="fa-solid fa-rotate-right"></i> Refresh</button>
                    </div>
                  </div>
                  <div class="grid" style="gap:18px;">
                    <div class="card col-6">
                      <h4 style="margin:0 0 8px 0;">Top Items (By Quantity)</h4>
                      <div id="best-sellers-table"></div>
                    </div>
                    <div class="card col-6">
                      <h4 style="margin:0 0 8px 0;">Chart</h4>
                      <canvas id="best-sellers-chart" width="400" height="260" style="background:#fff;border:1px solid rgba(0,0,0,0.06);border-radius:8px;position:relative;"></canvas>
                      <div id="best-sellers-legend" style="margin-top:10px;display:flex;flex-wrap:wrap;gap:10px;font-size:12px;color:#111827;"></div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

      </section>
    </main>

  </div>

  <!-- Menu Modal -->
  <div id="menu-modal" class="modal" style="display:none;">
    <div class="modal-content">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;border-bottom:2px solid var(--bg-light);padding-bottom:16px;">
        <h2 style="margin:0;color:var(--green-700);font-size:24px;" id="modal-title">Menu Item</h2>
        <button id="close-modal-btn" style="background:none;border:none;font-size:32px;color:var(--green-700);cursor:pointer;line-height:1;">&times;</button>
      </div>
      
      <form id="add-item-form" data-editing-id="-1" style="margin-bottom:24px;">
        <input type="hidden" id="item-image-data" value="">

        <input type="text" id="item-name" placeholder="Item Name (e.g., Lychee Cane)" required
          style="width:100%;padding:12px;margin-bottom:12px;border-radius:10px;border:1px solid rgba(0,0,0,0.1);font-size:14px;font-family:var(--font-primary);">
        
        <textarea id="item-description" placeholder="Description (e.g., Tropical sweetness meets cane juice)" required
          style="width:100%;padding:12px;margin-bottom:12px;border-radius:10px;border:1px solid rgba(0,0,0,0.1);font-size:14px;font-family:var(--font-primary);resize:vertical;" rows="3"></textarea>
        
        <!-- Price Inputs for Each Size -->
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
          <div>
            <label style="display:block;margin-bottom:4px;font-size:13px;color:var(--green-700);font-weight:600;">Regular Size Price (₱):</label>
            <input type="number" id="item-price-regular" placeholder="0.00" step="0.01" min="0" required
              style="width:100%;padding:12px;border-radius:10px;border:1px solid rgba(0,0,0,0.1);font-size:14px;font-family:var(--font-primary);">
          </div>
          <div>
            <label style="display:block;margin-bottom:4px;font-size:13px;color:var(--green-700);font-weight:600;">Tall Size Price (₱):</label>
            <input type="number" id="item-price-tall" placeholder="0.00" step="0.01" min="0" required
              style="width:100%;padding:12px;border-radius:10px;border:1px solid rgba(0,0,0,0.1);font-size:14px;font-family:var(--font-primary);">
          </div>
        </div>
        
        <label style="display:block;margin-bottom:4px;font-size:13px;color:var(--green-700);font-weight:600;" id="image-label">Upload Item Photo:</label>
        <input type="file" id="item-image" accept="image/*"
          style="width:100%;padding:10px;margin-bottom:12px;border-radius:10px;border:1px solid rgba(0,0,0,0.1);font-size:13px;font-family:var(--font-primary);cursor:pointer;">
        
        <button type="submit" id="save-item-btn" class="btn btn--primary" style="width:100%;margin-bottom:12px;">
          <i class="fa-solid fa-save"></i> Save Item
        </button>

        <button type="button" id="delete-item-on-edit-btn" class="btn btn--outline" style="width:100%;background:#ef4444;color:#fff;border-color:#dc2626;display:none;">
          <i class="fa-solid fa-trash-can"></i> Delete This Item
        </button>
      </form>

      <div id="current-menu-container" style="background:var(--bg-light);padding:18px;border-radius:16px;border:2px solid var(--green-600);display:none;">
        <h3 style="margin:0 0 16px 0;color:var(--green-700);font-size:18px;">Current Menu List</h3>
        <ul id="menu-list" style="list-style:none;padding:0;margin:0;">
          <!-- Menu items for editing will be populated here -->
        </ul>
      </div>
    </div>
  </div>

  <!-- Order Details Modal -->
  <div id="order-details-modal" class="modal" style="display:none;">
    <div class="modal-content" style="max-width:800px;">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;border-bottom:2px solid var(--bg-light);padding-bottom:16px;">
        <h2 style="margin:0;color:var(--green-700);font-size:24px;" id="order-modal-title">Order Details</h2>
        <button id="close-order-modal-btn" style="background:none;border:none;font-size:32px;color:var(--green-700);cursor:pointer;line-height:1;">&times;</button>
      </div>
      
      <div id="order-details-content">
        <!-- Order details will be populated here -->
      </div>
    </div>
  </div>

  <script src="../../assets/js/drink-stock-storage.js"></script>
  <script src="../../assets/js/api-helper.js"></script>
  <script>
    // Add db_connect path for API calls
    const API_BASE = '';
  </script>
  <script src="js/analytics-loader.js?v=10"></script>
  <script src="js/admin.js?v=10"></script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
  <script>
    (function () {
      async function deleteTwoFARequest(id) {
        if (!id) return;
        if (!confirm('Delete this 2FA notification?')) return;
        try {
          const res = await fetch('admin.php?security_api=1&action=delete_2fa&id=' + encodeURIComponent(id), {
            credentials: 'same-origin'
          });
          const data = await res.json();
          if (!data.success) {
            alert(data.message || 'Failed to delete notification.');
            return;
          }
          refreshTwoFARequests();
        } catch (e) {
          alert('Failed to delete notification.');
        }
      }

      async function refreshTwoFARequests() {
        const listEl = document.getElementById('admin-2fa-list');
        const badgeEl = document.getElementById('admin-2fa-pending-badge');
        if (!listEl || !badgeEl) return;
        try {
          const res = await fetch('admin.php?security_api=1&action=list_2fa', { credentials: 'same-origin' });
          const data = await res.json();
          if (!data.success) return;

          const pendingCount = Number(data.pending_count || 0);
          badgeEl.textContent = pendingCount + ' pending';
          badgeEl.style.background = pendingCount > 0 ? '#ef4444' : '#10b981';

          if (!Array.isArray(data.rows) || data.rows.length === 0) {
            listEl.innerHTML = 'No 2FA login requests yet.';
            return;
          }

          listEl.innerHTML = data.rows.map(function (row) {
            const isPending = row.status === 'pending' && new Date(row.expires_at).getTime() >= Date.now();
            const statusColor = isPending ? '#f59e0b' : (row.status === 'used' ? '#10b981' : '#6b7280');
            const branchLabel = row.branch === 'fairview' ? 'SM Fairview' : 'SM San Jose del Monte';
            return '<div style="padding:8px 10px;border:1px solid rgba(0,0,0,0.08);border-radius:8px;margin-bottom:8px;background:#fff;">'
              + '<div style="display:flex;justify-content:space-between;gap:8px;align-items:center;flex-wrap:wrap;">'
              + '<strong>' + row.cashier_email + '</strong>'
              + '<span style="background:' + statusColor + ';color:#fff;padding:2px 8px;border-radius:999px;font-size:11px;">' + (isPending ? 'pending' : row.status) + '</span>'
              + '</div>'
              + '<div style="margin-top:6px;color:#555;">Branch: ' + branchLabel + '</div>'
              + '<div style="margin-top:4px;">OTP: <strong style="letter-spacing:1px;">' + row.otp_code + '</strong> (expires: ' + row.expires_at + ')</div>'
              + '<div style="margin-top:8px;text-align:right;">'
              + '<button data-delete-2fa-id="' + row.id + '" style="background:#ef4444;color:#fff;border:none;border-radius:6px;padding:5px 10px;font-size:12px;cursor:pointer;">Delete</button>'
              + '</div>'
              + '</div>';
          }).join('');
          listEl.querySelectorAll('button[data-delete-2fa-id]').forEach(function (btn) {
            btn.addEventListener('click', function () {
              deleteTwoFARequest(this.getAttribute('data-delete-2fa-id'));
            });
          });
        } catch (_) {
          // Ignore temporary polling errors.
        }
      }

      document.addEventListener('DOMContentLoaded', function () {
        refreshTwoFARequests();
        setInterval(refreshTwoFARequests, 10000);
      });
    })();
  </script>

  <!-- ========================================================
       CONSOLIDATED ANALYTICS DASHBOARD — Chart.js Logic
       Data reflects actual Jessie Cane business:
       Products: Pure Sugarcane ₱79–109, Calamansi Cane ₱89–119,
                 Orange Cane ₱109–139, Strawberry Yogurt Cane ₱119–149, etc.
       Branches: SM Fairview + SM San Jose del Monte
       Order types: Walk-in (cash) + Digital/Online (GCash)
  ======================================================== -->
  <script>
  (function() {
    'use strict';

    let cdChartsInitialized = false;
    const cdChartInstances = {};

    /* ── Realistic daily revenue data for March 2026 ──────────────
       Based on typical SM mall fresh-drink stall patterns:
       - Weekdays: ₱5,000–₱9,000 (mix of both branches)
       - Weekends/peak: ₱11,000–₱18,000
       - Month-end run-up as March nears end (summer heat building up)
       Total = ₱210,480 across 30 days
    ─────────────────────────────────────────────────────────────── */
    const marchLabels = [
      'Mar 1','Mar 3','Mar 5','Mar 7','Mar 9','Mar 11','Mar 13','Mar 15',
      'Mar 17','Mar 19','Mar 21','Mar 23','Mar 25','Mar 27','Mar 29','Mar 30'
    ];
    const marchRevenue = [
      5200, 5800, 6100, 7200, 7800, 6400, 8100, 8900,
      9300, 10200, 11500, 12800, 13400, 14100, 15600, 17280
    ]; // sampled at every other day for smooth curve

    /* ── Mini bar chart data (4-week breakdown inside KPI cards) ── */
    const weeklyRevenue    = [42800, 51200, 58400, 58080];
    const weeklyDrinks     = [784, 936, 1072, 1050];
    const weeklyConversion = [62, 66, 71, 74];
    const weeklyCalamansi  = [108, 132, 148, 154];

    /* ── Sparkline trailing-7-days data ──────────────────────────── */
    const last7Days = ['Mar 24','Mar 25','Mar 26','Mar 27','Mar 28','Mar 29','Mar 30'];
    const sparkRevenue    = [7100, 8200, 7600, 9100, 7800, 9300, 8450];
    const sparkOrders     = [48, 56, 50, 62, 52, 61, 64];
    const sparkAvg        = [148, 146, 152, 147, 150, 152, 164];
    const sparkRepeat     = [31, 33, 35, 34, 37, 36, 38];

    /* ── Color helpers ─────────────────────────────────────────── */
    function rgba(hex, a) {
      const r = parseInt(hex.slice(1,3),16);
      const g = parseInt(hex.slice(3,5),16);
      const b = parseInt(hex.slice(5,7),16);
      return `rgba(${r},${g},${b},${a})`;
    }

    /* ── Destroy existing chart instance if any ─────────────────── */
    function destroyChart(id) {
      if (cdChartInstances[id]) {
        cdChartInstances[id].destroy();
        delete cdChartInstances[id];
      }
    }

    /* ── Line Chart — Daily Revenue Trend ──────────────────────── */
    function initLineChart() {
      destroyChart('line');
      const ctx = document.getElementById('cd-revenue-line-chart');
      if (!ctx) return;
      const gradient = ctx.getContext('2d').createLinearGradient(0, 0, 0, 260);
      gradient.addColorStop(0, rgba('#2E7D32', 0.28));
      gradient.addColorStop(1, rgba('#2E7D32', 0.01));

      cdChartInstances['line'] = new Chart(ctx, {
        type: 'line',
        data: {
          labels: marchLabels,
          datasets: [{
            label: 'Daily Revenue (₱)',
            data: marchRevenue,
            borderColor: '#2E7D32',
            borderWidth: 2.5,
            backgroundColor: gradient,
            tension: 0.45,
            fill: true,
            pointBackgroundColor: '#2E7D32',
            pointRadius: 4,
            pointHoverRadius: 6,
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: true,
          plugins: {
            legend: { display: false },
            tooltip: {
              callbacks: {
                label: ctx => ' ₱' + ctx.parsed.y.toLocaleString()
              }
            }
          },
          scales: {
            x: {
              grid: { color: rgba('#000000', 0.04), drawBorder: false },
              ticks: { color: '#6b6b6b', font: { size: 11 } }
            },
            y: {
              min: 0,
              max: 20000,
              grid: { color: rgba('#000000', 0.06), drawBorder: false, borderDash: [4,4] },
              ticks: {
                color: '#6b6b6b',
                font: { size: 11 },
                callback: v => '₱' + (v/1000).toFixed(0) + 'k'
              }
            }
          }
        }
      });
    }

    /* ── Donut Chart — Traffic Channels ──────────────────────── */
    function initDonutChart() {
      destroyChart('donut');
      const ctx = document.getElementById('cd-donut-chart');
      if (!ctx) return;
      cdChartInstances['donut'] = new Chart(ctx, {
        type: 'doughnut',
        data: {
          labels: ['Online (GCash)', 'Walk-in (Cash)', 'Delivery', 'Social/Promo'],
          datasets: [{
            data: [45, 28, 18, 9],
            backgroundColor: ['#2E7D32','#F57C00','#6B4E9E','#0288D1'],
            borderWidth: 0,
            hoverOffset: 6
          }]
        },
        options: {
          responsive: false,
          cutout: '62%',
          plugins: { legend: { display: false }, tooltip: {
            callbacks: { label: ctx => ' ' + ctx.label + ': ' + ctx.parsed + '%' }
          }}
        }
      });
    }

    /* ── Mini bar chart factory ────────────────────────────────── */
    function initKpiBar(id, data, color) {
      destroyChart(id);
      const ctx = document.getElementById(id);
      if (!ctx) return;
      cdChartInstances[id] = new Chart(ctx, {
        type: 'bar',
        data: {
          labels: ['Wk1','Wk2','Wk3','Wk4'],
          datasets: [{
            data,
            backgroundColor: rgba(color, 0.45),
            hoverBackgroundColor: rgba(color, 0.75),
            borderRadius: 4,
            borderSkipped: false
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false }, tooltip: { enabled: false } },
          scales: { x: { display: false }, y: { display: false, min: 0 } }
        }
      });
    }

    /* ── Sparkline factory ─────────────────────────────────────── */
    function initSparkline(id, data, color) {
      destroyChart(id);
      const ctx = document.getElementById(id);
      if (!ctx) return;
      const gradient = ctx.getContext('2d').createLinearGradient(0, 0, 0, 48);
      gradient.addColorStop(0, rgba(color, 0.18));
      gradient.addColorStop(1, rgba(color, 0.0));

      cdChartInstances[id] = new Chart(ctx, {
        type: 'line',
        data: {
          labels: last7Days,
          datasets: [{
            data,
            borderColor: color,
            borderWidth: 2,
            backgroundColor: gradient,
            tension: 0.5,
            fill: true,
            pointRadius: 0
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false }, tooltip: { enabled: false } },
          scales: { x: { display: false }, y: { display: false } }
        }
      });
    }

    /* ── Master init ───────────────────────────────────────────── */
    function initConsolidatedDashboard() {
      if (cdChartsInitialized) return;
      // Small delay so the panel is fully visible and has dimensions
      setTimeout(() => {
        initLineChart();
        initDonutChart();
        initKpiBar('cd-bar-revenue',    weeklyRevenue,    '#2E7D32');
        initKpiBar('cd-bar-drinks',     weeklyDrinks,     '#6B4E9E');
        initKpiBar('cd-bar-conversion', weeklyConversion, '#0288D1');
        initKpiBar('cd-bar-top',        weeklyCalamansi,  '#F57C00');
        initSparkline('cd-spark-revenue', sparkRevenue, '#2E7D32');
        initSparkline('cd-spark-orders',  sparkOrders,  '#6B4E9E');
        initSparkline('cd-spark-avg',     sparkAvg,     '#F57C00');
        initSparkline('cd-spark-repeat',  sparkRepeat,  '#0288D1');
        cdChartsInitialized = true;
      }, 80);
    }

    /* ── Refresh handler (resets init flag so charts redraw) ──── */
    window.refreshConsolidatedDashboard = function() {
      cdChartsInitialized = false;
      initConsolidatedDashboard();
      // Spin the refresh icon
      const btn = document.getElementById('refresh-cashier-dashboard-btn');
      if (btn) {
        const icon = btn.querySelector('i');
        if (icon) {
          icon.style.transition = 'transform 0.6s ease';
          icon.style.transform = 'rotate(360deg)';
          setTimeout(() => { icon.style.transform = ''; }, 700);
        }
      }
    };

    /* ── Watch for consolidated tab being activated ─────────────
       The existing admin.js uses data-tab attribute on buttons.
       We hook into tab clicks to trigger our init.
    ─────────────────────────────────────────────────────────────── */
    document.addEventListener('DOMContentLoaded', () => {

      // If page loads with consolidated tab already visible — init immediately
      const panel = document.getElementById('tab-consolidated');
      if (panel && panel.style.display !== 'none') {
        initConsolidatedDashboard();
      }

      // Hook into the tab buttons
      const salesTabs = document.querySelectorAll('.sales-tab[data-tab]');
      salesTabs.forEach(btn => {
        btn.addEventListener('click', () => {
          if (btn.dataset.tab === 'tab-consolidated') {
            // Give admin.js time to show the panel first
            setTimeout(initConsolidatedDashboard, 60);
          }
        });
      });

      // Also hook into the Sales Report sidebar nav link
      const salesNavLink = document.querySelector('[data-section="sales-report"]');
      if (salesNavLink) {
        salesNavLink.addEventListener('click', () => {
          setTimeout(() => {
            const consolidatedBtn = document.querySelector('.sales-tab[data-tab="tab-consolidated"]');
            if (consolidatedBtn && consolidatedBtn.classList.contains('active')) {
              setTimeout(initConsolidatedDashboard, 100);
            }
          }, 150);
        });
      }
    });
  })();
  </script>
</body>
</html>
