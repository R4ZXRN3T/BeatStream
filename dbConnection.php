<?php

class DBConn
{
	private static ?PDO $conn = null;

	/**
	 * Replaces the shared connection, e.g. for CLI tools that connect with a different database user.
	 */
	public static function useConnection(PDO $conn): void
	{
		self::$conn = $conn;
	}

	/**
	 * Connects to PostgreSQL using the environment variables (set by compose.yaml in Docker):
	 * DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD
	 */
	public static function getConn(): PDO
	{
		if (self::$conn === null) {
			$config = self::config();
			try {
				self::$conn = self::connect($config['host'], $config['port'], $config['name'], $config['user'], $config['password']);
			} catch (PDOException $e) {
				die("Database connection failed: " . $e->getMessage());
			}
		}
		return self::$conn;
	}

	/**
	 * The connection settings from the environment variables, with their defaults.
	 * @return array{host: string, port: int, name: string, user: string, password: string}
	 */
	public static function config(): array
	{
		return [
			'host' => getenv('DB_HOST') ?: 'localhost',
			'port' => (int)(getenv('DB_PORT') ?: 5432),
			'name' => getenv('DB_NAME') ?: 'beatstream',
			'user' => getenv('DB_USER') ?: 'beatstream',
			'password' => getenv('DB_PASSWORD') ?: '',
		];
	}

	/**
	 * @throws PDOException
	 */
	public static function connect(string $host, int $port, string $dbname, string $user, string $password): PDO
	{
		return new PDO("pgsql:host=$host;port=$port;dbname=$dbname;options='--client_encoding=UTF8'", $user, $password, [
			PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
			PDO::ATTR_EMULATE_PREPARES => false,
		]);
	}
}
