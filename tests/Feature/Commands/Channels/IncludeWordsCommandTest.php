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
        ->expectsOutputToContain('A channel cannot be found with that name.');
});
