# Mail Cloud deployment gates

The existing Drive installer remains independent. The following operations are intentionally separated. None is run automatically by GitHub Actions.

| Mode | Status | Required before activation |
| --- | --- | --- |
| Drive only | Existing installer, unchanged | Existing Drive procedure |
| Existing institutional server | --verify and --adopt-existing | Real host verification, operator approval |
| Client only | --prepare-client | PHP transport, credentials, authorization, provider tests |
| Fresh reception | Read-only plan via --plan-fresh; apply not implemented | Review AL2023 packages and exact existing configuration; test on disposable host |
| SES outbound | Disabled | Verify SES domain, MAIL FROM, sandbox/production access, quotas and real delivery |
| S3 backup | Disabled | Define scoped storage prefix, encryption, retention, restore tests |

## Operational commands (not executed in production)

```bash
sudo bash drive/bin/install_esforzados_mail.sh --check
sudo bash drive/bin/install_esforzados_mail.sh --verify
# Only after explicit approval of configuration staging:
sudo bash drive/bin/install_esforzados_mail.sh --adopt-existing
# Alternative for a client-only node:
sudo bash drive/bin/install_esforzados_mail.sh --prepare-client
```

The two staging modes create the same disabled root-only configuration; they do not activate a transport or record a successful live login. Do not use both as evidence of distinct runtime installations. Existing configuration is preserved.

## Fresh server safety gate

Do not generate or apply Postfix/Dovecot configuration from assumptions about the production host. Before implementing provisioning, obtain sanitized effective settings, package versions, service and socket bindings, file ownership and firewall policy. Never copy password hashes, TLS private keys, message contents or SES credentials into Git. Provision only on a disposable test host first; validate local delivery, unknown recipient rejection, relay denial, TLS and restart persistence. Existing hosts must use adoption, not fresh provisioning.

## Rollback

Repository changes are reverted via a PR. If staging created a new configuration, review and remove only that file with explicit approval; never remove a pre-existing configuration. No daemon, IAM, security group or mailbox modifications are made by the current module.

## Fresh reception planning command

`bash drive/bin/install_esforzados_mail.sh --plan-fresh` emits a JSON checklist and detects existing mail-related paths, including dangling symlinks. It does not invoke DNF, systemctl, AWS or write files. Candidate packages are not verified package availability. An empty inventory is not proof that a host is safe to provision. No apply mode exists yet.

## Offline fresh configuration candidate

```bash
python3 drive/bin/mail_cloud_fresh_candidate.py --hostname mail.example.com --domain example.org
```

This renders a JSON candidate, not an installer. No files or packages are changed. The Dovecot 2.3 standalone candidate must not be appended to distribution authentication includes. Recipient and authentication maps are empty by design; quotas, Fail2ban, service listeners and actual installation remain unimplemented. The candidate is not validated against installed Postfix/Dovecot binaries. References: https://doc.dovecot.org/2.3/configuration_manual/howto/postfix_dovecot_lmtp/ and https://doc.dovecot.org/2.3/configuration_manual/howto/simple_virtual_install/. Amazon Linux 2023 package availability must be checked against the target release.

## Disposable AL2023 parser validation

The separate Mail Cloud AL2023 candidate validation workflow installs packages only inside a disposable GitHub-hosted container with a read-only repository mount. It generates a synthetic one-day certificate and runs postconf and doveconf against the candidate. It does not start mail daemons, use AWS credentials, contact EC2, or test delivery. The image tag is floating; RPM versions are logged, so results apply to the actual runner versions, not all AL2023 releases. Fresh installation remains gated on service integration tests and an explicit apply/rollback design.

## Isolated delivery integration

The AL2023 workflow now builds a disposable image with packages, then runs with Docker --network none, no published ports and a read-only checkout. Synthetic mailbox credentials and a one-day TLS certificate are generated inside the container. It asserts SMTP 550 for unknown recipients and 554 for unauthorized relay, delivers a synthetic message to a known recipient, then reads the message via authenticated IMAPS with hostname and CA verification. The loopback-only SMTP override is test-specific. This does not test SES, production configuration, quota, Fail2ban, systemd persistence or a host installer. Results must be checked on the exact commit before claiming integration success.

## Verified delivery and next acceptance check

Commit c4c90900130efca33500f5184bae9703ce13268c passed run 48434682370: Postfix 3.7.2-4.amzn2023.0.6 and Dovecot 2.3.20-1.amzn2023.0.4; SMTP recipient/relay rejection and authenticated IMAPS reading after LMTP delivery confirmed by job logs. The next candidate adds a default 500 MiB Maildir quota and a daemon restart/readback plus IMAP quota reporting test. This does not establish quota enforcement, per-user override, systemd boot persistence, or production installation. Those remain gated on further tests.

## Quota response regression

Run 48455392579 on commit 781449f5b4e0cf52c9c12896c3d8aae21b46c89f completed SMTP/LMTP delivery, authentication and post-restart readback, but failed the quota assertion. Python imaplib.getquotaroot returns nested lists (QUOTAROOT and QUOTA), not a flat list of bytes. The corrected parser reads only QUOTA rows and rejects missing or ambiguous STORAGE results. Offline regression tests cover the nested shape. The live default limit remains subject to the next AL2023 run; no production changes were performed.
