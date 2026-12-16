# ArcadeCloud ZIP Manager
Phase 0: local repository and supplied Lambda source inspected; deployed code hash, configuration and effective IAM still unverified. No AWS changes.
Phase 1: authenticated read-only iframe application at zipmanager/index.php. Reuses NativeDriveService catalog, folder ownership and existing ZIP preview. Search is scoped to current folder; source and destination navigation are paginated. Selection is browser-local, never a permission grant. No archive mutation or AWS invocation except existing explicit preview. No new database tables.
Phase 2: Applications icon and file/folder contextual entry points through an actual same-origin iframe registered in the desktop window manager. Context transferred with origin/source-checked postMessage, then revalidated by the catalog. Processing remains disabled. CI and authenticated browser checks required before merge.
Phase 3–5: Lambda contract, extraction, compression. Revalidate all selections, protected files and descendants, destination, collision policy; POST with CSRF; no local EC2 archive staging.
Phase 6–9: jobs, security/catalog reconciliation/costs, scale, integration. Live IAM/config audit and approval before enabling writes. Do not expose Lambda publicly.

## Phase 5B — internal compression publication
ZipCompressionPlan persists the original selection and manifest. ZipCompressionReceipt validates the exact stage_compress response, including job id, fixed staging key, count, source bytes, output bounds, ETag and SHA-256. ZipCompressionPublisher reauthorizes the source snapshot and destination, copies S3-to-S3 conditionally, checks destination checksum and inserts and verifies FileS3 in a transaction. No public endpoint or invocation is enabled. Same-bucket staging only; a different ZIP_OUTPUT_BUCKET is not supported by the publisher. No automatic cleanup or replay. Phase 6 must persist the plan and journal before activation, reconcile S3/SQL partial outcomes and prevent concurrent visible-name conflicts. Runtime, AWS SDK, IAM, lifecycle and MariaDB integration still require validation. The Python package is kept private. Receipt smoke test: php drive/tests/zip_compression_receipt_smoke.php.

## Phase 6C — unified task center
Opt-in ARCADECLOUD_ZIP_TASKS_ENABLED=1 after migration. The existing authenticated background_tasks.php lists up to 80 owned ZIP jobs with active/recovery first; existing POST CSRF applies. Recovery has a distinct status, appears under failed filter, and cannot be dismissed or retried. No source keys, plans, receipts or journal payloads are exposed. Safe retry requires no stage intent or persisted plan. Start/retry require all worker gates. No creation endpoint yet. Expired lease reconciliation remains a separate worker responsibility; do not infer cancellation of Lambda. Smoke: php drive/tests/zip_task_presenter_smoke.php.


## Pilot handoff — phases 4–9

ZIP is the only implemented archive format. RAR, 7z, tar, tar.gz and tar.xz require separate validated adapters; do not advertise them as enabled. No fallback to EC2 archive processing.

Pilot bounds: up to 200 source entries, 64 MiB per file, 256 MiB total source bytes; publication additionally bounds implicit directories. These are safety limits, not measured throughput. Keep Lambda staging private and same-bucket verified.

All job/publication/recovery/resume/cleanup switches remain off unless explicitly configured. Install migration 20261215_zip_manager_jobs.sql only after a backup and schema review. Validate PHP SDK model for conditional CopyObject, PutObject and DeleteObject before enabling writes. Validate deployed Lambda protocol and IAM, no permanent writes by Lambda. Measure Lambda invocation duration, S3 request counts and bytes; task estimates remain unpriced rather than inventing costs.

Run isolated PHP smoke and MariaDB integration tests; use test-only S3 objects for end-to-end extraction, compression, collision, interrupted publication and recovery. Do not clear expired worker tokens based solely on time. Cleanup only completed jobs with verified manifest and no reservation, after 24 hours; versioned buckets remain blocked.

Worker failures record stage, exception class, PHP basename/line and sanitized AWS code/status/request ID in journal and server log. Never expose raw exception messages, credentials or source keys. A failed journal write can leave only the server log.

Manual pilot activation is separate from repository merge. No production readiness claim until live checks pass.


## Phase 10 — Archive Manager PHP contract
The UI and PHP registry recognize ZIP, TAR, TAR.GZ (TGZ), TAR.BZ2 (TBZ2), TAR.XZ (TXZ), 7Z and RAR (extract only). The existing ZIP explorer remains ZIP-only. Non-ZIP jobs require the protocol-2 capabilities response to contain archive_formats with operation-specific lists, for example {"compress":["zip","tar","tar.gz","tar.bz2","tar.xz","7z"],"extract":["zip","tar","tar.gz","tar.bz2","tar.xz","7z","rar"]}. Advertise only implemented and validated formats. Existing ZIP actions remain unchanged. Non-ZIP plan_extract, stage_extract and stage_compress receive format; receipts and extraction plans must echo the canonical format. Compression staging key is archive.<canonical format> under the existing job prefix; extraction staging keys remain numbered. All existing validation and activation gates remain. No new migration. Run php drive/tests/archive_format_smoke.php and existing ZIP smoke tests. Lambda implementation and live integration remain separate and are not enabled by this change.
