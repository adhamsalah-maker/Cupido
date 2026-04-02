<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\MediaStorage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Asset\PathPackage;
use Symfony\Component\Asset\VersionStrategy\EmptyVersionStrategy;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class MediaStorageTest extends TestCase
{
    private string $photosDir;
    private string $identityDir;

    protected function setUp(): void
    {
        $baseDir = sys_get_temp_dir() . '/cupido-media-storage-' . bin2hex(random_bytes(6));
        $this->photosDir = $baseDir . '/photos';
        $this->identityDir = $baseDir . '/identity';

        mkdir($this->photosDir, 0777, true);
        mkdir($this->identityDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory(dirname($this->photosDir));
    }

    public function testGetPublicPhotoUrlReturnsLocalAssetPath(): void
    {
        $storage = $this->createLocalStorage();

        self::assertSame('/uploads/photos/avatar.jpg', $storage->getPublicPhotoUrl('avatar.jpg'));
    }

    public function testGetPublicPhotoUrlReturnsSupabasePublicUrl(): void
    {
        $storage = $this->createSupabaseStorage();

        self::assertSame(
            'https://example.supabase.co/storage/v1/object/public/profile-photos/avatar.jpg',
            $storage->getPublicPhotoUrl('avatar.jpg')
        );
    }

    public function testCreateIdentityDocumentAccessUrlReturnsSignedUrl(): void
    {
        $client = new MockHttpClient([
            new MockResponse('{"signedURL":"/object/sign/identity-documents/document.pdf?token=abc"}', ['http_code' => 200]),
        ]);

        $storage = $this->createSupabaseStorage($client);

        self::assertSame(
            'https://example.supabase.co/storage/v1/object/sign/identity-documents/document.pdf?token=abc',
            $storage->createIdentityDocumentAccessUrl('document.pdf')
        );
    }

    public function testUploadProfilePhotoFromPathCopiesFileLocally(): void
    {
        $sourcePath = dirname($this->photosDir) . '/source-photo.jpg';
        file_put_contents($sourcePath, 'image-content');

        $storage = $this->createLocalStorage();
        $storage->uploadProfilePhotoFromPath($sourcePath, 'copied-photo.jpg');

        self::assertFileExists($this->photosDir . '/copied-photo.jpg');
        self::assertSame('image-content', file_get_contents($this->photosDir . '/copied-photo.jpg'));
    }

    public function testDeleteIdentityDocumentRemovesLocalFile(): void
    {
        $path = $this->identityDir . '/doc.pdf';
        file_put_contents($path, 'pdf-content');

        $storage = $this->createLocalStorage();
        $storage->deleteIdentityDocument('doc.pdf');

        self::assertFileDoesNotExist($path);
    }

    private function createLocalStorage(?MockHttpClient $client = null): MediaStorage
    {
        return new MediaStorage(
            $client ?? new MockHttpClient(),
            $this->createPackages(),
            MediaStorage::DRIVER_LOCAL,
            $this->photosDir,
            $this->identityDir,
            '',
            '',
            'profile-photos',
            'identity-documents',
            300,
        );
    }

    private function createSupabaseStorage(?MockHttpClient $client = null): MediaStorage
    {
        return new MediaStorage(
            $client ?? new MockHttpClient(),
            $this->createPackages(),
            MediaStorage::DRIVER_SUPABASE,
            $this->photosDir,
            $this->identityDir,
            'https://example.supabase.co',
            'service-role-key',
            'profile-photos',
            'identity-documents',
            300,
        );
    }

    private function createPackages(): Packages
    {
        return new Packages(new PathPackage('/', new EmptyVersionStrategy()));
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = scandir($directory);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
                continue;
            }

            @unlink($path);
        }

        @rmdir($directory);
    }
}
