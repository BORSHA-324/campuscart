<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Upload security tests with real files from tests/fixtures.
 * PHP's is_uploaded_file()/move_uploaded_file() only work for real HTTP
 * uploads, so the test passes small replacements to the constructor.
 */
final class ImageUploaderTest extends TestCase
{
    private string $root;
    private string $fixtures;
    private ImageUploader $uploader;

    protected function setUp(): void
    {
        $this->fixtures = dirname(__DIR__) . '/fixtures';
        if (!is_file($this->fixtures . '/product-blue.png')) {
            require $this->fixtures . '/make-fixtures.php';
        }
        $this->root = sys_get_temp_dir() . '/cc-upload-' . bin2hex(random_bytes(4));
        mkdir($this->root);
        $this->uploader = new ImageUploader(
            $this->root,
            100 * 1024,
            fn (string $path): bool => is_file($path),
            fn (string $from, string $to): bool => copy($from, $to)
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/uploads/listings/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->root . '/uploads/listings');
        @rmdir($this->root . '/uploads');
        @rmdir($this->root);
    }

    private function file(string $fixture, ?string $name = null, int $error = UPLOAD_ERR_OK): array
    {
        $path = $this->fixtures . '/' . $fixture;
        return ['name' => $name ?? $fixture, 'tmp_name' => $path, 'error' => $error, 'size' => (int) @filesize($path)];
    }

    private function assertRejected(array $files, string $messagePart, int $slots = 6): void
    {
        try {
            $this->uploader->validate($files, $slots);
            $this->fail('Expected the upload to be rejected');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($messagePart, $e->getErrors()['images']);
        }
    }

    public function testValidPngIsAcceptedAndStoredUnderARandomName(): void
    {
        $valid = $this->uploader->validate([$this->file('product-blue.png', 'My Photo (1).PNG')], 6);
        $this->assertSame('png', $valid[0]['extension']);

        $paths = $this->uploader->store($valid);
        $this->assertMatchesRegularExpression('#^uploads/listings/[a-f0-9]{32}\.png$#', $paths[0]);
        $this->assertFileExists($this->root . '/' . $paths[0]);
        $this->assertStringNotContainsString('My Photo', $paths[0], 'The original name is never used');
    }

    public function testTextFileWithImageExtensionIsRejected(): void
    {
        $this->assertRejected([$this->file('not-an-image.jpg')], 'is not a real image');
    }

    public function testImageWithPhpCodeIsRejected(): void
    {
        $this->assertRejected([$this->file('polyglot.png')], 'contains code');
    }

    public function testExecutableExtensionIsRejectedEvenWithImageContent(): void
    {
        $this->assertRejected([$this->file('product-blue.png', 'shell.php')], 'is not a JPG, PNG, WebP or GIF');
        $this->assertRejected([$this->file('product-blue.png', 'photo.png.php')], 'is not a JPG, PNG, WebP or GIF');
    }

    public function testFileLargerThanTheLimitIsRejected(): void
    {
        $small = new ImageUploader($this->root, 1000, fn () => true, fn () => true);
        try {
            $small->validate([$this->file('product-blue.png')], 6);
            $this->fail('Expected rejection');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('larger than', $e->getErrors()['images']);
        }
    }

    public function testTooManyFilesAreRejected(): void
    {
        $this->assertRejected([$this->file('product-blue.png'), $this->file('product-green.png')], 'at most 1 more', 1);
        $this->assertRejected([$this->file('product-blue.png')], 'maximum number', 0);
    }

    public function testPhpUploadErrorsGiveFriendlyMessages(): void
    {
        $this->assertRejected([$this->file('product-blue.png', null, UPLOAD_ERR_INI_SIZE)], 'larger than');
        $this->assertRejected([$this->file('product-blue.png', null, UPLOAD_ERR_PARTIAL)], 'interrupted');
    }

    public function testFileThatWasNotUploadedIsRejected(): void
    {
        $strict = new ImageUploader($this->root, 100000, fn () => false, fn () => true);
        $this->expectException(ValidationException::class);
        $strict->validate([$this->file('product-blue.png')], 6);
    }

    public function testOneBadFileRejectsTheWholeBatch(): void
    {
        $this->assertRejected([$this->file('product-blue.png'), $this->file('not-an-image.jpg')], 'not-an-image.jpg');
        $this->assertDirectoryDoesNotExist($this->root . '/uploads', 'Nothing was stored');
    }

    public function testFailedMoveRemovesAlreadyStoredFiles(): void
    {
        $calls = 0;
        $flaky = new ImageUploader($this->root, 100000, fn () => true, function ($from, $to) use (&$calls) {
            return ++$calls === 1 ? copy($from, $to) : false;
        });
        $valid = $flaky->validate([$this->file('product-blue.png'), $this->file('product-green.png')], 6);
        try {
            $flaky->store($valid);
            $this->fail('Expected a RuntimeException');
        } catch (RuntimeException) {
            $this->assertSame([], glob($this->root . '/uploads/listings/*'));
        }
    }

    public function testDeleteOnlyTouchesFilesMatchingOurPattern(): void
    {
        $paths = $this->uploader->store($this->uploader->validate([$this->file('product-blue.png')], 6));
        $outside = $this->root . '/keep.txt';
        file_put_contents($outside, 'important');

        $this->uploader->deleteFiles(['keep.txt', '../keep.txt', 'uploads/listings/../../keep.txt', $paths[0]]);

        $this->assertFileExists($outside);
        $this->assertFileDoesNotExist($this->root . '/' . $paths[0]);
        unlink($outside);
    }

    public function testNormaliseFilesSkipsEmptyInputs(): void
    {
        $files = ImageUploader::normaliseFiles([
            'name'     => ['a.png', ''],
            'tmp_name' => ['/tmp/a', ''],
            'error'    => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE],
            'size'     => [10, 0],
        ]);
        $this->assertCount(1, $files);
        $this->assertSame('a.png', $files[0]['name']);
        $this->assertSame([], ImageUploader::normaliseFiles(null));
    }
}
