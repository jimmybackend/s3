# Phase 6 — mailbox runtime and inbox

Base: phase 5 squash merge 1f1bce126b0a2465602b39deec6b3550d848c4c6. Disabled foundation; no deployment.

## Runtime admission contract

The existing password verification returns verified_pending without durable proof. OAuth exchange persists a generation after IMAP/SMTP probes, but this is not a runtime authorization. Neither may be treated as ready by the browser.

Implement a server-owned activation coordinator that binds successful fresh probes to owner, account, configuration revision, credential snapshot and OAuth generation. Recheck active Users status and current provider policy, institutional entitlement, revision and credential snapshot at the atomic transition. No client-supplied success boolean. Do not hold a database transaction during network probes. Reject stale evidence, disabled accounts, expired tokens and mismatched owners. Institutional IMAP readiness does not imply SES sending readiness. Runtime access must independently recheck these conditions, and must not expose decrypted credentials in HTTP output.

## Inbox contract

Reuse ReadOnlyImapSession and preserve mailbox + UIDVALIDITY + UID identity. Add bounded resumable pagination and header-only fetches, then folder special-use mapping, explicit message retrieval and safe rendering. No remote image loading or untrusted HTML in the desktop DOM. Add write operations separately with explicit user intent and capability checks. No global background polling.

## Validation gates

Disposable database integration for stale evidence, cross-owner access, inactive users, disable/reset races and OAuth generation changes; TLS fixture and real Dovecot tests for pagination and flags. Production runtime remains disabled until worker isolation, egress controls, limits and actual provider validation have been reviewed.

This commit records the implementation contract only; it does not implement activation or mailbox access.
