# Semi-Automatic Chat Summary (Compliance-Friendly)

This workflow does not require adding a bot into your groups.

## Why This Is Safer

- No scraping from private app sessions.
- No background read access to groups.
- You manually export chat, then summarize locally.

## Full Workflow (Recommended)

1. Export chat manually from Telegram or WhatsApp.
2. Drop export files into `/var/www/chat-exports/inbox`.
3. Run batch summary once.
4. Read output in `/var/www/chat-summaries`.
5. Processed files are auto-moved to `/var/www/chat-exports/processed`.
6. Failed files are auto-moved to `/var/www/chat-exports/failed`.

## Files Used

- `/var/www/summarize-chat-export.php` (single file summarizer)
- `/var/www/run-chat-summary-batch.sh` (batch runner)
- `/var/www/chat-summary-maintenance.php` (retention cleanup)
- `/var/www/chat-summary-web.php` (web upload + instant summary)

## Folder Structure

```text
/var/www/
	chat-exports/
		inbox/       # drop exported .txt/.json files here
		processed/   # successfully summarized files
		failed/      # files that failed to parse/summarize
	chat-summaries/ # generated markdown summaries
```

## Single File Mode

Print summary to terminal:

```bash
php /var/www/summarize-chat-export.php --input=/path/to/chat.txt
```

Save summary to markdown file:

```bash
php /var/www/summarize-chat-export.php --input=/path/to/chat.txt --output=/var/www/chat-summaries/chat-summary.md
```

Tune message limit and title:

```bash
php /var/www/summarize-chat-export.php --input=/path/to/chat.json --max-messages=250 --title="Ringkasan Grup A"
```

Set output language:

```bash
php /var/www/summarize-chat-export.php --input=/path/to/chat.txt --language="Bahasa Indonesia"
```

Supported input:
- `.txt` exports (common WhatsApp formats)
- `.json` exports (Telegram Desktop export with `messages` array)

## Batch Mode (Daily Use)

Run all files from inbox:

```bash
/var/www/run-chat-summary-batch.sh
```

Run with custom language, cap, and naming template:

```bash
/var/www/run-chat-summary-batch.sh --language="Bahasa Indonesia" --max-messages=300 --name-template="{date}-{stem}-{time}-digest"
```

Preview commands without executing:

```bash
/var/www/run-chat-summary-batch.sh --dry-run
```

Template placeholders:
- `{stem}` = filename without extension
- `{date}` = `YYYYMMDD`
- `{time}` = `HHMMSS`
- `{datetime}` = `YYYYMMDD-HHMMSS`

## Suggested Routine

- Morning (08:00): export top-priority groups and run batch.
- Evening (20:00): export only the noisiest groups and run batch.
- Keep `--max-messages` around 200-400 to reduce cost/noise.

## Optional Cron (Still Semi-Automatic)

Cron only automates processing files already in inbox.
You still export chats manually, so this remains compliance-friendly.

```bash
crontab -e
```

```cron
5 8,20 * * * /var/www/run-chat-summary-batch.sh --language="Bahasa Indonesia" --max-messages=300 >> /var/www/logs/chat-summary-batch.log 2>&1
10 8,20 * * * php /var/www/chat-summary-maintenance.php >> /var/www/logs/chat-summary-maintenance.log 2>&1
```

## Web Interface (Upload & Read Directly)

Open in browser:

```text
https://YOUR_DOMAIN/chat-summary-web.php
```

What it does:
- Upload `.txt` or `.json` export file.
- Generate summary immediately and show result on screen.
- Save summary file to `/var/www/chat-summaries`.
- Auto-clean old files by policy:
  - `processed/failed/summaries`: 7 days
  - `uploads-web`: 30 days

## Compliance Notes

- Do not process confidential chats without permission.
- Store exported files securely and remove them when no longer needed.
- For work data, run in your own trusted environment.
- Rotate or purge `processed/failed/summaries` periodically.
