<?php

class DBConn
{
	public const DRIVERS = ['pgsql', 'mysql'];

	private static ?PDO $conn = null;

	/**
	 * Replaces the shared connection, e.g. for CLI tools that connect with a different database user.
	 */
	public static function useConnection(PDO $conn): void
	{
		self::$conn = $conn;
	}

	/**
	 * Connects using the environment variables (set by compose.yaml in Docker):
	 * DB_DRIVER (pgsql = PostgreSQL, default, or mysql = MySQL/MariaDB), DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD
	 */
	public static function getConn(): PDO
	{
		if (self::$conn === null) {
			$driver = getenv('DB_DRIVER') ?: 'pgsql';
			try {
				self::$conn = self::connect(
					$driver,
					getenv('DB_HOST') ?: 'localhost',
					(int)(getenv('DB_PORT') ?: ($driver === 'mysql' ? 3306 : 5432)),
					getenv('DB_NAME') ?: 'beatstream',
					getenv('DB_USER') ?: 'beatstream',
					getenv('DB_PASSWORD') ?: ''
				);
			} catch (PDOException|InvalidArgumentException $e) {
				die("Database connection failed: " . $e->getMessage());
			}
		}
		return self::$conn;
	}

	/**
	 * @param string $driver one of DRIVERS
	 * @throws PDOException
	 */
	public static function connect(string $driver, string $host, int $port, string $dbname, string $user, string $password): PDO
	{
		$dsn = match ($driver) {
			'pgsql' => "pgsql:host=$host;port=$port;dbname=$dbname;options='--client_encoding=UTF8'",
			'mysql' => "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
			default => throw new InvalidArgumentException("Unsupported DB_DRIVER '$driver', use one of: " . implode(", ", self::DRIVERS)),
		};

		$pdo = new PDO($dsn, $user, $password, [
			PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
			PDO::ATTR_EMULATE_PREPARES => false,
		]);

		// Let MySQL/MariaDB reject what PostgreSQL rejects, so code tested on one database also runs on the other
		if ($driver === 'mysql') {
			$pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,ONLY_FULL_GROUP_BY,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
		}
		return $pdo;
	}
}
