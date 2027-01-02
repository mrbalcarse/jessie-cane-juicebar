<?php
// The public portfolio works before the database is provisioned.
$ready = getenv('DB_HOST') && getenv('DB_NAME') && getenv('DB_USER') && getenv('DB_PASS');
if (!$ready) {
    http_response_code(503);
    exit('The private demo is being configured. Please visit the portfolio homepage.');
}
return [
    'PUBLIC_URL' => getenv('RENDER_EXTERNAL_URL') ?: '',
    'demo_code' => getenv('DEMO_CODE') ?: '',
];
