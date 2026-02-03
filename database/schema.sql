CREATE DATABASE IF NOT EXISTS fx_platform;
USE fx_platform;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL
);

INSERT IGNORE INTO users (username, password) VALUES ('alice', '1234');
INSERT IGNORE INTO users (username, password) VALUES ('bob', '1234');

CREATE TABLE IF NOT EXISTS instrument_configs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    symbol VARCHAR(10) NOT NULL,
    reference_price DECIMAL(18, 5) NOT NULL,
    target_price DECIMAL(18, 5) NULL,
    price_condition ENUM('above', 'below') NULL,
    target_pct DECIMAL(10, 4) NULL,
    pct_condition ENUM('increase', 'decrease') NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY user_symbol (user_id, symbol)
);

ALTER TABLE instrument_configs 
ADD COLUMN is_triggered TINYINT(1) DEFAULT 0 AFTER pct_condition;

