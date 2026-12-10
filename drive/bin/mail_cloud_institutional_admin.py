#!/usr/bin/env python3
"""Operator-only changes for the dedicated Esforzados passwd-file and Postfix maps."""
import argparse
import fcntl
import getpass
import grp
import json
import os
from pathlib import Path
import pwd
import re
import shutil
import stat
import subprocess
import tempfile

from mail_cloud_institutional_inventory import ADDRESS, LABEL, MAILBOX_MAP

AUTH = Path("/etc/dovecot/esforzados-users")
RECIPIENTS = Path("/etc/postfix/esforzados-mailboxes")
MAILROOT = "/var/vmail"
PASSWORD_HASH = re.compile(r"\$6\$[./A-Za-z0-9]{1,16}\$[./A-Za-z0-9]{86}\Z")


def command(*args, data=None):
    result = subprocess.run(args, input=data, text=True, capture_output=True, check=False, timeout=20,
                            env={"PATH": "/usr/sbin:/usr/bin:/sbin:/bin", "LC_ALL": "C"})
    if result.returncode != 0:
        raise RuntimeError(f"Falló la comprobación o ejecución de {args[0]}.")
    return result.stdout.strip()


def checked_domain(value):
    value = value.lower()
    if len(value) > 253 or not re.fullmatch(rf"{LABEL}(?:\.{LABEL})+", value):
        raise ValueError("Dominio inválido.")
    return value


def parse_address(value):
    if len(value) > 254 or not ADDRESS.fullmatch(value.lower()):
        raise ValueError("Dirección inválida.")
    local, domain = value.split("@")
    if local != local.lower():
        raise ValueError("Usa la dirección canónica en minúsculas.")
    return local + "@" + checked_domain(domain)


def passwd_line(email, crypt, uid, gid, quota):
    if not PASSWORD_HASH.fullmatch(crypt):
        raise ValueError("El hash SHA512-CRYPT no es válido.")
    local, domain = email.split("@")
    return f"{email}:{{SHA512-CRYPT}}{crypt}:{uid}:{gid}::{MAILROOT}/{domain}/{local}::userdb_quota_rule=*:storage={quota}M\n"


def passwd_quota(content, email, quota):
    result = []
    matches = 0
    for line in content.splitlines(keepends=True):
        if not line.startswith(email + ":"):
            result.append(line)
            continue
        matches += 1
        fields = line.rstrip("\n").split(":", 7)
        if len(fields) not in (7, 8) or not fields[1] or not fields[5].startswith(MAILROOT + "/"):
            raise ValueError("Formato de cuenta institucional incompatible.")
        flags = fields[7].split() if len(fields) == 8 else []
        # Preserve simple existing overrides. Reject complex fields instead of rewriting their quoting.
        if any(not re.fullmatch(r"[A-Za-z_][A-Za-z_0-9]*=[^\s\"']+", flag) for flag in flags):
            raise ValueError("Campos adicionales complejos. Revisa el usuario en Dovecot.")
        flags = [flag for flag in flags if not flag.startswith("userdb_quota_rule=")]
        flags.append(f"userdb_quota_rule=*:storage={quota}M")
        result.append(":".join(fields[:7] + [" ".join(flags)]) + "\n")
    if matches != 1:
        raise ValueError("No hay una única cuenta institucional con esa dirección.")
    return "".join(result)


def root_file(path):
    info = path.lstat()
    if not stat.S_ISREG(info.st_mode) or info.st_uid != 0 or info.st_nlink != 1 or info.st_mode & 0o022:
        raise ValueError("Archivo administrado inseguro o incompatible.")
    return info, path.read_text(encoding="utf-8")


def replace_file(path, info, contents):
    fd, name = tempfile.mkstemp(prefix=".mail-cloud-", dir=path.parent)
    try:
        with os.fdopen(fd, "w", encoding="utf-8") as file:
            os.fchown(file.fileno(), info.st_uid, info.st_gid)
            os.fchmod(file.fileno(), stat.S_IMODE(info.st_mode))
            file.write(contents)
            file.flush()
            os.fsync(file.fileno())
        os.replace(name, path)
    finally:
        if os.path.exists(name):
            os.unlink(name)


def conf_list(value):
    return [part.lower() for part in re.split(r"[,\s]+", value) if part]


def postfix_profile(run):
    if conf_list(run("postconf", "-h", "virtual_mailbox_maps")) != [MAILBOX_MAP]:
        raise ValueError("Postfix no utiliza exclusivamente el mapa institucional compatible.")
    if run("postconf", "-h", "virtual_transport") != "lmtp:unix:private/dovecot-lmtp":
        raise ValueError("La entrega de Postfix no apunta al LMTP institucional.")
    domains = conf_list(run("postconf", "-h", "virtual_mailbox_domains"))
    if any(checked_domain(part) != part for part in domains):
        raise ValueError("Solo se admiten dominios virtuales literales.")
    return domains


def dovecot_profile(run, config):
    if run("doveconf", "-c", config, "-h", "mail_location") != "maildir:/var/vmail/%d/%n/Maildir":
        raise ValueError("Dovecot no utiliza el Maildir institucional compatible.")
    details = run("doveconf", "-c", config, "-n")
    for kind in ("passdb", "userdb"):
        blocks = re.findall(rf"(?m)^{kind}\s*\{{([^{{}}]*)\}}", details)
        if len(blocks) != 1 or not re.search(r"(?m)^\s*driver\s*=\s*passwd-file\s*$", blocks[0]):
            raise ValueError("Backend de autenticación Dovecot incompatible.")
        args = re.search(r"(?m)^\s*args\s*=\s*([^\n]+)$", blocks[0])
        if not args or args[1].split()[-1] != str(AUTH):
            raise ValueError("Dovecot no utiliza el archivo institucional compatible.")


def add_domain(domain, domains, run, apply):
    if domain in domains:
        return "already_configured"
    for parameter in ("mydestination", "relay_domains", "virtual_alias_domains"):
        values = conf_list(run("postconf", "-x", "-h", parameter))
        if (domain in values or any(value.startswith(("$", "/")) or ":" in value for value in values)
                or any(value.startswith(".") and domain.endswith(value) for value in values)):
            raise ValueError("La clasificación del dominio requiere revisar un mapa o alias activo.")
    if not apply:
        return "preview"
    original = run("postconf", "-h", "virtual_mailbox_domains")
    try:
        run("postconf", "-e", "virtual_mailbox_domains = " + ", ".join([*domains, domain]))
        run("postfix", "check")
        run("postfix", "reload")
    except BaseException:
        run("postconf", "-e", "virtual_mailbox_domains = " + original)
        run("postfix", "reload")
        raise
    return "applied"


def reload_dovecot(run, config):
    run("doveconf", "-c", config, "-n")
    run("dovecot", "-c", config, "reload")


def apply_mailbox(args, email, run, readers=(getpass.getpass, getpass.getpass)):
    auth_stat, old_auth = root_file(AUTH)
    map_stat, old_map = root_file(RECIPIENTS)
    if stat.S_IMODE(auth_stat.st_mode) & 0o007:
        raise ValueError("El archivo de autenticación tiene permisos demasiado amplios.")
    if args.operation == "add":
        if any(row.startswith(email + ":") for row in old_auth.splitlines()) or any(
                row.split(maxsplit=1)[0].lower() == email for row in old_map.splitlines() if row.strip()):
            raise ValueError("El buzón ya aparece en alguno de los mapas.")
        if not args.apply:
            return "preview"
        first = readers[0]("Contraseña nueva del buzón: ")
        second = readers[1]("Confirma la contraseña: ")
        if first != second or not 12 <= len(first) <= 128 or re.search(r"[\x00-\x1f\x7f]", first):
            raise ValueError("Las contraseñas deben coincidir y contener entre 12 y 128 caracteres sin controles.")
        crypt = run("openssl", "passwd", "-6", "-stdin", data=first + "\n")
        del first, second
        entry = passwd_line(email, crypt, pwd.getpwnam("vmail").pw_uid, grp.getgrnam("vmail").gr_gid, args.quota_mib)
        auth = old_auth.rstrip("\n") + ("\n" if old_auth else "") + entry
        recipients = old_map.rstrip("\n") + ("\n" if old_map else "") + email + " OK\n"
    else:
        auth = passwd_quota(old_auth, email, args.quota_mib)
        if not args.apply:
            return "preview"
        recipients = None

    with tempfile.TemporaryDirectory(prefix=".mail-cloud-map-", dir=RECIPIENTS.parent) as stage:
        staged = Path(stage) / "recipients"
        previous = None
        previous_info = None
        database = Path(str(RECIPIENTS) + ".db")
        if recipients is not None:
            previous_info = database.lstat()
            if previous_info.st_uid != 0 or not stat.S_ISREG(previous_info.st_mode) or previous_info.st_mode & 0o022:
                raise ValueError("La base del mapa Postfix no es segura.")
            previous = Path(stage) / "previous.db"
            shutil.copy2(database, previous)
            os.chown(previous, previous_info.st_uid, previous_info.st_gid)
            replace_file(staged, map_stat, recipients)
            run("postmap", "hash:" + str(staged))
            staged_db = Path(str(staged) + ".db")
            os.chown(staged_db, previous_info.st_uid, previous_info.st_gid)
            os.chmod(staged_db, stat.S_IMODE(previous_info.st_mode))
            if run("postmap", "-q", email, "hash:" + str(staged)) != "OK":
                raise ValueError("El mapa de destino no reconoció el buzón nuevo.")
        try:
            replace_file(AUTH, auth_stat, auth)
            reload_dovecot(run, args.dovecot_config)
            local, domain = email.split("@")
            if run("doveadm", "-c", args.dovecot_config, "user", "-f", "home", email) != f"{MAILROOT}/{domain}/{local}":
                raise ValueError("Dovecot no reconoció el buzón institucional.")
            if recipients is not None:
                replace_file(RECIPIENTS, map_stat, recipients)
                os.replace(staged_db, database)
                run("postfix", "check")
                run("postfix", "reload")
        except BaseException:
            if previous is not None:
                os.replace(previous, database)
                replace_file(RECIPIENTS, map_stat, old_map)
            replace_file(AUTH, auth_stat, old_auth)
            reload_dovecot(run, args.dovecot_config)
            if previous is not None:
                run("postfix", "reload")
            raise
    return "applied"


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation", choices=["domain", "add", "quota"])
    parser.add_argument("target")
    parser.add_argument("--quota-mib", type=int, default=500)
    parser.add_argument("--apply", action="store_true")
    parser.add_argument("--dovecot-config", default="/etc/dovecot/dovecot.conf")
    args = parser.parse_args()
    if os.geteuid() != 0 or args.quota_mib < 1 or args.quota_mib > 2147483647:
        parser.error("Usa una sesión administrativa e indica una cuota positiva en MiB.")
    try:
        with open("/run/lock/arcadecloud-mail-institutional.lock", "a") as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            domains = postfix_profile(command)
            if args.operation == "domain":
                result = add_domain(checked_domain(args.target), domains, command, args.apply)
            else:
                email = parse_address(args.target)
                if email.rsplit("@", 1)[1] not in domains:
                    raise ValueError("Configura el dominio institucional primero.")
                dovecot_profile(command, args.dovecot_config)
                result = apply_mailbox(args, email, command)
        print(json.dumps({"state": result, "operation": args.operation}))
    except (ValueError, RuntimeError, OSError, KeyError, subprocess.SubprocessError) as error:
        error_safe = str(error) if isinstance(error, (ValueError, RuntimeError)) else "No se pudo completar la operación."
        print(error_safe)
        return 1
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
