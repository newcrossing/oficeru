#!/usr/bin/env bash
#
# Назначение прав на каталоги и файлы Laravel-проекта (Ubuntu/Debian).
#
# Примеры запуска:
#   sudo ./set-permissions.sh
#   sudo ./set-permissions.sh --user www-data --group www-data
#   sudo ./set-permissions.sh --path /var/www/oficeru
#
set -euo pipefail

WEB_USER="www-data"
WEB_GROUP="www-data"
APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

usage() {
    cat <<EOF
Использование: sudo $(basename "$0") [опции]

Опции:
  -u, --user <name>    Владелец файлов (по умолчанию: www-data)
  -g, --group <name>   Группа файлов (по умолчанию: www-data)
  -p, --path <dir>     Каталог проекта (по умолчанию: каталог расположения скрипта)
  -h, --help           Показать эту справку
EOF
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        -u|--user)  WEB_USER="${2:?Не указан пользователь}"; shift 2 ;;
        -g|--group) WEB_GROUP="${2:?Не указана группа}"; shift 2 ;;
        -p|--path)  APP_DIR="${2:?Не указан путь}"; shift 2 ;;
        -h|--help)  usage; exit 0 ;;
        *) echo "Неизвестный параметр: $1" >&2; usage >&2; exit 1 ;;
    esac
done

if [[ $EUID -ne 0 ]]; then
    echo "Ошибка: скрипт нужно запускать с правами root (через sudo)." >&2
    exit 1
fi

if ! id -u "$WEB_USER" >/dev/null 2>&1; then
    echo "Ошибка: пользователь '$WEB_USER' не найден." >&2
    exit 1
fi

if ! getent group "$WEB_GROUP" >/dev/null 2>&1; then
    echo "Ошибка: группа '$WEB_GROUP' не найдена." >&2
    exit 1
fi

if [[ ! -d "$APP_DIR" || ! -f "$APP_DIR/artisan" ]]; then
    echo "Ошибка: '$APP_DIR' не является каталогом Laravel-проекта (не найден artisan)." >&2
    exit 1
fi

APP_DIR="$(cd "$APP_DIR" && pwd)"

echo "Проект:   $APP_DIR"
echo "Владелец: $WEB_USER:$WEB_GROUP"
echo

# 1. Каталоги, в которые приложение пишет во время работы.
#    Пути соответствуют коду проекта: загрузки (avatars, steps, sliders, docs/pdf,
#    userfiles), временные файлы mPDF, кэш/сессии/представления, логи, debugbar.
WRITABLE_DIRS=(
    "storage/app/public/avatars/50"
    "storage/app/public/avatars/160"
    "storage/app/public/avatars/300"
    "storage/app/public/docs/pdf"
    "storage/app/public/sliders/400"
    "storage/app/public/sliders/1000"
    "storage/app/public/steps"
    "storage/app/public/userfiles"
    "storage/framework/cache/data"
    "storage/framework/sessions"
    "storage/framework/testing"
    "storage/framework/views"
    "storage/logs"
    "storage/debugbar"
    "storage/tempdir"
    "bootstrap/cache"
    "public/images"
    "public/userfiles"
    "public/ckfinder/userfiles"
)

echo "==> Создание недостающих каталогов для записи..."
for rel in "${WRITABLE_DIRS[@]}"; do
    mkdir -p "$APP_DIR/$rel"
done

# 2. Владелец всего проекта — пользователь веб-сервера.
echo "==> Назначение владельца $WEB_USER:$WEB_GROUP..."
chown -R "$WEB_USER:$WEB_GROUP" "$APP_DIR"

# 3. Базовые права: каталоги 755, файлы 644.
echo "==> Установка прав: каталоги 755, файлы 644..."
find "$APP_DIR" -type d -exec chmod 755 {} +
find "$APP_DIR" -type f -exec chmod 644 {} +

# 4. Каталоги и файлы, доступные для записи приложению:
#    каталоги 775, файлы 664.
WRITABLE_ROOTS=(
    "storage"
    "bootstrap/cache"
    "public/images"
    "public/userfiles"
    "public/ckfinder/userfiles"
)

echo "==> Установка прав на запись: каталоги 775, файлы 664..."
for rel in "${WRITABLE_ROOTS[@]}"; do
    [[ -d "$APP_DIR/$rel" ]] || continue
    find "$APP_DIR/$rel" -type d -exec chmod 775 {} +
    find "$APP_DIR/$rel" -type f -exec chmod 664 {} +
done

# 5. Приватные и исполняемые файлы.
[[ -f "$APP_DIR/.env" ]] && chmod 640 "$APP_DIR/.env"
[[ -f "$APP_DIR/artisan" ]] && chmod 755 "$APP_DIR/artisan"

# 6. Симлинк public/storage -> storage/app/public.
if [[ ! -e "$APP_DIR/public/storage" ]]; then
    echo "==> Симлинк public/storage не найден. Создайте его командой: php artisan storage:link"
fi

echo
echo "Готово. Права успешно назначены."
