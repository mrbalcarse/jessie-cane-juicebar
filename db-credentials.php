<?php

/**
 * Merges defaults, optional db-local.php, then environment (DB_*).

 */
function jessiecane_db_config(): array
{
    $cfg = [
        'host' => 'localhost',
        'port' => 3306,
        'user' => 'root',
        'password' => '',
        'name' => 'jessiecane',
    ];

    $localFile = __DIR__ . DIRECTORY_SEPARATOR . 'db-local.php';
    if (is_readable($localFile)) {
        $local = include $localFile;
        if (is_array($local)) {
            foreach (['host', 'user', 'password', 'name'] as $k) {
                if (array_key_exists($k, $local)) {
                    $cfg[$k] = (string) $local[$k];
                }
            }
            if (array_key_exists('port', $local) && $local['port'] !== null && $local['port'] !== '') {
                $cfg['port'] = (int) $local['port'];
            }
        }
    }

    if (getenv('DB_HOST') !== false && getenv('DB_HOST') !== '') {
        $cfg['host'] = getenv('DB_HOST');
    }
    if (getenv('DB_PORT') !== false && getenv('DB_PORT') !== '') {
        $cfg['port'] = (int) getenv('DB_PORT');
    }
    if (getenv('DB_USER') !== false && getenv('DB_USER') !== '') {
        $cfg['user'] = getenv('DB_USER');
    }
    if (getenv('DB_PASS') !== false) {
        $cfg['password'] = getenv('DB_PASS');
    }
    if (getenv('DB_NAME') !== false && getenv('DB_NAME') !== '') {
        $cfg['name'] = getenv('DB_NAME');
    }

    return $cfg;
}
