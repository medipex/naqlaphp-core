<?php

declare(strict_types=1);

use NaqlaPHP\Http\ApiResponse;
use NaqlaPHP\Http\ResponseSignal;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

if (!function_exists('generate_response')) {
    /**
     * Generate a JSON response and terminate the current route handler.
     */
    function generate_response(mixed $data, int $status = 200): never
    {
        respond(ApiResponse::json($data, $status));
    }
}

if (!function_exists('respond')) {
    /**
     * Complete the current route script with an HttpFoundation response.
     */
    function respond(Response $response): never
    {
        throw new ResponseSignal($response);
    }
}

if (!function_exists('request_json')) {
    /**
     * Decode a JSON request body once through HttpFoundation and require an
     * object or array payload before route scripts index it.
     *
     * @return array<mixed>
     */
    function request_json(Request $request): array
    {
        $content = $request->getContent();
        if (trim($content) === '') {
            return [];
        }

        try {
            $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            generate_response(['error' => 'Invalid JSON'], 400);
        }

        if (!is_array($data)) {
            generate_response(['error' => 'Invalid JSON'], 400);
        }

        return $data;
    }
}

if (!function_exists('rmdir_recursive')) {
    /**
     * Recursively remove a directory without following symbolic links.
     */
    function rmdir_recursive(string $dir): bool
    {
        if (is_link($dir)) {
            return unlink($dir);
        }

        if (!is_dir($dir)) {
            return false;
        }

        $items = scandir($dir);
        if ($items === false) {
            return false;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;
            if (is_link($path) || !is_dir($path)) {
                if (!unlink($path)) {
                    return false;
                }
            } elseif (!rmdir_recursive($path)) {
                return false;
            }
        }

        return rmdir($dir);
    }
}

if (!function_exists('custom_str_slug')) {
    /**
     * Generate a slug string with custom rules for Arabic and Latin text.
     */
    function custom_str_slug(string $text, string $divider = '-'): string
    {
        $text = mb_substr($text, 0, 75, 'UTF-8');

        if (preg_match('/\p{Arabic}/u', $text) === 1) {
            $text = preg_replace('/[^\p{Arabic}\p{N}\s]/u', '', $text) ?? '';
            $text = preg_replace('/\s+/u', $divider, $text) ?? '';
            return trim($text, $divider);
        }

        return str_slug($text, $divider);
    }
}
