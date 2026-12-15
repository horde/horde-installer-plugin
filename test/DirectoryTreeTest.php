<?php

declare(strict_types=1);

namespace Horde\Composer\Test;

use Horde\Composer\DirectoryTree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DirectoryTree::class)]
class DirectoryTreeTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function vendorDirectories(): iterable
    {
        yield 'forward slashes on Windows' => ['C:/projects/horde/vendor', 'C:/projects/horde/vendor'];
        yield 'backslashes on Windows' => ['C:\projects\horde\vendor', 'C:\projects\horde\vendor'];
        yield 'UNC path' => ['\\\\server\share\vendor', '\\\\server\share\vendor'];
        yield 'custom POSIX directory' => ['/srv/libraries', '/srv/libraries'];
        yield 'relative directory' => ['local/dependencies', rtrim((string) getcwd(), '/\\') . '/local/dependencies'];
    }

    #[DataProvider('vendorDirectories')]
    public function testConfiguredVendorDirectory(string $configured, string $expected): void
    {
        $tree = new DirectoryTree('.');
        $tree->withVendorDir($configured);

        self::assertSame($expected, $tree->getVendorDir());
    }

    public function testEmptyVendorDirectoryRestoresDefault(): void
    {
        $tree = new DirectoryTree('.');
        $tree->withVendorDir('/srv/libraries')->withVendorDir('');

        self::assertSame(getcwd() . '/vendor', $tree->getVendorDir());
    }
}
