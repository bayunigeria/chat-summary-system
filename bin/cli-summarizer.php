<?php
/**
 * Semi-automatic chat summarizer from exported chat files.
 *
 * Compliance-friendly workflow:
 * 1) User manually exports chat from app.
 * 2) Script reads local export file.
 * 3) Script sends concise summary prompt to AI.
 *
 * Usage:
 * php bin/cli-summarizer.php --input=/path/chat.txt
 * php bin/cli-summarizer.php --input=/path/chat.json --max-messages=250 --output-dir=/path/summaries
 * 
 * From /var/www integration:
 * php /home/proposal/projects/chat-summary/bin/cli-summarizer.php --input=/path/chat.txt
 */

require_once __DIR__ . '/../bootstrap.php';

function parseArg($name, $default = null)
{
    global $argv;

    foreach ($argv as $arg) {
        if (strpos($arg, '--' . $name . '=') === 0) {
            return substr($arg, strlen($name) + 3);
        }
    }

    return $default;
}

$input = parseArg('input', '');
$output = parseArg('output', '');
$outputDir = parseArg('output-dir', '');
$language = parseArg('language', 'Bahasa Indonesia');
$maxMessages = (int)parseArg('max-messages', '300');
$title = parseArg('title', 'Chat Summary');
$nameTemplate = parseArg('name-template', '{date}-{stem}-summary');

if ($input === '') {
    fwrite(STDERR, "Missing required --input argument.\n");
    exit(1);
}

if ($maxMessages <= 0) {
    fwrite(STDERR, "Invalid --max-messages value. Must be > 0.\n");
    exit(1);
}

$ai = new TradingAI(OPENAI_API_KEY, OPENAI_MODEL, OPENAI_BASE_URL);
$service = new ChatSummaryService($ai);

try {
    $result = $service->summarizeExport($input, [
        'language' => $language,
        'maxMessages' => $maxMessages,
        'title' => $title,
        'outputPath' => $output,
        'outputDir' => $outputDir,
        'nameTemplate' => $nameTemplate,
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

if ($result['outputPath'] !== '') {
    fwrite(STDOUT, "Summary written to: " . $result['outputPath'] . "\n");
} else {
    fwrite(STDOUT, $result['fullOutput']);
}
