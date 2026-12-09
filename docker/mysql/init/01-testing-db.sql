-- Second database for the Pest suite. Tests always run on MySQL, never SQLite.
CREATE DATABASE IF NOT EXISTS `testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `testing`.* TO 'destin'@'%';
FLUSH PRIVILEGES;
