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
