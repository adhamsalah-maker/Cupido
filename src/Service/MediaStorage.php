<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class MediaStorage
{
    public const DRIVER_LOCAL = 'local';
    public const DRIVER_SUPABASE = 'supabase';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly Packages $packages,
        private readonly string $storageDriver,
        private readonly string $photosDirectory,
        private readonly string $identityDocumentsDir,
        private readonly string $supabaseUrl,
        private readonly string $supabaseServiceRoleKey,
        private readonly string $supabasePhotosBucket,
        private readonly string $supabaseIdentityBucket,
        private readonly int $signedUrlTtl,
    ) {
    }

    public function uploadProfilePhoto(UploadedFile $file, string $storedPath): string
    {
        if ($this->usesSupabase()) {
            $this->uploadToSupabase($file, $this->supabasePhotosBucket, $storedPath);

            return $storedPath;
        }

        $this->storeLocally($file, $this->photosDirectory, $storedPath);

        return $storedPath;
    }

    public function uploadProfilePhotoFromPath(string $sourcePath, string $storedPath): string
    {
        if ($this->usesSupabase()) {
            $this->uploadPathToSupabase($sourcePath, $this->supabasePhotosBucket, $storedPath);

            return $storedPath;
        }

        $this->copyLocally($sourcePath, $this->photosDirectory, $storedPath);

        return $storedPath;
    }

    public function uploadIdentityDocument(UploadedFile $file, string $storedPath): string
    {
        if ($this->usesSupabase()) {
            $this->uploadToSupabase($file, $this->supabaseIdentityBucket, $storedPath);

            return $storedPath;
        }

        $this->storeLocally($file, $this->identityDocumentsDir, $storedPath);

        return $storedPath;
    }

    public function uploadIdentityDocumentFromPath(string $sourcePath, string $storedPath): string
    {
        if ($this->usesSupabase()) {
            $this->uploadPathToSupabase($sourcePath, $this->supabaseIdentityBucket, $storedPath);

            return $storedPath;
        }

        $this->copyLocally($sourcePath, $this->identityDocumentsDir, $storedPath);

        return $storedPath;
    }

    public function deleteProfilePhoto(?string $storedPath): void
    {
        $storedPath = trim((string) $storedPath);
        if ($storedPath === '') {
            return;
        }

        if ($this->usesSupabase()) {
            $this->deleteFromSupabase($this->supabasePhotosBucket, $storedPath);

            return;
        }

        $path = $this->photosDirectory . DIRECTORY_SEPARATOR . $storedPath;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function deleteIdentityDocument(?string $storedPath): void
    {
        $storedPath = trim((string) $storedPath);
        if ($storedPath === '') {
            return;
        }

        if ($this->usesSupabase()) {
            $this->deleteFromSupabase($this->supabaseIdentityBucket, $storedPath);

            return;
        }

        $path = $this->identityDocumentsDir . DIRECTORY_SEPARATOR . $storedPath;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function getPublicPhotoUrl(?string $storedPath): ?string
    {
        $storedPath = trim((string) $storedPath);
        if ($storedPath === '') {
            return null;
        }

        if ($this->isAbsoluteUrl($storedPath)) {
            return $storedPath;
        }

        if ($this->usesSupabase()) {
            return rtrim($this->supabaseUrl, '/')
                . '/storage/v1/object/public/'
                . rawurlencode($this->supabasePhotosBucket)
                . '/'
                . $this->encodeObjectPath($storedPath);
        }

        return $this->packages->getUrl('uploads/photos/' . ltrim($storedPath, '/'));
    }

    public function getPublicPhotoBaseUrl(): string
    {
        if ($this->usesSupabase()) {
            return rtrim($this->supabaseUrl, '/')
                . '/storage/v1/object/public/'
                . rawurlencode($this->supabasePhotosBucket)
                . '/';
        }

        return $this->packages->getUrl('uploads/photos/');
    }

    public function getIdentityDocumentFilesystemPath(string $storedPath): ?string
    {
        if ($this->usesSupabase()) {
            return null;
        }

        return $this->identityDocumentsDir . DIRECTORY_SEPARATOR . ltrim($storedPath, '/');
    }

    public function createIdentityDocumentAccessUrl(string $storedPath): ?string
    {
        if (!$this->usesSupabase()) {
            return null;
        }

        $response = $this->httpClient->request(
            'POST',
            rtrim($this->supabaseUrl, '/')
                . '/storage/v1/object/sign/'
                . rawurlencode($this->supabaseIdentityBucket)
                . '/'
                . $this->encodeObjectPath($storedPath),
            [
                'headers' => $this->getSupabaseHeaders(),
                'json' => ['expiresIn' => $this->signedUrlTtl],
            ]
        );

        $statusCode = $response->getStatusCode();
        if ($statusCode >= 400) {
            throw new \RuntimeException('Impossible de générer une URL signée pour le document.');
        }

        $data = $response->toArray(false);
        $signedPath = $data['signedURL'] ?? null;
        if (!is_string($signedPath) || $signedPath === '') {
            throw new \RuntimeException('Réponse Supabase invalide lors de la génération de l’URL signée.');
        }

        return rtrim($this->supabaseUrl, '/') . '/storage/v1' . $signedPath;
    }

    public function isRemoteStorageEnabled(): bool
    {
        return $this->usesSupabase();
    }

    private function storeLocally(UploadedFile $file, string $directory, string $storedPath): void
    {
        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $file->move($directory, $storedPath);
    }

    private function copyLocally(string $sourcePath, string $directory, string $storedPath): void
    {
        if (!is_file($sourcePath)) {
            throw new \RuntimeException(sprintf('Fichier source introuvable : %s', $sourcePath));
        }

        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $destination = $directory . DIRECTORY_SEPARATOR . ltrim($storedPath, DIRECTORY_SEPARATOR);
        if (realpath($sourcePath) === realpath($destination)) {
            return;
        }

        if (!@copy($sourcePath, $destination)) {
            throw new \RuntimeException(sprintf('Impossible de copier le fichier vers %s', $destination));
        }
    }

    private function uploadToSupabase(UploadedFile $file, string $bucket, string $storedPath): void
    {
        $stream = fopen($file->getPathname(), 'rb');
        if ($stream === false) {
            throw new \RuntimeException('Impossible de lire le fichier à envoyer.');
        }

        $response = $this->uploadStreamToSupabase(
            $stream,
            $bucket,
            $storedPath,
            $file->getMimeType() ?: 'application/octet-stream'
        );

        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException('Impossible d’envoyer le fichier vers Supabase Storage.');
        }
    }

    private function uploadPathToSupabase(string $sourcePath, string $bucket, string $storedPath): void
    {
        if (!is_file($sourcePath)) {
            throw new \RuntimeException(sprintf('Fichier source introuvable : %s', $sourcePath));
        }

        $stream = fopen($sourcePath, 'rb');
        if ($stream === false) {
            throw new \RuntimeException('Impossible de lire le fichier à synchroniser.');
        }

        $mimeType = mime_content_type($sourcePath) ?: 'application/octet-stream';
        $response = $this->uploadStreamToSupabase($stream, $bucket, $storedPath, $mimeType);

        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException('Impossible de synchroniser le fichier vers Supabase Storage.');
        }
    }

    private function uploadStreamToSupabase($stream, string $bucket, string $storedPath, string $contentType)
    {
        $response = $this->httpClient->request(
            'POST',
            rtrim($this->supabaseUrl, '/')
                . '/storage/v1/object/'
                . rawurlencode($bucket)
                . '/'
                . $this->encodeObjectPath($storedPath),
            [
                'headers' => $this->getSupabaseHeaders([
                    'Content-Type' => $contentType,
                    'x-upsert' => 'true',
                    'cache-control' => '3600',
                ]),
                'body' => $stream,
            ]
        );

        return $response;
    }

    private function deleteFromSupabase(string $bucket, string $storedPath): void
    {
        $response = $this->httpClient->request(
            'DELETE',
            rtrim($this->supabaseUrl, '/') . '/storage/v1/object/' . rawurlencode($bucket),
            [
                'headers' => $this->getSupabaseHeaders(),
                'json' => ['prefixes' => [$storedPath]],
            ]
        );

        $statusCode = $response->getStatusCode();
        if ($statusCode >= 400 && $statusCode !== 404) {
            throw new \RuntimeException('Impossible de supprimer le fichier depuis Supabase Storage.');
        }
    }

    private function getSupabaseHeaders(array $extraHeaders = []): array
    {
        return array_merge([
            'Authorization' => 'Bearer ' . $this->supabaseServiceRoleKey,
            'apikey' => $this->supabaseServiceRoleKey,
        ], $extraHeaders);
    }

    private function usesSupabase(): bool
    {
        return $this->storageDriver === self::DRIVER_SUPABASE
            && $this->supabaseUrl !== ''
            && $this->supabaseServiceRoleKey !== '';
    }

    private function encodeObjectPath(string $path): string
    {
        $segments = array_map(
            static fn (string $segment): string => rawurlencode($segment),
            array_filter(explode('/', ltrim($path, '/')), static fn (string $segment): bool => $segment !== '')
        );

        return implode('/', $segments);
    }

    private function isAbsoluteUrl(string $path): bool
    {
        return str_starts_with($path, 'http://') || str_starts_with($path, 'https://');
    }
}
