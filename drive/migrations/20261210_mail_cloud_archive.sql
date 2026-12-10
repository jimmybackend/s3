-- Reserved object identities for explicitly archived mail. Requires the accounts migration.
CREATE TABLE IF NOT EXISTS MailCloudArchiveObjects (
 owner_id INT NOT NULL,
 account_id BIGINT NOT NULL,
 source_id BINARY(32) NOT NULL,
 content_hash BINARY(32) NOT NULL,
 route VARBINARY(1024) NOT NULL,
 object_name VARBINARY(240) NOT NULL,
 bytes BIGINT UNSIGNED NOT NULL,
 catalog_id BIGINT DEFAULT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 stored_at DATETIME DEFAULT NULL,
 PRIMARY KEY (owner_id,account_id,source_id),
 KEY idx_mail_archive_pending (owner_id,stored_at),
 CONSTRAINT fk_mail_archive_object_account FOREIGN KEY (owner_id,account_id) REFERENCES MailCloudAccounts(owner_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
