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

function jcMysqlCA(): string {
    return getenv('DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt';
}

function jcPdoOptions(): array {
    if (getenv('JC_DB_TLS') !== '1') return [];
    return [
        PDO::MYSQL_ATTR_SSL_CA => jcMysqlCA(),
        PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
    ];
}

function jcMysqli(string $host, string $user, string $pass, string $name, int $port): mysqli {
    if (getenv('JC_DB_TLS') !== '1') return new mysqli($host, $user, $pass, $name, $port);
    $conn = mysqli_init();
    $conn->ssl_set(null, null, jcMysqlCA(), null, null);
    $conn->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, true);
    $conn->real_connect($host, $user, $pass, $name, $port, null, MYSQLI_CLIENT_SSL);
    if (!$conn->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch_row()[1]) {
        $conn->close();
        throw new RuntimeException('Encrypted database connection required.');
    }
    return $conn;
}
