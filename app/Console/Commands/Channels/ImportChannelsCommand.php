<?php

declare(strict_types=1);

namespace App\Console\Commands\Channels;

use App\Actions\CheckForVideos;
use App\Actions\YouTube\ExtractYouTubeChannelId;
use App\Models\Channel;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use RuntimeException;
use Throwable;

/**
 * Class ImportChannelsCommand
 *
 * Adds many channels at once from a text file, one channel per line:
 *
 *     Label, @handle
 *     Label, https://www.youtube.com/@handle, muted
 *
 *     @handle
 *     UCxxxxxxxxxxxxxxxxxxxxxx
 *
 * Blank lines and lines starting with # are ignored. A trailing "muted" field
 * (or the --muted option) adds the channel muted. Channels that already exist
 * are skipped, and a line that fails doesn't stop the rest.
 */
#[Description('Add many YouTube channels at once from a file (one channel per line).')]
#[Signature('channels:import
    {file : Path to a text file with one channel per line}
    {--muted : Add every imported channel as muted}
    {--debug : Show detailed channel ID extraction output}')]
class ImportChannelsCommand extends Command
{
    private const string CHANNEL_ID = '/^UC[A-Za-z0-9_-]{22}$/';

    public function handle(ExtractYouTubeChannelId $extractYouTubeChannelId, CheckForVideos $checkForVideos): int
    {
        $path = (string) $this->argument('file');

        if (! is_file($path) || ! is_readable($path)) {
            $this->components->error("Cannot read the file: {$path}");

            return self::FAILURE;
        }

        $lines = preg_split('/\R/', (string) file_get_contents($path)) ?: [];
        $muteAll = (bool) $this->option('muted');
        $added = $skipped = $failed = 0;

        foreach ($lines as $index => $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $lineNumber = $index + 1;

            try {
                [$label, $source, $muted] = $this->parseLine($line);
                $muted = $muted || $muteAll;

                $channelId = $this->resolveChannelId($source, $extractYouTubeChannelId);

                if (Channel::where('channel_id', $channelId)->exists()) {
                    $this->components->warn("Line {$lineNumber}: skipped '{$label}', a channel with ID {$channelId} already exists.");
                    $skipped++;

                    continue;
                }

                if (Channel::where('name', $label)->exists()) {
                    $this->components->warn("Line {$lineNumber}: skipped '{$label}', a channel with that label already exists.");
                    $skipped++;

                    continue;
                }

                $channel = Channel::create([
                    'name' => $label,
                    'channel_id' => $channelId,
                    'last_checked_at' => null,
                    // Set before the initial import, so nothing is ever sent for it.
                    'muted_at' => $muted ? Date::now() : null,
                ]);

                $added++;
                $this->components->info("Line {$lineNumber}: added '{$label}' ({$channelId})" . ($muted ? ' as muted' : '') . '.');

                $this->importVideos($channel, $checkForVideos);
            } catch (Throwable $e) {
                $this->components->error("Line {$lineNumber}: failed '{$line}': {$e->getMessage()}");
                $failed++;
            }
        }

        $this->newLine();
        $this->components->twoColumnDetail('Added', (string) $added);
        $this->components->twoColumnDetail('Skipped (already exist)', (string) $skipped);
        $this->components->twoColumnDetail('Failed', (string) $failed);

        // Only fail when nothing was added, so a few bad lines don't throw away the
        // channels that did import (the GitHub Actions workflow only saves on success).
        return $failed > 0 && $added === 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Split a line into its label, channel source and muted flag.
     *
     * @return array{0: string, 1: string, 2: bool}
     */
    private function parseLine(string $line): array
    {
        $fields = array_map(trim(...), explode(',', $line));
        $muted = false;

        if (count($fields) > 1 && strcasecmp(end($fields), 'muted') === 0) {
            array_pop($fields);
            $muted = true;
        }

        $fields = array_values(array_filter($fields, fn (string $field): bool => $field !== ''));

        if ($fields === []) {
            throw new RuntimeException('No channel URL, @handle or ID given.');
        }

        $source = (string) array_pop($fields);

        if (str_contains($source, ' ')) {
            throw new RuntimeException("'{$source}' is not a channel URL, @handle or ID (it contains spaces).");
        }

        $label = $fields === [] ? $this->labelFromSource($source) : implode(', ', $fields);

        if (mb_strlen($label) > 255) {
            throw new RuntimeException('The label is longer than 255 characters.');
        }

        return [$label, $source, $muted];
    }

    /**
     * Derive a label when the line only gives a URL, @handle or ID.
     */
    private function labelFromSource(string $source): string
    {
        $path = (string) (parse_url($this->withScheme($source), PHP_URL_PATH) ?? '');

        if (preg_match('~/(?:@|c/|user/)([^/]+)~', $path, $matches) === 1) {
            return urldecode($matches[1]);
        }

        if (preg_match('~/channel/([^/]+)~', $path, $matches) === 1) {
            return $matches[1];
        }

        return ltrim($source, '@');
    }

    /**
     * Turn a URL, @handle or channel ID into a channel ID.
     *
     * Channel IDs (bare or in a /channel/ URL) are used as-is; anything else is
     * looked up on YouTube.
     */
    private function resolveChannelId(string $source, ExtractYouTubeChannelId $extractYouTubeChannelId): string
    {
        if (preg_match(self::CHANNEL_ID, $source) === 1) {
            return $source;
        }

        if (preg_match('~youtube\.com/channel/(UC[A-Za-z0-9_-]{22})(?:[/?#]|$)~', $source, $matches) === 1) {
            return $matches[1];
        }

        $url = preg_match('~^(https?://|www\.|(m\.)?youtube\.com/)~i', $source) === 1
            ? $this->withScheme($source)
            : '@' . ltrim($source, '@');

        return $extractYouTubeChannelId->execute($url, (bool) $this->option('debug'));
    }

    private function withScheme(string $source): string
    {
        return preg_match('~^https?://~i', $source) === 1 ? $source : 'https://' . ltrim($source, '/');
    }

    /**
     * Run the initial video import; a failure here keeps the channel, it is retried on the next check.
     */
    private function importVideos(Channel $channel, CheckForVideos $checkForVideos): void
    {
        try {
            $checkForVideos->execute($channel);
        } catch (Throwable $e) {
            $this->components->warn("  Initial video import for '{$channel->name}' failed ({$e->getMessage()}); it will be retried on the next check.");
        }
    }
}
