<?php

declare(strict_types=1);

namespace App\Actions\YouTube;

use App\Models\Channel;
use App\Models\ExcludedWord;
use App\Models\Video;
use DateTimeInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use SimpleXMLElement;

/**
 * Class ExtractVideos
 *
 * This action extracts and filters videos from RSS data.
 */
class ExtractVideos
{
    /**
     * Extracts new videos from the RSS feed data.
     *
     * @param  SimpleXMLElement  $rssData  The RSS feed data.
     * @param  Channel  $channel  The channel to which the videos belong.
     * @param  bool  $isShort  Whether the feed is the channel's Shorts feed.
     * @return array<int, array<string, mixed>> An array of new videos.
     */
    public function execute(SimpleXMLElement $rssData, Channel $channel, bool $isShort = false): array
    {
        if (! isset($rssData->entry) || count($rssData->entry) === 0) {
            return [];
        }

        $feedVideoIds = [];

        foreach ($rssData->entry as $entry) {
            $feedVideoIds[] = $this->extractVideoId($entry);
        }

        // Videos added manually without a channel belong to this channel once it
        // shows up in its feed; adopt them so they aren't inserted a second time.
        Video::whereNull('channel_id')->whereIn('video_id', $feedVideoIds)->update(['channel_id' => $channel->id, 'is_short' => $isShort]);

        // Check every channel: video IDs are unique across the whole table.
        $existingVideoIds = Video::whereIn('video_id', $feedVideoIds)->pluck('video_id')->toArray();
        $excludedWords = ExcludedWord::getWords();
        $newVideos = [];

        foreach ($rssData->entry as $entry) {
            $videoId = $this->extractVideoId($entry);
            $title = (string) $entry->title;
            $description = $this->extractVideoDescription($entry);
            $publishedAt = Date::parse((string) $entry->published);

            if (in_array($videoId, $existingVideoIds, true)) {
                Log::debug("Skipping existing video: {$title} ({$videoId})");

                continue;
            }

            if ($this->wasPublishedBeforeLastCheck($channel, $publishedAt)) {
                Log::debug("Skipping old video published before last check: {$title} ({$videoId})");

                continue;
            }

            if ($this->containsExcludedWords($title, $excludedWords)) {
                continue;
            }

            if (! $channel->matchesIncludeWords($title)) {
                Log::debug("Skipping video without any of the channel's include words: {$title}");

                continue;
            }

            $newVideos[] = $this->createVideoData($channel, $videoId, $title, $description, $publishedAt, $isShort);
        }

        if ($newVideos === []) {
            Log::info("No new valid videos found after filtering for channel: {$channel->name}.");
        }

        return $newVideos;
    }

    /**
     * Extract a video ID from an RSS entry.
     *
     * @param  SimpleXMLElement  $entry  The RSS entry.
     * @return string The extracted video ID.
     */
    private function extractVideoId(SimpleXMLElement $entry): string
    {
        return str_replace('yt:video:', '', (string) $entry->id);
    }

    /**
     * Extract the video description from the nested RSS data.
     */
    private function extractVideoDescription(SimpleXMLElement $entry): ?string
    {
        $MAX_TEXT_LENGTH = 10000; // 10k characters

        $namespaces = $entry->getNamespaces(true);

        if (! isset($namespaces['media'])) {
            return null;
        }

        $mediaGroup = $entry->children($namespaces['media'])->group;

        if (! $mediaGroup || ! isset($mediaGroup->description)) {
            return null;
        }

        $description = (string) $mediaGroup->description;

        if (strlen($description) > $MAX_TEXT_LENGTH) {
            return substr($description, 0, $MAX_TEXT_LENGTH);
        }

        return $description;
    }

    /**
     * Check if a video title contains any excluded words.
     *
     * @param  string  $title  The title to check.
     * @param  array<int|string, string>  $excludedWords  An array of excluded words.
     * @return bool True if the title contains excluded words, false otherwise.
     */
    private function containsExcludedWords(string $title, array $excludedWords): bool
    {
        foreach ($excludedWords as $excludedWord) {
            if (stripos($title, (string) $excludedWord) !== false) {
                Log::debug("Skipping video with excluded term '{$excludedWord}': {$title}");

                return true;
            }
        }

        return false;
    }

    /**
     * Check if a video was published before this channel was last checked.
     */
    private function wasPublishedBeforeLastCheck(Channel $channel, DateTimeInterface $publishedAt): bool
    {
        return $channel->last_checked_at !== null && $publishedAt <= $channel->last_checked_at;
    }

    /**
     * Create video data from an RSS entry.
     *
     * @param  Channel  $channel  The channel to which the video belongs.
     * @param  string  $videoId  The ID of the video.
     * @param  string  $title  The title of the video.
     * @param  DateTimeInterface  $publishedAt  The date the video was published.
     * @param  bool  $isShort  Whether the video is a Short.
     * @return array<string, mixed> The created video data.
     */
    private function createVideoData(Channel $channel, string $videoId, string $title, ?string $description, DateTimeInterface $publishedAt, bool $isShort): array
    {
        return [
            'video_id' => $videoId,
            'title' => $title,
            'description' => $description,
            'published_at' => $publishedAt,
            'channel_id' => $channel->id,
            'is_short' => $isShort,
            'created_at' => Date::now(),
            'updated_at' => Date::now(),
        ];
    }
}
