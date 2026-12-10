-- Optional Mail Cloud schema. Apply explicitly after checking live Users compatibility.
-- No changes to existing tables; never execute automatically on HTTP requests.
CREATE TABLE IF NOT EXISTS MailCloudAccounts (
 id BIGINT NOT NULL AUTO_INCREMENT,
 owner_id INT NOT NULL,
 email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 provider ENUM('institutional','custom','gmail','microsoft') NOT NULL,
 status ENUM('pending','ready','reauth_required','disabled') NOT NULL DEFAULT 'pending',
 config_revision INT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (id),
 UNIQUE KEY uq_mail_owner_account (owner_id,id),
 UNIQUE KEY uq_mail_owner_email (owner_id,email),
 CONSTRAINT fk_mail_account_owner FOREIGN KEY (owner_id) REFERENCES Users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS MailCloudCredentials (
 owner_id INT NOT NULL,
 account_id BIGINT NOT NULL,
 purpose ENUM('imap_password','smtp_password','oauth_access','oauth_refresh') NOT NULL,
 envelope VARBINARY(22000) NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (owner_id,account_id,purpose),
 CONSTRAINT fk_mail_credential_account FOREIGN KEY (owner_id,account_id) REFERENCES MailCloudAccounts(owner_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS MailCloudArchivePreferences (
 owner_id INT NOT NULL,
 account_id BIGINT NOT NULL,
 received TINYINT(1) NOT NULL DEFAULT 0,
 sent TINYINT(1) NOT NULL DEFAULT 0,
 attachments TINYINT(1) NOT NULL DEFAULT 0,
 periodic_backup TINYINT(1) NOT NULL DEFAULT 0,
 backup_interval_hours SMALLINT UNSIGNED NOT NULL DEFAULT 168,
 PRIMARY KEY (owner_id,account_id),
 CONSTRAINT fk_mail_archive_account FOREIGN KEY (owner_id,account_id) REFERENCES MailCloudAccounts(owner_id,id) ON DELETE CASCADE,
 CONSTRAINT chk_mail_archive_switches CHECK (received IN (0,1) AND sent IN (0,1) AND attachments IN (0,1) AND periodic_backup IN (0,1)),
 CONSTRAINT chk_mail_archive_interval CHECK (backup_interval_hours IN (24,168,720))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Custom provider endpoints only. Fixed institutional and OAuth profiles are server-owned.
CREATE TABLE IF NOT EXISTS MailCloudEndpoints (
 owner_id INT NOT NULL,
 account_id BIGINT NOT NULL,
 protocol ENUM('imap','smtp') NOT NULL,
 host VARCHAR(253) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 port SMALLINT UNSIGNED NOT NULL,
 security ENUM('implicit_tls','starttls') NOT NULL,
 login_identity VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PRIMARY KEY (owner_id,account_id,protocol),
 CONSTRAINT fk_mail_endpoint_account FOREIGN KEY (owner_id,account_id) REFERENCES MailCloudAccounts(owner_id,id) ON DELETE CASCADE,
 CONSTRAINT chk_mail_endpoint_tls CHECK ((protocol='imap' AND ((port=993 AND security='implicit_tls') OR (port=143 AND security='starttls'))) OR (protocol='smtp' AND ((port=465 AND security='implicit_tls') OR (port=587 AND security='starttls'))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
