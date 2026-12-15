<?php

declare(strict_types=1);

namespace Horde\Composer\Test;

use Horde\Composer\TemplateRenderer;
use ParseError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class RegistrySnippetTemplatesTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function pathStyleProvider(): array
    {
        return [
            'POSIX' => ['/srv/horde', '/'],
            'Windows' => ['X:\\xampp\\www\\horde6', '\\'],
            'Windows with trailing backslash' => ['X:\\xampp\\www\\horde6\\', '\\'],
            'POSIX with apostrophe' => ["/home/o'brien/horde", '/'],
            'Windows with apostrophe' => ["C:\\Users\\O'Brien\\horde", '\\'],
            'Windows trailing backslash and apostrophe' => ["C:\\Users\\O'Brien\\horde\\", '\\'],
        ];
    }

    #[DataProvider('pathStyleProvider')]
    public function testBaseSnippetParsesAndPreservesValues(string $baseDir, string $ds): void
    {
        $webDir = $baseDir . $ds . 'web';
        $appFileroot = $webDir . $ds . "o'brien";
        $webrootUri = "/tenant/o'brien/";
        $appWebroot = "/apps/o'brien";
        $code = $this->render('00-horde.php', [
            'mode' => 'copy',
            'webrootUri' => $webrootUri,
            'appFileroot' => $appFileroot,
            'appWebroot' => $appWebroot,
        ]);

        $vars = $this->includeBaseSnippet($code);
        $this->assertSame($webrootUri, $vars['deployment_webroot']);
        $this->assertSame($appFileroot, $vars['app_fileroot']);
        $this->assertSame($appWebroot, $vars['app_webroot']);
    }

    #[DataProvider('pathStyleProvider')]
    public function testHordeSnippetParsesAndPreservesValues(string $baseDir, string $ds): void
    {
        $webDir = $baseDir . $ds . 'web';
        $appInVendorDir = $baseDir . $ds . 'vendor' . $ds . 'horde' . $ds . 'horde' . $ds;
        $webrootUri = "/tenant/o'brien/";
        $registry = $this->includeRegistrySnippet('01-location-horde.php', [
            'appInVendorDir' => $appInVendorDir,
            'webrootUri' => $webrootUri,
            'webDir' => $webDir,
            'ds' => $ds,
        ]);

        $this->assertSame([
            'fileroot' => $appInVendorDir,
            'templates' => $appInVendorDir . 'templates' . $ds,
            'webroot' => $webrootUri . 'horde/',
            'jsfs' => $webDir . $ds . 'js' . $ds . 'horde' . $ds,
            'jsuri' => $webrootUri . 'js/horde',
            'staticfs' => $webDir . $ds . 'static' . $ds,
            'staticuri' => $webrootUri . 'static/',
            'themesfs' => $webDir . $ds . 'themes' . $ds . 'horde' . $ds,
            'themesuri' => $webrootUri . 'themes/horde',
        ], $registry->applications['horde']);
    }

    #[DataProvider('pathStyleProvider')]
    public function testApplicationSnippetParsesAndPreservesValues(string $baseDir, string $ds): void
    {
        $appName = 'imp';
        $webDir = $baseDir . $ds . 'web';
        $appInVendorDir = $baseDir . $ds . 'vendor' . $ds . 'horde' . $ds . $appName . $ds;
        $webrootUri = "/tenant/o'brien/";
        $registry = $this->includeRegistrySnippet('02-location-app.php', [
            'appName' => $appName,
            'appInVendorDir' => $appInVendorDir,
            'webrootUri' => $webrootUri,
            'webDir' => $webDir,
            'ds' => $ds,
        ]);

        $this->assertSame([
            'fileroot' => $appInVendorDir,
            'templates' => $appInVendorDir . 'templates' . $ds,
            'themesfs' => $webDir . $ds . 'themes' . $ds . $appName . $ds,
            'jsfs' => $webDir . $ds . 'js' . $ds . $appName . $ds,
            'webroot' => $webrootUri . $appName . '/',
            'jsuri' => $webrootUri . 'js/' . $appName,
            'themesuri' => $webrootUri . 'themes/' . $appName,
        ], $registry->applications[$appName]);
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function render(string $template, array $vars): string
    {
        return (new TemplateRenderer())->render(
            dirname(__DIR__) . '/templates/registry/' . $template,
            $vars,
        );
    }

    private function includeRegistrySnippet(string $template, array $vars): object
    {
        $code = $this->render($template, $vars);
        $this->assertParses($code);

        $registry = new class {
            public array $applications = [];
        };
        $this->withTemporarySnippet($code, static function (string $file) use ($registry): void {
            (function () use ($file): void {
                include $file;
            })->call($registry);
        });

        return $registry;
    }

    /**
     * @return array{deployment_webroot: string, app_fileroot: string, app_webroot: string}
     */
    private function includeBaseSnippet(string $code): array
    {
        $this->assertParses($code);
        return $this->withTemporarySnippet(
            $code,
            static fn(string $file): array => (static function (string $file): array {
                include $file;
                return compact('deployment_webroot', 'app_fileroot', 'app_webroot');
            })($file),
        );
    }

    private function assertParses(string $code): void
    {
        try {
            token_get_all($code, TOKEN_PARSE);
        } catch (ParseError $error) {
            $this->fail('Generated registry snippet is invalid PHP: ' . $error->getMessage() . "\n" . $code);
        }
        $this->addToAssertionCount(1);
    }

    private function withTemporarySnippet(string $code, callable $callback): mixed
    {
        $file = tempnam(sys_get_temp_dir(), 'horde-registry-snippet-');
        if ($file === false) {
            $this->fail('Unable to create a temporary registry snippet.');
        }

        try {
            if (file_put_contents($file, $code) === false) {
                $this->fail('Unable to write the temporary registry snippet.');
            }
            return $callback($file);
        } finally {
            unlink($file);
        }
    }
}
