<?php
declare(strict_types=1);

namespace NaqlaPHP\Http;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

/**
 * Adapts HttpFoundation uploads to the legacy $_FILES shape expected by the
 * existing feature validators and upload helper during their staged migration.
 */
final class UploadedFiles
{
    /**
     * @return array<string, mixed>
     */
    public static function legacy(Request $request): array
    {
        $legacy = [];

        foreach ($request->files->all() as $field => $upload) {
            if ($upload instanceof UploadedFile) {
                $legacy[$field] = self::fileData($upload);
                continue;
            }

            if (is_array($upload)) {
                $legacy[$field] = [
                    'name' => self::map($upload, static fn (UploadedFile $file): string => $file->getClientOriginalName()),
                    'type' => self::map($upload, static fn (UploadedFile $file): string => $file->getClientMimeType()),
                    'tmp_name' => self::map($upload, static fn (UploadedFile $file): string => $file->getPathname()),
                    'error' => self::map($upload, static fn (UploadedFile $file): int => $file->getError()),
                    'size' => self::map($upload, static fn (UploadedFile $file): int => self::fileSize($file)),
                ];
            }
        }

        return $legacy;
    }

    /**
     * @return array{name: string, type: string, tmp_name: string, error: int, size: int}
     */
    private static function fileData(UploadedFile $file): array
    {
        return [
            'name' => $file->getClientOriginalName(),
            'type' => $file->getClientMimeType(),
            'tmp_name' => $file->getPathname(),
            'error' => $file->getError(),
            'size' => self::fileSize($file),
        ];
    }

    private static function fileSize(UploadedFile $file): int
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            return 0;
        }

        $size = $file->getSize();
        return is_int($size) ? $size : 0;
    }

    /**
     * @param array<mixed> $files
     * @return array<mixed>
     */
    private static function map(array $files, callable $extract): array
    {
        $values = [];

        foreach ($files as $key => $file) {
            if ($file instanceof UploadedFile) {
                $values[$key] = $extract($file);
            } elseif (is_array($file)) {
                $values[$key] = self::map($file, $extract);
            }
        }

        return $values;
    }
}
