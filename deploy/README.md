# Деплой на dance-school-admin.mlnkv.dev

GitHub Actions прогоняет тесты, собирает Docker-образ, публикует его в ghcr.io и по SSH обновляет контейнер на сервере. Деплой идёт после каждого пуша в `main`.

```
браузер → Cloudflare → Caddy на сервере (443, Let's Encrypt) → контейнер (127.0.0.1:8090)
```

Инструкция рассчитана на Debian 13 с архитектурой x86-64 (`uname -m` выводит `x86_64`) и Caddy, установленный в системе, а не в контейнере.

## 1. Сервер

Нужен плагин Docker Compose 2.24 или новее. Проверить: `docker compose version`.

Пользователь для деплоя и папка приложения:

```shell
sudo useradd --create-home --shell /bin/bash deploy
sudo usermod -aG docker deploy
sudo install -d -o deploy -g deploy /opt/dance-school-admin
```

Приложение займёт на сервере порт 8090. Проверьте, что он свободен (команда ничего не выведет):

```shell
sudo ss -ltnH 'sport = :8090'
```

Если занят, выберите другой: запишите его в `/opt/dance-school-admin/.env` строкой `APP_PORT=8095` и укажите тот же порт в блоке для Caddy. При деплое эта строка сохраняется.

Группа `docker` фактически даёт права root, поэтому ключ этого пользователя используйте только для деплоя.

Чтобы включить вебхук, создайте `/opt/dance-school-admin/app.env`. Без этого файла приложение работает с настройками из `.env` репозитория, вебхук выключен.

```
WEBHOOK_URL=https://...
```

## 2. Ключ для деплоя

На своём компьютере:

```shell
ssh-keygen -t ed25519 -N "" -C github-deploy -f dance-school-deploy
```

Содержимое `dance-school-deploy.pub` добавьте на сервере в `/home/deploy/.ssh/authorized_keys`:

```shell
sudo install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
echo 'СОДЕРЖИМОЕ_PUB_ФАЙЛА' | sudo tee -a /home/deploy/.ssh/authorized_keys
sudo chown deploy:deploy /home/deploy/.ssh/authorized_keys
sudo chmod 600 /home/deploy/.ssh/authorized_keys
```

## 3. DNS в Cloudflare

Для `dance-school-admin` нужна запись A с IP сервера и включённым прокси (Proxied). Если работает запись `*`, указывающая на этот же сервер, отдельная не нужна.

## 4. Caddy и сертификат

Добавьте блоки из файла [Caddyfile](Caddyfile) в `/etc/caddy/Caddyfile` на сервере, затем:

```shell
sudo caddy validate --config /etc/caddy/Caddyfile
sudo systemctl reload caddy
sudo journalctl -u caddy -f
```

Сертификат Let's Encrypt Caddy получит и будет продлевать сам. В журнале должно появиться `certificate obtained successfully`. На сервере должны быть открыты порты 80 и 443. Второй блок перенаправляет HTTP на HTTPS.

Проверка Let's Encrypt проходит по HTTP через прокси Cloudflare. Если в журнале ошибка 525, значит, Cloudflare перенаправляет проверку на HTTPS, где сертификата ещё нет. Переключите запись DNS в режим DNS only, дождитесь сертификата и верните Proxied.

В Cloudflare подходит режим SSL/TLS «Full (strict)». Он действует на весь домен, поэтому включайте его, только если сертификаты есть и у остальных сайтов. Режим «Flexible» не подойдёт: будет бесконечное перенаправление.

До первого деплоя сайт отвечает ошибкой 502, это нормально.

## 5. Секреты в GitHub

Settings → Secrets and variables → Actions → Secrets:

| Секрет | Значение |
|---|---|
| `DEPLOY_HOST` | IP сервера. Домен не подойдёт: Cloudflare не пропускает SSH |
| `DEPLOY_USER` | `deploy` |
| `DEPLOY_SSH_KEY` | содержимое файла `dance-school-deploy` целиком |
| `DEPLOY_KNOWN_HOSTS` | вывод `ssh-keyscan IP_СЕРВЕРА` (для другого порта: `ssh-keyscan -p ПОРТ IP_СЕРВЕРА`) |
| `DEPLOY_PORT` | порт SSH, только если он не 22 |

Последним шагом на вкладке Variables добавьте `DEPLOY_ENABLED` со значением `true`. Без неё выполняются только тесты и сборка.

## 6. Первый деплой

Actions → «Тесты и деплой» → Run workflow, ветка `main`.

## Данные и откат

База SQLite и `APP_SECRET` лежат в томе `dance-school-admin_data` и переживают повторный деплой. Удаляет их только `docker compose down -v`. После деплоя пользователям нужно войти заново.

Если новая версия не запустилась, `deploy.sh` возвращает предыдущий образ, а запуск в Actions завершается ошибкой. Миграции базы при этом назад не откатываются.
