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
