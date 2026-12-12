<?php

declare(strict_types=1);

namespace Horde\Composer\Test;

use Composer\Json\JsonFile;
use Horde\Composer\JsonObjectPreserver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * @author     Torben Dannhauer <torben@dannhauer.de>
 * @license    https://opensource.org/licenses/MIT MIT
 * @category   Horde
 * @package    HordeInstallerPlugin
 * @subpackage UnitTests
 */
#[CoversClass(JsonObjectPreserver::class)]
class JsonObjectPreserverTest extends TestCase
{
    /**
     * A root composer.json with every kind of empty value the Composer
     * schema distinguishes: empty objects at the top level, nested inside
     * autoload and config, inside extra, and genuine empty arrays.
     */
    private const DOCUMENT = <<<'JSON'
        {
            "name": "example/project",
            "description": "Example root project",
            "type": "project",
            "keywords": [],
            "repositories": [],
            "require": {
                "php": "^8.2"
            },
            "require-dev": {},
            "conflict": {},
            "suggest": {},
            "support": {},
            "archive": {},
            "php-ext": {},
            "autoload": {},
            "autoload-dev": {
                "psr-4": {},
                "psr-0": {},
                "classmap": [],
                "files": [],
                "exclude-from-classmap": []
            },
            "config": {
                "allow-plugins": {},
                "platform": {},
                "preferred-install": {},
                "http-basic": {},
                "github-oauth": {},
                "bearer": {},
                "audit": {
                    "ignore": [],
                    "abandoned": "report"
                },
                "sort-packages": false
            },
            "scripts": {
                "post-install-cmd": [],
                "post-update-cmd": "echo done"
            },
            "scripts-descriptions": {},
            "scripts-aliases": {},
            "extra": {
                "branch-alias": {},
                "horde-registry": {
                    "global": {}
                }
            }
        }
        JSON;

    public function testRestoresEmptyRequireDevObject(): void
    {
        // The case from horde/horde-installer-plugin#33.
        $data = JsonObjectPreserver::restore(
            ['require-dev' => []],
            json_decode('{"require-dev": {}}'),
        );

        $this->assertSame('{"require-dev":{}}', json_encode($data));
    }

    public function testRestoresObjectsRegardlessOfKeyName(): void
    {
        $data = $this->roundTrip();

        // Top-level keys that no allowlist covered.
        $this->assertInstanceOf(stdClass::class, $data['support']);
        $this->assertInstanceOf(stdClass::class, $data['archive']);
        $this->assertInstanceOf(stdClass::class, $data['php-ext']);
        $this->assertInstanceOf(stdClass::class, $data['scripts-descriptions']);
        // Nested keys.
        $this->assertInstanceOf(stdClass::class, $data['autoload-dev']['psr-4']);
        $this->assertInstanceOf(stdClass::class, $data['autoload-dev']['psr-0']);
        $this->assertInstanceOf(stdClass::class, $data['config']['allow-plugins']);
        $this->assertInstanceOf(stdClass::class, $data['config']['preferred-install']);
        $this->assertInstanceOf(stdClass::class, $data['config']['http-basic']);
        $this->assertInstanceOf(stdClass::class, $data['config']['github-oauth']);
        $this->assertInstanceOf(stdClass::class, $data['config']['bearer']);
        // Inside extra, two levels deep.
        $this->assertInstanceOf(stdClass::class, $data['extra']['branch-alias']);
        $this->assertInstanceOf(stdClass::class, $data['extra']['horde-registry']['global']);
    }

    public function testKeepsEmptyArraysThatWereArrays(): void
    {
        $data = $this->roundTrip();

        $this->assertSame([], $data['keywords']);
        $this->assertSame([], $data['repositories']);
        $this->assertSame([], $data['autoload-dev']['classmap']);
        $this->assertSame([], $data['autoload-dev']['files']);
        $this->assertSame([], $data['autoload-dev']['exclude-from-classmap']);
        $this->assertSame([], $data['config']['audit']['ignore']);
        $this->assertSame([], $data['scripts']['post-install-cmd']);
    }

    public function testKeepsScalarsAndNonEmptyMaps(): void
    {
        $data = $this->roundTrip();

        $this->assertSame(['php' => '^8.2'], $data['require']);
        $this->assertSame('echo done', $data['scripts']['post-update-cmd']);
        $this->assertFalse($data['config']['sort-packages']);
        $this->assertSame('report', $data['config']['audit']['abandoned']);
    }

    public function testRoundTripReproducesTheOriginalDocument(): void
    {
        $data = $this->roundTrip();

        $this->assertSame(
            json_encode(json_decode(self::DOCUMENT), JSON_PRETTY_PRINT),
            json_encode($data, JSON_PRETTY_PRINT),
        );
    }

    public function testKeysAddedAfterDecodingAreLeftAlone(): void
    {
        // The reconfigure command replaces "extra" with the root package's
        // view, which may add keys the file did not have yet.
        $data = json_decode('{"extra": {}}', true);
        $data['extra'] = ['horde-registry' => ['global' => ['webroot' => '/groupware/']]];

        $restored = JsonObjectPreserver::restore($data, json_decode('{"extra": {}}'));

        $this->assertSame(['horde-registry' => ['global' => ['webroot' => '/groupware/']]], $restored['extra']);
    }

    public function testEmptyArrayReplacingNonEmptyObjectBecomesObject(): void
    {
        $data = JsonObjectPreserver::restore(
            ['require-dev' => []],
            json_decode('{"require-dev": {"phpunit/phpunit": "^12"}}'),
        );

        $this->assertInstanceOf(stdClass::class, $data['require-dev']);
    }

    public function testWithoutAnOriginalDocumentDataIsUnchanged(): void
    {
        $data = ['require-dev' => [], 'keywords' => []];

        $this->assertSame($data, JsonObjectPreserver::restore($data, null));
        $this->assertSame($data, JsonObjectPreserver::restore($data, 'not json'));
    }

    public function testRestoredDocumentMatchesComposerSchema(): void
    {
        if (!class_exists(JsonFile::class)) {
            $this->markTestSkipped('composer/composer is not installed.');
        }

        $file = tempnam(sys_get_temp_dir(), 'horde-composer-json-test-');
        $this->assertNotFalse($file);
        try {
            $jsonFile = new JsonFile($file);
            $jsonFile->write($this->roundTrip());
            $this->assertTrue($jsonFile->validateSchema(JsonFile::LAX_SCHEMA));
        } finally {
            unlink($file);
        }
    }

    /**
     * Decode the fixture the way JsonFile::read() does and restore it.
     *
     * @return array<string, mixed>
     */
    private function roundTrip(): array
    {
        return JsonObjectPreserver::restore(
            json_decode(self::DOCUMENT, true),
            json_decode(self::DOCUMENT),
        );
    }
}
