<?php

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (MIT).
 *
 * @author    Torben Dannhauer <torben@dannhauer.de>
 * @category  Horde
 * @copyright 2026 The Horde Project
 * @license   https://opensource.org/licenses/MIT MIT
 * @package   HordeInstallerPlugin
 */

declare(strict_types=1);

namespace Horde\Composer;

use stdClass;

/**
 * Restore empty JSON objects lost in a json_decode(..., true) round trip.
 *
 * Decoding a JSON document into associative arrays turns every empty object
 * ({}) into an empty PHP array ([]). json_encode() then writes [] where the
 * document had {}. The Composer schema requires objects for many keys
 * (require-dev, support, config.http-basic, ...), so a rewritten
 * composer.json becomes invalid and Composer refuses to load it.
 *
 * Instead of maintaining a list of schema keys, this class walks the data
 * alongside the originally decoded document (decoded as objects) and turns
 * an empty array back into an empty object wherever the original had an
 * object at the same position.
 *
 * @author Torben Dannhauer <torben@dannhauer.de>
 */
final class JsonObjectPreserver
{
    /**
     * Restore empty objects in $data wherever $original had an object.
     *
     * @param array<array-key, mixed> $data     Data decoded with associative arrays
     * @param mixed                   $original The same document decoded as objects
     *                                          (json_decode() without the assoc flag),
     *                                          or null if it is not available
     *
     * @return array<array-key, mixed>
     */
    public static function restore(array $data, mixed $original): array
    {
        if (!$original instanceof stdClass && !is_array($original)) {
            return $data;
        }
        foreach ($data as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            $counterpart = self::member($original, $key);
            if ($value === []) {
                if ($counterpart instanceof stdClass) {
                    $data[$key] = new stdClass();
                }
                continue;
            }
            if ($counterpart instanceof stdClass || is_array($counterpart)) {
                $data[$key] = self::restore($value, $counterpart);
            }
        }

        return $data;
    }

    /**
     * @param stdClass|array<array-key, mixed> $container
     */
    private static function member(stdClass|array $container, int|string $key): mixed
    {
        if ($container instanceof stdClass) {
            return $container->{(string) $key} ?? null;
        }

        return $container[$key] ?? null;
    }
}
