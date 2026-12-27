<?php
$orderId = isset($_GET['order_id']) ? trim($_GET['order_id']) : '';
$isValidOrderId = $orderId !== '' && preg_match('/^[A-Za-z0-9_-]{1,50}$/', $orderId);
$trackingUnavailableMessage = 'Tracking is only available when your order is out for delivery.';
$isTrackingAllowed = false;

if ($isValidOrderId) {
    require_once __DIR__ . '/db.php';
    $conn = getDbConnection();

    if ($conn) {
        $statusSql = "SELECT order_status FROM orders WHERE order_id = ? LIMIT 1";
        $statusStmt = $conn->prepare($statusSql);

        if ($statusStmt) {
            $statusStmt->bind_param('s', $orderId);
            $statusStmt->execute();
            $statusResult = $statusStmt->get_result();
            $statusRow = $statusResult ? $statusResult->fetch_assoc() : null;

            if ($statusRow) {
                $normalizedStatus = strtolower(trim(preg_replace('/\s+/', ' ', (string) $statusRow['order_status'])));
                $isTrackingAllowed = ($normalizedStatus === 'out for delivery');
            }
            $statusStmt->close();
        }
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Order</title>

    <!-- Leaflet CSS -->
    <link
        rel="stylesheet"
        href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY="
        crossorigin=""
    />

    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            color: #222;
        }
        .wrapper {
            max-width: 900px;
            margin: 20px auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.08);
            overflow: hidden;
        }
        .header {
            padding: 16px;
            border-bottom: 1px solid #ececec;
        }
        .header h1 {
            margin: 0 0 8px;
            font-size: 22px;
        }
        .meta {
            font-size: 14px;
            color: #555;
        }
        #map {
            width: 100%;
            height: 430px;
        }
        .footer {
            padding: 12px 16px 16px;
            font-size: 14px;
        }
        .error {
            padding: 16px;
            color: #b21f2d;
            font-weight: bold;
        }
        @media (max-width: 600px) {
            #map {
                height: 350px;
            }
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <?php if (!$isValidOrderId): ?>
            <div class="error">Missing or invalid <code>order_id</code>. Example: <code>?order_id=ORDER123</code></div>
        <?php elseif (!$isTrackingAllowed): ?>
            <div class="error"><?php echo htmlspecialchars($trackingUnavailableMessage, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php else: ?>
            <div class="header">
                <h1>Live Order Tracking</h1>
                <div class="meta"><strong>Order ID:</strong> <?php echo htmlspecialchars($orderId, ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="meta" id="statusText">Waiting for rider location...</div>
            </div>

            <div id="map"></div>

            <div class="footer">
                Last updated: <span id="lastUpdatedText">-</span>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($isValidOrderId && $isTrackingAllowed): ?>
        <!-- Leaflet JS -->
        <script
            src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
            integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo="
            crossorigin=""
        ></script>
        <script>
            const orderId = <?php echo json_encode($orderId); ?>;
            const statusText = document.getElementById('statusText');
            const lastUpdatedText = document.getElementById('lastUpdatedText');

            // Default center while waiting (Manila area).
            const map = L.map('map').setView([14.5995, 120.9842], 12);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors'
            }).addTo(map);

            let riderMarker = null;
            let firstLocationLoaded = false;

            function setStatus(message) {
                statusText.textContent = message;
            }

            function updateMapLocation(latitude, longitude, updatedAtText) {
                if (!riderMarker) {
                    riderMarker = L.marker([latitude, longitude]).addTo(map);
                    riderMarker.bindPopup('Rider current location').openPopup();
                } else {
                    riderMarker.setLatLng([latitude, longitude]);
                }

                // Center map on rider each time for demo simplicity.
                map.setView([latitude, longitude], 16);
                lastUpdatedText.textContent = updatedAtText;
                firstLocationLoaded = true;
            }

            async function fetchLatestLocation() {
                try {
                    const response = await fetch('get_location.php?order_id=' + encodeURIComponent(orderId), {
                        method: 'GET'
                    });
                    const data = await response.json();

                    if (!response.ok || !data.success) {
                        throw new Error(data.message || 'Failed to get location.');
                    }

                    if (!data.found) {
                        setStatus('No rider location yet. Waiting for updates...');
                        if (!firstLocationLoaded) {
                            lastUpdatedText.textContent = '-';
                        }
                        return;
                    }

                    const latitude = Number(data.data.latitude);
                    const longitude = Number(data.data.longitude);
                    const lastTime = data.data.location_time || data.data.updated_at || '-';

                    if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
                        setStatus('Invalid location data received.');
                        return;
                    }

                    updateMapLocation(latitude, longitude, lastTime);
                    setStatus('Rider location updated.');
                } catch (error) {
                    setStatus('Error loading location: ' + error.message);
                }
            }

            // Load immediately, then poll every 5 seconds.
            fetchLatestLocation();
            setInterval(fetchLatestLocation, 5000);
        </script>
    <?php endif; ?>
</body>
</html>
