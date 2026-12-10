#!/usr/bin/env bash
set -euo pipefail

if [[ "$EUID" != 0 || "$#" != 1 || "$1" != --run-user=* ]]; then
  echo "Uso: sudo bash drive/bin/install_mail_cloud_archive_timer.sh --run-user=USUARIO_PHP_FPM" >&2
  exit 2
fi
run_user="${1#--run-user=}"
if [[ ! "$run_user" =~ ^[a-zA-Z_][a-zA-Z0-9_-]*$ ]] || ! uid="$(id -u "$run_user")" || [[ "$uid" == 0 ]]; then
  echo "Se requiere el usuario real de PHP-FPM, sin privilegios de root." >&2
  exit 2
fi

app_root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)"
php_bin="$(command -v php)"
for path in "$app_root" "$php_bin"; do
  if [[ ! "$path" =~ ^/[a-zA-Z0-9/_.-]+$ ]]; then
    echo "La ruta de PHP o del checkout no se puede usar en systemd." >&2
    exit 2
  fi
done

service=arcadecloud-mail-archive.service
timer=arcadecloud-mail-archive.timer
if systemctl is-active --quiet "$timer"; then
  echo "El temporizador ya está activo. Detenlo antes de reinstalarlo." >&2
  exit 2
fi
stage="$(mktemp -d)"
trap 'rm -rf -- "$stage"' EXIT
cat > "$stage/$service" <<EOF
[Unit]
Description=ArcadeCloud Mail Cloud scheduled EML archive
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
User=$run_user
WorkingDirectory=$app_root
EnvironmentFile=-/etc/arcadecloud-drive/drive.env
ExecStart=$php_bin $app_root/drive/bin/mail_cloud_archive_worker.php --run
TimeoutStartSec=240
Nice=10
PrivateTmp=true
NoNewPrivileges=true
UMask=0077
EOF
cat > "$stage/$timer" <<EOF
[Unit]
Description=ArcadeCloud Mail Cloud archive timer

[Timer]
OnActiveSec=1min
OnUnitInactiveSec=1min

[Install]
WantedBy=timers.target
EOF
systemd-analyze verify "$stage/$service" "$stage/$timer"
install -m 0644 "$stage/$service" "$stage/$timer" /etc/systemd/system/
systemctl daemon-reload
echo "Unidades instaladas. El temporizador queda apagado hasta su activación por el operador."
