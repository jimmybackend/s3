# Phase 4 — provider setup
Base: 4a1dce4dbf0d1ccfad692e00c25f44c7b9fc566d. All profiles remain offline candidates; no HTTP route, OAuth request, network connection or activation.

MailProviderCatalog separates institutional, custom, Gmail and Microsoft account setup. Institutional IMAP reuses the fixed loopback connector and SMTP remains disabled pending SES validation. Custom endpoints are validated and stored by phase 3 repositories; do not infer institutional trust from a user-entered hostname. Gmail and Microsoft profiles use OAuth only. Microsoft currently models Exchange Online; personal Outlook/Hotmail endpoint differences require verification before enabling. No passwords for these OAuth providers. The existing disabled config controls provider availability; this does not authorize an individual account or validate credentials.

Official references:
- https://developers.google.com/workspace/gmail/imap/xoauth2-protocol
- https://developers.google.com/workspace/gmail/imap/imap-smtp
- https://learn.microsoft.com/exchange/client-developer/legacy-protocols/how-to-authenticate-an-imap-pop-smtp-application-by-using-oauth
- https://learn.microsoft.com/en-us/exchange/clients-and-mobile-in-exchange-online/pop3-and-imap4/pop3-and-imap4
- https://learn.microsoft.com/en-us/exchange/clients-and-mobile-in-exchange-online/authenticated-client-smtp-submission

Next gates: account entitlement, revision-bound setup orchestration, verified fixed OAuth client config, one-use session-bound state and PKCE, token exchange/refresh with fixed HTTPS destinations and bounded responses, mailbox identity proof, atomic persistence, provider consent/restricted-scope review, actual Gmail/Microsoft tests, and readiness only after both transports pass. Never reuse FederationDrop login credentials or expose tokens in browser. No changes to production DNS, MX, AWS, mailboxes or database.

## Offline authorization request and one-use state

MailOAuthRequest builds fixed provider authorization/token endpoints and RFC3986 query parameters with S256 PKCE, offline scopes and explicit account selection. Client ID and exact HTTPS callback must come from trusted operator config, not request input. MailOAuthState binds one pending request to the server-side authenticated session, owner, account, revision, provider, client ID and redirect URI; 10-minute lifetime, hashed random state and single-use consumption even on failure. Requires real session locking and persistence before exchange. No session startup, callback handler, token exchange, account lookup or HTTP request is implemented yet. Server-side account entitlement and revision checks must occur before begin and again after consume. No token or verifier in browser responses except required authorization challenge/state. Personal Microsoft SMTP endpoint verification remains open; common authority is a candidate, not proof of consent or mailbox compatibility. New offline tests cover PKCE, expiry, replay and binding.

## Token exchange and refresh primitives

All four workflows passed on ce91ed15e5bb (OAuth contract run 48466937438). MailOAuthTokenClient implements authorization-code exchange and refresh requests with server-owned confidential client secret, PKCE verifier, strict token response parsing, expiration and preservation of the previous refresh token only when omitted. MailOAuthHttpTransport uses fixed HTTPS destinations, verified TLS, no redirects/proxy, bounded time and response size, and generic errors. Tests are offline parser and input checks only, not live transport or provider consent. Returned token arrays are server-only and must never be serialized into browser responses or logs. No automatic retry, token scheduler, persistence, scope authorization or identity proof yet. Verify actual provider scopes, token lifecycle and refresh concurrency before activation. No production changes.

## Atomic OAuth persistence

Phase 4 token parser contract passed on a934f8e8b22d (run 48467280311). New additive migration 20261210_mail_cloud_oauth.sql requires phase 3. MailOAuthTokenRepository locks the active owner's pending/reauth account and atomically writes both encrypted credential rows plus expiry/scope and monotonic generation. Stale generations reject writes; generic credential store now refuses OAuth writes to prevent bypass. Phase 3 regression fixture is updated to use atomic storage. No ready transition, runtime refresh scheduler, refresh lease or identity/scope verification implemented yet. Generation CAS protects local writes, not provider-side refresh-token invalidation: serialize remote refresh calls before enabling. Dedicated connection with no outer transaction required. No production migration or tokens.
