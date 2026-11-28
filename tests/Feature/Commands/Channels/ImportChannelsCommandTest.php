<?php

declare(strict_types=1);

use App\Actions\YouTube\ExtractYouTubeChannelId;
use App\Console\Commands\Channels\ImportChannelsCommand;
use App\Models\Channel;
use App\Models\Video;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Mockery\MockInterface;

beforeEach(function (): void {
    Channel::truncate();
    Video::truncate();
    Mail::fake();

    Http::fake([
        'https://www.youtube.com/feeds/videos.xml*' => Http::response('<feed></feed>', 200),
    ]);
});

function importFile(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'ycn-import-');
    file_put_contents($path, $contents);

    return $path;
}

it('imports labelled channels, handles, URLs and channel IDs', function (): void {
    $this->mock(ExtractYouTubeChannelId::class, function (MockInterface $mock): void {
        $mock->shouldReceive('execute')->with('@first', false)->once()->andReturn('UC1111111111111111111111');
        $mock->shouldReceive('execute')->with('@second', false)->once()->andReturn('UC2222222222222222222222');
        $mock->shouldReceive('execute')->with('https://www.youtube.com/@third', false)->once()->andReturn('UC3333333333333333333333');
    });

    $file = importFile(<<<'TXT'
        # My channels
        First Channel, @first

        second
        https://www.youtube.com/@third
        UC4444444444444444444444
        Fifth, https://www.youtube.com/channel/UC5555555555555555555555
        TXT);

    $this->artisan(ImportChannelsCommand::class, ['file' => $file])
        ->expectsOutputToContain("added 'First Channel' (UC1111111111111111111111)")
        ->assertSuccessful();

    expect(Channel::orderBy('channel_id')->pluck('name', 'channel_id')->all())->toBe([
        'UC1111111111111111111111' => 'First Channel',
        'UC2222222222222222222222' => 'second',
        'UC3333333333333333333333' => 'third',
        'UC4444444444444444444444' => 'UC4444444444444444444444',
        'UC5555555555555555555555' => 'Fifth',
    ])->and(Channel::whereNotNull('muted_at')->count())->toBe(0);

    Mail::assertNothingSent();
});

it('mutes channels marked muted on their line', function (): void {
    $file = importFile("Loud, UC1111111111111111111111\nQuiet, UC2222222222222222222222, Muted\n");

    $this->artisan(ImportChannelsCommand::class, ['file' => $file])
        ->expectsOutputToContain("added 'Quiet' (UC2222222222222222222222) as muted")
        ->assertSuccessful();

    expect(Channel::where('name', 'Loud')->first()->isMuted())->toBeFalse()
        ->and(Channel::where('name', 'Quiet')->first()->isMuted())->toBeTrue();
});

it('mutes every channel with the --muted option', function (): void {
    $file = importFile("A, UC1111111111111111111111\nB, UC2222222222222222222222\n");

    $this->artisan(ImportChannelsCommand::class, ['file' => $file, '--muted' => true])
        ->assertSuccessful();

    expect(Channel::whereNull('muted_at')->count())->toBe(0)
        ->and(Channel::count())->toBe(2);
});

it('skips channels that already exist by ID or label', function (): void {
    Channel::factory()->create(['name' => 'Existing', 'channel_id' => 'UC1111111111111111111111']);

    $file = importFile("Dupe ID, UC1111111111111111111111\nExisting, UC2222222222222222222222\nNew, UC3333333333333333333333\nNew Again, UC3333333333333333333333\n");

    $this->artisan(ImportChannelsCommand::class, ['file' => $file])
        ->expectsOutputToContain('a channel with ID UC1111111111111111111111 already exists')
        ->expectsOutputToContain("skipped 'Existing', a channel with that label already exists")
        ->assertSuccessful();

    expect(Channel::count())->toBe(2)
        ->and(Channel::where('name', 'New')->exists())->toBeTrue();
});

it('keeps going after a line fails, and succeeds when something was added', function (): void {
    $this->mock(ExtractYouTubeChannelId::class, function (MockInterface $mock): void {
        $mock->shouldReceive('execute')->with('@broken', false)->once()->andThrow(new RuntimeException('Could not extract channel ID'));
    });

    $file = importFile("Broken, @broken\nNot a handle, two words\nGood, UC1111111111111111111111\n");

    $this->artisan(ImportChannelsCommand::class, ['file' => $file])
        ->expectsOutputToContain("Line 1: failed 'Broken, @broken': Could not extract channel ID")
        ->expectsOutputToContain('Line 2: failed')
        ->assertSuccessful();

    expect(Channel::pluck('name')->all())->toBe(['Good']);
});

it('fails when every line fails', function (): void {
    $file = importFile("Bad, two words\n");

    $this->artisan(ImportChannelsCommand::class, ['file' => $file])
        ->assertFailed();

    expect(Channel::count())->toBe(0);
});

it('fails when the file cannot be read', function (): void {
    $this->artisan(ImportChannelsCommand::class, ['file' => '/does/not/exist.txt'])
        ->expectsOutputToContain('Cannot read the file')
        ->assertFailed();
});
