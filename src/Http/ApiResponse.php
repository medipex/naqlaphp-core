<?php
declare(strict_types=1);

namespace NaqlaPHP\Http;

use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;

final class ApiResponse
{
    /**
     * Preserve the API's existing json_encode() representation while making
     * encoding failures explicit instead of emitting an empty response body.
     *
     * @param array<string, string|list<string>> $headers
     * @throws JsonException
     */
    public static function json(mixed $data, int $status = 200, array $headers = []): JsonResponse
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR);
        if (!array_key_exists('content-type', array_change_key_case($headers, CASE_LOWER))) {
            $headers['Content-Type'] = 'application/json; charset=utf-8';
        }

        return JsonResponse::fromJsonString($json, $status, $headers);
    }

    /**
     * Build a success envelope. Pass an already translated message.
     *
     * @param array<mixed>|null $meta
     * @param array<string, string|list<string>> $headers
     * @throws JsonException
     */
    public static function success(
        string $code,
        string $message,
        mixed $data = null,
        int $status = 200,
        ?array $meta = null,
        array $headers = [],
    ): JsonResponse {
        return self::json([
            'success' => true,
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'errors' => null,
            'meta' => $meta,
        ], $status, $headers);
    }

    /**
     * Build an error envelope. Codes remain stable across locales.
     *
     * @param array<int|string, string|list<string>>|null $errors Translated field errors or general messages.
     * @param array<mixed>|null $meta
     * @param array<string, string|list<string>> $headers
     * @throws JsonException
     */
    public static function error(
        string $code,
        string $message,
        ?array $errors = null,
        int $status = 400,
        ?array $meta = null,
        array $headers = [],
    ): JsonResponse {
        return self::json([
            'success' => false,
            'code' => $code,
            'message' => $message,
            'data' => null,
            'errors' => self::normalizeErrors($errors),
            'meta' => $meta,
        ], $status, $headers);
    }

    /** @return array<string, list<string>>|null */
    private static function normalizeErrors(?array $errors): ?array
    {
        if ($errors === null || $errors === []) {
            return null;
        }

        $normalized = [];
        foreach ($errors as $field => $messages) {
            $field = is_int($field) ? '_general' : $field;
            $messages = is_array($messages) ? array_values($messages) : [$messages];
            $normalized[$field] = array_merge($normalized[$field] ?? [], $messages);
        }

        return $normalized;
    }
}
