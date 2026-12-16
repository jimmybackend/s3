-- Optional ZIP worker persistence. Apply manually after review; no runtime DDL.
CREATE TABLE IF NOT EXISTS ZipManagerJobs (
 JobId CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 user_id_ INT NOT NULL,
 RequestId CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 RequestHash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 Operation ENUM('compress','extract') NOT NULL,
 Status ENUM('queued','planning','staging','publishing','verifying','cancel_requested','cancelled','failed','recovery_required','completed') NOT NULL DEFAULT 'queued',
 PayloadJson MEDIUMTEXT NOT NULL,
 PlanJson MEDIUMTEXT NULL,
 ReceiptJson MEDIUMTEXT NULL,
 WorkerToken CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 LeaseUntil DATETIME NULL,
 Attempt INT UNSIGNED NOT NULL DEFAULT 0,
 VerifiedItems INT UNSIGNED NOT NULL DEFAULT 0,
 TotalItems INT UNSIGNED NULL,
 WriteStarted TINYINT(1) NOT NULL DEFAULT 0,
 Hidden TINYINT(1) NOT NULL DEFAULT 0,
 CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UpdatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CompletedAt DATETIME NULL,
 PRIMARY KEY (JobId),
 UNIQUE KEY zip_request (user_id_,RequestId),
 KEY zip_queue (Status,CreatedAt),
 KEY zip_user_history (user_id_,UpdatedAt),
 KEY zip_lease (Status,LeaseUntil)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ZipManagerJournal (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 JobId CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 EventName VARCHAR(40) CHARACTER SET ascii NOT NULL,
 PayloadJson MEDIUMTEXT NOT NULL,
 CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 KEY zip_journal_job (JobId,id),
 CONSTRAINT zip_journal_job_fk FOREIGN KEY(JobId) REFERENCES ZipManagerJobs(JobId)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Reservation for cooperating ZIP workers; other Drive mutations must adopt it
-- before a global visible-name exclusion guarantee can be made.
CREATE TABLE IF NOT EXISTS ZipManagerReservations (
 ScopeHash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 JobId CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PRIMARY KEY(ScopeHash),
 KEY zip_reservation_job (JobId),
 CONSTRAINT zip_reservation_job_fk FOREIGN KEY(JobId) REFERENCES ZipManagerJobs(JobId)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
