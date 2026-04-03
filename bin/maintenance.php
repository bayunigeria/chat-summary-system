<?php

require_once __DIR__ . '/config-telegram-bot.php';
require_once __DIR__ . '/classes/TradingAI.php';
require_once __DIR__ . '/classes/ChatSummaryService.php';

$base = __DIR__;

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
