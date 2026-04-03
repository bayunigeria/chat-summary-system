# Chat Summary System

Semi-automatic chat export summarizer using AI (Groq/OpenAI API). Compliance-friendly workflow that doesn't require bot membership in groups.

## Features

✅ **No Bot Membership Required** - Works with manual chat exports  
✅ **Local AI Processing** - Uses Groq LLaMA 3.3 70B or OpenAI API  
✅ **Multiple Formats** - Support for .txt and .json exports  
✅ **CLI + Web UI** - Command-line tools and web upload interface  
✅ **Batch Processing** - Automatic inbox → summary pipeline with file movement tracking  
✅ **Retention Policy** - Auto-cleanup: 7 days for processed files, 30 days for uploads  
✅ **Template Naming** - Flexible output naming: `{date}`, `{stem}`, `{time}`, `{datetime}`  

## Architecture

```
/home/proposal/projects/chat-summary/
├── bootstrap.php              # Dependency loader & config bridge
├── composer.json              # PHP project metadata & scripts
├── README.md                  # This file
├── .gitignore                 # Git exclusions
├── docs/                      # Documentation
├── src/
│   └── ChatSummaryService.php # Core service class (parser, summarizer, cleanup)
├── bin/
│   ├── cli-summarizer.php     # Single file or batch summarizer
│   ├── batch-runner.sh        # Bash processor for inbox folder
│   └── maintenance.php        # Retention policy cleanup
└── web/
    └── index.php              # Web upload + instant summary UI
```

## Setup

### Prerequisites

- PHP 7.4+
- `curl` extension (for API calls)
- `json` extension
- Access to Groq API key or OpenAI API key

### Option 1: Standalone Mode (New Project)

```bash
cd /home/proposal/projects/chat-summary

# Install dependencies (optional, for development tools)
composer install

# Create data directories
mkdir -p chat-exports/{inbox,processed,failed} chat-summaries chat-exports/uploads-web
chmod 0777 chat-exports chat-exports/{inbox,processed,failed} chat-summaries chat-exports/uploads-web
```

Then create a `.env.local` or pass config via environment:

```php
putenv('OPENAI_API_KEY=your-key-here');
putenv('OPENAI_MODEL=gpt-4-turbo');
putenv('OPENAI_BASE_URL=https://api.openai.com/v1');
```

### Option 2: Integration Mode (With /var/www)

If integrating with existing `/var/www` application:

```bash
# Symlink to web root for easy access
ln -s /home/proposal/projects/chat-summary/web /var/www/chat-summary-upload

# Use /var/www config - bootstrap.php will auto-detect and load it
# No additional setup needed - uses existing OPENAI_API_KEY, etc.
```

## Usage

### CLI: Single File Summary

```bash
php bin/cli-summarizer.php --input=/path/to/chat.txt
```

Options:
- `--input=/path` (required) - Input file (.txt or .json)
- `--output=/path/summary.md` - Specific output file
- `--output-dir=/path` - Output directory (uses template naming)
- `--language=Bahasa Indonesia` - Language for summary (default: Bahasa Indonesia)
- `--max-messages=300` - Max messages to analyze (default: 300, max: 2000)
- `--title="My Chat"` - Summary title
- `--name-template="{date}-{stem}-summary"` - Output filename template

**Template Placeholders:**
- `{date}` → `20260403`
- `{stem}` → filename without extension
- `{time}` → `180530`
- `{datetime}` → `20260403-180530`

Example:
```bash
php bin/cli-summarizer.php \
  --input=/tmp/group-export.json \
  --output-dir=./chat-summaries \
  --name-template="{date}-{stem}" \
  --language="Bahasa Indonesia" \
  --max-messages=500 \
  --title="Project Planning Discussion"
```

### Batch Processing: Folder → Auto-Summary

```bash
# From project directory
bash bin/batch-runner.sh

# With custom base directory
bash bin/batch-runner.sh --base-dir=/var/www

# Preview without processing
bash bin/batch-runner.sh --dry-run
```

**Workflow:**
1. Place `.txt` or `.json` files in `chat-exports/inbox/`
2. Run batch processor
3. Successful files → `chat-exports/processed/`
4. Failed files → `chat-exports/failed/`
5. Summaries → `chat-summaries/`

### Web Upload Interface

**Standalone:**
```bash
php -S localhost:8080 -t web/
# Visit: http://localhost:8080
```

**With /var/www integration:**
- Visit: `http://your-domain/chat-summary-upload/`
- Requires authentication (uses `/var/www/config.php` login)

Features:
- Upload .txt or .json file
- Customizable title, language, max messages
- Instant summary display
- Recent 20 summaries listed
- Auto-cleanup on page load (enforces retention policies)

### Maintenance: Enforce Retention

```bash
php bin/maintenance.php
```

Deletes:
- Files in `processed/`, `failed/`, `summaries/` older than 7 days
- Files in `uploads-web/` older than 30 days

**Via Cron (recommended):**
```bash
# Run cleanup twice daily at 8:10 AM and 8:10 PM
10 8,20 * * * cd /home/proposal/projects/chat-summary && php bin/maintenance.php >> /tmp/chat-summary-maintenance.log 2>&1
```

## Chat Export Formats

### Text Format (.txt)

```
[10:00] Alice: Halo semua
[10:01] Bob: Apa kabar?
[10:02] Charlie: Baik saja
```

Supports: `[HH:MM]`, `[HH:MM:SS]`, timestamps, or plain text

### JSON Format (.json)

Telegram Bot API export or Telegram Desktop export:
```json
{
  "messages": [
    {
      "id": 1,
      "date": "2024-04-03T10:00:00",
      "from": "Alice",
      "text": "Halo semua"
    },
    {
      "id": 2,
      "date": "2024-04-03T10:01:00",
      "from": "Bob",
      "text": "Apa kabar?"
    }
  ]
}
```

Or any array of objects with `sender`/`name`/`from` and `text`/`message` fields.

## Configuration

### Using External Config

Create a config loader before bootstrap:

```php
<?php
define('OPENAI_API_KEY', $_ENV['MY_API_KEY']);
define('OPENAI_MODEL', 'groq-llama3.3-70b');
define('OPENAI_BASE_URL', 'https://api.groq.com/openai/v1');

require_once __DIR__ . '/bootstrap.php';
```

### API Keys

**Groq (Recommended):**
- Free tier: 5,000 requests/month
- Model: `mixtral-8x7b-32768`
- URL: `https://api.groq.com/openai/v1`

**OpenAI:**
- Model: `gpt-4-turbo` or `gpt-3.5-turbo`
- URL: `https://api.openai.com/v1`

Get keys:
- Groq: https://console.groq.com
- OpenAI: https://platform.openai.com

## Integration with /var/www

### Link Web Interface

```bash
ln -s /home/proposal/projects/chat-summary/web /var/www/chat-summary-upload
```

### Use CLI from /var/www Scripts

```php
<?php
// In any /var/www script
require_once '/home/proposal/projects/chat-summary/bootstrap.php';

$ai = new TradingAI(OPENAI_API_KEY, OPENAI_MODEL, OPENAI_BASE_URL);
$service = new ChatSummaryService($ai);

$result = $service->summarizeExport('/var/www/exports/chat.txt', [
    'language' => 'Bahasa Indonesia',
    'maxMessages' => 300,
    'outputDir' => '/var/www/chat-summaries',
    'nameTemplate' => '{date}-{stem}',
]);

echo $result['fullOutput'];
```

### Run Batch from Cron

```bash
# Process /var/www exports daily at 2 AM
0 2 * * * bash /home/proposal/projects/chat-summary/bin/batch-runner.sh --base-dir=/var/www
```

## Testing

```bash
# Lint all PHP files
composer run lint

# Or manually
php -l src/ChatSummaryService.php
php -l bin/cli-summarizer.php
php -l bin/maintenance.php
php -l web/index.php
```

Test with sample file:
```bash
php bin/cli-summarizer.php --input=./test-chat.txt
```

## Troubleshooting

### "OPENAI_API_KEY not defined"

**Solution:** Ensure API key is set before bootstrap:
- Edit `.env.local` in project root, OR
- Set as environment variable: `export OPENAI_API_KEY=...`
- Or include in calling script before requiring bootstrap

### "TradingAI class not found"

**Solution:** 
- For standalone mode: Copy `TradingAI.php` to `src/TradingAI.php`
- For integrated mode: Ensure `/var/www/classes/TradingAI.php` exists

### "Failed to save uploaded file" (Web UI)

**Solution:** Check permissions on `chat-exports/` directory:
```bash
chmod 0777 /var/www/chat-exports chat-exports/{inbox,processed,failed,uploads-web}
```

### Output file not created

**Solution:** Ensure output directory exists and is writable:
```bash
mkdir -p /var/www/chat-summaries
chmod 0777 /var/www/chat-summaries
```

## Performance

- **Small files (< 100 messages):** ~5-10 seconds
- **Medium files (100-500 messages):** ~10-30 seconds  
- **Large files (500-2000 messages):** ~30-60 seconds

Times depend on API latency. Using Groq is faster than OpenAI.

## Security

⚠️ **Warnings:**
- API keys should NOT be committed to git
- Use `.env` files or environment variables
- Web upload requires login (if integrated with /var/www)
- Exported chat files may contain sensitive data - use retention cleanup

## License

MIT

## Support

For issues or questions, refer to:
- Main app documentation in `/var/www`
- Related docs in `docs/` folder
