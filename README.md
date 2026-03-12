# Sales API — Project Documentation & Study Guide

> This document covers every design decision in the project with the reasoning behind each choice.
> It is written to be passed to another LLM (or a human) as a complete reference for understanding and studying the codebase.

---

## Table of Contents

1. [Quick Start](#quick-start)
2. [Project Structure](#project-structure)
3. [Domain & Business Rules](#domain--business-rules)
4. [Database Schema](#database-schema)
5. [Architecture Decisions](#architecture-decisions)
6. [Authentication](#authentication)
7. [API Reference](#api-reference)
8. [Request Validation](#request-validation)
9. [API Resources — Response Shaping](#api-resources--response-shaping)
10. [Testing Strategy](#testing-strategy)
11. [Swagger / OpenAPI](#swagger--openapi)
12. [Docker Setup](#docker-setup)
13. [Key Concepts for Study](#key-concepts-for-study)

---

## Quick Start

```bash
# 1. Start all containers (PHP-FPM, Nginx, MySQL)
docker compose up -d --build

# 2. Run migrations and seed data
docker compose exec app php artisan migrate --seed

# 3. Create a user and get a token
curl -s -X POST http://localhost:8000/api/auth/register \
  -H "Content-Type: application/json" \
  -d '{"name":"Alice","email":"alice@test.com","password":"secret123","password_confirmation":"secret123"}'
# → {"token":"1|xxxxxxxx"}

# 4. Use the token on every protected request
curl -s http://localhost:8000/api/clients \
  -H "Authorization: Bearer 1|xxxxxxxx"

# 5. Browse the interactive docs
open http://localhost:8000/api/documentation
```

---

## Project Structure

```
sales-api/
├── app/
│   ├── Http/
│   │   ├── Controllers/Api/        # Thin HTTP controllers (one per entity)
│   │   │   ├── AuthController.php
│   │   │   ├── ClientController.php
│   │   │   ├── ProductController.php
│   │   │   ├── ServiceController.php
│   │   │   ├── SaleController.php
│   │   │   └── SwaggerAnnotations.php  # Global OA schemas / security scheme
│   │   ├── Requests/               # Input validation (FormRequest classes)
│   │   └── Resources/              # JSON response shaping (API Resources)
│   ├── Models/                     # Eloquent models + relationships + domain helpers
│   ├── Services/                   # Business logic isolated from HTTP
│   │   ├── ClientService.php
│   │   ├── ProductService.php
│   │   ├── CatalogService.php      # Handles the Service entity
│   │   └── SaleService.php         # Core business logic (transactions, rules)
│   └── Providers/
│       └── AppServiceProvider.php  # Morph map registration
├── database/
│   ├── factories/                  # Fake data builders for tests
│   ├── migrations/                 # Schema version control (one file per change)
│   └── seeders/
├── routes/api.php                  # All API endpoint definitions
└── tests/
    ├── Feature/                    # HTTP-level integration tests
    └── Unit/                       # Pure model logic tests (no DB)
```

---

## Domain & Business Rules

The domain has four entities: **Client**, **Product**, **Service**, and **Sale**.

### Entities

| Entity | Purpose |
|---|---|
| `Client` | A person who makes purchases. Must have a unique email. |
| `Product` | A physical item with a price and a stock level (integer, unsigned). |
| `Service` | An intangible item with a price. Can optionally depend on a product maintaining stock > 0. |
| `Sale` | An immutable record of a purchase. Belongs to one Client, has many SaleItems. |
| `SaleItem` | One line in a sale. Points to either a Product or a Service (polymorphic). |

### Business Rules (enforced by `SaleService`)

All rules run inside a single **database transaction**. If any rule fails, all DB writes are rolled back — no partial state.

**Rule 1 — Product stock**
- A product may only appear in a sale if its `stock > 0` at validation time.
- The requested `quantity` must not exceed available `stock`.
- On success: `stock` is decremented by `quantity`.

**Rule 2 — Service availability**
- A service may only be sold if `is_available = true`.
- If the service has `depends_on_product_id` set, that product must also have `stock > 0`.
- Services do **not** affect any stock value.

**Rule 3 — Max 3 distinct clients per product per day**
- On any given `sale_date`, a specific product may be sold to at most **3 different clients**.
- The same client buying the same product multiple times on the same day counts as only **1** distinct client.
- A 4th distinct client attempting to buy that product on that day is rejected with a 422.

**Rule 4 — `daily_client_sequence` (auto-computed)**
- Each sale is automatically assigned a sequence number: how many times this client has purchased on that date.
  - First purchase of the day → `1`
  - Second purchase that day (same client) → `2`
- This is computed at creation time and persisted (not computed on read — see reasons in [Key Concepts](#key-concepts-for-study)).

**Rule 5 — Sales are immutable**
- There are no `PUT /sales` or `DELETE /sales` routes. Once recorded, a sale never changes.
- Reason: sales represent financial transactions. Mutating them destroys the audit trail. A future reversal should be modelled as a separate `Refund` entity, not as a deletion.

---

## Database Schema

```
clients
  id (bigint PK)
  name (string)
  email (string, UNIQUE)
  phone (string, nullable)
  timestamps

products
  id (bigint PK)
  name (string)
  description (text, nullable)
  price (decimal 10,2)
  stock (uint, default 0)
  timestamps

services
  id (bigint PK)
  name (string)
  description (text, nullable)
  price (decimal 10,2)
  is_available (bool, default true)
  depends_on_product_id (FK → products, nullable, nullOnDelete)
  timestamps

sales
  id (bigint PK)
  client_id (FK → clients, cascadeOnDelete)
  sale_date (date)
  daily_client_sequence (uint)
  total (decimal 10,2, default 0)
  timestamps

sale_items
  id (bigint PK)
  sale_id (FK → sales, cascadeOnDelete)
  item_type (enum: 'product' | 'service')   ← polymorphic type
  item_id (uint bigint)                      ← polymorphic FK (no DB-level constraint)
  quantity (uint, default 1)
  unit_price (decimal 10,2)
  timestamps
```

### Why `item_type` + `item_id` instead of two nullable FKs?

Two approaches exist for a column that can point to one of two tables:

**Option A — two nullable FK columns** (`product_id nullable, service_id nullable`): straightforward, DB-enforced referential integrity, but breaks the moment a third item type is added, and wastes a column per row.

**Option B — polymorphic pair** (`item_type` + `item_id`): standard Laravel pattern, zero schema change needed to add new item types, maps directly to Eloquent's `morphTo` relationship.

This project uses option B. A **morph map** is registered in `AppServiceProvider` so the DB stores clean short aliases (`'product'`, `'service'`) rather than PHP class names.

---

## Architecture Decisions

### The pattern: Controller → Service → Model + API Resource

```
HTTP Request
     │
     ▼
  FormRequest      validates input shape and types → 422 on failure
     │
     ▼
  Controller       HTTP only: receives input, calls service, wraps in Resource
     │
     ▼
  Service          owns all business logic, runs DB transactions, side-effects
     │
     ▼
  Eloquent Model   data access, relationships, small domain helpers
     │
     ▼
  API Resource     converts model into the exact JSON shape for the response
```

---

### Decision 1: Service layer

**What it is:** A plain PHP class that owns all business logic and orchestration, injected into the controller via the constructor.

**Alternative considered:** logic directly in controllers.

**Why the Service layer is correct here:**

`SaleService::createSale()` must: open a transaction, validate each item type with its own rules, count distinct clients, calculate a sequence number, create a Sale record, create N SaleItem records, decrement stock, and update the total. That is 7 distinct responsibilities. A controller holding all that logic would be untestable without an HTTP stack and unreadable in weeks.

Services allow:
- **Isolated testability** — call `$saleService->createSale(...)` from a CLI command or job, no HTTP needed.
- **Thin controllers** — every controller method is ≤ 10 lines.
- **Reuse** — a future `php artisan sale:import` command simply calls the same service.

**Why no Repository layer on top of Service?**

Repositories abstract the query layer behind interfaces, valuable when you might swap ORMs or when the same query logic is reused across multiple services. In this project Eloquent is the query layer, each entity has exactly one service, and there is no planned ORM swap. Adding repository interfaces and classes would be pure ceremony. The service layer already provides the right level of separation for this codebase size.

---

### Decision 2: API Resources for response shaping

**What they are:** Classes in `app/Http/Resources/` that define exactly what JSON a model produces.

**What was removed:** `SaleController` had private `formatSale()` / `formatSales()` methods. These were hidden inside the controller, unreusable, and contained a critical N+1 bug (see Decision 3).

**Why API Resources are strictly better:**

- A Resource is a first-class, discoverable class with a single responsibility.
- `$this->whenLoaded('relationship')` only includes a related object if it was already eager-loaded. If not, it omits the key entirely — it does **not** trigger a lazy query.
- Resources compose naturally: `SaleResource` nests `ClientResource` and `SaleItemResource::collection()`. Each can be changed independently.
- They are reusable — if another controller ever returns a `Sale`, it uses the same `SaleResource`.

---

### Decision 3: `morphTo` relationship and fixing the N+1 query

**The old code in `SaleItem`:**

```php
public function item()
{
    if ($this->item_type === 'product') {
        return Product::find($this->item_id); // 1 query per item
    }
    return Service::find($this->item_id);     // 1 query per item
}
```

A sale with 10 items → 11 queries. A list of 50 sales with 5 items each → 251 queries. This is the **N+1 query problem**.

**The fix:**

```php
public function itemable(): MorphTo
{
    return $this->morphTo(name: 'item', type: 'item_type', id: 'item_id');
}
```

With `Sale::with('items.itemable')`, Eloquent collects all product IDs and all service IDs from the loaded items and fires exactly **2 additional queries** — regardless of how many items or how many sales:

```sql
SELECT * FROM products WHERE id IN (1, 3, 7, ...)
SELECT * FROM services WHERE id IN (2, 5, ...)
```

The `items.itemable` dot notation means: "eager-load `items`, then for each loaded item, eager-load `itemable`".

**Why the morph map is also required:**

`Relation::morphMap(['product' => Product::class, 'service' => Service::class])` registered in `AppServiceProvider::boot()` maps the stored string `'product'` to `App\Models\Product`. Without this, Eloquent would search for a class literally named `product` and crash. The morph map also keeps DB values stable if you ever rename or move a class.

---

### Decision 4: FormRequest classes for validation

Every write operation has a dedicated `FormRequest`. These classes:

- Return `422 Unprocessable Entity` with a structured `errors` JSON object automatically, before the controller method even runs.
- Keep controllers free of any `$request->validate([...])` calls.
- Express the request's shape as a typed contract in the method signature.

**Important distinction:** FormRequests catch **structural errors** (wrong type, missing field, invalid enum). **Business rule violations** (out of stock, availability, 3-client limit) are thrown as `\Exception` inside the Service and caught in the controller's try/catch, also returning 422 but with an `error` key instead of an `errors` object. This distinction matters for API consumers.

---

### Decision 5: Laravel Sanctum for token authentication

**What Sanctum provides:** Named personal access tokens stored in a `personal_access_tokens` table. Revocation is instant (delete the row).

**Why Sanctum over Passport:**

Passport implements full OAuth 2.0 (authorization codes, refresh tokens, scopes, clients). That complexity is right for public APIs where third-party applications log in on behalf of users. This is an internal company API with trusted consumers. Sanctum is simpler, requires no extra server, and has zero licence/configuration overhead.

**Why Sanctum over stateless JWT (e.g. `tymon/jwt-auth`):**

Sanctum tokens are stored in the DB: they can be listed, audited, and **immediately revoked**. Stateless JWTs cannot be revoked without maintaining a separate blocklist, which negates the statelessness benefit. For an internal API, revocability > statelesness.

---

## Authentication

All routes except `POST /api/auth/register` and `POST /api/auth/login` require a Bearer token.

### Register
```http
POST /api/auth/register
Content-Type: application/json

{
  "name": "Alice",
  "email": "alice@example.com",
  "password": "secret123",
  "password_confirmation": "secret123"
}
```
Response `201`: `{"token": "1|..."}`

### Login
```http
POST /api/auth/login
Content-Type: application/json

{"email": "alice@example.com", "password": "secret123"}
```
Response `200`: `{"token": "1|..."}`

### Using the token
Add to every protected request header:
```
Authorization: Bearer 1|xxxxxxxxxxxxxxxxxxx
```

### Logout
```http
POST /api/auth/logout
Authorization: Bearer 1|xxx
```
Revokes the current token. Returns `200 {"message": "Logged out successfully."}`.

---

## API Reference

All routes are prefixed with `/api`. All routes except the two auth endpoints require `Authorization: Bearer <token>`.

### Auth (public)
| Method | Path | Description |
|---|---|---|
| POST | `/api/auth/register` | Create user, returns token |
| POST | `/api/auth/login` | Authenticate, returns token |
| POST | `/api/auth/logout` | Revoke current token (protected) |

### Clients
| Method | Path | Description |
|---|---|---|
| GET | `/api/clients` | List all clients |
| POST | `/api/clients` | Create a client |
| GET | `/api/clients/{id}` | Get client by ID |
| PUT | `/api/clients/{id}` | Update a client |
| DELETE | `/api/clients/{id}` | Delete a client |

### Products
| Method | Path | Description |
|---|---|---|
| GET | `/api/products` | List all products |
| POST | `/api/products` | Create a product |
| GET | `/api/products/{id}` | Get product by ID |
| PUT | `/api/products/{id}` | Update a product |
| DELETE | `/api/products/{id}` | Delete a product |

### Services
| Method | Path | Description |
|---|---|---|
| GET | `/api/services` | List all services |
| POST | `/api/services` | Create a service |
| GET | `/api/services/{id}` | Get service by ID |
| PUT | `/api/services/{id}` | Update a service |
| DELETE | `/api/services/{id}` | Delete a service |

### Sales (immutable — no update or delete)
| Method | Path | Description |
|---|---|---|
| GET | `/api/sales` | List sales (filterable) |
| POST | `/api/sales` | Record a new sale |
| GET | `/api/sales/{id}` | Get sale by ID |

#### Sale filters (query string)
| Parameter | Type | Description |
|---|---|---|
| `client_id` | integer | Filter by client |
| `date` | Y-m-d | Exact sale date |
| `date_from` | Y-m-d | Sales on or after this date |
| `date_to` | Y-m-d | Sales on or before this date |

#### Create sale — request body
```json
{
  "client_id": 1,
  "sale_date": "2026-03-11",
  "items": [
    { "item_type": "product", "item_id": 2, "quantity": 3 },
    { "item_type": "service", "item_id": 1, "quantity": 1 }
  ]
}
```
`sale_date` defaults to today if omitted.

#### Sale response shape
```json
{
  "id": 7,
  "sale_date": "2026-03-11",
  "daily_client_sequence": 2,
  "total": 69.96,
  "client": {
    "id": 1,
    "name": "Alice",
    "email": "alice@example.com",
    "phone": null,
    "created_at": "2026-03-11T10:00:00.000000Z",
    "updated_at": "2026-03-11T10:00:00.000000Z"
  },
  "items": [
    {
      "id": 12,
      "item_type": "product",
      "item_id": 2,
      "name": "Widget",
      "quantity": 3,
      "unit_price": 19.99,
      "subtotal": 59.97
    },
    {
      "id": 13,
      "item_type": "service",
      "item_id": 1,
      "name": "Widget Install",
      "quantity": 1,
      "unit_price": 9.99,
      "subtotal": 9.99
    }
  ]
}
```

---

## Request Validation

| Request class | Key rules |
|---|---|
| `StoreClientRequest` | `name` required string, `email` required + unique in clients, `phone` nullable max:30 |
| `UpdateClientRequest` | All fields optional; `email` unique ignoring the record being updated |
| `StoreProductRequest` | `name` required, `price` numeric ≥ 0, `stock` integer ≥ 0 |
| `UpdateProductRequest` | Same as store but all optional |
| `StoreServiceRequest` | `name` + `price` required; `is_available` boolean; `depends_on_product_id` must exist in products if provided |
| `UpdateServiceRequest` | Same as store but all optional |
| `StoreSaleRequest` | `client_id` must exist in clients; `items` array min:1; each item: `item_type` in [product,service], `item_id` integer ≥ 1, `quantity` integer ≥ 1 |

**Structural validation failure response (422):**
```json
{
  "message": "The name field is required.",
  "errors": { "name": ["The name field is required."] }
}
```

**Business rule failure response (422):**
```json
{ "error": "Product \"Widget\" has no stock available." }
```

These two response shapes are intentionally different. The first comes from Laravel's validation layer and is structural (wrong input format). The second comes from the Service layer and is contextual (valid format, but domain rule violated).

---

## API Resources — Response Shaping

Located in `app/Http/Resources/`.

| Resource | Wraps | Key notes |
|---|---|---|
| `ClientResource` | `Client` | Explicit field whitelist — raw `$model->toArray()` is never exposed |
| `ProductResource` | `Product` | Same principle |
| `ServiceResource` | `Service` | Uses `whenLoaded('dependsOnProduct')` — no extra query if not loaded |
| `SaleItemResource` | `SaleItem` | Reads `$this->itemable->name` — already batch-loaded via morphTo EL |
| `SaleResource` | `Sale` | Composes `ClientResource` and `SaleItemResource::collection()` |

**`whenLoaded()` explained:** This is a Laravel API Resource method. It returns the relationship data only if it was already eager-loaded. If it was not loaded, it omits the key entirely instead of triggering a lazy SQL query. Always use `whenLoaded()` for nested relationships in Resources.

---

## Testing Strategy

Tests use [**PestPHP**](https://pestphp.com/) — a modern layer over PHPUnit with a cleaner syntax and no class boilerplate. All Feature tests use `RefreshDatabase`, which runs all migrations once and wraps each test in a transaction that rolls back at the end — every test gets a clean database.

### Feature tests (`tests/Feature/`)

These fire real HTTP requests through the full Laravel stack (`$this->getJson(...)`, `$this->postJson(...)`):

**`ClientTest.php`** — full CRUD: list, create, show, update, delete; duplicate email rejection; 404 on missing record; required field validation.

**`ProductTest.php`** — full CRUD; stock validation.

**`ServiceTest.php`** — full CRUD; `is_available` and dependency flags.

**`SaleTest.php`** — all five business rules tested explicitly:
- Stock required; quantity vs stock; stock decremented after sale
- Service `is_available=false` rejected; service with out-of-stock dependency rejected; service with in-stock dependency accepted
- `daily_client_sequence` increments correctly per client per day
- Max 3 distinct clients enforced; same client counted as 1 distinct
- Mixed product+service sale in a single request
- Date range filters (`date`, `date_from`, `date_to`)

### Unit tests (`tests/Unit/`)

**`ModelAvailabilityTest.php`** — tests `Product::isAvailable()` and `Service::isAvailable()` with **zero database calls**. Constructs models directly (`new Product([...])`) and uses `$service->setRelation(...)` to inject a dependency without querying the DB. Fast and deterministic.

### Factory states

The factories define named states for convenience:
- `Product::factory()->outOfStock()` creates a product with `stock = 0`
- `Service::factory()->unavailable()` creates a service with `is_available = false`

Using named states makes tests more readable: the test declares intent, not implementation.

### Running tests

```bash
# All tests
docker compose exec app php artisan test

# With coverage report
docker compose exec app php artisan test --coverage

# One file only
docker compose exec app php artisan test tests/Feature/SaleTest.php

# One specific test by name
docker compose exec app php artisan test --filter "rejects a 4th distinct client"
```

### Why Pest over raw PHPUnit?

Pest builds on PHPUnit — same runner, same CI, same assertions, same mocking. It adds:
- `it('description', fn() => ...)` syntax that reads like acceptance criteria
- `expect($value)->toBe(2)` fluent assertion chain
- Shared `beforeEach` / `afterEach` hooks per file without class boilerplate
- Global helper functions defined in `Pest.php` (e.g., `postSale()` in SaleTest)

All PHPUnit features remain available.

---

## Swagger / OpenAPI

The project uses [`darkaonline/l5-swagger`](https://github.com/DarkaOnLine/L5-Swagger), which reads `@OA\` docblock annotations and generates OpenAPI 3.0 JSON spec.

### Access the UI
```
http://localhost:8000/api/documentation
```

### Regenerate after code changes
```bash
docker compose exec app php artisan l5-swagger:generate
```

### Authenticating in the UI
1. Open `http://localhost:8000/api/documentation`
2. Call `POST /api/auth/login` in the UI to get a token
3. Click **Authorize** (lock icon, top right)
4. Paste the token value (without the word "Bearer") into the `sanctum (http, Bearer)` field
5. Click **Authorize** — all subsequent UI requests include the token

### Annotation locations

| File | Contains |
|---|---|
| `SwaggerAnnotations.php` | `@OA\Info`, `@OA\Server`, all `@OA\Schema` definitions, `@OA\SecurityScheme` |
| `AuthController.php` | Auth endpoint docs |
| `ClientController.php` | Client CRUD docs |
| `ProductController.php` | Product CRUD docs |
| `ServiceController.php` | Service CRUD docs |
| `SaleController.php` | Sale endpoint docs |

The security scheme is defined as:
```php
@OA\SecurityScheme(
    securityScheme="sanctum",
    type="http",
    scheme="bearer",
    bearerFormat="JWT"
)
```
Each protected endpoint has `security={{"sanctum":{}}}` in its annotation.

---

## Docker Setup

Three services in `docker-compose.yml`:

| Container | Image | Role | External port |
|---|---|---|---|
| `sales_app` | Custom (PHP 8.2-FPM, see Dockerfile) | Runs Laravel | — |
| `sales_nginx` | nginx:1.25-alpine | Reverse proxy + static file server | `8000 → 80` |
| `sales_db` | mysql:8.0 | Database | `3306 → 3306` |

The `app` service has a `depends_on.db.condition: service_healthy` dependency. MySQL takes a few seconds to be ready after the container starts; the healthcheck (`mysqladmin ping`) prevents the app from trying to connect before MySQL accepts connections.

### Dockerfile notes

```dockerfile
FROM php:8.2-fpm

RUN apt-get update && apt-get install -y --no-install-recommends \
    git curl libpng-dev libonig-dev libxml2-dev zip unzip libzip-dev \
    libfreetype6-dev libjpeg62-turbo-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_mysql mbstring exif pcntl bcmath gd zip \
    && apt-get clean && rm -rf /var/lib/apt/lists/*
```

- `libfreetype6-dev` + `libjpeg62-turbo-dev` are required by the `gd` PHP extension on Debian Bookworm (the base OS of `php:8.2-fpm`). Missing them produces `apt-get` exit code 100.
- `docker-php-ext-configure gd --with-freetype --with-jpeg` must run **before** `docker-php-ext-install gd` to enable freetype and JPEG support inside GD.
- `--no-install-recommends` reduces image size by skipping suggested but non-essential packages.

---

## Key Concepts for Study

### Eloquent relationships in this project

| Relationship | Defined on | Points to | Laravel method |
|---|---|---|---|
| `hasMany` | `Client` | `Sale` | `$this->hasMany(Sale::class)` |
| `belongsTo` | `Sale` | `Client` | `$this->belongsTo(Client::class)` |
| `hasMany` | `Sale` | `SaleItem` | `$this->hasMany(SaleItem::class)` |
| `belongsTo` | `SaleItem` | `Sale` | `$this->belongsTo(Sale::class)` |
| `morphTo` | `SaleItem` | `Product` or `Service` | `$this->morphTo(name:'item', type:'item_type', id:'item_id')` |
| `belongsTo` (named) | `Service` | `Product` | `$this->belongsTo(Product::class, 'depends_on_product_id')` |
| `hasMany` (named) | `Product` | `Service` | `$this->hasMany(Service::class, 'depends_on_product_id')` |

### Polymorphic relationships — how they work

A `morphTo` relationship lets one model belong to different model types via two columns:
- **type column** (`item_type`): stores a string alias identifying which model to look up
- **id column** (`item_id`): stores the PK of that model's record

When you call `$saleItem->itemable`, Eloquent reads `item_type`, resolves it to a class via the morph map, and queries that class's table for `item_id`.

**Morph map** (`AppServiceProvider`): `Relation::morphMap(['product' => Product::class, 'service' => Service::class])` maps short string aliases to PHP classes. Always register a morph map. Without it, Eloquent stores the full class name in the DB (`App\Models\Product`), coupling your database to your PHP namespace structure.

### Database transactions

`SaleService::createSale()` wraps all work in `DB::transaction(fn () => ...)`. If anything throws, Laravel rolls back every write performed inside that closure. This guarantees **atomicity**: a sale either fully succeeds with all stock decrements and SaleItems created, or it fully fails with nothing written.

### Eager loading vs lazy loading — the N+1 problem

- **Lazy loading** (old `SaleItem::item()`): every access to `$item->item()` fired `Product::find(...)` or `Service::find(...)` — one query per call. In a loop over 20 items: 20 extra queries.
- **Eager loading** (`Sale::with('items.itemable')`): Eloquent collects all item IDs upfront and fires exactly 2 batched queries (one for products, one for services). The result is pre-fetched and accessed from memory with no further DB calls.

The dot notation `items.itemable` is a **nested eager load**: load the `items` relationship on `Sale`, then for each loaded `SaleItem`, load the `itemable` relationship.

### Why `daily_client_sequence` is stored, not computed on read

This value could theoretically be computed at read time (count how many sales this client made on this date with an id equal to or before this sale). But:
- It would require an additional correlated subquery on every API response.
- More importantly, if any past sale were ever modified or refunded (soft-deleted), the computed value would change retroactively. A sales record is a financial document — its sequence number must be fixed at the moment of creation and must never change.

### HTTP status codes used in this API

| Code | Meaning | When used |
|---|---|---|
| 200 | OK | Successful GET, PUT, DELETE |
| 201 | Created | Successful POST (new resource) |
| 401 | Unauthenticated | Missing or invalid Bearer token |
| 404 | Not Found | Route model binding failure (record not in DB) |
| 422 | Unprocessable Entity | Validation failure OR business rule violation |

### Route model binding

Routes like `GET /clients/{client}` use **implicit route model binding**: Laravel automatically queries `Client::find($id)` and injects the found model into the controller method. If the record does not exist, Laravel returns a 404 JSON response automatically — no `findOrFail` calls needed in controllers.

### `RefreshDatabase` in tests

`Illuminate\Foundation\Testing\RefreshDatabase` is configured in `tests/Pest.php` for all Feature tests. It runs all migrations once per test run, then wraps each individual test in a DB transaction that is rolled back after the test. Effect: every test starts with a completely empty database, with zero truncate/re-seed overhead.

