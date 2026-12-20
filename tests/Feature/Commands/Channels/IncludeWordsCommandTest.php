<?php

declare(strict_types=1);

use App\Console\Commands\Channels\IncludeWordsCommand;
use App\Models\Channel;
use App\Models\Video;

it('sets include words from comma-separated input', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel', 'include_words' => null]);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel'])
        ->expectsQuestion('Include words (comma-separated)', ' Minecraft, hardcore ,, minecraft ')
        ->expectsOutputToContain('will now only keep videos whose title contains: Minecraft, hardcore')
        ->assertSuccessful();

    expect($channel->fresh()->getIncludeWords())->toBe(['Minecraft', 'hardcore']);
});

it('prompts for the channel when no name is given', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel']);

    $this->artisan(IncludeWordsCommand::class)
        ->expectsQuestion('Channel name?', 'Test Channel')
        ->expectsQuestion('Include words (comma-separated)', 'minecraft')
        ->assertSuccessful();

    expect($channel->fresh()->getIncludeWords())->toBe(['minecraft']);
});

it('clears include words when the input is empty', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel', 'include_words' => ['minecraft']]);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel'])
        ->expectsQuestion('Include words (comma-separated)', '')
        ->expectsOutputToContain('Include words removed.')
        ->assertSuccessful();

    expect($channel->fresh()->include_words)->toBeNull();
});

it('deletes existing non-matching videos when confirmed', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel']);
    $keep = Video::factory()->for($channel)->create(['title' => 'Minecraft #1']);
    $drop = Video::factory()->for($channel)->create(['title' => 'Cooking vlog']);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel'])
        ->expectsQuestion('Include words (comma-separated)', 'minecraft')
        ->expectsConfirmation("Delete the 1 existing video(s) from this channel that don't match?", 'yes')
        ->expectsOutputToContain("Deleted 1 video(s) that didn't match.")
        ->assertSuccessful();

    expect(Video::find($keep->id))->not->toBeNull()
        ->and(Video::find($drop->id))->toBeNull();
});

it('keeps existing videos when deletion is declined', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel']);
    Video::factory()->for($channel)->create(['title' => 'Cooking vlog']);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel'])
        ->expectsQuestion('Include words (comma-separated)', 'minecraft')
        ->expectsConfirmation("Delete the 1 existing video(s) from this channel that don't match?", 'no')
        ->expectsOutputToContain('Existing videos kept.')
        ->assertSuccessful();

    expect($channel->videos()->count())->toBe(1);
});

it('outputs a message if it cannot find a channel', function (): void {
    $this->artisan(IncludeWordsCommand::class, ['name' => 'does-not-exist'])
        ->expectsOutputToContain('A channel cannot be found with that name.')
        ->assertFailed();
});

it('adds words and dedupes case-insensitively', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel', 'include_words' => ['Minecraft']]);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel', '--add' => 'minecraft, Hardcore, hardcore'])
        ->expectsOutputToContain('Minecraft, Hardcore')
        ->assertSuccessful();

    expect($channel->fresh()->getIncludeWords())->toBe(['Minecraft', 'Hardcore']);
});

it('adds words to a channel with no include words', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel', 'include_words' => null]);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel', '--add' => 'one, two'])
        ->assertSuccessful();

    expect($channel->fresh()->getIncludeWords())->toBe(['one', 'two']);
});

it('removes words case-insensitively and warns about missing ones', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel', 'include_words' => ['Minecraft', 'hardcore']]);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel', '--remove' => 'MINECRAFT, nothere'])
        ->expectsOutputToContain('Not in the include words: nothere')
        ->assertSuccessful();

    expect($channel->fresh()->getIncludeWords())->toBe(['hardcore']);
});

it('stores null when the last word is removed', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel', 'include_words' => ['minecraft']]);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel', '--remove' => 'minecraft'])
        ->expectsOutputToContain('Include words removed.')
        ->assertSuccessful();

    expect($channel->fresh()->include_words)->toBeNull();
});

it('clears all include words', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel', 'include_words' => ['a', 'b']]);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel', '--clear' => true])
        ->assertSuccessful();

    expect($channel->fresh()->include_words)->toBeNull();
});

it('fails when --clear is combined with --add', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel', 'include_words' => ['a']]);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel', '--clear' => true, '--add' => 'b'])
        ->expectsOutputToContain('--clear cannot be combined')
        ->assertFailed();

    expect($channel->fresh()->getIncludeWords())->toBe(['a']);
});

it('fails when no name is given with --add', function (): void {
    $this->artisan(IncludeWordsCommand::class, ['--add' => 'a'])
        ->expectsOutputToContain('The channel name is required')
        ->assertFailed();
});

it('fails for an unknown channel with --add', function (): void {
    $this->artisan(IncludeWordsCommand::class, ['name' => 'nope', '--add' => 'a'])
        ->expectsOutputToContain('A channel cannot be found with that name.')
        ->assertFailed();
});

it('deletes non-matching videos with --prune', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel']);
    $keep = Video::factory()->for($channel)->create(['title' => 'Minecraft #1']);
    $drop = Video::factory()->for($channel)->create(['title' => 'Cooking vlog']);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel', '--add' => 'minecraft', '--prune' => true])
        ->expectsOutputToContain("Deleted 1 video(s) that didn't match.")
        ->assertSuccessful();

    expect(Video::find($keep->id))->not->toBeNull()
        ->and(Video::find($drop->id))->toBeNull();
});

it('keeps non-matching videos without --prune and prints a hint', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel']);
    Video::factory()->for($channel)->create(['title' => 'Cooking vlog']);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel', '--add' => 'minecraft'])
        ->expectsOutputToContain("1 existing video(s) don't match and were kept. Use --prune to delete them.")
        ->assertSuccessful();

    expect($channel->videos()->count())->toBe(1);
});

it('prunes against the current words with --prune alone', function (): void {
    $channel = Channel::factory()->create(['name' => 'Test Channel', 'include_words' => ['minecraft']]);
    Video::factory()->for($channel)->create(['title' => 'Minecraft #1']);
    Video::factory()->for($channel)->create(['title' => 'Cooking vlog']);

    $this->artisan(IncludeWordsCommand::class, ['name' => 'Test Channel', '--prune' => true])
        ->expectsOutputToContain("Deleted 1 video(s) that didn't match.")
        ->assertSuccessful();

    expect($channel->fresh()->getIncludeWords())->toBe(['minecraft'])
        ->and($channel->videos()->count())->toBe(1);
});
