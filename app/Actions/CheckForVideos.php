<?php

declare(strict_types=1);

namespace App\Actions;

use App\Actions\YouTube\ExtractVideos;
use App\Actions\YouTube\FetchRssFeed;
use App\Actions\YouTube\ProcessVideos;
use App\Enums\ShortsMode;
use App\Models\Channel;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use SimpleXMLElement;

/**
 * Class CheckForVideosAction
 *
 * This class coordinates the process of checking YouTube channels for new videos.
 * It accepts optional dependencies and will use default implementations if none are provided.
 */
class CheckForVideos
{
    private readonly FetchRssFeed $fetchRssFeed;

    private readonly ExtractVideos $extractVideos;

    private readonly ProcessVideos $processVideos;

    /**
     * Create a new instance of CheckForVideosAction with optional dependencies.
     */
    public function __construct(
        ?FetchRssFeed $fetchRssFeed = null,
        ?ExtractVideos $extractVideos = null,
        ?ProcessVideos $processVideos = null
    ) {
        $this->fetchRssFeed = $fetchRssFeed ?? resolve(FetchRssFeed::class);
        $this->extractVideos = $extractVideos ?? resolve(ExtractVideos::class);
        $this->processVideos = $processVideos ?? resolve(ProcessVideos::class);
    }

    /**
     * Executes the action to check for new videos for a given channel.
     *
     * @param  Channel  $channel  The channel to check for new videos.
     */
    public function execute(Channel $channel): void
    {
        // Fetch every feed first. If any fails, skip the whole channel: moving
        // last_checked_at forward would permanently lose the failed feed's videos.
        $feeds = [];

        try {
            foreach (ShortsMode::current()->feeds() as $isShort) {
                $feeds[] = [$isShort, $this->fetchRssFeed->execute($channel, $isShort)];
            }
        } catch (RuntimeException $e) {
            Log::error($e->getMessage());

            return;
        }

        $newVideos = [];

        foreach ($feeds as [$isShort, $rssData]) {
            if ($rssData instanceof SimpleXMLElement) {
                $newVideos = [...$newVideos, ...$this->extractVideos->execute($rssData, $channel, $isShort)];
            }
        }

        if ($newVideos === []) {
            return;
        }

        $this->processVideos->execute($newVideos, $channel);
        $channel->updateLastChecked();
    }
}
