<?php

declare(strict_types=1);

namespace Horde\Composer\Test;

use Composer\Util\Filesystem;
use Horde\Composer\ConfigLinker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ConfigLinker::class)]
class ConfigCopyOwnershipTest extends TestCase
{
    private string $root;
    private string $local;
    private string $vendor;

    protected function setUp(): void
    {
        $fs = new Filesystem();
        $this->root = sys_get_temp_dir() . '/horde-copy-' . bin2hex(random_bytes(6));
        $this->local = $this->root . '/var/config/ingo';
        $this->vendor = $this->root . '/vendor/horde/ingo/config';
        $fs->ensureDirectoryExists($this->local);
        $fs->ensureDirectoryExists($this->vendor);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->removeDirectory($this->root);
    }

    public function testCopyModeLeavesPackagedDefaults(): void
    {
        $file = $this->vendor . '/backends.php';
        file_put_contents($file, '<?php // packaged defaults');
        (new ConfigLinker($this->root, 'copy'))->run();

        self::assertSame('<?php // packaged defaults', file_get_contents($file));
    }

    public function testCopyModeRemovesAnOrphanedCopyFromAnEarlierRun(): void
    {
        $local = $this->local . '/prefs-custom.php';
        $vendor = $this->vendor . '/prefs-custom.php';
        file_put_contents($local, '<?php // local preferences');
        (new ConfigLinker($this->root, 'copy'))->run();
        self::assertFileExists($vendor);

        unlink($local);
        (new ConfigLinker($this->root, 'copy'))->run();
        self::assertFileDoesNotExist($vendor);
    }

    public function testCopyModeLeavesAFileReplacedAfterCopying(): void
    {
        $local = $this->local . '/prefs-custom.php';
        $vendor = $this->vendor . '/prefs-custom.php';
        file_put_contents($local, '<?php // local preferences');
        (new ConfigLinker($this->root, 'copy'))->run();

        unlink($local);
        file_put_contents($vendor, '<?php // new vendor content');
        (new ConfigLinker($this->root, 'copy'))->run();

        self::assertSame('<?php // new vendor content', file_get_contents($vendor));
    }

    public function testInvalidCopyStateLeavesFilesIntact(): void
    {
        $file = $this->vendor . '/backends.php';
        file_put_contents($file, '<?php // packaged defaults');
        file_put_contents($this->root . '/var/config/.horde-config-copies-ingo.json', '{"backends.php":null}');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid config copy state for ingo');
        try {
            (new ConfigLinker($this->root, 'copy'))->run();
        } finally {
            self::assertFileExists($file);
        }
    }

    public function testMissingCopyDoesNotClaimAFileInstalledLater(): void
    {
        $local = $this->local . '/prefs-custom.php';
        $vendor = $this->vendor . '/prefs-custom.php';
        $data = '<?php // identical content';
        file_put_contents($local, $data);
        (new ConfigLinker($this->root, 'copy'))->run();

        unlink($local);
        unlink($vendor);
        (new ConfigLinker($this->root, 'copy'))->run();
        file_put_contents($vendor, $data);
        (new ConfigLinker($this->root, 'copy'))->run();

        self::assertSame($data, file_get_contents($vendor));
    }
}
