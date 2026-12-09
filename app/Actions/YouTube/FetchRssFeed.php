<?php

declare(strict_types=1);

namespace App\Actions\YouTube;

use App\Models\Channel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

/**
 * Class FetchRssFeed
 *
 * This action fetches and validates the RSS feed for a YouTube channel. A missing or
 * empty feed means there are no videos; any other failure throws.
 */
class FetchRssFeed
{
    /**
     * Fetches the RSS feed for a given channel.
     *
     * @param  Channel  $channel  The channel for which to fetch the RSS feed.
     * @param  bool  $shorts  Fetch the Shorts feed instead of the long-form uploads feed.
     * @return SimpleXMLElement|null The RSS feed data or null if there are no videos.
     *
     * @throws RuntimeException When the feed could not be fetched (anything but a 404).
     */
    public function execute(Channel $channel, bool $shorts = false): ?SimpleXMLElement
    {
        $rssUrl = $this->buildRssUrl($channel, $shorts);

        try {
            $response = Http::get($rssUrl);
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to fetch RSS feed for channel: {$channel->name}. {$e->getMessage()}", 0, $e);
        }

        // A channel without Shorts may not have a Shorts feed at all.
        if ($response->status() === 404) {
            Log::info("No videos found in RSS feed for channel: {$channel->name}.");

            return null;
        }

        if ($response->failed()) {
            throw new RuntimeException("Failed to fetch RSS feed for channel: {$channel->name}. Response: {$response->body()}");
        }

        $rssData = simplexml_load_string($response->body());

        if ($rssData === false || $this->isInvalidRssData($rssData)) {
            Log::info("No videos found in RSS feed for channel: {$channel->name}.");

            return null;
        }

        return $rssData;
    }

    /**
     * Build the RSS feed URL for a channel.
     *
     * @param  Channel  $channel  The channel for which to build the URL.
     * @param  bool  $shorts  Build the Shorts feed URL instead of the long-form one.
     * @return string The RSS feed URL.
     */
    private function buildRssUrl(Channel $channel, bool $shorts): string
    {
        return $this->transformYouTubeFeedUrl(sprintf(
            'https://www.youtube.com/feeds/videos.xml?channel_id=%s',
            $channel->channel_id
        ), $shorts ? 'UUSH' : 'UULF');
    }

    /**
     * Transform YouTube channel feeds to an uploads playlist feed: UULF (no Shorts) or UUSH (Shorts only).
     *
     * @param  string  $url  The feed URL to transform.
     * @param  string  $prefix  The playlist ID prefix.
     * @return string The transformed URL, or the original URL when it is not transformable.
     */
    private function transformYouTubeFeedUrl(string $url, string $prefix = 'UULF'): string
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['host'], $parts['path'], $parts['query'])) {
            return $url;
        }

        $host = strtolower($parts['host']);

        if ($host !== 'youtube.com' && ! str_ends_with($host, '.youtube.com')) {
            return $url;
        }

        if ($parts['path'] !== '/feeds/videos.xml') {
            return $url;
        }

        parse_str($parts['query'], $query);

        if (
            ! isset($query['channel_id'])
            || ! is_string($query['channel_id'])
            || ! str_starts_with($query['channel_id'], 'UC')
            || strlen($query['channel_id']) <= 2
        ) {
            return $url;
        }

        $query['playlist_id'] = $prefix . substr($query['channel_id'], 2);
        unset($query['channel_id']);

        $scheme = $parts['scheme'] ?? 'https';
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $user = $parts['user'] ?? null;
        $pass = isset($parts['pass']) ? ':' . $parts['pass'] : '';
        $auth = $user !== null ? $user . $pass . '@' : '';
        $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';

        return sprintf(
            '%s://%s%s%s%s?%s%s',
            $scheme,
            $auth,
            $parts['host'],
            $port,
            $parts['path'],
            http_build_query($query),
            $fragment
        );
    }

    /**
     * Check if the RSS data is invalid.
     *
     * @param  SimpleXMLElement|false  $rssData  The RSS data to check.
     * @return bool True if the data is invalid, false otherwise.
     */
    private function isInvalidRssData(SimpleXMLElement|false $rssData): bool
    {
        return $rssData === false || ! isset($rssData->entry);
    }
}
