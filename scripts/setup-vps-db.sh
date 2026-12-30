#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# HRS VPS Database Setup & Production Migration Script
# Creates a MySQL/MariaDB database + user, optionally imports a cPanel SQL dump
# (.sql or .sql.gz), and updates Laravel's .env file safely.
#
# Usage:
#   chmod +x scripts/setup-vps-db.sh
#   sudo ./scripts/setup-vps-db.sh
# ==============================================================================

if [[ "${EUID}" -ne 0 ]]; then
  echo "Please run as root or with sudo: sudo $0"
  exit 1
fi

if ! command -v mysql >/dev/null 2>&1; then
  echo "Error: mysql client/server is not installed."
  echo "Install with: sudo apt update && sudo apt install -y mysql-server"
  exit 1
fi

echo "=== HRS VPS Database Setup ==="
echo

read -r -p "Database name [hrs_production]: " DB_NAME
DB_NAME="${DB_NAME:-hrs_production}"

read -r -p "Database user [hrs_user]: " DB_USER
DB_USER="${DB_USER:-hrs_user}"

read -r -s -p "Database password (leave blank to auto-generate): " DB_PASS
echo
if [[ -z "${DB_PASS}" ]]; then
  DB_PASS="$(openssl rand -base64 24 | tr -dc 'A-Za-z0-9' | head -c 24)"
  echo "Generated strong password: ${DB_PASS}"
fi

read -r -p "Path to production SQL dump (.sql or .sql.gz, optional): " DUMP_PATH
read -r -p "Path to Laravel .env file [/var/www/hrs/.env]: " ENV_PATH
ENV_PATH="${ENV_PATH:-/var/www/hrs/.env}"

# Create database & dedicated user
echo
echo "Creating database '${DB_NAME}' and user '${DB_USER}'..."
mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';

CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';

GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
echo "Database and user created successfully."

# Optionally import production SQL dump
if [[ -n "${DUMP_PATH}" ]]; then
  if [[ ! -f "${DUMP_PATH}" ]]; then
    echo "Warning: Dump file not found at '${DUMP_PATH}'. Skipping import."
  else
    echo "Importing '${DUMP_PATH}' into '${DB_NAME}' (this may take a moment)..."
    if [[ "${DUMP_PATH}" == *.gz ]]; then
      gzip -dc "${DUMP_PATH}" | mysql -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}"
    else
      mysql -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" < "${DUMP_PATH}"
    fi
    TABLE_COUNT="$(mysql -N -s -u "${DB_USER}" -p"${DB_PASS}" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${DB_NAME}';")"
    echo "Import complete! Total tables in '${DB_NAME}': ${TABLE_COUNT}"
  fi
fi

# Helper to update or append a key in .env
set_env_var() {
  local key="$1"
  local value="$2"
  local file="$3"
  local escaped_value="${value//&/\\&}"
  if grep -qE "^#?\s*${key}=" "${file}"; then
    sed -i -E "s|^#?\s*${key}=.*|${key}=${escaped_value}|" "${file}"
  else
    echo "${key}=${value}" >> "${file}"
  fi
}

# Optionally update Laravel .env
if [[ -f "${ENV_PATH}" ]]; then
  read -r -p "Update '${ENV_PATH}' with these DB credentials? [Y/n]: " UPDATE_ENV
  UPDATE_ENV="${UPDATE_ENV:-Y}"
  if [[ "${UPDATE_ENV}" =~ ^[Yy]$ ]]; then
    BACKUP_PATH="${ENV_PATH}.bak.$(date +%Y%m%d%H%M%S)"
    cp "${ENV_PATH}" "${BACKUP_PATH}"
    set_env_var "DB_CONNECTION" "mysql" "${ENV_PATH}"
    set_env_var "DB_HOST" "127.0.0.1" "${ENV_PATH}"
    set_env_var "DB_PORT" "3306" "${ENV_PATH}"
    set_env_var "DB_DATABASE" "${DB_NAME}" "${ENV_PATH}"
    set_env_var "DB_USERNAME" "${DB_USER}" "${ENV_PATH}"
    set_env_var "DB_PASSWORD" "\"${DB_PASS}\"" "${ENV_PATH}"
    echo "Updated '${ENV_PATH}' (backup saved to '${BACKUP_PATH}')."
  fi
else
  echo "Note: '${ENV_PATH}' not found yet. Set these values once you copy your .env:"
  echo "  DB_CONNECTION=mysql"
  echo "  DB_HOST=127.0.0.1"
  echo "  DB_PORT=3306"
  echo "  DB_DATABASE=${DB_NAME}"
  echo "  DB_USERNAME=${DB_USER}"
  echo "  DB_PASSWORD=\"${DB_PASS}\""
fi

echo
echo "=== Done ==="
echo "Next steps inside your Laravel directory (e.g. /var/www/hrs):"
echo "  1. php artisan config:clear"
echo "  2. php artisan db:show"
echo "  3. php artisan config:cache"
echo
echo "Tip: Save these credentials securely in your password manager."
