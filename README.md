# Laravel E-commerce API

A REST API for an e-commerce store, built with Laravel. It covers the core
flow of a real shop: product catalogue, cart, checkout with stock handling,
orders, and a signed payment webhook that marks orders as paid.

Built as a portfolio project by **Saeed ur Rehman**, a Laravel developer
specialising in e-commerce platforms, REST APIs and payment integrations
(Stripe, Tabby, Tamara, Network International) for UAE-based companies.

- LinkedIn: https://www.linkedin.com/in/saeed-rehman-477a78183/

## Features

- **Authentication** with Laravel Sanctum (register / login / logout, bearer tokens)
- **Products** — public list with search, category filter and pagination; admin create/update/delete
- **Categories** — public read, admin write
- **Cart** — add / update / remove items, merged lines, stock checks, totals
- **Checkout** — converts the cart into an order inside a DB transaction,
  locks product rows, decrements stock, snapshots item name + price, clears the cart
- **Orders** — customers see only their own orders; status enum
  (`pending`, `paid`, `shipped`, `delivered`, `cancelled`); admin updates status
- **Payment webhook** — HMAC-SHA256 signature verification and idempotent
  handling, the same pattern used by Stripe/Tabby/Tamara webhooks
- Form Request validation, API Resources, a dedicated `CheckoutService`
- Factories, seeder with demo data, and feature tests

Money is stored in **cents** (`price_cents`, `total_cents`) to avoid
floating-point rounding errors.

## Tech stack

- PHP 8.3, Laravel 13, Laravel Sanctum
- SQLite by default (works with MySQL by changing `.env`)
- PHPUnit feature tests

## Setup

```bash
git clone <this-repo>
cd laravel-ecommerce-api
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Set `PAYMENT_WEBHOOK_SECRET` in `.env` to a long random string.

Seeded users:

| Email | Password | Role |
|---|---|---|
| admin@example.com | password | Admin |
| customer@example.com | password | Customer |

Run the tests:

```bash
php artisan test
```

## API endpoints

All endpoints are under `/api`. Authenticated routes need an
`Authorization: Bearer <token>` header.

| Method | Endpoint | Auth | Description |
|---|---|---|---|
| POST | `/register` | — | Register, returns token |
| POST | `/login` | — | Login, returns token |
| POST | `/logout` | User | Revoke current token |
| GET | `/me` | User | Current user |
| GET | `/categories` | — | List categories |
| GET | `/categories/{id}` | — | Show category |
| POST | `/categories` | Admin | Create category |
| PATCH | `/categories/{id}` | Admin | Update category |
| DELETE | `/categories/{id}` | Admin | Delete category |
| GET | `/products?search=&category=&per_page=` | — | List products (search, category slug/id filter, pagination) |
| GET | `/products/{id}` | — | Show product |
| POST | `/products` | Admin | Create product |
| PATCH | `/products/{id}` | Admin | Update product |
| DELETE | `/products/{id}` | Admin | Delete product |
| GET | `/cart` | User | Cart items + total |
| POST | `/cart/items` | User | Add item (`product_id`, `quantity`) |
| PATCH | `/cart/items/{id}` | User | Update quantity |
| DELETE | `/cart/items/{id}` | User | Remove item |
| GET | `/orders` | User | Own orders |
| POST | `/orders` | User | Checkout (cart → order) |
| GET | `/orders/{id}` | User/Admin | Show order |
| PATCH | `/orders/{id}/status` | Admin | Update order status |
| POST | `/webhooks/payment` | HMAC signature | Payment provider webhook |

## Payment webhook

Payment providers do not log in as a user — they prove who they are by
signing the request. The provider computes

```
signature = HMAC_SHA256(raw_request_body, PAYMENT_WEBHOOK_SECRET)
```

and sends it in the `X-Payment-Signature` header. The endpoint recomputes
the HMAC and compares it with `hash_equals()` before trusting the payload:

```json
{ "event": "payment.succeeded", "order_id": 1, "reference": "pay_123" }
```

On success the order moves to `paid` with `paid_at` and the payment
reference stored. Providers retry webhooks when they do not get a `200`,
so the handler is **idempotent**: if the order is already paid, a duplicate
webhook returns `200 Already processed.` and changes nothing.

## Project structure highlights

- `app/Services/CheckoutService.php` — transactional checkout logic
- `app/Http/Controllers/Api/PaymentWebhookController.php` — signature check + idempotency
- `app/Enums/OrderStatus.php` — order status enum
- `app/Http/Requests/` — validation, `app/Http/Resources/` — response shaping
- `tests/Feature/` — auth, products, cart/checkout, webhook tests

## Author

**Saeed ur Rehman** — Laravel Developer (e-commerce, REST APIs, payment integrations)
https://www.linkedin.com/in/saeed-rehman-477a78183/
