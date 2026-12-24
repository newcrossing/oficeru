#!/usr/bin/env bash
#
# Назначение прав на каталоги и файлы Laravel-проекта (Ubuntu / ISPmanager).
#
# Схема прав:
#   - владелец файлов — пользователь сайта (в ISPmanager это логин из пути
#     /var/www/<логин>/data/www/<домен>, FTP/SSH/панель/PHP-FPM работают под ним);
#   - службы (nginx/apache и, при необходимости, пул PHP-FPM) получают доступ
#     через POSIX ACL (setfacl):
#       чтение всего проекта (кроме .git) и запись в storage/bootstrap/cache/загрузки;
#   - обычные каталоги/файлы: 750 / 640 (без доступа для остальных);
#   - каталоги/файлы для записи: 770 / 660;
#   - .env: 600 (владелец + ACL на чтение для служб).
#
# Примеры запуска:
#   sudo ./set-permissions.sh
#   sudo ./set-permissions.sh --user u12345
#   sudo ./set-permissions.sh --user u12345 --service-user www-data
#   sudo ./set-permissions.sh --path /var/www/u12345/data/www/oficeru.ru
#
set -euo pipefail

OWNER_USER=""
OWNER_GROUP=""
SERVICE_USERS=("www-data")
SERVICE_USERS_SET=0
APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

usage() {
    cat <<EOF
Использование: sudo $(basename "$0") [опции]

Опции:
  -u, --user <name>          Владелец файлов — пользователь сайта.
                             По умолчанию определяется по пути /var/www/<логин>/...
  -g, --group <name>         Группа файлов (по умолчанию — основная группа владельца)
  -s, --service-user <name>  Пользователь службы (nginx/apache/php-fpm), которому нужен
                             доступ через ACL. Можно указать несколько через запятую
                             или повторить опцию (по умолчанию: www-data)
  -p, --path <dir>           Каталог проекта (по умолчанию — каталог скрипта)
  -h, --help                 Показать эту справку
EOF
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        -u|--user)  OWNER_USER="${2:?Не указан пользователь}"; shift 2 ;;
        -g|--group) OWNER_GROUP="${2:?Не указана группа}"; shift 2 ;;
        -p|--path)  APP_DIR="${2:?Не указан путь}"; shift 2 ;;
        -s|--service-user)
            IFS=',' read -r -a new_services <<< "${2:?Не указан пользователь службы}"
            if [[ $SERVICE_USERS_SET -eq 0 ]]; then
                SERVICE_USERS=()
                SERVICE_USERS_SET=1
            fi
            SERVICE_USERS+=("${new_services[@]}")
            shift 2
            ;;
        -h|--help)  usage; exit 0 ;;
        *) echo "Неизвестный параметр: $1" >&2; usage >&2; exit 1 ;;
    esac
done

if [[ $EUID -ne 0 ]]; then
    echo "Ошибка: скрипт нужно запускать с правами root (через sudo)." >&2
    exit 1
fi

if [[ ! -d "$APP_DIR" || ! -f "$APP_DIR/artisan" ]]; then
    echo "Ошибка: '$APP_DIR' не является каталогом Laravel-проекта (не найден artisan)." >&2
    exit 1
fi

APP_DIR="$(cd "$APP_DIR" && pwd)"

# Владелец по умолчанию: логин ISPmanager из пути /var/www/<логин>/data/www/<домен>
if [[ -z "$OWNER_USER" ]]; then
    if [[ "$APP_DIR" =~ ^/var/www/([^/]+)/ ]] && id -u "${BASH_REMATCH[1]}" >/dev/null 2>&1; then
        OWNER_USER="${BASH_REMATCH[1]}"
    else
        current_owner="$(stat -c '%U' "$APP_DIR")"
        if [[ "$current_owner" != "root" && "$current_owner" != "www-data" && "$current_owner" != "UNKNOWN" ]] \
            && id -u "$current_owner" >/dev/null 2>&1; then
            OWNER_USER="$current_owner"
        else
            OWNER_USER="www-data"
        fi
    fi
fi

if ! id -u "$OWNER_USER" >/dev/null 2>&1; then
    echo "Ошибка: пользователь-владелец '$OWNER_USER' не найден." >&2
    exit 1
fi

if [[ -z "$OWNER_GROUP" ]]; then
    OWNER_GROUP="$(id -gn "$OWNER_USER")"
fi

if ! getent group "$OWNER_GROUP" >/dev/null 2>&1; then
    echo "Ошибка: группа '$OWNER_GROUP' не найдена." >&2
    exit 1
fi

# Службы, которым нужен доступ помимо владельца (совпадение с владельцем пропускаем).
EFFECTIVE_SERVICES=()
for svc in "${SERVICE_USERS[@]}"; do
    [[ -z "$svc" ]] && continue
    if ! id -u "$svc" >/dev/null 2>&1; then
        echo "Ошибка: пользователь службы '$svc' не найден." >&2
        exit 1
    fi
    [[ "$svc" == "$OWNER_USER" ]] && continue
    duplicate=0
    for existing in "${EFFECTIVE_SERVICES[@]}"; do
        [[ "$existing" == "$svc" ]] && duplicate=1
    done
    [[ $duplicate -eq 0 ]] && EFFECTIVE_SERVICES+=("$svc")
done

if (( ${#EFFECTIVE_SERVICES[@]} > 0 )) && ! command -v setfacl >/dev/null 2>&1; then
    echo "Ошибка: для выдачи прав службам (${EFFECTIVE_SERVICES[*]}) нужен setfacl (пакет acl)." >&2
    echo "Установите: sudo apt-get install -y acl" >&2
    exit 1
fi

echo "Проект:   $APP_DIR"
echo "Владелец: $OWNER_USER:$OWNER_GROUP"
if (( ${#EFFECTIVE_SERVICES[@]} > 0 )); then
    echo "Службы:   ${EFFECTIVE_SERVICES[*]} (доступ через ACL)"
else
    echo "Службы:   не требуются (владелец совпадает с пользователем службы)"
fi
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

# 2. Владелец всего проекта — пользователь сайта (НЕ www-data в ISPmanager).
echo "==> Назначение владельца $OWNER_USER:$OWNER_GROUP..."
chown -R "$OWNER_USER:$OWNER_GROUP" "$APP_DIR"

# 3. Базовые права: каталоги 750, файлы 640 (остальные пользователи доступа не имеют).
echo "==> Установка прав: каталоги 750, файлы 640..."
find "$APP_DIR" -type d -exec chmod 750 {} +
find "$APP_DIR" -type f -exec chmod 640 {} +

# 4. Каталоги и файлы, доступные для записи приложению: каталоги 770, файлы 660.
WRITABLE_ROOTS=(
    "storage"
    "bootstrap/cache"
    "public/images"
    "public/userfiles"
    "public/ckfinder/userfiles"
)

echo "==> Установка прав на запись: каталоги 770, файлы 660..."
for rel in "${WRITABLE_ROOTS[@]}"; do
    [[ -d "$APP_DIR/$rel" ]] || continue
    find "$APP_DIR/$rel" -type d -exec chmod 770 {} +
    find "$APP_DIR/$rel" -type f -exec chmod 660 {} +
done

# 5. Приватные и исполняемые файлы.
[[ -f "$APP_DIR/.env" ]] && chmod 600 "$APP_DIR/.env"
[[ -f "$APP_DIR/artisan" ]] && chmod 750 "$APP_DIR/artisan"

# 6. Права службам (nginx/apache/php-fpm) через POSIX ACL.
#    В ISPmanager PHP-FPM может работать как от пользователя сайта, так и от www-data,
#    поэтому службам выдаём чтение всего проекта и запись в каталоги для записи.
if (( ${#EFFECTIVE_SERVICES[@]} > 0 )); then
    echo "==> Выдача прав службам через ACL (${EFFECTIVE_SERVICES[*]})..."

    ACL_WRITE_ARGS=()
    ACL_DEFAULT_ARGS=(-m "d:u:${OWNER_USER}:rwX")
    for svc in "${EFFECTIVE_SERVICES[@]}"; do
        ACL_WRITE_ARGS+=(-m "u:${svc}:rwX")
        ACL_DEFAULT_ARGS+=(-m "d:u:${svc}:rwX")
    done

    # Чтение всего проекта (кроме .git) для каждой службы.
    for svc in "${EFFECTIVE_SERVICES[@]}"; do
        find "$APP_DIR" -path "$APP_DIR/.git" -prune -o ! -type l \
            -exec setfacl -m "u:${svc}:rX" {} +
    done

    # Запись в каталоги, используемые приложением, + наследование ACL новыми файлами.
    for rel in "${WRITABLE_ROOTS[@]}"; do
        [[ -d "$APP_DIR/$rel" ]] || continue
        find "$APP_DIR/$rel" ! -type l -exec setfacl "${ACL_WRITE_ARGS[@]}" {} +
        find "$APP_DIR/$rel" -type d -exec setfacl "${ACL_DEFAULT_ARGS[@]}" {} +
    done

    # Обход родительских каталогов (/var/www/<логин>, /var/www/<логин>/data/www и т.д.):
    # службе достаточно права x (traverse), без чтения содержимого.
    if command -v runuser >/dev/null 2>&1; then
        ancestors=()
        parent_dir="$(dirname "$APP_DIR")"
        while [[ "$parent_dir" != "/" && -n "$parent_dir" ]]; do
            ancestors+=("$parent_dir")
            parent_dir="$(dirname "$parent_dir")"
        done
        for svc in "${EFFECTIVE_SERVICES[@]}"; do
            for ancestor in "${ancestors[@]}"; do
                if ! runuser -u "$svc" -- test -x "$ancestor" 2>/dev/null; then
                    echo "==> Выдача $svc права обхода каталога $ancestor..."
                    setfacl -m "u:${svc}:x" "$ancestor" 2>/dev/null \
                        || echo "ВНИМАНИЕ: не удалось выдать $svc право x на $ancestor" >&2
                fi
            done
        done
    fi
fi

# 7. Симлинк public/storage -> storage/app/public.
if [[ -L "$APP_DIR/public/storage" ]]; then
    :
elif [[ -e "$APP_DIR/public/storage" ]]; then
    echo "ВНИМАНИЕ: public/storage существует, но не является симлинком." >&2
    echo "           Ожидается ссылка на storage/app/public (php artisan storage:link)." >&2
else
    echo "==> Симлинк public/storage не найден. Создайте от пользователя сайта:"
    echo "    sudo -u $OWNER_USER php artisan storage:link"
fi

# 8. Проверка фактического доступа от имени владельца и служб.
VERIFY_FAILED=0
CHECK_USERS=("$OWNER_USER")
for svc in "${EFFECTIVE_SERVICES[@]}"; do
    [[ " ${CHECK_USERS[*]} " == *" $svc "* ]] || CHECK_USERS+=("$svc")
done

check_access() {
    local user="$1" flag="$2" rel="$3" what="$4"
    if command -v runuser >/dev/null 2>&1 \
        && ! runuser -u "$user" -- test "$flag" "$APP_DIR/$rel" 2>/dev/null; then
        echo "ВНИМАНИЕ: $user не может $what: $rel" >&2
        VERIFY_FAILED=1
    fi
}

if command -v runuser >/dev/null 2>&1; then
    for user in "${CHECK_USERS[@]}"; do
        check_access "$user" -r ".env" "прочитать"
        check_access "$user" -r "public/index.php" "прочитать"
        check_access "$user" -w "storage" "писать в"
        check_access "$user" -w "storage/app/public" "писать в"
        check_access "$user" -w "storage/framework/views" "писать в"
        check_access "$user" -w "bootstrap/cache" "писать в"
        check_access "$user" -w "public/images" "писать в"
        check_access "$user" -w "public/userfiles" "писать в"
    done
    if [[ $VERIFY_FAILED -eq 0 ]]; then
        echo "==> Проверка доступа: OK (${CHECK_USERS[*]})"
    fi
fi

echo
echo "Готово. Права назначены: владелец $OWNER_USER:$OWNER_GROUP."
if (( ${#EFFECTIVE_SERVICES[@]} > 0 )); then
    echo "Доступ служб выдан через ACL: ${EFFECTIVE_SERVICES[*]}."
fi
echo "Если PHP-FPM работает от другого пользователя, укажите его через --service-user."
echo "Посмотреть пользователя пула PHP-FPM: ps -eo user,args | grep 'php-fpm'"
