<?php
declare(strict_types=1);

namespace NaqlaPHP\Core;

use DateTimeZone;
use Exception;
use mysqli;

class Database {
    private ?mysqli $con = null;
    private static ?Database $instance = null;

    /**
     * Private constructor to prevent direct instantiation.
     * Initializes the database connection with utf8mb4 and configured timezone.
     *
     * @throws Exception if connection or configuration fails
     */
    private function __construct() {
        $this->initialize();
        $timezone = Timezone::configure((string) ($_ENV['APP_TIMEZONE'] ?? Timezone::DEFAULT));
        $this->configureSessionTimezone($timezone);
    }

    /**
     * Get singleton instance of Database.
     */
    public static function getInstance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize database connection.
     *
     * @throws Exception
     */
    private function initialize(): void {
        $host = (string) ($_ENV['DB_HOST'] ?? 'localhost');
        $db = (string) ($_ENV['DB_NAME'] ?? '');
        $user = (string) ($_ENV['DB_USER'] ?? 'root');
        $pass = (string) ($_ENV['DB_PASS'] ?? '');

        $port = filter_var($_ENV['DB_PORT'] ?? 3306, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        if ($port === false) {
            throw new Exception('DB_PORT must be an integer between 1 and 65535');
        }

        $con = new mysqli($host, $user, $pass, $db, $port);

        if ($con->connect_error) {
            throw new Exception('Database connection failed: ' . $con->connect_error);
        }

        if (!$con->set_charset('utf8mb4')) {
            $error = $con->error;
            $con->close();
            throw new Exception('Failed to set database charset to utf8mb4: ' . $error);
        }

        $this->con = $con;
    }

    private function configureSessionTimezone(DateTimeZone $timezone): void
    {
        $con = $this->getConnection();
        $offset = Timezone::databaseOffset($timezone);
        $stmt = $con->prepare('SET SESSION time_zone = ?');
        if (!$stmt) {
            throw new Exception('Failed to prepare database session timezone configuration');
        }
        $stmt->bind_param('s', $offset);
        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception('Failed to configure database session timezone');
        }
        $stmt->close();
    }

    /**
     * Get the mysqli connection object.
     *
     * @throws Exception if the connection has been closed
     */
    public function getConnection(): mysqli {
        if ($this->con === null) {
            throw new Exception('Database connection has been closed');
        }
        return $this->con;
    }

    /**
     * Close the database connection and reset the singleton instance.
     */
    public function closeConnection(): void {
        if ($this->con !== null) {
            $this->con->close();
            $this->con = null;
        }
        if (self::$instance === $this) {
            self::$instance = null;
        }
    }

    /**
     * Prevent cloning of singleton instance.
     */
    private function __clone() {}

    /**
     * Prevent unserializing of singleton instance.
     *
     * @throws Exception
     */
    public function __wakeup(): void {
        throw new Exception('Cannot unserialize singleton');
    }

    /**
     * Prevent unserializing of singleton instance.
     *
     * @param array<mixed> $data
     * @throws Exception
     */
    public function __unserialize(array $data): void {
        throw new Exception('Cannot unserialize singleton');
    }
}
