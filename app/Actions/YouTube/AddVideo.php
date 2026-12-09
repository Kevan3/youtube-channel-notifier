<?php

declare(strict_types=1);

namespace App\Actions\YouTube;

use App\Models\Channel;
use App\Models\Video;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Class AddVideo
 *
 * Adds a single YouTube video to the list by URL or ID. The title and uploader
 * come from YouTube's oEmbed endpoint; the channel and the real publish date are
 * read from the watch page on a best-effort basis. If the uploader is a tracked
 * channel the video is attached to it, otherwise it is stored on its own.
 */
class AddVideo
{
    private const string VIDEO_ID = '/^[A-Za-z0-9_-]{11}$/';

    /**
     * Add a video, or return the existing one if it is already stored.
     *
     * @param  string  $urlOrId  A YouTube video URL or an 11-character video ID.
     *
     * @throws RuntimeException When the input isn't a video or the video can't be found.
     */
    public function execute(string $urlOrId): Video
    {
        $videoId = $this->parseVideoId($urlOrId);

        $existing = Video::where('video_id', $videoId)->first();

        if ($existing instanceof Video) {
            return $existing;
        }

        $oembed = $this->fetchOembed($videoId);
        [$channelId, $publishedAt] = $this->fetchWatchPageDetails($videoId);

        $channel = $channelId === null ? null : Channel::where('channel_id', $channelId)->first();

        return Video::create([
            'video_id' => $videoId,
            'title' => $oembed['title'],
            'description' => null,
            'published_at' => $publishedAt ?? Date::now(),
            'channel_id' => $channel?->id,
            'author_name' => $oembed['author_name'],
            'is_short' => $this->isShortsUrl($urlOrId),
        ]);
    }

    /**
     * Get the 11-character video ID from a YouTube URL or a bare ID.
     *
     * @throws RuntimeException
     */
    public function parseVideoId(string $input): string
    {
        $input = trim($input);

        if (preg_match(self::VIDEO_ID, $input) === 1) {
            return $input;
        }

        $url = preg_match('~^https?://~i', $input) === 1 ? $input : 'https://' . $input;
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);

        $candidate = null;

        if ($host === 'youtu.be') {
            $candidate = explode('/', ltrim($path, '/'))[0];
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com'], true)) {
            if ($path === '/watch') {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                $candidate = is_string($query['v'] ?? null) ? $query['v'] : null;
            } elseif (preg_match('~^/(?:shorts|live|embed)/([^/]+)~', $path, $matches) === 1) {
                $candidate = $matches[1];
            }
        }

        if ($candidate === null || preg_match(self::VIDEO_ID, $candidate) !== 1) {
            throw new RuntimeException("'{$input}' is not a YouTube video URL or ID.");
        }

        return $candidate;
    }

    /**
     * Check whether the input is a /shorts/ URL.
     */
    private function isShortsUrl(string $input): bool
    {
        $input = trim($input);
        $url = preg_match('~^https?://~i', $input) === 1 ? $input : 'https://' . $input;

        return str_starts_with((string) parse_url($url, PHP_URL_PATH), '/shorts/');
    }

    /**
     * Get the title and uploader name from YouTube's oEmbed endpoint.
     *
     * @return array{title: string, author_name: ?string}
     *
     * @throws RuntimeException
     */
    private function fetchOembed(string $videoId): array
    {
        try {
            $response = Http::timeout(15)->get('https://www.youtube.com/oembed', [
                'url' => "https://www.youtube.com/watch?v={$videoId}",
                'format' => 'json',
            ]);
        } catch (Throwable $e) {
            throw new RuntimeException("Could not reach YouTube for video {$videoId}: {$e->getMessage()}", 0, $e);
        }

        if ($response->failed()) {
            throw new RuntimeException("Video {$videoId} was not found or is private.");
        }

        $title = $response->json('title');
        $author = $response->json('author_name');

        if (! is_string($title) || $title === '') {
            throw new RuntimeException("YouTube returned no title for video {$videoId}.");
        }

        return ['title' => $title, 'author_name' => is_string($author) && $author !== '' ? $author : null];
    }

    /**
     * Read the uploader's channel ID and the publish date from the watch page.
     *
     * Best effort: any failure just means no channel ID and/or no date.
     *
     * @return array{0: ?string, 1: ?Carbon}
     */
    private function fetchWatchPageDetails(string $videoId): array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
                'Accept-Language' => 'en-US,en;q=0.9',
                'Accept' => 'text/html,application/xhtml+xml',
                'Cookie' => 'CONSENT=YES+cb; YSC=DwKYllHNwuw; VISITOR_INFO1_LIVE=C8lZLZhI35A;',
            ])->timeout(15)->get("https://www.youtube.com/watch?v={$videoId}");

            if ($response->failed()) {
                return [null, null];
            }

            $html = $response->body();
        } catch (Throwable) {
            return [null, null];
        }

        $channelId = $this->firstMatch($html, [
            '~<meta\s+itemprop="channelId"\s+content="(UC[A-Za-z0-9_-]{22})"~',
            '~"externalChannelId"\s*:\s*"(UC[A-Za-z0-9_-]{22})"~',
        ]);

        $published = $this->firstMatch($html, [
            '~<meta\s+itemprop="datePublished"\s+content="([^"]+)"~',
            '~"publishDate"\s*:\s*"([^"]+)"~',
        ]);

        try {
            $publishedAt = $published === null ? null : Date::parse($published)->utc();
        } catch (Throwable) {
            $publishedAt = null;
        }

        return [$channelId, $publishedAt];
    }

    /**
     * Return the first capture group of the first pattern that matches.
     *
     * @param  array<int, string>  $patterns
     */
    private function firstMatch(string $html, array $patterns): ?string
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $html, $matches) === 1) {
                return $matches[1];
            }
        }

        return null;
    }
}
