#!/usr/bin/env python3
"""Render a fresh reception candidate to stdout; never write system files."""
import argparse
import json
import re

LABEL = re.compile(r"[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\Z")

def domain(value):
    if len(value) > 253 or len(value.split(".")) < 2 or not all(LABEL.fullmatch(part) for part in value.split(".")):
        raise ValueError("Expected lowercase ASCII DNS name")
    return value

def candidate(host, mail_domain):
    host, mail_domain = domain(host), domain(mail_domain)
    if host == mail_domain:
        raise ValueError("Use a distinct server hostname and virtual mailbox domain")
    cert = "/etc/letsencrypt/live/" + host
    postfix = {
        "myhostname": host,
        "mydestination": "localhost",
        "inet_interfaces": "all",
        "inet_protocols": "ipv4",
        "mynetworks": "127.0.0.0/8",
        "virtual_mailbox_domains": mail_domain,
        "virtual_mailbox_maps": "hash:/etc/postfix/esforzados-mailboxes",
        "virtual_transport": "lmtp:unix:private/dovecot-lmtp",
        "smtpd_relay_restrictions": "reject_unauth_destination",
        "smtpd_reject_unlisted_recipient": "yes",
        "smtpd_sasl_auth_enable": "no",
        "message_size_limit": "26214400",
        "smtpd_tls_security_level": "may",
        "smtpd_tls_cert_file": cert + "/fullchain.pem",
        "smtpd_tls_key_file": cert + "/privkey.pem",
    }
    dovecot = """protocols = imap lmtp
listen = 127.0.0.1
ssl = required
ssl_min_protocol = TLSv1.2
ssl_cert = <{cert}/fullchain.pem
ssl_key = <{cert}/privkey.pem
disable_plaintext_auth = yes
auth_mechanisms = plain login
mail_location = maildir:/var/vmail/%d/%n/Maildir
mail_uid = vmail
mail_gid = vmail
mail_plugins = quota
plugin {{
  quota = maildir:User quota
  quota_rule = *:storage=500M
}}
protocol imap {{
  mail_plugins = $mail_plugins imap_quota
}}
passdb {{
  driver = passwd-file
  args = scheme=BLF-CRYPT /etc/dovecot/esforzados-users
}}
userdb {{
  driver = passwd-file
  args = /etc/dovecot/esforzados-users
  default_fields = uid=vmail gid=vmail home=/var/vmail/%d/%n
}}
service imap-login {{
  inet_listener imap {{
    port = 0
  }}
  inet_listener imaps {{
    address = 127.0.0.1
    port = 993
    ssl = yes
  }}
}}
service lmtp {{
  unix_listener /var/spool/postfix/private/dovecot-lmtp {{
    mode = 0600
    user = postfix
  }}
}}
""".format(cert=cert)
    return {
        "status": "candidate-only",
        "apply_supported": False,
        "postfix_main_cf_settings": postfix,
        "dovecot_2_3_standalone_candidate": dovecot,
        "initial_recipient_map": "",
        "initial_passwd_file": "",
        "required_before_apply": [
            "Verify packages and map backend on target AL2023 release",
            "Use standalone Dovecot configuration; do not append to existing passdb/userdb includes",
            "Provision vmail account and private directories without UID collision",
            "Provision certificate and verify permissions",
            "Create recipient and bcrypt authentication entries via controlled account provisioning",
            "Validate default quota and per-user override in lab",
            "Validate master.cf listeners; disable public submission and POP3",
            "Validate Fail2ban nftables policy and service startup separately",
            "Run disposable host configuration and SMTP relay/recipient tests",
        ],
        "changes_performed": [],
    }

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--hostname", required=True)
    parser.add_argument("--domain", required=True)
    args = parser.parse_args()
    try:
        print(json.dumps(candidate(args.hostname, args.domain), indent=2))
    except ValueError as exc:
        parser.error(str(exc))

if __name__ == "__main__":
    main()
