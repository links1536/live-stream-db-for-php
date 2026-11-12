CREATE TABLE twitch_webhook_processed_messages (
    message_id_hash BINARY(32) NOT NULL,
    message_id TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    response_status SMALLINT UNSIGNED NOT NULL,
    response_body TEXT NOT NULL,
    processed_at DATETIME(6) NOT NULL,
    expires_at DATETIME(6) NOT NULL,
    PRIMARY KEY (message_id_hash),
    INDEX idx_twitch_webhook_processed_messages_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
