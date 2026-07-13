<?php
/**
 * Database Connection Helper Class (PDO Wrapper)
 * Tea Factory Management System
 */
class Database {
    private $host = "localhost";
    private $db_name = "tea_factory";
    private $username = "root";
    private $password = "";
    private $conn = null;

    /**
     * Get Database Connection using PDO
     * @return PDO|null
     */
    public function getConnection() {
        if ($this->conn !== null) {
            return $this->conn;
        }

        try {
            $dsn = "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            
            $this->conn = new PDO($dsn, $this->username, $this->password, $options);
            return $this->conn;
        } catch (PDOException $exception) {
            // For production quality, log the exception and show a clean error page
            error_log("Database Connection Error: " . $exception->getMessage());
            die("Database Connection Error. Please verify database configurations or contact the Administrator.");
        }
    }
}
?>
