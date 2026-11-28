<?php

class DBConn
{
	private static $conn;

	/**
	 * Replaces the shared connection, e.g. for CLI tools that connect with a different database user.
	 */
	public static function useConnection(mysqli $conn): void
	{
		self::$conn = $conn;
	}

	public static function getConn()
	{
		static $config;
		if (!$config) {
			$config = require 'config.php';
		}

		if (!isset(self::$conn)) {
			self::$conn = new mysqli(
				$config['servername'],
				$config['username'],
				$config['password'],
				$config['dbname']
			);
			if (self::$conn->connect_error) {
				die("Connection failed successfully: " . self::$conn->connect_error);
			}
		}
		return self::$conn;
	}
}