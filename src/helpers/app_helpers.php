<?php

declare(strict_types=1);

use NaqlaPHP\Core\Localization;
use NaqlaPHP\Http\ApiResponse;
use NaqlaPHP\Http\RequestContext;

if (!function_exists('env')) {
    /**
     * Get an environment variable from $_ENV or return the default value.
     */
    function env(string $key, mixed $default = null): mixed
    {
        return $_ENV[$key] ?? $default;
    }
}

if (!function_exists('generate_access_token')) {
    /**
     * Generate a random service access token using the configured prefix.
     */
    function generate_access_token(): string
    {
        return (string) env('ACCESS_TOKEN_PREFIX', 'naqlaphp_sa_') . bin2hex(random_bytes(32));
    }
}

if (!function_exists('str_slug')) {
    /**
     * Generate a URL-friendly slug from a given string.
     */
    function str_slug(string $text, string $divider = '-'): string
    {
        $text = preg_replace('~[^\pL\d]+~u', $divider, $text) ?? '';

        $transliterated = iconv('UTF-8', 'US-ASCII//TRANSLIT//IGNORE', $text);
        if (is_string($transliterated)) {
            $text = $transliterated;
        }

        $text = preg_replace('~[^-\w]+~', '', $text) ?? '';
        $text = trim($text, $divider);
        $text = preg_replace('~' . preg_quote($divider, '~') . '+~', $divider, $text) ?? '';
        $text = strtolower($text);

        return $text !== '' ? $text : 'n-a';
    }
}

if (!function_exists('is_slug')) {
    /**
     * Check if a given string is a valid slug.
     */
    function is_slug(string $slug): bool
    {
        return preg_match('/^[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*$/u', $slug) === 1;
    }
}

if (!function_exists('sanitize_input')) {
    /**
     * Sanitize user input by trimming, stripping tags, and escaping HTML entities.
     */
    function sanitize_input(string $data): string
    {
        return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('validate_email')) {
    /**
     * Validate an email address, allowing for "guest_" prefixed identifiers.
     */
    function validate_email(string $email): bool
    {
        if (preg_match('/^guest_[a-zA-Z0-9]+$/', $email) === 1) {
            return true;
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}

if (!function_exists('config')) {
    /**
     * Get the merged config array from all config/*.php files in $base_dir.
     *
     * @return array<string, mixed>
     */
    function config(string $base_dir): array
    {
        /** @var array<string, array<string, mixed>> $configs */
        static $configs = [];

        $normalizedDir = rtrim($base_dir, '/\\');
        if (array_key_exists($normalizedDir, $configs)) {
            return $configs[$normalizedDir];
        }

        $files = glob($normalizedDir . '/config/*.php');
        if ($files === false) {
            return $configs[$normalizedDir] = [];
        }

        sort($files);
        $merged = [];
        foreach ($files as $file) {
            $loaded = require $file;
            if (is_array($loaded)) {
                $merged = array_merge($merged, $loaded);
            }
        }

        return $configs[$normalizedDir] = $merged;
    }
}

if (!function_exists('validate_date')) {
    /**
     * Validate a date string in YYYY-MM-DD format.
     */
    function validate_date(string $date): bool
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $d !== false && $d->format('Y-m-d') === $date;
    }
}

if (!function_exists('hash_password')) {
    /**
     * Hash a password using bcrypt.
     */
    function hash_password(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT);
    }
}

if (!function_exists('dd')) {
    /**
     * Dump values and terminate execution.
     */
    function dd(mixed $value, mixed ...$values): never
    {
        var_dump($value, ...$values);
        exit(1);
    }
}

if (!function_exists('routes')) {
    /**
     * Load route definition arrays from subdirectories under $routes_directory.
     *
     * @return list<mixed>
     */
    function routes(string $routes_directory): array
    {
        $normalizedDir = rtrim($routes_directory, '/\\');
        $entries = scandir($normalizedDir);
        if ($entries === false) {
            return [];
        }

        $routes = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $subdir = $normalizedDir . '/' . $entry;
            if (!is_dir($subdir)) {
                continue;
            }

            $files = glob($subdir . '/*.php');
            if ($files === false) {
                continue;
            }

            sort($files);
            foreach ($files as $file) {
                $loaded = require $file;
                if (is_array($loaded)) {
                    array_push($routes, ...$loaded);
                }
            }
        }

        return $routes;
    }
}

if (!function_exists('success_response')) {
    /**
     * Send a success envelope and finish the current handler.
     *
     * @param array<mixed>|null $meta
     * @param array<string, string|list<string>> $headers
     */
    function success_response(
        string $code,
        string $message,
        mixed $data = null,
        int $status = 200,
        ?array $meta = null,
        array $headers = [],
    ): never {
        respond(ApiResponse::success(
            code: $code,
            message: $message,
            data: $data,
            status: $status,
            meta: $meta,
            headers: $headers,
        ));
    }
}

if (!function_exists('error_response')) {
    /**
     * Send an error envelope and finish the current handler.
     *
     * @param array<int|string, string|list<string>>|null $errors Translated field errors or general messages.
     * @param array<mixed>|null $meta
     * @param array<string, string|list<string>> $headers
     */
    function error_response(
        string $code,
        string $message,
        ?array $errors = null,
        int $status = 400,
        ?array $meta = null,
        array $headers = [],
    ): never {
        respond(ApiResponse::error(
            code: $code,
            message: $message,
            errors: $errors,
            status: $status,
            meta: $meta,
            headers: $headers,
        ));
    }
}

if (!function_exists('translate')) {
    /**
     * Translate a module.key using an explicit locale or the current request.
     *
     * @param array<string, string|int|float|bool> $replacements
     */
    function translate(
        string $key,
        array $replacements = [],
        ?string $locale = null,
        ?string $directory = null,
    ): string {
        /** @var array<string, Localization> $instances */
        static $instances = [];

        $resolvedDir = rtrim($directory ?? Localization::defaultDirectory(), '/\\');
        $instances[$resolvedDir] ??= new Localization($resolvedDir);

        if ($locale === null) {
            $header = RequestContext::hasCurrent()
                ? RequestContext::current()->headers->get('Accept-Language')
                : (is_string($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null) ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : null);
            $locale = Localization::negotiateLocale($header);
        }

        return $instances[$resolvedDir]->translate($key, $replacements, $locale);
    }
}
