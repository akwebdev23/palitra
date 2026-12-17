# Palitra

Веб-приложение для онлайн-бронирования студии звукозаписи.

Проект находится в разработке.

## Технологический стек

- PHP 8.5
- Laravel 13
- MySQL 9.7
- Redis 8.12
- RabbitMQ 4.4
- Vue 3
- Node.js 26
- Vite 8
- Tailwind CSS 4
- Nginx
- Docker Compose
- PHPUnit

## Архитектура

Модульный монолит на Laravel с Vue 3 SPA и REST API.

Laravel обслуживает HTML-точку входа SPA через Blade.
Frontend собирается посредством Vite.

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

```bash
docker compose exec php-fpm composer test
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