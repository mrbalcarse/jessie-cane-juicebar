<?php
$orderId = isset($_GET['order_id']) ? trim($_GET['order_id']) : '';
$isValidOrderId = $orderId !== '' && preg_match('/^[A-Za-z0-9_-]{1,50}$/', $orderId);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rider Delivery Tracking</title>
    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            color: #222;
        }
        .container {
            max-width: 480px;
            margin: 20px auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.08);
            padding: 20px;
        }
        h1 {
            margin-top: 0;
            font-size: 22px;
            text-align: center;
        }
        .info {
            background: #f7fafc;
            border: 1px solid #e3e8ef;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 14px;
            font-size: 14px;
        }
        .status {
            margin: 8px 0;
            font-weight: bold;
        }
        .coords {
            font-size: 14px;
            line-height: 1.6;
            background: #fafafa;
            border: 1px dashed #d6d6d6;
            border-radius: 8px;
            padding: 10px;
            margin: 10px 0 16px;
        }
        .buttons {
            display: flex;
            gap: 10px;
        }
        button {
            flex: 1;
            border: none;
            border-radius: 8px;
            padding: 12px;
            font-size: 15px;
            cursor: pointer;
        }
        #startBtn {
            background: #1f9d55;
            color: #fff;
        }
        #stopBtn {
            background: #d64545;
            color: #fff;
        }
        button:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        .small {
            font-size: 12px;
            color: #666;
            margin-top: 10px;
        }
        .error {
            color: #b21f2d;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Rider Tracking</h1>

        <?php if (!$isValidOrderId): ?>
            <p class="error">Missing or invalid <code>order_id</code>. Example: <code>?order_id=ORDER123</code></p>
        <?php else: ?>
            <div class="info">
                <div><strong>Order ID:</strong> <span id="orderIdDisplay"><?php echo htmlspecialchars($orderId, ENT_QUOTES, 'UTF-8'); ?></span></div>
                <div class="status">Status: <span id="statusText">Not tracking</span></div>
            </div>

            <div class="coords">
                <div><strong>Latitude:</strong> <span id="latText">-</span></div>
                <div><strong>Longitude:</strong> <span id="lngText">-</span></div>
                <div><strong>Last Sent:</strong> <span id="timeText">-</span></div>
            </div>

            <div class="buttons">
                <button id="startBtn">Start Tracking</button>
                <button id="stopBtn" disabled>Stop Tracking</button>
            </div>

            <p class="small">Keep this page open while delivering so location updates continue.</p>
        <?php endif; ?>
    </div>

    <?php if ($isValidOrderId): ?>
    <script>
        const orderId = <?php echo json_encode($orderId); ?>;
        const startBtn = document.getElementById('startBtn');
        const stopBtn = document.getElementById('stopBtn');
        const statusText = document.getElementById('statusText');
        const latText = document.getElementById('latText');
        const lngText = document.getElementById('lngText');
        const timeText = document.getElementById('timeText');

        let watchId = null;

        function setStatus(message) {
            statusText.textContent = message;
        }

        async function sendLocation(latitude, longitude, timestampIso) {
            const formData = new FormData();
            formData.append('order_id', orderId);
            formData.append('latitude', latitude);
            formData.append('longitude', longitude);
            formData.append('timestamp', timestampIso);

            const response = await fetch('update_location.php', {
                method: 'POST',
                body: formData
            });

            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Failed to update location.');
            }
        }

        function onPositionSuccess(position) {
            const latitude = position.coords.latitude;
            const longitude = position.coords.longitude;
            const timestampIso = new Date(position.timestamp).toISOString();

            latText.textContent = latitude.toFixed(6);
            lngText.textContent = longitude.toFixed(6);
            timeText.textContent = new Date().toLocaleString();

            sendLocation(latitude, longitude, timestampIso)
                .then(() => setStatus('Tracking active (location sent)'))
                .catch((error) => setStatus('Tracking active (send failed: ' + error.message + ')'));
        }

        function onPositionError(error) {
            let message = 'Geolocation error.';
            if (error.code === 1) message = 'Permission denied. Please allow location access.';
            if (error.code === 2) message = 'Location unavailable. Try moving to open area.';
            if (error.code === 3) message = 'Location request timed out.';

            setStatus(message);
        }

        function startTracking() {
            if (!navigator.geolocation) {
                setStatus('Geolocation is not supported by your browser.');
                return;
            }

            if (watchId !== null) {
                return;
            }

            setStatus('Starting tracking...');

            watchId = navigator.geolocation.watchPosition(
                onPositionSuccess,
                onPositionError,
                {
                    enableHighAccuracy: true,
                    timeout: 15000,
                    maximumAge: 0
                }
            );

            startBtn.disabled = true;
            stopBtn.disabled = false;
        }

        function stopTracking() {
            if (watchId !== null) {
                navigator.geolocation.clearWatch(watchId);
                watchId = null;
            }

            setStatus('Tracking stopped');
            startBtn.disabled = false;
            stopBtn.disabled = true;
        }

        startBtn.addEventListener('click', startTracking);
        stopBtn.addEventListener('click', stopTracking);
    </script>
    <?php endif; ?>
</body>
</html>
