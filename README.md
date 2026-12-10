# VYRAH

A Tunisia-focused e-commerce project for VYRAH jewelry, built with Symfony 7.4.
This private project is under development; payment provider and business policies
must be confirmed before it can accept real orders.

## Requirements

- PHP 8.3 or newer
- Composer 2
- MySQL 8.0 or newer
- PHP extensions: ctype, curl, iconv, intl, json, and mbstring

## Installation
### Docker (recommended)
With Docker Desktop running, start the application and its isolated MySQL database:
```
docker compose up --build -d
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
```

Open the app at `http://localhost:8081` and the Mailpit inbox at
`http://localhost:8026`. MySQL is available to host tools at `127.0.0.1:3308`;
it uses its own Docker volume and does not change the WAMP database on port 3306.
Uploaded product images are also kept in a Docker volume.

To stop the services while keeping database and upload data, run
`docker compose down`. Avoid `docker compose down -v` unless you intend to delete
that Docker data.

### General
```
composer install
```
### Database
Configure `DATABASE_URL` in `.env`, then run:
```
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
```
When entity mappings change, generate and review a migration before applying it:
```
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```
### Admin user creation
```
php bin/console app:create-admin-user 'email' 'password'
```

## Local-market status

The storefront is being adapted for Tunisian addresses and TND pricing. French is the
initial locale. Arabic/RTL and English translation work is planned; payment provider,
tax treatment, delivery coverage, and returns policy still need to be confirmed.

The inherited Stripe/PayPal integrations are not enabled for VYRAH. Do not configure live
credentials or accept real orders until a suitable provider has been selected, integrated,
and tested with its official sandbox and webhook flow.

## Tests

```
docker compose exec app vendor/bin/phpunit
```

## Built with
- Symfony 7.4 LTS
- Doctrine ORM 3
- Twig
- Symfony Mailer
- Bootstrap 4
- Tunisia-focused VYRAH storefront
