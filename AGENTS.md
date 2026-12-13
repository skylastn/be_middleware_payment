# Project Agent Rules

## Project Architecture

This is a **payment middleware/aggregation platform** (Laravel 13 + PHP 8.6) that normalizes payment gateway interactions (Duitku, Midtrans, Xendit, SPNPay, Stripe, Paprika, Bank AGI) and payouts (Stripe) behind a unified API. It uses a React 19 + TypeScript SPA backoffice, Docker deployment with FrankenPHP + Supervisor, and RabbitMQ/Redis queue.

### Layered Architecture

```
Routes -> Controllers -> Services -> Repositories -> Eloquent Models
                  |
                  +-- Helpers (ResponseHelper, LogHelper, FormatHelper, OrderIdGenerator)
                  |
                  +-- Jobs (SendMerchantCallback, SendPayoutCallback, SendNotificationJob, ProcessAgiCallbackJob)
```

- **Controllers** (`app/Http/Controllers/Api/`): Thin. Receive services via constructor injection, call service methods, wrap in `DB::beginTransaction()`/`DB::commit()`/`DB::rollback()`, return via `ResponseHelper`. `OrderController::store()` routes order creation by `ProjectSlug`.
- **Services** (`app/Services/`): Business logic layer. Constructor dependency injection resolved by the container. `OrderService` manages order queries, summaries, and manual status/callback operations; `PayoutService` acts as strategy router for payouts; gateway-specific services handle provider integrations.
- **Repositories** (`app/Repository/`): Data access layer. Extend `BaseRepository` with `modelClass()`. Domain-specific query methods.
- **Models** (`app/Model/Entity/`): Domain entities. Use explicit getter/setter methods (Java-style), not Eloquent magic properties.
- **Enums** (`app/Enums/`): Backed enums with `values()` static method and `fromName()` parser.
- **Helpers** (`app/Http/Helper/`): Static utility classes. Use `ResponseHelper` for all API responses.

### Key Directories (Non-standard)

- Models live in `app/Model/Entity/` (NOT `app/Models/`)
- API Resources live in `app/Model/Response/`
- Form Requests live in `app/Model/Request/`

## Code Conventions

### General

- Follow existing code style in the file you are editing.
- Do not add comments unless explicitly asked by the user.
- Do not commit changes unless the user explicitly asks you to.

### Controllers

- Keep controllers thin. Business logic goes in Services.
- Wrap write operations in `DB::beginTransaction()` / `DB::commit()` / `DB::rollback()`.
- Use `ResponseHelper::successResponse()` and `ResponseHelper::failedResponse()` for all API responses.
- Use inline `$request->validate()` or FormRequest classes in `app/Model/Request/` for validation (existing controllers use both).

### Services

- Declare dependencies as required constructor parameters (`PaymentRepositoryService $paymentRepositoryService`) and assign them; the container resolves them. Do not add `?Type $x = null` fallbacks like `$x ?? new Type` inside services, controllers, middleware or repositories.
- A service that needs another domain's data goes through that domain's service (e.g. `OrderService`), never straight to its repository.
- For payment gateway services, follow the implicit contract: order creation (`order()` or gateway-named method), `callback()`, `fetchHistory()`, and `checkStatus()` where supported (Duitku, Midtrans, Xendit, Stripe, Bank AGI).
- Order creation is routed by `ProjectSlug` in `OrderController::store()` (and `ClientPaymentController::createPayment()`), while `OrderService` manages order queries, summaries, manual success, and callback resend. `PayoutService` routes payouts by `PayoutGateway`.

### Models

- Place models in `app/Model/Entity/`.
- Use explicit getter/setter methods (e.g., `getMode()`, `setStatus()`), not magic property access.
- Use `BaseModelTrait` for `findOrFailCustom()` and `createAndFind()`.
- Use backed enums for status/type fields (`OrderStatus`, `PaymentModeType`, `ProjectSlug`).

### Enums

- Each enum must have a `values()` static method and a `fromName()` parser.
- `fromName()` must handle aliases and case-insensitive input.

### API Responses

- Always use `ResponseHelper` for consistent response format: `{ status, code, message, data }`.
- Pagination uses `ResponseHelper::formatPagination()`.
- `ResponseHelper::normalizeData()` auto-resolves `JsonResource` classes by convention: `App\Model\Response\{ModelName}Resource`.

### Queue Jobs

- Implement `ShouldQueue` for async jobs.
- Use `->afterCommit()` when dispatching jobs inside DB transactions.
- Set appropriate `tries` and `backoff` values (e.g., `SendMerchantCallback`: tries=5, backoff=10).
- Use `dispatch()` helper, not `Bus::dispatch()`.

### Auth & Middleware

- Admin routes: `auth:sanctum` + `admin` middleware.
- Backoffice access control: `auth:sanctum` + `access:{resource}` (alias `EnsureResourceAccess`). Admins bypass; other users get permissions from their single `access_role_id` sub-role (`AccessResource` enum: dashboard, order, project, payment_gateway, repository, payment_method, payment_category, uat, queue, gateway_history, log, setting). Use `access:{resource}:write` for mutations.
- Data scoping: `AccessService` resolves allowed repository/project ids; order queries follow the repository grant. Services must call `AccessService`, never read `access_role_permissions` directly.
- Admin login uses email OTP (`POST /api/login/request-otp`, `POST /api/login/verify-otp`) backed by Redis. There is NO password login: the web `POST /login` route and `Web\AuthController` were removed. The OTP error message is deliberately generic so it does not reveal whether an email is registered.
- Merchant API auth: project-specific `Token` header (matched against `projects.value`).
- Payment creation (`POST /api/payment/createPayment`) is guarded by `project.auth` (the merchant `Token` header). `PAYMENT_APP_KEY` exists in the env templates but is not enforced anywhere; treat it as legacy.
- Sanctum tokens expire: `config/sanctum.php` falls back to `SANCTUM_EXPIRATION_MINUTES` (default 2880) and backoffice tokens pass an explicit `expires_at`.
- Gateway credentials (`payment_repositories.value`) and merchant project tokens (`projects.key`/`secure`/`value`) are admin-only in API responses; `Project` hides them at the model level, `ProjectResource`/`PaymentRepositoryResource` re-add them only for admins.
- Webhooks must fail closed: SPNPay and Duitku reject a callback when credentials are unconfigured or the signature is missing/invalid (see `WebhookSignatureEnforcementTest`).
- Never read `env()` outside `config/`: the container runs `php artisan config:cache`. Use `config('backoffice.*')` and `config('payment.*')` instead.
- All paginated endpoints clamp `per_page` through `App\Http\Helper\PaginationHelper` (max 100).
- Log-viewer auth: `log-viewer.auth` middleware (bearer header or `log_viewer_token` cookie only — the query-string token was removed) plus the `viewLogViewer` gate, which requires an admin.

### Frontend

- Feature-Driven Clean Architecture 4-tier React 19 + TypeScript SPA mounted from `resources/js/app.tsx` (`resources/js/src/features/{auth,dashboard,logs,queue,uat}` and `resources/js/src/shared/`).
- Each feature separates `domain`, `infrastructure`, `application`, and `presentation` (`*_ui.tsx` + `*_logic.tsx`).
- Client-side routing via `window.history.pushState` / `popstate` (no React Router).
- Auth via Sanctum token stored in `localStorage` as `backoffice_api_token` (`resources/js/src/shared/utils/auth_utils.ts`).
- Resource-driven CRUD via `resourceDefinitions` in `resources/js/src/features/dashboard/domain/constant/resource_definitions.ts`.
- Build output goes to `public/build/` (excluded from Docker COPY, injected from frontend-builder stage).

## Docker Build Optimization Rules

- NEVER use `COPY . /app` in Dockerfiles. Always use selective COPYs for specific directories (app/, config/, routes/, etc.) to preserve Docker layer caching.
- Always mount `storage/logs` as a bind mount (`./storage/logs:/app/storage/logs`) in docker-compose.yml so logs are accessible from both host and container.
- Always add `tests/`, `.phpunit.cache/`, `.phpunit.result.cache` to `.dockerignore`.
- Never exclude `!.env.docker` or `!.env.local` from `.dockerignore` — env files should not be in the Docker build context.

## Pre-commit Checks

- Run `bun run lint` (or `npm run lint`) if frontend files (resources/js/, resources/css/, vite.config.js) are modified.
- Run `composer validate --no-check-all --no-check-publish` if composer.json or composer.lock are modified.
- Verify Dockerfile syntax with `docker build --check .` if Dockerfile is modified.

## Deployment

- Docker container runs both Octane web server and queue worker via Supervisor.
- `deploy.sh` compares image age vs file mtimes to skip unnecessary builds.
- Frontend assets are synced from Docker image to host after build (for aaPanel nginx).
- Discord webhook receives deployment status + log file attachment.
- External DB/Redis joined via `docker network connect` when `DB_NETWORK`/`REDIS_NETWORK` is set.
