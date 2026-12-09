<?php

declare(strict_types=1);

use App\Actions\CheckForVideos;
use App\Actions\YouTube\AddVideo;
use App\Console\Commands\Videos\AddVideosCommand;
use App\Models\Channel;
use App\Models\Video;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

const TRACKED_CHANNEL_ID = 'UC_x5XG1OV2P6uZZ5FSM9Ttw';

beforeEach(function (): void {
    Channel::truncate();
    Video::truncate();
    Mail::fake();
});

afterEach(fn () => Date::setTestNow());

/**
 * Fake YouTube: oEmbed answers for any video, the watch page returns $watchPage.
 */
function fakeYouTube(mixed $watchPage = null, int $oembedStatus = 200): void
{
    Http::fake([
        'https://www.youtube.com/oembed*' => Http::response(
            ['title' => 'A Manual Video', 'author_name' => 'Some Uploader'],
            $oembedStatus,
        ),
        'https://www.youtube.com/watch*' => $watchPage ?? Http::response('<html></html>', 200),
    ]);
}

function watchPage(?string $channelId = TRACKED_CHANNEL_ID, ?string $published = '2024-03-05T10:00:00-08:00'): string
{
    return '<html><head>'
        . ($channelId ? "<meta itemprop=\"channelId\" content=\"{$channelId}\">" : '')
        . ($published ? "<meta itemprop=\"datePublished\" content=\"{$published}\">" : '')
        . '</head></html>';
}

it('resolves every accepted input form to the video ID', function (string $input): void {
    expect((new AddVideo)->parseVideoId($input))->toBe('dQw4w9WgXcQ');
})->with([
    'bare ID' => 'dQw4w9WgXcQ',
    'watch' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    'watch without www' => 'https://youtube.com/watch?v=dQw4w9WgXcQ',
    'watch with extra params' => 'https://www.youtube.com/watch?feature=share&v=dQw4w9WgXcQ&t=42s&list=PL1',
    'mobile' => 'https://m.youtube.com/watch?v=dQw4w9WgXcQ',
    'music' => 'https://music.youtube.com/watch?v=dQw4w9WgXcQ',
    'youtu.be' => 'https://youtu.be/dQw4w9WgXcQ',
    'youtu.be with params' => 'https://youtu.be/dQw4w9WgXcQ?si=abc',
    'shorts' => 'https://www.youtube.com/shorts/dQw4w9WgXcQ',
    'live' => 'https://www.youtube.com/live/dQw4w9WgXcQ?feature=share',
    'embed' => 'https://www.youtube.com/embed/dQw4w9WgXcQ',
    'no scheme' => 'youtube.com/watch?v=dQw4w9WgXcQ',
    'whitespace' => '  dQw4w9WgXcQ  ',
]);

it('rejects input that is not a YouTube video', function (string $input): void {
    fakeYouTube();

    $this->artisan(AddVideosCommand::class, ['videos' => [$input]])
        ->expectsOutputToContain('is not a YouTube video URL or ID')
        ->assertFailed();

    expect(Video::count())->toBe(0);
    Http::assertNothingSent();
})->with([
    'too short' => 'abc',
    'other site' => 'https://vimeo.com/dQw4w9WgXcQ',
    'lookalike host' => 'https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ',
    'channel URL' => 'https://www.youtube.com/@somechannel',
    'watch without v' => 'https://www.youtube.com/watch',
    'bad ID length' => 'https://youtu.be/short',
]);

it('attaches the video to a tracked channel and uses the real publish date', function (): void {
    $channel = Channel::factory()->create(['channel_id' => TRACKED_CHANNEL_ID]);
    fakeYouTube(Http::response(watchPage(), 200));

    $this->artisan(AddVideosCommand::class, ['videos' => ['https://youtu.be/dQw4w9WgXcQ']])
        ->expectsOutputToContain("Added 'A Manual Video' (dQw4w9WgXcQ) from channel {$channel->name}")
        ->assertSuccessful();

    $video = Video::firstOrFail();
    expect($video->channel_id)->toBe($channel->id)
        ->and($video->author_name)->toBe('Some Uploader')
        ->and($video->title)->toBe('A Manual Video')
        ->and($video->published_at->utc()->toIso8601String())->toBe('2024-03-05T18:00:00+00:00')
        ->and($video->notified_at)->toBeNull();

    Mail::assertNothingSent();
});

it('stores a video from an untracked channel on its own', function (): void {
    Channel::factory()->create(['channel_id' => 'UCzzzzzzzzzzzzzzzzzzzzzz']);
    fakeYouTube(Http::response(watchPage(), 200));

    $this->artisan(AddVideosCommand::class, ['videos' => ['dQw4w9WgXcQ']])
        ->expectsOutputToContain('untracked channel: Some Uploader')
        ->assertSuccessful();

    $video = Video::firstOrFail();
    expect($video->channel_id)->toBeNull()
        ->and($video->author_name)->toBe('Some Uploader');
});

it('reads the channel ID and date from the JSON embedded in the watch page', function (): void {
    $channel = Channel::factory()->create(['channel_id' => TRACKED_CHANNEL_ID]);
    fakeYouTube(Http::response(
        '<script>var x = {"externalChannelId":"' . TRACKED_CHANNEL_ID . '","publishDate":"2023-01-02T03:04:05-00:00"};</script>',
        200,
    ));

    resolve(AddVideo::class)->execute('dQw4w9WgXcQ');

    $video = Video::firstOrFail();
    expect($video->channel_id)->toBe($channel->id)
        ->and($video->published_at->utc()->toIso8601String())->toBe('2023-01-02T03:04:05+00:00');
});

it('does not attach the video to a channel that only appears as unrelated page data', function (): void {
    Channel::factory()->create(['channel_id' => TRACKED_CHANNEL_ID]);
    fakeYouTube(Http::response('<script>var related = {"channelId":"' . TRACKED_CHANNEL_ID . '"};</script>', 200));

    resolve(AddVideo::class)->execute('dQw4w9WgXcQ');

    expect(Video::firstOrFail()->channel_id)->toBeNull();
});

it('stores no author name when oEmbed has none', function (): void {
    Http::fake([
        'https://www.youtube.com/oembed*' => Http::response(['title' => 'A Manual Video'], 200),
        'https://www.youtube.com/watch*' => Http::response('', 200),
    ]);

    $this->artisan(AddVideosCommand::class, ['videos' => ['dQw4w9WgXcQ']])
        ->expectsOutputToContain('from untracked channel.')
        ->assertSuccessful();

    expect(Video::firstOrFail()->author_name)->toBeNull();
});

it('still adds the video, dated now, when the watch page cannot be used', function (Closure $watch): void {
    Date::setTestNow('2026-12-05 12:00:00');
    Channel::factory()->create(['channel_id' => TRACKED_CHANNEL_ID]);
    fakeYouTube($watch());

    $this->artisan(AddVideosCommand::class, ['videos' => ['dQw4w9WgXcQ']])->assertSuccessful();

    $video = Video::firstOrFail();
    expect($video->channel_id)->toBeNull()
        ->and($video->published_at->toDateTimeString())->toBe('2026-12-05 12:00:00');
})->with([
    'server error' => fn () => Http::response('', 500),
    'no matches' => fn () => Http::response('<html>nothing here</html>', 200),
    'unparseable date' => fn () => Http::response(watchPage(null, 'not a date'), 200),
    'connection failure' => fn () => Http::failedConnection(),
]);

it('reports a missing or private video and stores nothing', function (): void {
    fakeYouTube(null, 404);

    $this->artisan(AddVideosCommand::class, ['videos' => ['dQw4w9WgXcQ']])
        ->expectsOutputToContain('Video dQw4w9WgXcQ was not found or is private.')
        ->assertFailed();

    expect(Video::count())->toBe(0);
});

it('does not duplicate a video that is already stored', function (): void {
    $existing = Video::factory()->create(['video_id' => 'dQw4w9WgXcQ', 'title' => 'Old title']);
    fakeYouTube();

    $this->artisan(AddVideosCommand::class, ['videos' => ['dQw4w9WgXcQ']])
        ->expectsOutputToContain("Already on the list: 'Old title'")
        ->expectsOutputToContain('Show removed')
        ->assertSuccessful();

    expect(Video::count())->toBe(1)
        ->and(Video::first()->id)->toBe($existing->id);
    Http::assertNothingSent();
});

it('succeeds on a mixed batch and fails only when nothing was added', function (): void {
    fakeYouTube();

    $this->artisan(AddVideosCommand::class, ['videos' => ['dQw4w9WgXcQ', 'nonsense']])
        ->expectsOutputToContain("Failed 'nonsense'")
        ->assertSuccessful();

    expect(Video::pluck('video_id')->all())->toBe(['dQw4w9WgXcQ']);

    $this->artisan(AddVideosCommand::class, ['videos' => ['nonsense', 'alsobad']])->assertFailed();
});

it('adopts a manual video when its channel is tracked later, on first import and on later checks', function (bool $firstImport): void {
    $channel = Channel::factory()->create([
        'channel_id' => TRACKED_CHANNEL_ID,
        'last_checked_at' => $firstImport ? null : Date::parse('2020-01-01'),
    ]);
    $manual = Video::factory()->create(['video_id' => 'dQw4w9WgXcQ', 'channel_id' => null, 'author_name' => 'Some Uploader']);

    Http::fake([
        'https://www.youtube.com/feeds/videos.xml*' => Http::response(<<<'XML'
            <feed xmlns:media="http://search.yahoo.com/mrss/">
                <entry>
                    <id>yt:video:dQw4w9WgXcQ</id>
                    <title>A Manual Video</title>
                    <published>2025-01-01T00:00:00+00:00</published>
                </entry>
                <entry>
                    <id>yt:video:aaaaaaaaaaa</id>
                    <title>Another</title>
                    <published>2025-01-02T00:00:00+00:00</published>
                </entry>
            </feed>
            XML, 200),
    ]);

    resolve(CheckForVideos::class)->execute($channel);

    expect(Video::count())->toBe(2)
        ->and($manual->fresh()->channel_id)->toBe($channel->id)
        ->and($manual->fresh()->notified_at)->toBeNull();
})->with([
    'first import' => true,
    'later check' => false,
]);

it('keeps cascading channel deletes to videos and leaves manual videos alone', function (): void {
    $channel = Channel::factory()->create();
    Video::factory()->count(2)->for($channel)->create();
    Video::factory()->create(['channel_id' => null, 'author_name' => 'Someone']);

    $channel->delete();

    expect(Video::count())->toBe(1)
        ->and(Video::first()->channel_id)->toBeNull();
});

it('keeps video IDs unique', function (): void {
    Video::factory()->create(['video_id' => 'dQw4w9WgXcQ']);

    expect(fn () => Video::factory()->create(['video_id' => 'dQw4w9WgXcQ', 'channel_id' => null]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('flags /shorts/ URLs as shorts and other inputs as regular videos', function (string $input, bool $expected): void {
    fakeYouTube();

    $video = (new AddVideo)->execute($input);

    expect($video->is_short)->toBe($expected);
})->with([
    'shorts URL' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ', true],
    'shorts URL without scheme' => ['youtube.com/shorts/dQw4w9WgXcQ', true],
    'watch URL' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', false],
    'bare ID' => ['dQw4w9WgXcQ', false],
]);
