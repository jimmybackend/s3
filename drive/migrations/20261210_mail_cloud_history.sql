-- Only positively identified EML copies enter the read-only mail history.
CREATE TABLE IF NOT EXISTS MailCloudHistory (
 owner_id INT NOT NULL,
 account_id BIGINT NOT NULL,
 source_id BINARY(32) NOT NULL,
 catalog_id BIGINT NOT NULL,
 direction ENUM('received','sent') NOT NULL,
 mailbox VARBINARY(512) NOT NULL,
 uid_validity INT UNSIGNED NOT NULL,
 uid INT UNSIGNED NOT NULL,
 subject VARCHAR(255) NOT NULL,
 sender VARCHAR(255) NOT NULL,
 date_label VARCHAR(128) NOT NULL,
 archived_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (owner_id,catalog_id),
 KEY idx_mail_history_source (owner_id,account_id,source_id),
 KEY idx_mail_history_mailbox (owner_id,account_id,mailbox,uid_validity,uid),
 CONSTRAINT fk_mail_history_archive FOREIGN KEY (owner_id,account_id,source_id)
   REFERENCES MailCloudArchiveObjects(owner_id,account_id,source_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
