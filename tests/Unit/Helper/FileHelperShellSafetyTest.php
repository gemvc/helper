<?php

declare(strict_types=1);

namespace Tests\Unit\Helper;

use Gemvc\Helper\CryptHelper;
use Gemvc\Helper\FileHelper;
use PHPUnit\Framework\TestCase;

/**
 * Filesystem operations must treat metacharacters as part of the filename.
 * Every path stays inside the test's temporary directory.
 */
class FileHelperShellSafetyTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gemvc_fh_' . uniqid('', true);
        mkdir($this->tempDir, 0700, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->tempDir);
        parent::tearDown();
    }

    public function testMoveTreatsShellMetacharactersAsLiteralFilename(): void
    {
        $marker = $this->tempDir . DIRECTORY_SEPARATOR . 'MARKER';
        $unrelated = $this->path('unrelated.txt');
        file_put_contents($unrelated, 'keep');
        $source = $this->path('x$(touch MARKER).txt');
        file_put_contents($source, 'payload');
        $destination = $this->path('out.txt');

        $previous = getcwd();
        chdir($this->tempDir);
        try {
            $helper = new FileHelper($source, $destination);
            $this->assertTrue($helper->move());
        } finally {
            if (is_string($previous)) {
                chdir($previous);
            }
        }

        $this->assertFileDoesNotExist($marker);
        $this->assertSame('keep', file_get_contents($unrelated));
        $this->assertFileDoesNotExist($source);
        $this->assertSame('payload', file_get_contents($destination));
    }

    public function testDeleteDoesNotExecuteFilenameAsShell(): void
    {
        $marker = $this->tempDir . DIRECTORY_SEPARATOR . 'MARKER';
        $unrelated = $this->path('unrelated.txt');
        file_put_contents($unrelated, 'keep');
        $source = $this->path('x$(touch MARKER).txt');
        file_put_contents($source, 'payload');

        $previous = getcwd();
        chdir($this->tempDir);
        try {
            $helper = new FileHelper($source);
            $this->assertTrue($helper->delete());
        } finally {
            if (is_string($previous)) {
                chdir($previous);
            }
        }

        $this->assertFileDoesNotExist($marker);
        $this->assertFileDoesNotExist($source);
        $this->assertSame('keep', file_get_contents($unrelated));
    }

    public function testCopyAndMoveAcceptSpacesQuotesAndUnicode(): void
    {
        $source = $this->path('my file "quote" café.txt');
        file_put_contents($source, 'spaced');
        $copied = $this->path('copy target.txt');
        $moved = $this->path('moved target.txt');

        $copier = new FileHelper($source, $copied);
        $this->assertTrue($copier->copy());
        $this->assertSame('spaced', file_get_contents($copied));
        $this->assertSame('spaced', file_get_contents($source));

        $mover = new FileHelper($source, $moved);
        $this->assertTrue($mover->move());
        $this->assertFileDoesNotExist($source);
        $this->assertSame('spaced', file_get_contents($moved));
    }

    public function testMoveReplacesExistingDestinationFileOnly(): void
    {
        $source = $this->path('source.txt');
        $destination = $this->path('dest.txt');
        $other = $this->path('other.txt');
        file_put_contents($source, 'new');
        file_put_contents($destination, 'old');
        file_put_contents($other, 'stay');

        $helper = new FileHelper($source, $destination);
        $this->assertTrue($helper->move());
        $this->assertSame('new', file_get_contents($destination));
        $this->assertSame('stay', file_get_contents($other));
        $this->assertFileDoesNotExist($source);
    }

    public function testDeleteDoesNotRemoveDirectoryOrSymlinkTarget(): void
    {
        $directory = $this->path('folder');
        mkdir($directory);
        file_put_contents($directory . DIRECTORY_SEPARATOR . 'inside.txt', 'inside');
        $directoryHelper = new FileHelper($directory);
        $this->assertFalse($directoryHelper->delete());
        $this->assertDirectoryExists($directory);
        $this->assertSame('inside', file_get_contents($directory . DIRECTORY_SEPARATOR . 'inside.txt'));

        $target = $this->path('target.txt');
        file_put_contents($target, 'target');
        $link = $this->path('link.txt');
        symlink($target, $link);
        $linkHelper = new FileHelper($link);
        $this->assertTrue($linkHelper->delete());
        $this->assertFileDoesNotExist($link);
        $this->assertSame('target', file_get_contents($target));
    }

    public function testMissingSourceAndFailedMoveLeaveFilesUntouched(): void
    {
        $missing = $this->path('missing.txt');
        $helper = new FileHelper($missing, $this->path('out.txt'));
        $this->assertFalse($helper->move());
        $this->assertNotNull($helper->error);

        $source = $this->path('source.txt');
        file_put_contents($source, 'body');
        $blocked = $this->path('blocked');
        mkdir($blocked);
        $mover = new FileHelper($source, $blocked);
        $this->assertFalse($mover->move());
        $this->assertSame('body', file_get_contents($source));
        $this->assertDirectoryExists($blocked);
    }

    public function testMoveAndEncryptRemovesSourceOnlyAfterEncryptionSucceeds(): void
    {
        if (!extension_loaded('openssl')) {
            $this->markTestSkipped('openssl is required for FileHelper encryption');
        }

        $source = $this->path('plain.txt');
        $destination = $this->path('secret.txt');
        file_put_contents($source, 'transfer-me');

        $withoutSecret = new FileHelper($source, $destination);
        $withoutSecret->secret = null;
        $this->assertFalse($withoutSecret->moveAndEncrypt());
        $this->assertSame('transfer-me', file_get_contents($source));
        $this->assertFileDoesNotExist($destination);

        $secret = 'helper-file-secret';
        $withSecret = new FileHelper($source, $destination);
        $withSecret->secret = $secret;
        $this->assertTrue($withSecret->moveAndEncrypt());
        $this->assertFileDoesNotExist($source);
        $stored = file_get_contents($destination);
        $this->assertIsString($stored);
        $this->assertSame('transfer-me', CryptHelper::decryptString($stored, $secret));
    }

    private function path(string $name): string
    {
        return $this->tempDir . DIRECTORY_SEPARATOR . $name;
    }

    private function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        $entries = scandir($path);
        if ($entries === false) {
            return;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $this->removeTree($path . DIRECTORY_SEPARATOR . $entry);
        }
        @rmdir($path);
    }
}
