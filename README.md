# YouTube Channel Notifier (YCN) Project

> A lightweight Laravel application that keeps you connected with your favourite YouTube creators by delivering friendly notifications when new videos are published.


<div align="center">
  <img src="/website.png" alt="Image of the web page" width="800" height="auto">
</div>


<p align="center">
  <a href="#introduction">Introduction</a> •
  <a href="#key-features">Key Features</a> •
  <a href="#docker-installation">Quick Start with Docker</a> •
  <a href="#installation">Standard Installation</a> •
  <a href="#usage">Using the Notifier</a> •
  <a href="#configuration">Configuration Options</a> •
  <a href="#faq">FAQ</a> •
  <a href="#support">Support & Community</a> •
  <a href="#testing">Testing</a>
</p>

## Introduction

YouTube Channel Notifier (YCN) is a small web application that keeps track of your favourite YouTube creators and notifies you when they publish new videos. It is intended to be a robust little tool for individuals who still want to watch videos from their favourite creators but are unable or unwilling to have a Google account.


## Key Features

- **Effortless Channel Tracking**: Easily add your favourite YouTubers
- **Flexible Notifications**: Can deliver notifications via email, discord or a POST webhook to a custom URL
- **Simple CLI Interface**: Manage everything through intuitive commands in your terminal
- **Privacy-Focused**: No YouTube API keys required, no data sharing with third parties
- **Docker Ready**: Get up and running in minutes with Docker support

> [!IMPORTANT]  
> This project is managed through simple CLI terminal commands and may not be suitable for everybody.

## Quick Start with Docker

The fastest way to get started:

### 1. Build the Docker image

```bash
./build-docker.sh
```

### 2. Run the container

```bash
docker run -d --name youtube-notifier \
  -p 8080:80 \
  -e MAIL_HOST=your-smtp-server \
  -e MAIL_PORT=587 \
  -e MAIL_USERNAME=your-username \
  -e MAIL_PASSWORD=your-password \
  -e MAIL_FROM_ADDRESS=your@email.com \
  -e ALERT_EMAILS=recipient1@email.com,recipient2@email.com \
  -e DISCORD_WEBHOOK_URL=your-discord-webhook-url \
  -e WEBHOOK_POST_URL=your-post-webhook-url \
  youtube-channel-notifier
```

### 3. Add your favorite channels

```bash
# Connect to the container
docker exec -it youtube-notifier sh

# Add YouTube channels to monitor
php artisan channels:add

# See what you're tracking
php artisan channels:list

# Exit when done (the notifier keeps running)
exit
```

That's it! The container automatically checks for new videos every 5 minutes and will notify you when creators post new content.

### Docker Container Management

```bash
# View container logs
docker logs youtube-notifier

# Stop the container
docker stop youtube-notifier

# Start the container
docker start youtube-notifier

# Remove the container
docker rm youtube-notifier
```

## Using the Notifier

YouTube Channel Notifier comes with friendly commands to manage everything:

### Channel Management

```bash
# Add a new YouTube channel to monitor
php artisan channels:add

# Add many channels at once from a file (see "Importing Channels" below)
php artisan channels:import channels.txt

# List all your monitored channels
php artisan channels:list

# Remove a channel you no longer want to track
php artisan channels:remove

# Mute a channel to stop receiving notifications
php artisan channels:mute

# Rename an existing channel you've added!
php artisan channels:rename

# Add a note to a channel (viewable with the `list` command)
php artisan channels:note

# Only keep a channel's videos whose title contains one of the given words
php artisan channels:include

# View statistics about your channels
php artisan other:stats

# Sends a test email to all `ALERT_EMAILS` set in the .ENV. 
php artisan other:mail-test

# Sends a test Discord message to the `DISCORD_WEBHOOK_URL` set in the .ENV.
php artisan other:discord-webhook-test

# Sends a POST request to the `WEBHOOK_POST_URL` set in the .ENV.
php artisan other:post-test
```

### Video Management

```bash
# See all videos the notifier has discovered
php artisan videos:list

# Add videos to the list by URL or ID (see "Adding Videos Manually" below)
php artisan videos:add https://www.youtube.com/watch?v=dQw4w9WgXcQ

# Manually check your channels for new videos
php artisan channels:check
```

### Adding Videos Manually

Add any YouTube video to the list, from a channel you track or not:

```bash
php artisan videos:add https://www.youtube.com/watch?v=dQw4w9WgXcQ https://youtu.be/dQw4w9WgXcQ dQw4w9WgXcQ
```

Accepted input is an 11-character video ID or a `youtube.com` (`/watch?v=`, `/shorts/`, `/live/`, `/embed/`, including `m.` and `music.`) or `youtu.be` link. The title comes from YouTube's oEmbed endpoint; the video's real publish date is read from its watch page, falling back to the time you added it if that fails.

If the video's channel is tracked, the video is attached to that channel. Otherwise it is stored on its own with the uploader's name, and the page lists it under "Added manually" in the channel filter. Manually added videos never send notifications and ignore excluded words and include words. A video that is already stored is skipped (if you removed it on the page, turn on "Show removed" there), and one that fails doesn't stop the rest.

On GitHub Actions, run the Notifier workflow with the `add-video` command and put the URLs or IDs in the `videos` input, separated by `;`.

### Importing Channels

To add many channels at once, put one channel per line in a text file:

```text
# Lines starting with # are ignored
Cooking Show, @somecookingchannel
@anotherchannel
https://www.youtube.com/@yetanotherchannel
Some Channel, UCxxxxxxxxxxxxxxxxxxxxxx
Background Noise, @somehandle, muted
```

Each line is `Label, channel` where the channel is an @handle, a channel URL, or a channel ID. The label is optional; without one, the handle (or ID) is used, and you can change it later with `channels:rename`. Add `, muted` to the end of a line to add that channel muted.

```bash
php artisan channels:import channels.txt

# Add every channel in the file as muted
php artisan channels:import channels.txt --muted
```

Channels that already exist (same ID or label) are skipped, and a line that fails doesn't stop the rest. Each new channel gets the same initial video import as `channels:add`, without sending notifications.

On GitHub Actions, run the Notifier workflow with the `import-channels` command and put the channels in the `channels` input, separated by `;` instead of new lines (e.g. `Label, @handle; @other; Quiet one, @x, muted`). Tick `muted` to add them all muted; this also works for `add-channel`.

### Finding a YouTube Channel ID Manually

**This is only necessary if the automatic channel ID extraction fails!**

When adding a channel, we try our best to automatically determine the ID from their @youtubehandle, however if this fails, here's how to do it manually:

1. Visit the YouTube channel's page
2. View the page source (right-click → View Page Source)
3. Search for `itemprop="identifier" content="`
4. The ID appears after this text as a long string.

If you want to make sure this is correct, visit https://www.youtube.com/channel/ (with their ID appended) in your browser and see if it loads their page.

## Standard Installation

### Requirements

- PHP 8.4+
- Composer
- SQLite, PostgreSQL or MySQL

### Step-by-Step Installation

```bash
# Clone the repository
git clone https://github.com/lewislarsen/youtube-channel-notifier.git
cd youtube-channel-notifier

# Install dependencies
composer install
npm install
npm run build

# Run our friendly interactive installer
php artisan app:install
```

The interactive installer will guide you through:
- Setting up your notification preferences
- Adding your first YouTube channels to monitor

### Manual Installation

If you prefer to configure things yourself:

```bash
# Copy environment file and generate application key
cp .env.example .env
php artisan key:generate

# Configure your database in .env, then run migrations
php artisan migrate

# Add notification settings to .env (see Configuration section)
```

### Scheduler Setup

To automatically check for new videos, add this cron entry to your server:

```bash
* * * * * cd /path-to-your-project && php artisan schedule:run >> /dev/null 2>&1
```

Note: If you're using Docker, the scheduler is already configured and running for you.

## Configuration Options

### Notification Settings

Configure your preferred notification methods in the `.env` file:

#### Email Notifications

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=username
MAIL_PASSWORD=password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=from@example.com

# Single or multiple recipients (comma-separated)
ALERT_EMAILS=your@email.com,another@email.com
```

#### Discord Notifications

```env
DISCORD_WEBHOOK_URL=https://discord.com/api/webhooks/your-webhook-url
```

#### POST Webhook Notification

By populating `WEBHOOK_POST_URL` in your `.env`, the notifier will send a POST request to the specified URL with the video details. The request body will be in JSON format:

```json
{
    "title": "How to Build a Simple Neural Network from Scratch",
    "video_url": "https://www.youtube.com/watch?v=abc123xyz",
    "thumbnail": "https://i.ytimg.com/vi/abc123xyz/maxresdefault.jpg",
    "published_at": "2023-10-01 12:00:00",
    "published_at_formatted": "01 Oct 2023 12:00 PM",
    "channel": {
        "label": "Tech Academy",
        "url": "https://www.youtube.com/channel/UCtech123"
    }
}
```

### YouTube Shorts

Shorts are ignored by default. Set `SHORTS` in your `.env` file to change that:

```env
SHORTS=include
```

- `exclude` (default): only regular videos.
- `include`: regular videos and Shorts. This makes 2 feed requests per channel on every check instead of 1.
- `only`: Shorts only.

Shorts are marked in the database (`is_short`). If a feed request fails, that channel is skipped for the run and tried again on the next check, so nothing is missed.

On GitHub Actions the setting comes from the `YCN_SHORTS` repository variable (Settings > Secrets and variables > Actions > Variables), which defaults to `include`. The Pages video list then has a Shorts filter (Hide shorts, Show shorts, Only shorts; hidden by default) that appears once there are Shorts in the list.

### Weekly Notification Emails

You can enable weekly summary emails to receive a digest of all new videos from your tracked channels. Set the following in your `.env` file:

```env
DISPATCH_WEEKLY_SUMMARY_EMAIL=true
```
Please note that by default, this feature is disabled. 


### Video Filtering

The project automatically filters out certain types of content by default. The excluded words are stored in the database and can be managed through the application.

#### Default Excluded Words
By default, the following terms are excluded:
- `live`, `LIVE` - Filters out livestream content
- `premiere` - Filters out premiere events  
- `trailer` - Filters out trailer videos
- `teaser` - Filters out teaser content
- `preview` - Filters out preview videos

#### Managing Excluded Words
The excluded words are stored in the `excluded_words` database table and can be managed using the provided artisan commands:

```bash
# List all excluded words
php artisan excluded-words:list

# Add a new excluded word
php artisan excluded-words:add "word"

# Remove an excluded word
php artisan excluded-words:remove "word"
```

#### Include Words (per channel)
To follow only part of a channel (e.g. one series), give it include words. New videos from that channel are skipped unless their title contains at least one of them (not case-sensitive). Excluded words still apply on top.

```bash
# Prompts for the channel and a comma-separated list of words; leave empty to clear
php artisan channels:include "Channel Name"
```

After setting words, the command offers to delete that channel's existing videos that don't match (default: no).

The command can also run without prompts, which is what the GitHub Actions workflow uses:

```bash
# Add words (already-present words are skipped, not case-sensitive)
php artisan channels:include "Channel Name" --add="minecraft, hardcore"

# Remove words (words that aren't set only produce a warning)
php artisan channels:include "Channel Name" --remove="hardcore"

# Remove all include words (the channel keeps every video again)
php artisan channels:include "Channel Name" --clear

# Also delete the channel's existing videos that don't match (no confirmation)
php artisan channels:include "Channel Name" --add="minecraft" --prune
```

`--add` and `--remove` can be combined (remove runs first); `--clear` can't be combined with either. Without `--prune`, existing non-matching videos are kept and the command says how many. `channels:list` shows each channel's include words.

On GitHub Actions, run the Notifier workflow with `add-include-words` or `remove-include-words` (channel label in `name`, words separated by `,` in `words`), `clear-include-words`, or `list-include-words`. Tick `prune` to also delete the channel's existing videos that don't match.

Each excluded word contains:
- `word`: The term to filter by (case-sensitive matching)

By default, the application filters out:
- Livestreams (containing "live" or "LIVE")
- Premieres
- Trailers
- Teasers
- Previews

You can customize this list by editing the configuration file.

## FAQ

### Does this application download or store videos?
Not at all! We only track metadata (title, publish date, URL, description) about videos through public RSS feeds. No video content is ever downloaded, stored, or processed.

### How often does it check for new videos?
The notifier checks every 5 minutes. YouTube typically takes 20-30 minutes for new videos to appear on their RSS feeds, so you may not see notifications immediately after a video is published.

### Does this use the YouTube API?
No, and that's a good thing! The application uses YouTube's public RSS feeds, which means:
- No API key required
- No quotas or rate limits to worry about
- Simpler setup for you

### Does it work with private/unlisted videos?
No, we can only detect publicly available videos that appear in the channel's public RSS feed.

### Can I get notifications for livestreams?
By default, we attempt to filter out livestreams. If you want to receive notifications for (likely) livestreams, you can remove the 'live' and 'LIVE' excluded words:

```bash
php artisan excluded-words:remove "live"
php artisan excluded-words:remove "LIVE"
```

### Does it support platforms other than YouTube?
There are no plans to support platforms other than YouTube.

### How can I request a new notification channel?
Please create an issue in the repository and I'll get back to you.

### What about shorts?
Shorts are excluded by default and can be included or tracked on their own with the `SHORTS` setting (see "YouTube Shorts" above).

### How do I set my timezone?
You can set your timezone in the `.env` file using the `USER_TIMEZONE` variable. You can find a list of supported timezones in the [PHP documentation](https://www.php.net/manual/en/timezones.php).

### How do I set my language?
You can set your preferred language in the `.env` file using the `USER_LANGUAGE` variable. The application currently supports English but can be extended to support other languages in the future.

If you want to help with translations, please open an issue or submit a pull request with your language files.

## Support & Community

If you encounter any issues or have ideas for improvements, please open an issue.

## Contributing

Contributions are welcomed! If you'd like to help improve the project, please feel free to submit a Pull Request, and I'll give it a read as soon as I can.

I ask that any PRs have tests included (where relevant). We want to make sure this tool is reliable.

## Testing

This project uses [Pest](https://pestphp.com) for testing:

```bash
# Run all tests
./vendor/bin/pest
```
