<?php

declare(strict_types=1);

namespace App\Console\Commands\Videos;

use App\Actions\YouTube\AddVideo;
use App\Models\Video;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Class AddVideosCommand
 *
 * Adds one or more YouTube videos to the list by URL or ID. A video from a
 * tracked channel is attached to that channel; any other is stored on its own
 * with the uploader's name. Added videos never send notifications. Videos that
 * are already stored are skipped, and one that fails doesn't stop the rest.
 */
#[Description('Add YouTube videos to the list by URL or ID.')]
#[Signature('videos:add {videos* : YouTube video URLs or IDs}')]
class AddVideosCommand extends Command
{
    public function handle(AddVideo $addVideo): int
    {
        $added = $listed = $failed = 0;

        foreach ((array) $this->argument('videos') as $input) {
            $input = (string) $input;

            try {
                $video = $addVideo->execute($input);
            } catch (Throwable $e) {
                $this->components->error("Failed '{$input}': {$e->getMessage()}");
                $failed++;

                continue;
            }

            if (! $video->wasRecentlyCreated) {
                $this->components->warn("Already on the list: '{$video->title}' ({$video->video_id}).");
                $listed++;

                continue;
            }

            $this->components->info("Added '{$video->title}' ({$video->video_id}) from " . $this->creator($video) . '.');
            $added++;
        }

        if ($listed > 0) {
            $this->line('Removed it on the page? Turn on "Show removed" there to see it again.');
        }

        $this->newLine();
        $this->components->twoColumnDetail('Added', (string) $added);
        $this->components->twoColumnDetail('Already on the list', (string) $listed);
        $this->components->twoColumnDetail('Failed', (string) $failed);

        // Only fail when nothing was added, so a few bad entries don't throw away
        // the videos that were (the GitHub Actions workflow only saves on success).
        return $failed > 0 && $added === 0 ? self::FAILURE : self::SUCCESS;
    }

    private function creator(Video $video): string
    {
        return $video->channel !== null
            ? "channel {$video->channel->name}"
            : 'untracked channel' . ($video->author_name !== null ? ": {$video->author_name}" : '');
    }
}
