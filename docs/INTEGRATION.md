# Integration Guide: Chat Summary System with /var/www

This guide explains how to integrate the `/home/proposal/projects/chat-summary` project with your existing `/var/www` application.

## Architecture Overview

```
┌─────────────────────┐
│  /var/www (Existing)│
│  ├─ config.php      │ ← API keys, login config
│  ├─ classes/        │
│  │  └─ TradingAI.php│ ← AI service
│  ├─ chat-exports/   │ ← Shared data dirs
│  └─ chat-summaries/ │
│
└─────────────────────────────────────────┐
                                          │
┌─────────────────────────────────────────┘
│
├─ /home/proposal/projects/chat-summary/
│  ├─ bootstrap.php    ← Auto-detects /var/www & loads config
│  ├─ src/
│  │  └─ ChatSummaryService.php ← Core logic
│  ├─ bin/
│  │  ├─ cli-summarizer.php
│  │  ├─ batch-runner.sh
│  │  └─ maintenance.php
│  └─ web/
│     └─ index.php ← Upload interface
```

## Setup Steps

### 1. Verify Project Created

```bash
ls -la /home/proposal/projects/chat-summary/
```

Expected output:
```
total 52
drwxrwxr-x  7 proposal proposal  4096 Apr  3 18:00 .
drwxrwxr-x  3 proposal proposal  4096 Apr  3 18:00 ..
-rw-rw-r--  1 proposal proposal  1320 Apr  3 18:00 README.md
-rw-rw-r--  1 proposal proposal   452 Apr  3 18:00 .gitignore
-rw-rw-r--  1 proposal proposal   650 Apr  3 18:00 composer.json
-rw-rw-r--  1 proposal proposal  2100 Apr  3 18:00 bootstrap.php
drwxrwxr-x  2 proposal proposal  4096 Apr  3 18:00 bin/
drwxrwxr-x  2 proposal proposal  4096 Apr  3 18:00 src/
drwxrwxr-x  2 proposal proposal  4096 Apr  3 18:00 web/
-rwxr-xr-x  1 proposal proposal  1234 Apr  3 18:00 bin/batch-runner.sh
```

### 2. Create Symlink to Web Root (Optional but Recommended)

Makes the web upload interface accessible:

```bash
cd /var/www
ln -s /home/proposal/projects/chat-summary/web chat-summary-upload
ls -la chat-summary-upload   # Should show symlink
```

Now accessible at: `http://your-domain.com/chat-summary-upload/`

### 3. Ensure Data Directories Exist

The system expects these directories in `/var/www`:

```bash
cd /var/www
mkdir -p chat-exports/{inbox,processed,failed} chat-summaries chat-exports/uploads-web

# Fix permissions for web server access
chmod 0777 chat-exports chat-exports/inbox chat-exports/processed chat-exports/failed chat-summaries chat-exports/uploads-web
```

Verify:
```bash
ls -la chat-exports/
```

### 4. Verify API Configuration

Check `/var/www/config-telegram-bot.php` has the API keys:

```php
// Should be defined
define('OPENAI_API_KEY', '...');
define('OPENAI_MODEL', 'mixtral-8x7b-32768'); // or gpt-4-turbo
define('OPENAI_BASE_URL', 'https://api.groq.com/openai/v1');
```

If not, add them to `/var/www/config-telegram-bot.php` or `/var/www/config.php`

## Usage from /var/www

### Via CLI

```bash
php /home/proposal/projects/chat-summary/bin/cli-summarizer.php \
  --input=/var/www/chat-exports/inbox/export.txt \
  --output-dir=/var/www/chat-summaries \
  --language="Bahasa Indonesia" \
  --title="My Summary"
```

### Via Batch Runner

```bash
bash /home/proposal/projects/chat-summary/bin/batch-runner.sh --base-dir=/var/www
```

Or from cron:
```bash
# /etc/cron.d/chat-summary or add to crontab -e
10 8,20 * * * bash /home/proposal/projects/chat-summary/bin/batch-runner.sh --base-dir=/var/www >> /var/log/chat-summary.log 2>&1
```

### Via PHP Code

Include in any `/var/www` PHP script:

```php
<?php
require_once '/home/proposal/projects/chat-summary/bootstrap.php';

$service = new ChatSummaryService(
    new TradingAI(OPENAI_API_KEY, OPENAI_MODEL, OPENAI_BASE_URL)
);

// Summarize a file
$result = $service->summarizeExport('/var/www/chat-exports/inbox/chat.txt', [
    'language' => 'Bahasa Indonesia',
    'maxMessages' => 500,
    'title' => 'Project Status Update',
    'outputDir' => '/var/www/chat-summaries',
    'nameTemplate' => '{date}-{stem}-ringkasan',
]);

echo "Summary saved to: " . $result['outputPath'] . "\n";
echo "Messages analyzed: " . $result['messagesAnalyzed'] . "\n";
echo "\n" . $result['fullOutput'];
```

### Via Web Interface

1. Visit: `http://your-domain/chat-summary-upload/`
2. Login (uses `/var/www` authentication)
3. Upload `.txt` or `.json` file
4. View instant summary
5. See recent 20 summaries in list

## File Structure After Integration

```
/var/www/
├── config.php                        ← Login config
├── config-telegram-bot.php           ← API keys (OPENAI_API_KEY, etc)
├── approval.php
├── dashboard.php
├── process.php
├── telegram-bot.php
├── classes/
│   ├── TradingAI.php                ← Loaded by bootstrap.php
│   └── TelegramBotDatabase.php
├── chat-exports/                     ← Shared data
│   ├── inbox/                        ← Place export files here
│   ├── processed/                    ← Success files moved here
│   ├── failed/                       ← Failed files moved here
│   └── uploads-web/                  ← Web upload temp storage
├── chat-summaries/                   ← Output summaries
├── chat-summary-upload -> (/home/proposal/projects/chat-summary/web)
│                           ↑ symlink
└── ...

/home/proposal/projects/chat-summary/
├── README.md
├── bootstrap.php                     ← Auto-loads /var/www config
├── src/ChatSummaryService.php
├── bin/
│   ├── cli-summarizer.php
│   ├── batch-runner.sh
│   └── maintenance.php
└── web/
    └── index.php
```

## Configuration Hierarchy

The bootstrap process loads configuration in this order:

1. **Already defined constants?** → Use them
2. **Look for `/var/www/config-telegram-bot.php`?** → Require it
3. **Fallback environment variables?** → Check for OPENAI_API_KEY in $_ENV

This ensures:
- ✅ Integrated mode uses existing `/var/www` config
- ✅ Standalone mode can use `.env` or manual definition
- ✅ No duplicate config file management

## Troubleshooting

### Bootstrap Can't Find TradingAI

**Error:** `TradingAI class not found`

**Fix:** Ensure `/var/www/classes/TradingAI.php` exists:
```bash
ls -la /var/www/classes/TradingAI.php
```

If missing, either:
- Copy it: `cp /var/www/classes/TradingAI.php /home/proposal/projects/chat-summary/src/`
- Or ensure the class is available when bootstrap requires it

### Web Upload Permission Denied

**Error:** `Gagal menyimpan file upload`

**Fix:**
```bash
chmod 0777 /var/www/chat-exports /var/www/chat-exports/uploads-web /var/www/chat-summaries
```

### API Key Not Defined

**Error:** `OPENAI_API_KEY not defined`

**Fix:** Ensure `/var/www/config-telegram-bot.php` contains:
```php
define('OPENAI_API_KEY', 'sk-...');
define('OPENAI_MODEL', '...');
define('OPENAI_BASE_URL', '...');
```

### Bootstrap Taking Too Long

**Cause:** Groq API may have latency on first request

**Solution:** First call always takes ~3-5s (API warmup). Subsequent calls are <1s typically.

## Maintenance

### Run Cleanup Manually

```bash
php /home/proposal/projects/chat-summary/bin/maintenance.php
```

### Add to Cron

```bash
cat << 'EOF' | crontab -
# Cleanup old files twice daily
10 8,20 * * * php /home/proposal/projects/chat-summary/bin/maintenance.php >> /var/log/chat-summary-maintenance.log 2>&1
EOF

# Verify
crontab -l | grep chat-summary
```

### Monitor Logs

```bash
tail -f /var/log/chat-summary-maintenance.log
tail -f /tmp/chat-summary-maintenance.log
```

## Git Workflow

The project is version-controlled. To track changes:

```bash
cd /home/proposal/projects/chat-summary
git status                     # Check status
git add <file>                 # Stage changes
git commit -m "Description"    # Commit
git log --oneline              # View history
```

Initial commit includes all core functionality. Future development:
- Feature branches: `git checkout -b feature/export-to-slack`
- Bugfixes: `git checkout -b fix/unicode-issue`

## Next Steps

1. ✅ Setup complete - project is ready
2. 📋 Place chat export files in `/var/www/chat-exports/inbox/`
3. 🚀 Run batch processor: `bash /home/proposal/projects/chat-summary/bin/batch-runner.sh --base-dir=/var/www`
4. 📊 Check results in `/var/www/chat-summaries/`
5. 🔄 Optionally add to cron for automated daily summaries

## Support

- **General Q&A**: See `README.md` in project root
- **Troubleshooting**: Check "Troubleshooting" section above
- **New features**: Develop on feature branches and test locally first
- **Production**: Always test batch run with `--dry-run` flag first

---

**Project Location:** `/home/proposal/projects/chat-summary`  
**Web Interface:** `http://your-domain/chat-summary-upload/` (if symlinked)  
**Data Directory:** `/var/www/chat-exports/` + `/var/www/chat-summaries/`  
**Status:** Ready for production ✅
