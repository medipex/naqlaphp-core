<?php
declare(strict_types=1);

namespace NaqlaPHP\Core;

use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Symfony\Component\HttpFoundation\AcceptHeader;

final class Localization
{
    public const DEFAULT_LOCALE = 'en';
    public const SUPPORTED_LOCALES = ['en', 'ar'];

    private static ?string $defaultDirectory = null;

    private readonly string $directory;

    /** @var array<string, array<string, string>> */
    private array $catalogs = [];

    public function __construct(?string $directory = null)
    {
        $this->directory = rtrim($directory ?? self::defaultDirectory(), '/\\');
    }

    public static function setDefaultDirectory(?string $directory): void
    {
        self::$defaultDirectory = $directory === null ? null : rtrim($directory, '/\\');
    }

    public static function defaultDirectory(): string
    {
        return self::$defaultDirectory ?? dirname(__DIR__, 2) . '/locales';
    }

    /** Resolve supported languages in Accept-Language quality order. */
    public static function negotiateLocale(?string $header): string
    {
        foreach (AcceptHeader::fromString($header ?? '')->all() as $item) {
            if ($item->getQuality() <= 0) {
                continue;
            }

            $locale = self::normalizeLocale($item->getValue());
            if ($locale !== null) {
                return $locale;
            }
        }

        return self::DEFAULT_LOCALE;
    }

    /**
     * Resolve a module.key and replace named {placeholders} in one pass.
     * Missing translations fall back to English, then the original key.
     *
     * @param array<string, string|int|float|bool> $replacements
     */
    public function translate(
        string $key,
        array $replacements = [],
        string $locale = self::DEFAULT_LOCALE,
    ): string {
        if (preg_match('/\A([a-z][a-z0-9_-]*)\.([a-z0-9]+(?:-[a-z0-9]+)*)\z/', $key, $matches) !== 1) {
            throw new InvalidArgumentException('Translation keys must use module.message-key format.');
        }

        $module = $matches[1];
        $messageKey = $matches[2];
        $locale = self::normalizeLocale($locale) ?? self::DEFAULT_LOCALE;
        $catalog = $this->loadCatalog($locale, $module);
        $message = $catalog[$messageKey] ?? null;
        if ($message === null && $locale !== self::DEFAULT_LOCALE) {
            $message = $this->loadCatalog(self::DEFAULT_LOCALE, $module)[$messageKey] ?? null;
        }

        $values = [];
        foreach ($replacements as $name => $value) {
            if (!is_string($name) || preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $name) !== 1 || !is_scalar($value)) {
                throw new InvalidArgumentException('Translation replacements require named scalar values.');
            }
            $values['{' . $name . '}'] = (string) $value;
        }

        return strtr($message ?? $key, $values);
    }

    private static function normalizeLocale(string $locale): ?string
    {
        if (preg_match('/\A(en|ar)(?:[-_][a-z0-9]{2,8})*\z/i', trim($locale), $matches) !== 1) {
            return null;
        }

        return strtolower($matches[1]);
    }

    /** @return array<string, string> */
    private function loadCatalog(string $locale, string $module): array
    {
        $cacheKey = $locale . '/' . $module;
        if (array_key_exists($cacheKey, $this->catalogs)) {
            return $this->catalogs[$cacheKey];
        }

        $file = $this->directory . '/' . $cacheKey . '.json';
        if (!is_file($file)) {
            return $this->catalogs[$cacheKey] = [];
        }

        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new RuntimeException('Unable to read locale catalog: ' . $file);
        }

        try {
            $decoded = json_decode($contents, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Invalid JSON in locale catalog: ' . $file, 0, $exception);
        }

        if (!$decoded instanceof \stdClass) {
            throw new RuntimeException('Locale catalog must be a JSON object: ' . $file);
        }
        $catalog = get_object_vars($decoded);
        foreach ($catalog as $value) {
            if (!is_string($value)) {
                throw new RuntimeException('Locale catalog values must be strings: ' . $file);
            }
        }

        return $this->catalogs[$cacheKey] = $catalog;
    }
}
