-- Optional Mail Cloud SMTP submission journal. Requires the Mail Cloud accounts migration.
-- Apply only through the approved migration procedure. No live send is triggered.
CREATE TABLE IF NOT EXISTS MailCloudSubmissions (
 owner_id INT NOT NULL,
 submission_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 account_id BIGINT NOT NULL,
 config_revision INT UNSIGNED NOT NULL,
 payload_sha256 BINARY(32) NOT NULL,
 attempt_nonce BINARY(16) NOT NULL,
 outcome ENUM('submitting','accepted','rejected','unknown') NOT NULL DEFAULT 'submitting',
 receipt JSON DEFAULT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 finished_at DATETIME DEFAULT NULL,
 PRIMARY KEY (owner_id,submission_id),
 KEY idx_mail_submissions_account (owner_id,account_id,created_at),
 CONSTRAINT fk_mail_submission_account FOREIGN KEY (owner_id,account_id) REFERENCES MailCloudAccounts(owner_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
