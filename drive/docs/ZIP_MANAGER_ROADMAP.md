# ArcadeCloud ZIP Manager
Phase 0: local repository and supplied Lambda source inspected; deployed code hash, configuration and effective IAM still unverified. No AWS changes.
Phase 1: authenticated read-only iframe application at zipmanager/index.php. Reuses NativeDriveService catalog, folder ownership and existing ZIP preview. Search is scoped to current folder; source and destination navigation are paginated. Selection is browser-local, never a permission grant. No archive mutation or AWS invocation except existing explicit preview. No new database tables.
Phase 2: Applications icon and contextual entry points.
Phase 3–5: Lambda contract, extraction, compression. Revalidate all selections, protected files and descendants, destination, collision policy; POST with CSRF; no local EC2 archive staging.
Phase 6–9: jobs, security/catalog reconciliation/costs, scale, integration. Live IAM/config audit and approval before enabling writes. Do not expose Lambda publicly.
