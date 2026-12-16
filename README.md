# Palitra

Palitra — проект для онлайн-бронирования студии звукозаписи.
Через REST API можно зарегистрировать клиента, войти, получить профиль
и завершить сессию. [Пример с curl](#пример-работы-с-api) показывает весь цикл.

## Технологический стек

- Backend — PHP 8.5, Laravel 13, Laravel Sanctum, PHPUnit.
- База данных, кеш и сессии — MySQL 9.7 и Redis 8.12.
- Сборка ресурсов — Node.js 26, Vite 8, Tailwind CSS 4.
- Окружение — Docker Compose и Nginx. Для разработки также доступен RabbitMQ 4.4.

## Архитектура

Palitra — модульный монолит. Код домена пользователей находится в
`app/Domain/User`. API использует сессионные cookies и CSRF-защиту Sanctum.

Целевой интерфейс — SPA на Vue 3 с HTML-оболочкой Blade на одном origin с API.
Корневой маршрут `/` пока открывает стандартную страницу Laravel.

## Требования

- Docker Engine
- Docker Compose v2
- Git с поддержкой SHA-256

Локальная установка PHP, Composer, Node.js и MySQL
не требуется.

## Развёртывание окружения

### 1. Настройка переменных окружения

```bash
cp .env.example .env
```

Указать необходимые параметры подключения к сервисам
и идентификаторы пользователя хоста:

```bash
id -u
id -g
```

В `.env`:

```dotenv
DEV_UID=1000
DEV_GID=1000
APP_URL=http://palitra.test
```

UID и GID должны соответствовать пользователю хоста.

### 2. Подготовка каталогов

```bash
mkdir -p docker/dev/php/profiles
```

### 3. Сборка и запуск контейнеров

```bash
docker compose config --quiet
docker compose pull --ignore-buildable
docker compose build --pull
docker compose up -d
```

Проверка состояния:

```bash
docker compose ps
```

### 4. Инициализация прав Node.js volume

При первом создании volume с зависимостями:

```bash
docker compose exec --user root node \
    chown -R "$(id -u):$(id -g)" \
    /var/www/palitra/node_modules
```

PHP-FPM и Node.js работают с UID/GID пользователя
хоста для предотвращения конфликтов прав доступа.

### 5. Установка backend-зависимостей

```bash
docker compose exec php-fpm composer install
```

При первичной установке, если APP_KEY отсутствует:

```bash
docker compose exec php-fpm php artisan key:generate
```

Выполнение миграций:

```bash
docker compose exec php-fpm php artisan migrate
```

### 6. Установка frontend-зависимостей

```bash
docker compose exec node npm ci
docker compose exec node npm run build
```

### 7. Настройка локального домена

Добавить в `/etc/hosts`:

```text
127.0.0.1 palitra.test
```

Открыть панель Nginx Proxy Manager:

http://127.0.0.1:81

Создать Proxy Host:

| Parameter | Value |
|---|---|
| Domain Names | palitra.test |
| Scheme | http |
| Forward Hostname | nginx |
| Forward Port | 80 |
| Websockets Support | Enabled |

После настройки приложение доступно по адресу:

http://palitra.test

## Пример работы с API

После миграций выполните блок в Bash на хосте. Нужны curl 7.55+, awk и OpenSSL.
Параметр `--connect-to` направляет запросы в локальный Nginx на порт `8000`
и сохраняет домен `palitra.test` для Sanctum. Настройку прокси из шага 7 можно пропустить.

Каждый запуск создаёт в локальной БД клиента со случайным адресом и паролем.
Скрипт сохраняет cookies между запросами, перед каждым POST читает актуальный
`XSRF-TOKEN`, декодирует его и передаёт в заголовке `X-XSRF-TOKEN`.
Временный файл с cookies удаляется при выходе из блока.

```bash
(
    set +x
    set -eu
    origin=http://palitra.test
    cookies=$(mktemp)
    trap 'rm -f -- "$cookies"' EXIT
    email="demo-$(openssl rand -hex 8)@example.com"
    password=$(openssl rand -hex 16)'Aa1!'
    credentials="email=$email&password=$password"

    palitra_request() {
        curl -q -sS --noproxy palitra.test --connect-to palitra.test:80:127.0.0.1:8000 \
            -b "$cookies" -c "$cookies" -H 'Accept: application/json' -H "Origin: $origin" \
            -w '\nHTTP %{http_code}\n' "$@"
    }

    palitra_post() {
        local token
        token=$(awk '$6 == "XSRF-TOKEN" {print $7}' "$cookies")
        : "${token:?Не получена cookie XSRF-TOKEN}"
        printf '%s' "$2" | palitra_request "$origin/api/v1/$1" --data-binary @- \
            -H @<(printf 'X-XSRF-TOKEN: %b\n' "${token//%/\\x}")
    }

    palitra_request "$origin/sanctum/csrf-cookie"                              # 204
    palitra_post user "name=Demo&$credentials&password_confirmation=$password" # 201
    palitra_post login "$credentials"                                          # 200
    palitra_request "$origin/api/v1/user"                                      # 200
    palitra_post logout ''                                                     # 204
    palitra_request "$origin/api/v1/user"                                      # 401
)
```

При регистрации и запросе профиля объект `data` содержит `id`, `name`, `email` и `role`.
После выхода запрос профиля возвращает `401`, поскольку сессия завершена.

## Сервисы окружения

| Сервис | Адрес на хосте |
|---|---|
| Palitra | http://palitra.test |
| Nginx (direct) | http://127.0.0.1:8000 |
| Nginx Proxy Manager | http://127.0.0.1:81 |
| RabbitMQ Management | http://127.0.0.1:15672 |
| RabbitMQ AMQP | 127.0.0.1:5672 |
| MySQL | 127.0.0.1:3306 |
| Redis | 127.0.0.1:6379 |
| Vite dev server | 127.0.0.1:5173 |

## Команды разработки

### Laravel Artisan

```bash
docker compose exec php-fpm php artisan
```

### Composer

```bash
docker compose exec php-fpm composer install
```

### Frontend build

```bash
docker compose exec node npm run build
```

### Тестирование

Быстрые автотесты PHPUnit используют SQLite в памяти. Каждый Feature-тест
отправляет один запрос через тестовый клиент Laravel.

```bash
docker compose exec php-fpm composer test
```

Отдельный HTTP-сценарий запускает локальный PHP-сервер, создаёт временную
базу SQLite и использует Redis из окружения проекта с отдельным префиксом
ключей. Для запуска нужен работающий сервис `redis`.

```bash
docker compose exec php-fpm php tests/Http/identity.php
```

Сценарий проверяет CSRF, пять отказов при входе, блокировку шестой попытки
с верным паролем и вход после истечения лимита. Затем проверяет профиль,
выход и отказ в доступе со старой и новой cookie. Из-за ожидания
`Retry-After` запуск занимает около минуты и выполняется отдельно от `composer test`.

### Отладка с Xdebug

Включите прослушивание порта `9003` в IDE и сопоставьте `/var/www/palitra`
с корнем проекта на хосте. Для отладки запроса откройте
`http://palitra.test/?XDEBUG_TRIGGER=PALITRA`. Для отладки тестов передайте
триггер процессу PHP в контейнере.

```bash
docker compose exec -e XDEBUG_TRIGGER=PALITRA php-fpm vendor/bin/phpunit
```

### Проверка code style

```bash
docker compose exec php-fpm composer lint
```

### Форматирование PHP-кода

```bash
docker compose exec php-fpm composer format
```

### Просмотр логов

```bash
docker compose logs -f
```

### Остановка окружения

```bash
docker compose down
```

Данные MySQL, Redis и RabbitMQ сохраняются
в Docker volumes.

Не использовать `docker compose down -v`,
если не требуется полное удаление данных.

## Документация

- [Technical design](docs/technical-design.md)
