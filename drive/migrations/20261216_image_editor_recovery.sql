-- Explicit migration; no automatic DDL on editor requests.
CREATE TABLE IF NOT EXISTS ImageEditorRecovery (
    OperationId CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    UserId BIGINT UNSIGNED NOT NULL,
    FileId BIGINT UNSIGNED NOT NULL,
    ObjectKey VARBINARY(1024) NOT NULL,
    PreviousVersion VARBINARY(1024) NOT NULL,
    PreviousETag VARBINARY(256) NOT NULL,
    PreviousSHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    TargetSHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    TargetSize BIGINT UNSIGNED NOT NULL,
    NewVersion VARBINARY(1024) NULL,
    NewETag VARBINARY(256) NULL,
    State VARCHAR(24) CHARACTER SET ascii NOT NULL DEFAULT 'prepared',
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UpdatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (OperationId),
    KEY ix_image_recovery_owner (UserId, FileId, CreatedAt),
    KEY ix_image_recovery_state (State, UpdatedAt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
