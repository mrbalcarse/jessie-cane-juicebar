<?php

require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'db-credentials.php';

class Database {
    public $conn;

    public function getConnection()
    {
        $this->conn = null;
        $c = jessiecane_db_config();
        $host = $c['host'];
        $port = (int) $c['port'];
        $db_name = $c['name'];
        $username = $c['user'];
        $password = $c['password'];
        
        try {
            $this->conn = new PDO(
                "mysql:host=" . $host . ";port=" . $port . ";dbname=" . $db_name . ";charset=utf8mb4",
                $username,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ] + jcPdoOptions()
            );
        } catch(PDOException $exception) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Database unavailable.'
            ]);
            exit;
        }
        
        return $this->conn;
    }
}
