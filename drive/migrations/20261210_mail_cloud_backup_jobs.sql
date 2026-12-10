-- Independent checkpoint for each direction of an opt-in encrypted backup.
CREATE TABLE IF NOT EXISTS MailCloudBackupJobs (
 owner_id INT NOT NULL,
 account_id BIGINT NOT NULL,
 direction ENUM('received','sent') NOT NULL,
 mailbox VARBINARY(512) DEFAULT NULL,
 uid_validity INT UNSIGNED DEFAULT NULL,
 last_uid INT UNSIGNED NOT NULL DEFAULT 0,
 next_run_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (owner_id,account_id,direction),
 KEY idx_mail_backup_jobs_due (next_run_at,account_id,direction),
 CONSTRAINT fk_mail_backup_job_account FOREIGN KEY (owner_id,account_id)
     REFERENCES MailCloudAccounts(owner_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
