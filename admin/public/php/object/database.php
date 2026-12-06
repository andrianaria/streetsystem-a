<?php
/**
 * Created by PhpStorm.
 * User: Ria
 * Date: 19/08/2016
 * Time: 14:35
 */

class Database{

    public $conn;
    private static $envLoaded = false;

    private function loadEnv()
    {
        if (self::$envLoaded) return;
        self::$envLoaded = true;

        $root = realpath(__DIR__ . '/../../../');
        $autoload = $root ? $root . '/vendor/autoload.php' : null;
        if ($autoload && file_exists($autoload)) {
            require_once $autoload;
            if (class_exists('Dotenv\Dotenv')) {
                Dotenv\Dotenv::createImmutable($root)->safeLoad();
            }
        }
    }

    private function env($key, $default = '')
    {
        $this->loadEnv();
        $value = $_ENV[$key] ?? getenv($key);
        return ($value !== false && $value !== null && $value !== '') ? $value : $default;
    }

    private function connect($databaseName)
    {
        $host = $this->env('DB_HOST', '127.0.0.1');
        $username = $this->env('DB_USER');
        $password = $this->env('DB_PASS');

        if ($username === '') throw new RuntimeException('DB_USER must be configured for a local database.');
        $this->conn = new mysqli($host, $username, $password, $databaseName);
        if ($this->conn->connect_error) {
            die("Connection failed: " . $this->conn->connect_error);
        }
        return $this->conn;
    }

    // get the database connection
    public function getConnection(){
        $this->conn = null;

        return $this->connect($this->env('DB_ADMIN_NAME', 'rollrock_admin'));
    }

    public function getFranchiseConnection(){
        $this->conn = null;

        return $this->connect($this->env('DB_FRANCHISOR_NAME', 'rollrock_franchisor'));
    }

    public function getFranchiseeConnection(){
        $this->conn = null;

        return $this->connect($this->env('DB_FRANCHISEE_NAME', 'rollrock_franchisee'));
    }

    public function getWarehouseConnection(){
        $this->conn = null;

        return $this->connect($this->env('DB_WAREHOUSE_NAME', 'rollrock_warehouse'));
    }
}
?>
