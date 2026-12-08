#!/usr/bin/env bash
# Read-only planner. Never install or start a unit.
set -euo pipefail
die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }
[[ $# -eq 3 ]] || die "Uso: bash $0 USUARIO TEMPORAL ADMISION"
run_user=$1
temp=$2
admission=$3
[[ "$run_user" =~ ^[a-zA-Z_][a-zA-Z0-9_-]*$ ]] || die "Usuario inválido"
uid=$(id -u "$run_user") || die "Usuario inexistente"
[[ "$uid" != 0 ]] || die "No se admite root"
group=$(id -gn "$run_user")
[[ "$group" =~ ^[a-zA-Z_][a-zA-Z0-9_-]*$ ]] || die "Grupo inválido"
for dir in "$temp" "$admission"; do
  [[ "$dir" =~ ^/var/lib/[a-zA-Z0-9_/-]+$ ]] || die "Ruta privada bajo /var/lib requerida"
  [[ -d "$dir" && "$(realpath -e -- "$dir")" == "$dir" ]] || die "Directorio ausente o no canónico"
  [[ "$(stat -c %u -- "$dir")" == "$uid" && "$(stat -c %a -- "$dir")" == 700 ]] || die "Se requiere propietario correcto y modo 0700"
done
[[ "$temp" != "$admission" ]] || die "Directorios separados requeridos"
[[ "$(stat -c %d -- "$temp")" == "$(stat -c %d -- "$admission")" ]] || die "Directorios en dispositivos distintos"
app_root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)
[[ "$app_root" =~ ^/[a-zA-Z0-9_/-]+$ ]] || die "Ruta de aplicación no admitida"
[[ -x /usr/bin/php ]] || die "PHP CLI no disponible"
units=(arcadecloud-federation-sync arcadecloud-drive-node-sync arcadecloud-upload-reconcile)
scripts=(federation_sync.php sync_node_worker.php upload_task_reconcile.php)
# Validate every unit before emitting any plan. Existing ExecStart arguments
# must be reviewed manually; do not discard custom arguments automatically.
for i in "${!units[@]}"; do
  [[ -f "$app_root/drive/bin/${scripts[i]}" ]] || die "Worker ausente"
  [[ "$(systemctl show "${units[i]}.service" -p LoadState --value)" == loaded ]] || die "Unidad no cargada: ${units[i]}"
  state=$(systemctl show "${units[i]}.service" -p ActiveState --value)
  [[ "$state" == inactive || "$state" == failed ]] || die "Unidad no inactiva: ${units[i]}"
done
for i in "${!units[@]}"; do
  printf '\n# PROPUESTA: /etc/systemd/system/%s.service.d/90-runtime-coordination.conf\n' "${units[i]}"
  printf '# Revisar ExecStart y credenciales existentes antes de aplicar.\n'
  printf '[Service]\nUser=%s\nGroup=%s\nPrivateTmp=true\n' "$run_user" "$group"
  printf 'Environment="TMPDIR=%s"\nEnvironment="ARCADECLOUD_DISK_ADMISSION_LOCK_DIR=%s"\n' "$temp" "$admission"
  printf 'ExecStart=\nExecStart=/usr/bin/php -d sys_temp_dir=%s %s/drive/bin/%s\n' "$temp" "$app_root" "${scripts[i]}"
done
printf '\n# Solo propuesta: no se ha modificado ninguna unidad.\n'
