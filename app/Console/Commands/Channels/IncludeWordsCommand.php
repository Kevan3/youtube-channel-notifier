<?php

declare(strict_types=1);

namespace App\Console\Commands\Channels;

use App\Models\Channel;
use App\Models\Video;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\suggest;
use function Laravel\Prompts\text;

/**
 * Class IncludeWordsCommand
 *
 * Sets the words a channel's video titles must contain. Once set, new videos
 * whose title contains none of the words are skipped, and existing ones can be removed.
 */
#[Description("Only keep a channel's videos whose title contains one of the given words.")]
#[Signature('channels:include {name? : The channel label}')]
class IncludeWordsCommand extends Command
{
    public function handle(): void
    {
        $channelName = $this->argument('name') ?? suggest(
            label: 'Channel name?',
            options: fn (string $value) => $value !== ''
                ? Channel::whereLike('name', "%{$value}%")->pluck('name', 'id')->all()
                : [],
            required: true,
            hint: 'Select the channel to set include words for.',
        );

        $channel = Channel::where('name', $channelName)->first();

        if (! $channel instanceof Channel) {
            $this->components->error('A channel cannot be found with that name. Please run `php artisan channels:list`.');

            return;
        }

        $current = $channel->getIncludeWords();

        $this->components->info($current === []
            ? "'{$channel->name}' keeps every video (no include words)."
            : "Current include words for '{$channel->name}': " . implode(', ', $current));

        $input = text(
            label: 'Include words (comma-separated)',
            default: implode(', ', $current),
            hint: 'Only videos whose title contains at least one of these are kept (not case-sensitive). Leave empty to keep everything.',
        );

        $words = $this->parseWords($input);

        $channel->forceFill(['include_words' => $words === [] ? null : $words])->save();

        if ($words === []) {
            $this->components->success("Include words removed. '{$channel->name}' will keep every video again.");

            return;
        }

        $this->components->success("'{$channel->name}' will now only keep videos whose title contains: " . implode(', ', $words));

        $this->offerToRemoveExistingVideos($channel);
    }

    /**
     * Split the comma-separated input into unique, trimmed words.
     *
     * @return array<int, string>
     */
    private function parseWords(string $input): array
    {
        return collect(explode(',', $input))
            ->map(fn (string $word): string => trim($word))
            ->filter(fn (string $word): bool => $word !== '')
            ->unique(fn (string $word): string => mb_strtolower($word))
            ->values()
            ->all();
    }

    /**
     * Offer to delete videos already stored that don't match the new include words.
     */
    private function offerToRemoveExistingVideos(Channel $channel): void
    {
        $nonMatchingIds = $channel->videos()
            ->get(['id', 'title'])
            ->reject(fn (Video $video): bool => $channel->matchesIncludeWords($video->title))
            ->pluck('id');

        if ($nonMatchingIds->isEmpty()) {
            return;
        }

        $count = $nonMatchingIds->count();

        if (! confirm(
            label: "Delete the {$count} existing video(s) from this channel that don't match?",
            default: false,
            hint: 'This cannot be undone. Choose no to keep them and only filter new uploads.',
        )) {
            $this->components->info('Existing videos kept. Only new uploads will be filtered.');

            return;
        }

        Video::whereKey($nonMatchingIds->all())->delete();

        $this->components->success("Deleted {$count} video(s) that didn't match.");
    }
}
