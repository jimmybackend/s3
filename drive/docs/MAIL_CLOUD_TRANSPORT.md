# Phase 2 — Mail transport engine

This PR starts from the merged disabled foundation #678. No production activation.

Existing SmtpEmailService is for application notifications and password verification; its global environment, implicit BCC behavior and private single-recipient send method are not an appropriate per-account webmail API. Preserve it and SesEmailService unchanged. Share proven primitives only after regression tests.

New contracts isolate authenticated IMAP, SMTP submission and MIME decoding. MailEndpoint enforces standard TLS modes, ports and bounded timeout. It is not a connector or SSRF defense by itself. Before any connection, resolve DNS and reject non-public addresses (including mapped IPv6 and metadata ranges), pin the validated address, preserve hostname verification and prohibit redirects. Institutional loopback must be a separate trusted server-side profile with fixed address and certificate peer name, never a user override.

Acceptance gates: PHP 8.5-compatible maintained IMAP/SMTP/MIME implementation with locked dependencies and license/security review; password and XOAUTH2 support; bounded reads, UIDVALIDITY checks, read-only fetch, MIME nesting and decoded size limits; sender authorization, partial recipient and ambiguous delivery handling; integration against the isolated AL2023 lab and TLS negative tests. No production credentials in CI. No account persistence, UI or S3 writes in this phase.

The initial commit defines interfaces and endpoint validation only. No actual transport is implemented or enabled.

## External network boundary

ExternalMailAddressPolicy rejects mixed public/private DNS results, empty or oversized address sets and special-use addresses. IPv6 is intentionally conservative (including the entire 2001::/16 and 2002::/16 ranges); this may reject some legitimate servers and can be refined against IANA registries. ExternalMailConnector resolves A/AAAA, validates all returned addresses, connects to one numeric IP without re-resolving, and retains the original TLS peer name. Only implicit TLS is implemented. STARTTLS is refused before DNS until protocol negotiation exists. DNS lookup timing is controlled by the host resolver, not the socket timeout. CNAME handling, dual-stack fallback, egress restrictions, connection deadline and TLS integration tests remain pending. Trusted institutional loopback is not supported by this external connector. No caller or UI is wired to it.
