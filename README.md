# Nordstreet

A small Symfony 7.4 starter that runs on nginx, PHP-FPM 8.5 and MySQL 8.4 in Docker. It has a home page, a health check that tests the database connection, and tests.

It is a starting point, not a finished application. For a complete Symfony project, see [Clearance](https://github.com/sufian07/clearance).

## Run

You need Docker.

```sh
docker compose up -d --build
```

The first start takes a few minutes while the packages install. Then open <http://127.0.0.1:8096>. The health check is at `/health`: 200 when the database answers, 503 when it does not.

## Test

```sh
docker compose exec php vendor/bin/phpunit
docker compose exec php vendor/bin/phpstan analyse
```

## Layout

| Path | What it is |
|---|---|
| `app/` | The Symfony application |
| `nginx/default.conf` | Sends every request that is not a static file to PHP |
| `php/Dockerfile` | PHP-FPM with the MySQL driver and Composer |
| `compose.yaml` | The three services, for local development only |

There is no production setup: passwords are local defaults, and the code is mounted from your disk.
