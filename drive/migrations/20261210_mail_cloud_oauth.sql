-- Optional additive phase 4 migration. Requires phase 3 tables. Never auto-apply.
CREATE TABLE IF NOT EXISTS MailCloudOAuthMetadata (
 owner_id INT NOT NULL,
 account_id BIGINT NOT NULL,
 generation INT UNSIGNED NOT NULL,
 expires_at BIGINT NOT NULL,
 granted_scope VARCHAR(4096) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
 PRIMARY KEY (owner_id,account_id),
 CONSTRAINT fk_mail_oauth_account FOREIGN KEY (owner_id,account_id) REFERENCES MailCloudAccounts(owner_id,id) ON DELETE CASCADE,
 CONSTRAINT chk_mail_oauth_generation CHECK (generation>0),
 CONSTRAINT chk_mail_oauth_expiry CHECK (expires_at>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
