-- Independent checkpoints let attachment-only opt-in scan prior messages.
CREATE TABLE IF NOT EXISTS MailCloudAttachmentJobs (
 owner_id INT NOT NULL,
 account_id BIGINT NOT NULL,
 direction ENUM('received','sent') NOT NULL,
 mailbox VARBINARY(512) DEFAULT NULL,
 uid_validity INT UNSIGNED DEFAULT NULL,
 last_uid INT UNSIGNED NOT NULL DEFAULT 0,
 part_offset SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 next_run_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (owner_id,account_id,direction),
 KEY idx_mail_attachment_jobs_due (next_run_at,account_id,direction),
 CONSTRAINT fk_mail_attachment_job_account FOREIGN KEY (owner_id,account_id)
     REFERENCES MailCloudAccounts(owner_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
