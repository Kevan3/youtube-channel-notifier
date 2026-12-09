<?php

declare(strict_types=1);

use App\Enums\ShortsMode;

it('reads the mode from config, ignoring case and whitespace', function (mixed $value, ShortsMode $expected): void {
    config(['app.shorts' => $value]);

    expect(ShortsMode::current())->toBe($expected);
})->with([
    'exclude' => ['exclude', ShortsMode::Exclude],
    'include' => ['include', ShortsMode::Include],
    'only' => ['only', ShortsMode::Only],
    'mixed case and spaces' => ['  Include ', ShortsMode::Include],
    'unknown' => ['nonsense', ShortsMode::Exclude],
    'empty' => ['', ShortsMode::Exclude],
    'missing' => [null, ShortsMode::Exclude],
]);

it('lists the feeds to fetch', function (): void {
    expect(ShortsMode::Exclude->feeds())->toBe([false])
        ->and(ShortsMode::Include->feeds())->toBe([false, true])
        ->and(ShortsMode::Only->feeds())->toBe([true]);
});
