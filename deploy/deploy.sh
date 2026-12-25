#!/bin/sh
# Запускается на сервере из GitHub Actions: deploy.sh <образ> <пользователь ghcr.io>
# Временный токен ghcr.io приходит через stdin и на сервере не сохраняется.
set -eu

image="$1"
registry_user="$2"
cd "$(dirname "$0")"

set_image() {
    touch .env
    { grep -v '^IMAGE=' .env || true; echo "IMAGE=$1"; } > .env.new
    mv .env.new .env
}

login_dir="$(mktemp -d)"
trap 'rm -rf "$login_dir"' EXIT
docker --config "$login_dir" login ghcr.io -u "$registry_user" --password-stdin
docker --config "$login_dir" pull --quiet "$image"

previous="$(sed -n 's/^IMAGE=//p' .env 2>/dev/null || true)"
set_image "$image"

if ! docker compose up -d --wait --wait-timeout 120; then
    docker compose logs --tail 50 app || true
    if [ -n "$previous" ] && [ "$previous" != "$image" ]; then
        echo "Новая версия не запустилась, возвращаю $previous" >&2
        set_image "$previous"
        docker compose up -d --wait --wait-timeout 120
    fi
    exit 1
fi

# Старые образы этого приложения. Текущий и предыдущий остаются для отката
docker image ls --format '{{.Repository}}:{{.Tag}}' "${image%:*}" \
    | grep -vxF -e "$image" -e "${previous:-$image}" \
    | xargs -r docker image rm || true
