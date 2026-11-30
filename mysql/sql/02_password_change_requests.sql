CREATE TABLE IF NOT EXISTS password_change_requests (
    user_id INT PRIMARY KEY,
    session_hash CHAR(64) NOT NULL,
    account_state CHAR(64) NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    new_password_hash VARCHAR(255) NOT NULL,
    requested_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
