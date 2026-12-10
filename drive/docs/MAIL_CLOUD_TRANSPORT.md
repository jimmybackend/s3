# Phase 2 — Mail transport engine

This PR starts from the merged disabled foundation #678. No production activation.

Existing SmtpEmailService is for application notifications and password verification; its global environment, implicit BCC behavior and private single-recipient send method are not an appropriate per-account webmail API. Preserve it and SesEmailService unchanged. Share proven primitives only after regression tests.

New contracts isolate authenticated IMAP, SMTP submission and MIME decoding. MailEndpoint enforces standard TLS modes, ports and bounded timeout. It is not a connector or SSRF defense by itself. Before any connection, resolve DNS and reject non-public addresses (including mapped IPv6 and metadata ranges), pin the validated address, preserve hostname verification and prohibit redirects. Institutional loopback must be a separate trusted server-side profile with fixed address and certificate peer name, never a user override.

Acceptance gates: PHP 8.5-compatible maintained IMAP/SMTP/MIME implementation with locked dependencies and license/security review; password and XOAUTH2 support; bounded reads, UIDVALIDITY checks, read-only fetch, MIME nesting and decoded size limits; sender authorization, partial recipient and ambiguous delivery handling; integration against the isolated AL2023 lab and TLS negative tests. No production credentials in CI. No account persistence, UI or S3 writes in this phase.

The initial commit defines interfaces and endpoint validation only. No actual transport is implemented or enabled.

## External network boundary

ExternalMailAddressPolicy rejects mixed public/private DNS results, empty or oversized address sets and special-use addresses. IPv6 is intentionally conservative (including the entire 2001::/16 and 2002::/16 ranges); this may reject some legitimate servers and can be refined against IANA registries. ExternalMailConnector resolves A/AAAA, validates all returned addresses, connects to one numeric IP without re-resolving, and retains the original TLS peer name. Only implicit TLS is implemented. STARTTLS is refused before DNS until protocol negotiation exists. DNS lookup timing is controlled by the host resolver, not the socket timeout. CNAME handling, dual-stack fallback, egress restrictions, connection deadline and TLS integration tests remain pending. Trusted institutional loopback is not supported by this external connector. No caller or UI is wired to it.

## Fixed institutional profile and STARTTLS

InstitutionalImapConnector uses fixed 127.0.0.1:993 with mail.mailit.click certificate identity; no host/port inputs. The future account service must authorize use of this profile server-side. ExternalMailConnector now has an explicit STARTTLS path that uses the same validated numeric DNS destination. StartTlsNegotiator accepts only bounded greetings/replies, requires SMTP STARTTLS advertisement, refuses downgrade, upgrades TLS before any authentication, and repeats EHLO after SMTP TLS. IMAP is intentionally strict about the tagged STARTTLS response. Offline tests exercise refusal paths and fixed profile metadata, not a successful TLS handshake. The protocol adapter must obtain capabilities again after IMAP TLS, and future SMTP adapters must account for the greeting/EHLO already consumed. Successful TLS integration, DNS deadlines, multi-address fallback, egress defense and account authorization remain pending. No production access or new settings applied.

## SASL credential encoding and TLS guard

MailSasl implements bounded PLAIN and XOAUTH2 initial-response encoding, rejects control-character injection, marks secret arguments SensitiveParameter, and selects only the mechanism authorized by account mode. OAuth must never silently fall back to passwords. MailTlsSessionGuard rejects non-encrypted streams and requires TLS 1.2/1.3 metadata plus explicit peer verification settings. It is defense in depth, not proof of identity on arbitrary caller-provided streams: adapters must own the connector and invoke the guard immediately before authentication. No credentials are transmitted by these classes. Protocol challenge handling (including XOAUTH2 failure continuation), token refresh, LOGIN-only provider support, SMTP envelope authorization and actual IMAP authentication remain pending. Offline tests use synthetic values and a plaintext socket pair; successful TLS/authentication integration still required.

## Experimental protocol sessions

MailWire bounds command replies and streams literals. ReadOnlyImapSession implements SASL authentication, LIST, EXAMINE, UID SEARCH/FETCH metadata and BODY.PEEK EML streaming with UIDVALIDITY checks. It intentionally refuses unsupported response shapes, literal LIST names and large SEARCH results; it does not yet decode modified UTF-7, fetch subject/from headers, or provide full mailbox pagination for large mailboxes. Failed raw fetch may leave a partial destination: caller must discard it. SmtpSubmissionSession implements one authenticated transaction with explicit authorized sender, bounded recipient set, CRLF spool and dot stuffing, and reports unknown delivery if the connection fails during DATA. No automatic retry or implicit BCC. Caller must validate RFC From/Sender headers and MIME before submission; envelope authorization alone is insufficient. The SMTP adapter does not implement LOGIN-only servers, SMTPUTF8 or capability-aware 8BITMIME. Both sessions require connector-owned TLS streams and are experimental until real PHP 8.5 integration, negative TLS tests and protocol interoperability tests pass. No UI or production wiring. Maintained library evaluation remains open; these restricted native adapters are not a general-purpose RFC implementation.

## PHP protocol fixture integration

The phase 2 workflow now runs PHP sessions against local scripted TLS peers with an ephemeral trusted test certificate. It covers SASL PLAIN IMAP authentication, LIST, UID summary and EML streaming, XOAUTH2 SMTP authentication, partial recipient rejection, dot stuffing, uncertain delivery and hostname mismatch. The fixtures are not Dovecot or Postfix and do not establish external interoperability, STARTTLS success or provider OAuth token issuance. No real accounts or AWS resources are used. The next gate remains actual mail-server integration and MIME implementation.

Run 48458502669 passed IMAP, SMTP and uncertain delivery fixtures; the bad-peer server fixture incorrectly inferred acceptance from handshake completion. The corrected fixture requires no application bytes and retains the PHP assertion that connection returns false. The corrected run is required before TLS negative validation is considered complete.

## Optional MIME adapter

MailparseMimeDecoder uses PECL mailparse instead of a home-grown MIME parser. PHP manual: https://www.php.net/manual/en/book.mailparse.php and https://www.php.net/manual/en/function.mailparse-msg-extract-part-file.php. It spools up to 25 MiB raw input, bounds the returned part count and nesting after parsing, and stages decoded output under a byte limit before writing to the caller. Part metadata, filenames and HTML remain untrusted. No paths are derived from attachment names. The CI workflow requests mbstring and mailparse with PHP 8.5 and exercises multipart metadata, binary decoding and limit failures. Native parser internal resource usage before post-parse limits, malformed MIME handling, pinned extension version, AL2023 installation compatibility and HTML sanitization remain acceptance gates. No production package or Composer changes.

## AL2023 real-server PHP integration

The existing disposable, network-isolated AL2023 lab now installs php8.5-cli and invokes ReadOnlyImapSession against the real Dovecot service after the existing Postfix/LMTP delivery test. It validates PHP 8.5, certificate identity, password authentication, INBOX listing, UID summary and EML marker retrieval. This tests real reception end-to-end; authenticated SMTP submission, STARTTLS positive cases and AL2023 mailparse installation are still separate gates. No production packages or listeners are changed. The strict IMAP parser may need adjustments based on real Dovecot responses; do not merge before investigating failures.

AL2023 run 48459227120 confirmed PHP 8.5.13, Postfix 3.7.2 and Dovecot 2.3.20, and successful Python SMTP/LMTP/IMAPS delivery, but PHP authentication failed at the single-line tagged completion check. The parser now accepts bounded untagged CAPABILITY/OK responses before the matching tagged completion, with regression coverage. This is a plausible interoperability correction, not a confirmed diagnosis of the actual server reply; the AL2023 rerun is required. No raw authentication replies or secrets are logged.

## Authenticated real-server SMTP submission gate

Run 48459592975 passed the real Dovecot PHP integration. The lab now adds a loopback-only Postfix submission service on 587, with Dovecot SASL socket, mandatory STARTTLS, authenticated recipient policy and relay restriction. This is exclusively a disposable network-isolated test configuration, not a change to the production candidate. PHP submits a synthetic message using PLAIN after verified STARTTLS and Python independently checks its arrival in the local mailbox. The existing restart test now selects the original fixture by subject, not newest UID. The new run must pass before claiming authenticated real-server SMTP compatibility. External provider interoperability and production SES remain unverified.

## Outbound header authorization

Run 48459889796 passed real AL2023 PHP authenticated SMTP STARTTLS submission and independent mailbox verification. The native SMTP adapter now restricts RFC From to exactly one bare authorized mailbox, permits at most one matching Sender, rejects Bcc, Return-Path and Resent-* headers before MAIL FROM, bounds the header section to 64 KiB, and requires 7-bit wire encoding pending negotiated SMTPUTF8/8BITMIME. This is a deliberately restrictive generated-message contract, not a full RFC address parser. Display names and international headers must be supported by a reviewed message builder before broadening the policy. Bcc recipients may only be supplied in the explicit envelope. New fixture asserts no envelope bytes are sent for spoofed or prohibited headers. AL2023 mailparse packaging and remaining transport limitations are still unresolved; no production activation or merge yet.

## AL2023 native MIME build gate

Run 48461174286 and the corresponding protocol contract passed the outbound header changes. The isolated AL2023 image now attempts to compile PECL mailparse 3.1.9 (explicit candidate pin, documented PHP 8.5 compatibility) against the distro PHP 8.5 development headers, with mbstring loaded first. The same MIME contract suite runs inside the container without network access. This is a CI-only build experiment: source digest verification, current release/security review, reproducible packaging, PHP-FPM compatibility and native parser resource isolation remain deployment gates. No extension is installed on production. Upstream: https://pecl.php.net/package/mailparse/3.1.9 and https://docs.aws.amazon.com/linux/al2023/ug/php.html.

## MIME incremental resource bounds and release status

Run 48461510685 passed the AL2023 PHP 8.5/mailparse 3.1.9 build and contracts, along with real SMTP/IMAPS integration. The decoder now checks part count and depth after each 16 KiB parse chunk, not only at end of message. A 300-part regression exercises rejection across chunks. This reduces parser exposure but is not a hard native allocation bound: parsing must still run in a limited worker before untrusted production use. Remaining release gates: source integrity and security review, FPM/CLI runtime packaging, native parser isolation, external DNS deadline/fallback and egress policy, large mailbox pagination, broader IMAP response support, provider authentication/interoperability and dependency review. Do not equate laboratory success with activation readiness.

## Bounded UID pagination

Run 48461817861 and the corresponding contract workflow passed incremental MIME limits. IMAP summaries now obtain UIDNEXT and search descending fixed windows of 500 UIDs, up to 32 windows per call, rather than request every UID. Results outside the requested window are rejected. A sparse mailbox beyond the scan budget raises an explicit error instead of silently skipping messages; a resumable scan cursor and ESEARCH optimization remain future work. The TLS fixture now exercises both the original small mailbox and a synthetic 100,000-message mailbox with a two-item first page. UIDVALIDITY remains attached to summaries and checked on raw fetch. A new run is required to verify real Dovecot interoperability. No production changes.

## Dual-stack connection establishment

Run 48462442572 and transport contract 48462442400 passed bounded UID pagination. ExternalMailConnector now interleaves IPv4 and IPv6 from a single fully validated DNS snapshot, preserving the first returned family and trying at most four numeric destinations. Connection attempts share a monotonic time budget, retain the original TLS peer identity and never retry authentication or submission. STARTTLS negotiation failure is terminal, not a downgrade or retry. Offline tests cover ordering and rejection of prohibited addresses even beyond the four-candidate limit. The PHP stream timeout is best-effort for TLS handshake and DNS resolution remains outside this budget; real dual-stack connectivity, hard worker deadline and egress controls remain deployment gates. No production changes.

## Phase 2 consolidation: disabled foundation versus runtime activation

Commit 26bd7aef2bc4931437d0415be6d368d778670c57 passed all five workflows, including 48463267077 (transport) and 48463266767 (AL2023). The demonstrated scope is experimental native IMAP/SMTP sessions and mailparse 3.1.9 in disposable CI, not general provider compatibility. The duplicate address-policy check in the dial path is removed; connectionOrder still validates the entire original DNS address set before selecting any candidate.

The following are explicit outstanding acceptance gates, not waived by passing CI:

| Gate | Status | Required before |
| --- | --- | --- |
| Restricted native protocol adapters versus maintained libraries | Open | Production transport selection |
| Mailparse source digest, license/security review and reproducible runtime packaging | Open | Production package install |
| Worker process isolation, hard time/memory limits, DNS deadline and outbound network policy | Open | Untrusted message processing or external connection |
| Resumable sparse mailbox pagination, header summaries, international folders and broader FETCH shapes | Open | General inbox activation |
| Positive IMAP STARTTLS and actual dual-stack provider connections | Open | Corresponding external profiles |
| Gmail/Microsoft OAuth consent, refresh and provider tests | Open | OAuth profile activation |
| Per-owner account authorization and encrypted secret storage | Open | Any authenticated user-facing transport |
| HTML sanitization, safe attachments and message construction | Open | Rendering or composing user messages |
| Institutional SES verification | Open | Production institutional sending |

A disabled code-only foundation can be reviewed independently from deployment, but this checklist does not declare the original phase 2 acceptance gates complete. Do not enable a route, background worker, installer package change or credential-bearing connection merely because this PR is merged. Phase 3 may design and test owner-scoped account persistence without invoking experimental transport sessions. Production changes require explicit operator approval.
