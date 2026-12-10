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

CREATE TABLE IF NOT EXISTS MailCloudDrafts (
 owner_id INT NOT NULL,
 draft_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 account_id BIGINT NOT NULL,
 version INT UNSIGNED NOT NULL DEFAULT 1,
 fields JSON NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (owner_id,draft_id),
 KEY idx_mail_drafts_current (owner_id,updated_at),
 CONSTRAINT fk_mail_draft_account FOREIGN KEY (owner_id,account_id) REFERENCES MailCloudAccounts(owner_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS MailCloudSignatures (
 owner_id INT NOT NULL,
 account_id BIGINT NOT NULL,
 signature VARCHAR(4096) NOT NULL,
 PRIMARY KEY (owner_id,account_id),
 CONSTRAINT fk_mail_signature_account FOREIGN KEY (owner_id,account_id) REFERENCES MailCloudAccounts(owner_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS MailCloudContacts (
 owner_id INT NOT NULL,
 email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 display_name VARCHAR(120) NOT NULL,
 PRIMARY KEY (owner_id,email),
 CONSTRAINT fk_mail_contact_owner FOREIGN KEY (owner_id) REFERENCES Users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
