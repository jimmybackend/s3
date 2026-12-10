# Esforzados Mail Cloud — roadmap and modular installation

Phase 1a: repository foundation only. No application activation, package installation, AWS calls, service changes, or production deployment.

## Roadmap

1. Optional installation, read-only detection, adoption of existing services, external configuration and rollback.
2. IMAP/SMTP/MIME transport interfaces; verify libraries against PHP 8.5 and TLS peer verification.
3. Account ownership, authenticated encryption, credential rotation, quotas and per-user isolation.
4. Account wizard: institutional, custom IMAP/SMTP, Google and Microsoft OAuth (registration and consent required).
5. Lazy-loaded Correo app in so.php, existing windows and appearance, root and /drive mounts, responsive UI.
6. Paginated messages, folders, search, flags, threads, favorites, bulk actions, blocked remote images.
7. Drafts, contacts, signatures, reply/forward, attachments, sender authorization, rate limits and per-account SMTP.
8. Authorized Drive/S3 attachment selection and saving, EML export, preview and sharing.
9. Superadmin domains/mailboxes/quotas/service diagnostics via restricted audited helper; no unrestricted sudo.
10. Encrypted backup/restore, DNS/DKIM/SPF/DMARC, operational docs, integration and resource tests.

## Current deployment assumptions (operator supplied, not verified by this change)

Amazon Linux 2023, existing Postfix/Dovecot/Fail2ban, Maildir, local IMAPS on 127.0.0.1:993 with TLS peer mail.mailit.click. SES outbound STARTTLS 587 remains disabled pending verification and real delivery tests. No public inbound 993/143/587. External accounts keep their own IMAP and SMTP/OAuth transports and MX records. Do not route external senders through SES by default.

## Phase 1a: read-only preflight

From the checkout, after explicit authorization to update production:

```bash
sudo bash drive/bin/install_esforzados_mail.sh --check
```

The report checks command presence, systemd active state and known institutional paths. Exit 0 means inventory present, 1 means missing/inaccessible, 2 invalid arguments. It does not prove correct TLS, mailbox permissions, SMTP delivery, IMAP authentication, firewall or DNS. Run as root for private path visibility. It never reads credential or message contents.

The example drive/config/mail-cloud.json.example is a proposed schema, not a runtime config. Future adoption will store configuration under /etc/arcadecloud-drive/ outside the webroot, without overwriting existing files; no runtime reader yet. Credentials and encryption keys must be separate and never committed. Default disabled. The existing Drive installer remains unchanged.

## Pending phase 1b

Implement idempotent adoption and fresh reception provisioning with validation and rollback; separate outgoing transport, client-only install and backup activation. No replacement of existing configs or mailbox contents. Verify actual configuration and ownership before any write. No changes to IAM, security groups, firewalld, or instance sizing. No new daemons in the webmail client.

Rollback for phase 1a: revert the repository commit through a PR; no system state is created by the preflight. Do not run production updates without operator authorization.

## Disabled configuration staging (phase 1b partial)

After operator authorization and a successful preflight, run:

```bash
sudo python3 drive/bin/mail_cloud_stage.py --stage-disabled
```

This creates only /etc/arcadecloud-drive/mail-cloud.json (root-only 0600). Existing files are preserved; unsafe ownership, permissions or symlinks are refused. No PHP runtime reader exists yet. The root-only configuration is deliberate until a least-privilege runtime access model is implemented. No services, Maildir or credentials are changed. To roll back a newly staged file, an operator may remove that specific file after checking it has not been used or modified; never delete a pre-existing configuration. Fresh provisioning remains pending.

## Institutional adoption and client-only preparation

After explicit production authorization, --verify checks existing inventory, private path metadata, LMTP socket and local IMAPS greeting with CA and hostname validation. --adopt-existing performs the same checks before staging disabled configuration. --prepare-client stages disabled configuration without local mail services. Neither activates PHP webmail or changes services. Failed checks block adoption. Strict permissions reflect the supplied baseline; investigate differences, never automatically change them. Fresh provisioning, SMTP, backups and actual webmail activation remain pending.

See [deployment gates](MAIL_CLOUD_DEPLOYMENT_GATES.md) for mode readiness and outstanding acceptance criteria. Phase 1 foundation can be merged independently of fresh provisioning and runtime activation.

## Per-user Email archive (phase 8 foundation)

Store user-authorized EML exports and decoded attachments in the user's existing Drive root, under visible Email / Cuenta-<account id> / Correos or Adjuntos. Account IDs are stable, server-resolved, and scoped to an authenticated Drive owner; email addresses may be displayed separately in UI, not used as physical path inputs. MailArchiveLayout returns logical components only. The actual folder resolver must use S3Folders and FolderMutationService with concurrency protection, validate active ownership and protected-folder authorization, then use UploadDestinationService and SingleUploadService with verified temporary file size and MIME. Never concatenate the logical components to invent physical S3 keys. No global Email prefix, no public ACL, no direct Maildir access. Archive on explicit save initially; automatic archival is opt-in, with deduplication keyed by account, mailbox UIDVALIDITY/UID and MIME part, storage limits and retry reconciliation. EML preserves original RFC message; decoded attachments are separate copies and consume additional storage. Active mail remains on Maildir or external IMAP. Backup is separate from user-visible exports. This commit only implements layout, not S3 writes, folder creation or account authorization.

## Desktop launch and Tools menu (phases 4–5 foundation)

On explicit Correo icon activation, lazily fetch authenticated owner account summaries; no IMAP or mail database work during so.php initial rendering. Zero configured accounts opens setup; at least one ready account opens inbox; configured accounts without a ready account open account management with reauthentication or activation actions. A failed account lookup is an error, never an empty account list. Keep healthy accounts available when another expires. Tools menu: add/manage accounts, refresh, signatures, contacts, notifications, archive preferences and diagnostics. MailLaunchPolicy is a pure PHP routing contract; it does not implement an endpoint, repository, OAuth, window or authorization by itself. Account states and owner IDs must originate from trusted server-side persistence, never request input. Tools are identifiers for future UI, not granted privileges. Privileged diagnostics remain separate. Existing desktop window manager uses data-window-open and data-app-open; wire the future Correo window lazily and respect relative mount paths. No changes to so.php until the authenticated account endpoint exists.

## Automatic S3 archive preferences (phases 8 and 10)

Four independent opt-in switches per authenticated account: received EML, sent EML, decoded attachments, periodic mailbox backup. All are disabled by default. Logical destinations under Email / Cuenta-<id> are Correos/Recibidos, Correos/Enviados, Adjuntos and Respaldos. A future backup writer may organize completed encrypted snapshots by UTC year/date. The backup interval contract permits 24, 168 or 720 hours (daily, weekly, every 30 days); default 168 hours when enabled. No timer is installed by this change. Use a bounded CLI worker with per-account lease, durable checkpoints, quota admission and retry backoff, not so.php startup or browser polling. Deduplicate by owner/account/mailbox/UIDVALIDITY/UID/part, reconcile uncertain uploads before retry, never automatically delete originals. Sent copies must come from confirmed sent messages, not failed delivery attempts. Backups must be encrypted, private, versioned and independently restorable; user-visible backup entries must not grant plaintext access or sharing by default. Do not store credentials in backups. Define retention and test restoration before enabling. MailArchivePreferences validates the settings only; persistence, authorization, scheduling, actual S3 exports and restore remain unimplemented.
