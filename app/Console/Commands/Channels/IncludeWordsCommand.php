<?php

declare(strict_types=1);

namespace App\Console\Commands\Channels;

use App\Models\Channel;
use App\Models\Video;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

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
#[Signature("channels:include {name? : The channel label} {--add= : Comma-separated words to add} {--remove= : Comma-separated words to remove} {--clear : Remove all include words} {--prune : Delete existing videos that don't match}")]
class IncludeWordsCommand extends Command
{
    private const string NOT_FOUND = 'A channel cannot be found with that name. Please run `php artisan channels:list`.';

    public function handle(): int
    {
        if ($this->isNonInteractive()) {
            return $this->handleNonInteractive();
        }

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
            $this->components->error(self::NOT_FOUND);

            return self::FAILURE;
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

        $this->save($channel, $words);

        if ($words === []) {
            return self::SUCCESS;
        }

        $nonMatchingIds = $this->nonMatchingVideoIds($channel);

        if ($nonMatchingIds->isEmpty()) {
            return self::SUCCESS;
        }

        $count = $nonMatchingIds->count();

        if (! confirm(
            label: "Delete the {$count} existing video(s) from this channel that don't match?",
            default: false,
            hint: 'This cannot be undone. Choose no to keep them and only filter new uploads.',
        )) {
            $this->components->info('Existing videos kept. Only new uploads will be filtered.');

            return self::SUCCESS;
        }

        $this->deleteVideos($nonMatchingIds);

        return self::SUCCESS;
    }

    private function isNonInteractive(): bool
    {
        return $this->option('add') !== null
            || $this->option('remove') !== null
            || $this->option('clear')
            || $this->option('prune');
    }

    private function handleNonInteractive(): int
    {
        $name = $this->argument('name');

        if (! is_string($name) || $name === '') {
            $this->components->error('The channel name is required when using --add, --remove, --clear or --prune.');

            return self::FAILURE;
        }

        if ($this->option('clear') && ($this->option('add') !== null || $this->option('remove') !== null)) {
            $this->components->error('--clear cannot be combined with --add or --remove.');

            return self::FAILURE;
        }

        $channel = Channel::where('name', $name)->first();

        if (! $channel instanceof Channel) {
            $this->components->error(self::NOT_FOUND);

            return self::FAILURE;
        }

        $words = $channel->getIncludeWords();
        $changed = $this->option('clear') || $this->option('add') !== null || $this->option('remove') !== null;

        if ($this->option('clear')) {
            $words = [];
        }

        if ($this->option('remove') !== null) {
            $toRemove = $this->parseWords((string) $this->option('remove'));
            $lowered = array_map(mb_strtolower(...), $words);

            $missing = array_filter($toRemove, fn (string $word): bool => ! in_array(mb_strtolower($word), $lowered, true));

            if ($missing !== []) {
                $this->components->warn('Not in the include words: ' . implode(', ', $missing));
            }

            $removeLowered = array_map(mb_strtolower(...), $toRemove);
            $words = array_values(array_filter(
                $words,
                fn (string $word): bool => ! in_array(mb_strtolower($word), $removeLowered, true),
            ));
        }

        if ($this->option('add') !== null) {
            $lowered = array_map(mb_strtolower(...), $words);

            foreach ($this->parseWords((string) $this->option('add')) as $word) {
                if (! in_array(mb_strtolower($word), $lowered, true)) {
                    $words[] = $word;
                    $lowered[] = mb_strtolower($word);
                }
            }
        }

        if ($changed) {
            $this->save($channel, $words);
        }

        if ($words === []) {
            if ($this->option('prune')) {
                $this->components->info("'{$channel->name}' has no include words, so there is nothing to prune.");
            }

            return self::SUCCESS;
        }

        $nonMatchingIds = $this->nonMatchingVideoIds($channel);

        if ($this->option('prune')) {
            if ($nonMatchingIds->isEmpty()) {
                $this->components->info('No existing videos to delete.');
            } else {
                $this->deleteVideos($nonMatchingIds);
            }
        } elseif ($nonMatchingIds->isNotEmpty()) {
            $this->components->info("{$nonMatchingIds->count()} existing video(s) don't match and were kept. Use --prune to delete them.");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<int, string>  $words
     */
    private function save(Channel $channel, array $words): void
    {
        $channel->forceFill(['include_words' => $words === [] ? null : $words])->save();

        if ($words === []) {
            $this->components->success("Include words removed. '{$channel->name}' will keep every video again.");

            return;
        }

        $this->components->success("'{$channel->name}' will now only keep videos whose title contains: " . implode(', ', $words));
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
     * IDs of the channel's stored videos that don't match its include words.
     *
     * @return Collection<int, int>
     */
    private function nonMatchingVideoIds(Channel $channel): Collection
    {
        return $channel->videos()
            ->get(['id', 'title'])
            ->reject(fn (Video $video): bool => $channel->matchesIncludeWords($video->title))
            ->pluck('id');
    }

    /**
     * @param  Collection<int, int>  $ids
     */
    private function deleteVideos(Collection $ids): void
    {
        Video::whereKey($ids->all())->delete();

        $this->components->success("Deleted {$ids->count()} video(s) that didn't match.");
    }
}
