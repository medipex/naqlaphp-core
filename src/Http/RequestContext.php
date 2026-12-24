<?php
declare(strict_types=1);

namespace NaqlaPHP\Http;

use LogicException;
use Symfony\Component\HttpFoundation\Request;

final class RequestContext
{
    private static ?Request $request = null;

    public static function set(Request $request): void
    {
        self::$request = $request;
    }

    public static function current(): Request
    {
        return self::$request ?? throw new LogicException('No active HTTP request');
    }

    public static function hasCurrent(): bool
    {
        return self::$request !== null;
    }

    public static function clear(): void
    {
        self::$request = null;
    }
}
