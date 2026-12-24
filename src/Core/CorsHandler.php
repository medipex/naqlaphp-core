<?php
declare(strict_types=1);

namespace NaqlaPHP\Core;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class CorsHandler
{
    /** @var list<string> */
    private array $allowedOrigins;

    /** @var list<string> */
    private array $allowedMethods;

    /** @var list<string> */
    private array $allowedHeaders;

    private bool $allowCredentials;
    private int $maxAge;

    /**
     * @param list<string>|null $allowedOrigins
     * @param list<string>|null $allowedMethods
     * @param list<string>|null $allowedHeaders
     */
    public function __construct(
        ?array $allowedOrigins = null,
        ?array $allowedMethods = null,
        ?array $allowedHeaders = null,
        bool $allowCredentials = true,
        ?int $maxAge = null,
    ) {
        if ($allowedOrigins === null) {
            $allowedOrigins = array_values(array_filter(array_map(
                'trim',
                explode(',', (string) ($_ENV['CORS_ORIGINS'] ?? '')),
            ), static fn (string $origin): bool => $origin !== ''));
        }
        $this->allowedOrigins = array_values($allowedOrigins);

        if ($allowedMethods === null) {
            $allowedMethods = array_values(array_filter(array_map(
                static fn (string $method): string => strtoupper(trim($method)),
                explode(',', (string) ($_ENV['CORS_METHODS'] ?? '')),
            ), static fn (string $method): bool => $method !== ''));
        } else {
            $allowedMethods = array_values(array_filter(array_map(
                static fn (string $method): string => strtoupper(trim($method)),
                $allowedMethods,
            ), static fn (string $method): bool => $method !== ''));
        }
        $this->allowedMethods = $allowedMethods ?: ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

        if ($allowedHeaders === null) {
            $allowedHeaders = [
                'Content-Type',
                'Authorization',
                'X-Access-Token',
                'X-Requested-With',
                'Accept',
                'Origin',
            ];
            $legacyHeader = trim((string) ($_ENV['LEGACY_ACCESS_TOKEN_HEADER'] ?? ''));
            if ($legacyHeader !== '' && preg_match('/^[A-Za-z0-9-]+$/D', $legacyHeader) === 1) {
                $allowedHeaders[] = $legacyHeader;
            }
        }
        $this->allowedHeaders = array_values($allowedHeaders);
        $this->allowCredentials = $allowCredentials;
        $this->maxAge = max(0, $maxAge ?? (int) ($_ENV['CORS_MAX_AGE'] ?? 86400));
    }

    public function preflight(Request $request): ?Response
    {
        if (!$request->isMethod(Request::METHOD_OPTIONS)) {
            return null;
        }

        $origin = $request->headers->get('Origin');
        $status = $origin !== null && $this->isOriginAllowed($origin)
            ? Response::HTTP_NO_CONTENT
            : Response::HTTP_FORBIDDEN;

        return $this->apply($request, new Response('', $status));
    }

    public function apply(Request $request, Response $response): Response
    {
        $origin = $request->headers->get('Origin');
        if ($origin === null || !$this->isOriginAllowed($origin)) {
            return $response;
        }

        $response->headers->set('Access-Control-Allow-Origin', $origin);
        $this->appendVary($response, 'Origin');
        $response->headers->set('Access-Control-Allow-Methods', implode(', ', $this->allowedMethods));
        $response->headers->set('Access-Control-Allow-Headers', implode(', ', $this->allowedHeaders));
        $response->headers->set('Access-Control-Max-Age', (string) $this->maxAge);

        if ($this->allowCredentials) {
            $response->headers->set('Access-Control-Allow-Credentials', 'true');
        }

        return $response;
    }

    private function appendVary(Response $response, string $value): void
    {
        $existing = $response->headers->get('Vary');
        if ($existing === null || trim($existing) === '') {
            $response->headers->set('Vary', $value);
            return;
        }

        $tokens = array_map('trim', explode(',', $existing));
        foreach ($tokens as $token) {
            if (strcasecmp($token, $value) === 0 || $token === '*') {
                return;
            }
        }

        $tokens[] = $value;
        $response->headers->set('Vary', implode(', ', $tokens));
    }

    private function isOriginAllowed(string $origin): bool
    {
        if ($origin === '*' && $this->allowCredentials) {
            return false;
        }

        return in_array($origin, $this->allowedOrigins, true);
    }
}
