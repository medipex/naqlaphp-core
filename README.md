# NaqlaPHP Core (`naqla/naqlaphp-core`)

Reusable core library for NaqlaPHP backend APIs. It provides HTTP request
dispatching, JSON response envelopes, CORS handling, singleton MySQLi database
bootstrapping, timezone configuration, JSON-catalog localization, and shared
global helper functions under the `NaqlaPHP\` namespace.

> **License:** Proprietary — intended for private Packagist, Satis, or private
> Git VCS distribution within Naqla Sehia projects. See [LICENSE](LICENSE).

## Requirements

| Requirement | Constraint |
| --- | --- |
| PHP | `^8.5` |
| Extensions | `ext-iconv`, `ext-json`, `ext-mbstring`, `ext-mysqli` |
| Packages | `nikic/fast-route ^1.3`, `symfony/http-foundation ^7.4` |

Optional suggested packages for consuming applications:

- `vlucas/phpdotenv` — load `.env` files into `$_ENV`
- `fareskhalid/dbman` — run SQL migrations and seeders

## Installation

Configure your consuming project's `composer.json` with your private Packagist,
Satis, or VCS repository, then require the package:

### Using Private Packagist / Satis

```json
{
    "repositories": [
        {
            "type": "composer",
            "url": "https://repo.packagist.com/YOUR_ORG/"
        }
    ]
}
```

### Using a private Git VCS repository

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "git@github.com:YOUR_ORG/naqlaphp-core.git"
        }
    ]
}
```

Then install:

```bash
composer require naqla/naqlaphp-core:^1.0
```

Composer automatically registers the `NaqlaPHP\` PSR-4 namespace and loads both
helper files (`src/helpers/app_helpers.php` and `src/helpers/general_helpers.php`).

## Quick start

```php
<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use NaqlaPHP\Core\CorsHandler;
use NaqlaPHP\Core\Database;
use NaqlaPHP\Core\Localization;
use NaqlaPHP\Core\Timezone;
use NaqlaPHP\Http\Application;
use Symfony\Component\HttpFoundation\Request;

$baseDir = dirname(__DIR__);

// Optional: load .env into $_ENV with vlucas/phpdotenv before bootstrapping.
Timezone::configure((string) env('APP_TIMEZONE', Timezone::DEFAULT));
Localization::setDefaultDirectory($baseDir . '/locales');

$request = Request::createFromGlobals();
$cors = new CorsHandler();

// Handle CORS preflight before opening a database connection.
if (($preflight = $cors->preflight($request)) !== null) {
    $preflight->send();
    exit;
}

$db = Database::getInstance()->getConnection();
$config = config($baseDir);
$routes = [
    [['GET'], '/health/check', 'src/routes/health/check.php'],
];

$app = new Application($db, $config, $baseDir, $routes);
$response = $cors->apply($request, $app->handle($request));
$response->send();
```

Example route file (`src/routes/health/check.php`):

```php
<?php
declare(strict_types=1);

/** @var \Symfony\Component\HttpFoundation\Request $request */
/** @var string $method */
/** @var array<string, mixed> $query */
/** @var array<string, mixed> $form */
/** @var array<string, mixed> $uploadedFiles */
/** @var mysqli $db */
/** @var array<string, mixed> $config */

generate_response([
    'status' => 'OK',
    'timestamp' => date(DATE_ATOM),
]);
```

Route files receive `$request`, `$method`, `$query`, `$form`, `$uploadedFiles`,
`$db`, and `$config`. Named route parameters are stored in `$request->attributes`.
Routes can either return a `Symfony\Component\HttpFoundation\Response` or exit
cleanly via `generate_response()`, `success_response()`, `error_response()`, or
`respond()` (which throw `NaqlaPHP\Http\ResponseSignal`).

## Package contents

### Core (`NaqlaPHP\Core`)

| Class | Purpose |
| --- | --- |
| `CorsHandler` | Evaluates CORS preflight (`OPTIONS`) requests and applies CORS headers. Accepts optional constructor overrides or reads from `$_ENV`. Appends `Origin` to existing `Vary` headers instead of overwriting them, and forbids `*` when credentials are enabled. |
| `Database` | Singleton wrapper around `mysqli` that sets `utf8mb4`, configures the PHP and MySQL session timezone via `Timezone`, and resets the singleton on `closeConnection()`. Blocks cloning and unserialization. |
| `Localization` | Negotiates `en`/`ar` locales from `Accept-Language` quality values and loads `<directory>/<locale>/<module>.json` catalogs with `{placeholder}` replacement and English fallback. Use `Localization::setDefaultDirectory()` in consuming apps so `translate()` resolves the app's `locales/` folder rather than `vendor/`. |
| `Timezone` | Validates and applies `APP_TIMEZONE` (default `Africa/Cairo`) and computes MySQL 8.0-compatible session offsets (`-13:59` to `+14:00`). |

### HTTP (`NaqlaPHP\Http`)

| Class | Purpose |
| --- | --- |
| `Application` | Registers FastRoute routes, validates route files exist under `$baseDir`, dispatches requests, rejects `HEAD` unless explicitly handled, buffers stray output, rolls back open mysqli transactions on exit, and clears `RequestContext`. |
| `ApiResponse` | Creates `JsonResponse` instances (`json()`, `success()`, `error()`) with `JSON_THROW_ON_ERROR` and case-insensitive `Content-Type` handling. |
| `RequestContext` | Holds the active `Request` during route execution (`set()`, `current()`, `hasCurrent()`, `clear()`). |
| `ResponseSignal` | Extends `Error` (not `Exception`) so `respond()` exits a route script cleanly without being intercepted by route-level `catch (Exception)` blocks. |
| `UploadedFiles` | Adapts HttpFoundation `UploadedFile` objects into the legacy `$_FILES` array structure, safely returning `0` size for failed uploads. |

### Global helpers

All helper functions are wrapped in `if (!function_exists(...))` guards and
autoloaded by Composer.

**`src/helpers/app_helpers.php`**

- `env(string $key, mixed $default = null): mixed` — reads from `$_ENV`
- `generate_access_token(): string` — random token prefixed with `ACCESS_TOKEN_PREFIX` (default `naqlaphp_sa_`)
- `str_slug(string $text, string $divider = '-'): string` — URL slug generator with safe `iconv()`/`preg_replace()` handling
- `is_slug(string $slug): bool` — Unicode slug format check
- `sanitize_input(string $data): string` — trims, strips tags, and escapes HTML (`UTF-8`, `ENT_QUOTES | ENT_SUBSTITUTE`)
- `validate_email(string $email): bool` — validates email addresses and `guest_*` identifiers, strictly returning `bool`
- `config(string $base_dir): array` — merges `config/*.php` sorted by filename, cached per normalized `$base_dir`
- `validate_date(string $date): bool` — strict `Y-m-d` calendar validation
- `hash_password(string $password): string` — bcrypt password hashing
- `dd(mixed $value, mixed ...$values): never` — debug dump and exit
- `routes(string $routes_directory): array` — loads route arrays from subdirectories using `require`
- `success_response(...)` / `error_response(...)` — envelope response shortcuts wrapping `ApiResponse`
- `translate(string $key, array $replacements = [], ?string $locale = null, ?string $directory = null): string` — translates `module.message-key` using the current request locale or an explicit locale/directory

**`src/helpers/general_helpers.php`**

- `generate_response(mixed $data, int $status = 200): never` — emits JSON response via `ResponseSignal`
- `respond(Response $response): never` — emits an HttpFoundation `Response` via `ResponseSignal`
- `request_json(Request $request): array` — decodes a JSON request body once and requires an array/object payload (returns `400` on invalid JSON)
- `rmdir_recursive(string $dir): bool` — deletes a directory tree without following symbolic links
- `custom_str_slug(string $text, string $divider = '-'): string` — Arabic/Latin slug generator (max 75 chars)

> **Migration note:** Application-specific functions previously bundled in
> `general_helpers.php` (`authenticate_request`, `verify_token`,
> `handle_file_upload`, `download_and_save_images`, `get_product_image_urls`,
> `remove_file`, `get_payment_method_handler`, `wa_*`, `sendWhatsAppMsg`,
> `sendTwilioSms`, `sendSms`, `sendMessage`) were removed because they depended
> on app-level enums, services, and database tables (`PaymentMethodsEnum`,
> `JWTService`, SMS services, `orders`, `payment_methods`). Implement those in
> the consuming application instead.

## Environment variables

| Variable | Default | Used by |
| --- | --- | --- |
| `DB_HOST` | `localhost` | `Database` |
| `DB_PORT` | `3306` | `Database` (validated integer `1..65535`) |
| `DB_NAME` | `""` | `Database` |
| `DB_USER` | `root` | `Database` |
| `DB_PASS` | `""` | `Database` |
| `APP_TIMEZONE` | `Africa/Cairo` | `Database`, `Timezone` |
| `CORS_ORIGINS` | `""` | `CorsHandler` (comma-separated exact origins) |
| `CORS_METHODS` | `GET,POST,PUT,PATCH,DELETE,OPTIONS` | `CorsHandler` (comma-separated, normalized uppercase) |
| `CORS_MAX_AGE` | `86400` | `CorsHandler` (clamped `>= 0`) |
| `LEGACY_ACCESS_TOKEN_HEADER` | `""` | `CorsHandler` (opt-in header matching `/^[A-Za-z0-9-]+$/D`) |
| `ACCESS_TOKEN_PREFIX` | `naqlaphp_sa_` | `generate_access_token()` |

## Development & validation

```bash
composer validate --strict
composer lint
```

## Publishing a release

Because `composer.json` uses `"license": "proprietary"`, publish this package
to **Private Packagist**, **Satis**, or consume it directly as a private **Git
VCS** repository (public packagist.org requires an open-source license).

1. Initialize and push the Git repository if not already done:

   ```bash
   git init
   git add .
   git commit -m "Prepare naqla/naqlaphp-core v1.0.0"
   git remote add origin git@github.com:YOUR_ORG/naqlaphp-core.git
   git push -u origin main
   ```

2. Run checks before tagging:

   ```bash
   composer validate --strict
   composer lint
   ```

3. Tag a semantic version (do **not** add a `"version"` field to `composer.json`):

   ```bash
   git tag -a v1.0.0 -m "Release v1.0.0"
   git push origin v1.0.0
   ```

4. Register the repository URL in Private Packagist or Satis (or add it to the
   consuming project's `repositories` array). Non-runtime files listed in
   `.gitattributes` are automatically excluded from Composer dist archives.
