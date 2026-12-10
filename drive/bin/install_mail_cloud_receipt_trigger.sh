#!/usr/bin/env bash
set -euo pipefail

if [[ "$EUID" != 0 ]]; then
  echo "Usa sudo para instalar el disparador de recepción." >&2
  exit 2
fi

run_user="" owner="" account="" mailbox=""
for arg in "$@"; do
  case "$arg" in
    --run-user=*) run_user="${arg#*=}" ;;
    --owner=*) owner="${arg#*=}" ;;
    --account=*) account="${arg#*=}" ;;
    --maildir-new=*) mailbox="${arg#*=}" ;;
    *) echo "Opción no reconocida." >&2; exit 2 ;;
  esac
done

if [[ ! "$run_user" =~ ^[a-zA-Z_][a-zA-Z0-9_-]*$ ]] || ! uid="$(id -u "$run_user")" || [[ "$uid" == 0 ]] ||
   [[ ! "$owner" =~ ^[1-9][0-9]{0,9}$ || ! "$account" =~ ^[1-9][0-9]{0,18}$ ]]; then
  echo "Indica el usuario real de PHP-FPM y los IDs de propietario y cuenta." >&2
  exit 2
fi
if [[ "$owner" -gt 2147483647 || ( "${#account}" == 19 && "$account" > 9223372036854775807 ) ]]; then
  echo "Los IDs están fuera de rango." >&2
  exit 2
fi

mailbox="$(realpath -e -- "$mailbox")"
app_root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)"
php_bin="$(command -v php)"
if [[ ! -d "$mailbox" || "$mailbox" != */Maildir/new ]]; then
  echo "Indica la carpeta new del Maildir institucional existente." >&2
  exit 2
fi
for path in "$mailbox" "$app_root" "$php_bin"; do
  if [[ ! "$path" =~ ^/[a-zA-Z0-9/@_.+-]+$ ]]; then
    echo "La ruta no se puede usar en systemd." >&2
    exit 2
  fi
done

unit="arcadecloud-mail-receipt-$owner-$account"
if systemctl is-active --quiet "$unit.path"; then
  echo "El disparador ya está activo. Detenlo antes de reinstalarlo." >&2
  exit 2
fi
stage="$(mktemp -d)"
trap 'rm -rf -- "$stage"' EXIT
cat > "$stage/$unit.service" <<EOF
[Unit]
Description=Archive newly delivered Esforzados Mail Cloud messages
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
User=$run_user
WorkingDirectory=$app_root
EnvironmentFile=-/etc/arcadecloud-drive/drive.env
ExecStart=$php_bin $app_root/drive/bin/mail_cloud_archive_worker.php --received=$owner:$account
TimeoutStartSec=240
PrivateTmp=true
NoNewPrivileges=true
UMask=0077
EOF
cat > "$stage/$unit.path" <<EOF
[Unit]
Description=Watch the institutional Maildir delivery directory

[Path]
PathChanged=$mailbox
Unit=$unit.service

[Install]
WantedBy=multi-user.target
EOF
systemd-analyze verify "$stage/$unit.service" "$stage/$unit.path"
install -m 0644 "$stage/$unit.service" "$stage/$unit.path" /etc/systemd/system/
systemctl daemon-reload
echo "Unidades preparadas. El operador puede activar $unit.path después de verificar su correspondencia con el buzón."
