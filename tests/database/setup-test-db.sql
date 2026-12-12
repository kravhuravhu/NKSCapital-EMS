-- Run ONCE, as a MySQL admin user (e.g. root), on the machine where you run the tests.
-- It only creates things that do not exist yet; it does not touch any existing database.
-- Change CHANGE_ME, and use the same password in .env.testing (DB_PASSWORD).

CREATE DATABASE IF NOT EXISTS nks_hrms_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'nks_test'@'127.0.0.1' IDENTIFIED BY 'Password123';
CREATE USER IF NOT EXISTS 'nks_test'@'localhost' IDENTIFIED BY 'Password123';

-- The test user can only see the test database. Even a mistake in the code cannot reach nks_hrms.
GRANT ALL PRIVILEGES ON nks_hrms_test.* TO 'nks_test'@'127.0.0.1';
GRANT ALL PRIVILEGES ON nks_hrms_test.* TO 'nks_test'@'localhost';
FLUSH PRIVILEGES;
