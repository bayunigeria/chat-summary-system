<?php
/**
 * Maintenance script: enforce retention policies
 * - 7 days for processed/failed/summaries
 * - 30 days for uploaded files
 * 
 * Usage:
 * php bin/maintenance.php
 * 
 * Run via cron: 10 8,20 * * * cd /home/proposal/projects/chat-summary && php bin/maintenance.php
 */

$projectRoot = dirname(__DIR__);
$config = require $projectRoot . '/bootstrap.php';

$base = $config['appRoot'] ?: $projectRoot;

$ai = new TradingAI(OPENAI_API_KEY, OPENAI_MODEL, OPENAI_BASE_URL);
$service = new ChatSummaryService($ai);

$rules = [
    [
        'dir' => $base . '/chat-exports/processed',
        'retentionDays' => 7,
        'extensions' => ['txt', 'json'],
    ],
    [
        'dir' => $base . '/chat-exports/failed',
        'retentionDays' => 7,
        'extensions' => ['txt', 'json'],
    ],
    [
        'dir' => $base . '/chat-summaries',
        'retentionDays' => 7,
        'extensions' => ['md'],
    ],
    [
        'dir' => $base . '/chat-exports/uploads-web',
        'retentionDays' => 30,
        'extensions' => ['txt', 'json'],
    ],
];

$deleted = $service->cleanupFiles($rules);

echo 'Deleted files: ' . count($deleted) . PHP_EOL;
foreach ($deleted as $path) {
    echo $path . PHP_EOL;
}
