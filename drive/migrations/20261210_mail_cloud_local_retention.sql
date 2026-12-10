-- Durable audit for confirmed local removal. No S3 object is deleted.
CREATE TABLE IF NOT EXISTS MailCloudLocalRetention (
 owner_id INT NOT NULL,
 account_id BIGINT NOT NULL,
 uid_validity INT UNSIGNED NOT NULL,
 uid INT UNSIGNED NOT NULL,
 catalog_id BIGINT NOT NULL,
 version_id VARBINARY(1024) NOT NULL,
 outcome ENUM('prepared','removed','missing') NOT NULL,
 logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (owner_id,account_id,uid_validity,uid),
 CONSTRAINT fk_mail_retention_owner FOREIGN KEY (owner_id) REFERENCES Users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
