<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Enum ShortsMode
 *
 * Controls whether YouTube Shorts are tracked, set with the SHORTS environment variable.
 */
enum ShortsMode: string
{
    case Exclude = 'exclude';
    case Include = 'include';
    case Only = 'only';

    /**
     * Get the mode from the app config. Unknown or missing values mean Exclude.
     */
    public static function current(): self
    {
        $value = config('app.shorts');

        return is_string($value) ? (self::tryFrom(strtolower(trim($value))) ?? self::Exclude) : self::Exclude;
    }

    /**
     * Which feeds to fetch for a channel, as "is this the Shorts feed" flags.
     *
     * @return array<int, bool>
     */
    public function feeds(): array
    {
        return match ($this) {
            self::Exclude => [false],
            self::Include => [false, true],
            self::Only => [true],
        };
    }
}
