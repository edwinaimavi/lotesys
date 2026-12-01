<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

class InvoiceArtifactService
{
    public const MINIMUM_PDF_BYTES = 100;

    private const SIGNATURE_SCAN_BYTES = 1024;

    private const MAX_SIGNATURE_OFFSET = 16;

    public function isValidPdfBinary(string $content): bool
    {
        if ($content === '' || strlen($content) <= self::MINIMUM_PDF_BYTES) {
            return false;
        }

        $position = strpos(substr($content, 0, self::SIGNATURE_SCAN_BYTES), '%PDF-');

        return $position !== false && $position <= self::MAX_SIGNATURE_OFFSET;
    }

    public function storeValidInvoicePdf(string $path, string $content): string
    {
        $path = $this->normalizePublicPath($path);

        if (! $path || ! $this->isValidPdfBinary($content)) {
            throw new RuntimeException('El contenido recibido no es un PDF válido.');
        }

        $disk = Storage::disk('public');

        try {
            if ($disk->put($path, $content) !== true) {
                throw new RuntimeException('No se pudo escribir el archivo PDF.');
            }

            if (! $this->isStoredPdfValid($path)) {
                throw new RuntimeException('El PDF persistido está vacío o es inválido.');
            }
        } catch (\Throwable $e) {
            if ($disk->exists($path)) {
                $disk->delete($path);
            }

            throw $e;
        }

        return $path;
    }

    public function resolveValidPdfPath(?string $path): ?string
    {
        $path = $this->normalizePublicPath($path);

        return $path && $this->isStoredPdfValid($path) ? $path : null;
    }

    public function isStoredPdfValid(?string $path): bool
    {
        $path = $this->normalizePublicPath($path);

        if (! $path) {
            return false;
        }

        $disk = Storage::disk('public');

        try {
            if (! $disk->exists($path) || $disk->size($path) <= self::MINIMUM_PDF_BYTES) {
                return false;
            }

            $stream = $disk->readStream($path);

            if (! is_resource($stream)) {
                return false;
            }

            try {
                $header = fread($stream, self::SIGNATURE_SCAN_BYTES);
            } finally {
                fclose($stream);
            }

            if (! is_string($header)) {
                return false;
            }

            $position = strpos($header, '%PDF-');

            return $position !== false && $position <= self::MAX_SIGNATURE_OFFSET;
        } catch (\Throwable) {
            return false;
        }
    }

    public function normalizePublicPath(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $path = trim(str_replace('\\', '/', $path));
        $path = preg_replace('#^https?://[^/]+/#', '', $path);

        foreach ([
            'storage/app/public/',
            'app/public/',
            'public/storage/',
            'storage/',
            'public/',
        ] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $path = substr($path, strlen($prefix));
                break;
            }
        }

        return ltrim($path, '/');
    }
}
