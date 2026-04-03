<?php
/**
 * Bootstrap configuration for Chat Summary System
 * 
 * Handles:
 * - Dependency loading (TradingAI, ChatSummaryService)
 * - API configuration (Telegram Bot, OpenAI/Groq)
 * - Path resolution for both standalone and integrated setups
 */

// Detect if running from integrated context or standalone
$isIntegrated = defined('OPENAI_API_KEY');
$projectRoot = __DIR__;
$appRoot = $isIntegrated ? dirname(__DIR__, 2) . '/var/www' : null;

// Load app config if not already loaded
if ($appRoot && file_exists($appRoot . '/config-telegram-bot.php')) {
    require_once $appRoot . '/config-telegram-bot.php';
} else {
    // Standalone mode - expect config via environment or external loader
    if (!defined('OPENAI_API_KEY')) {
        throw new RuntimeException(
            'OPENAI_API_KEY not defined. ' .
            'Either integrate with /var/www (where config exists) or load config manually.'
        );
    }
}

// Ensure required constants
if (!defined('OPENAI_MODEL')) {
    define('OPENAI_MODEL', 'gpt-4-turbo');
}
if (!defined('OPENAI_BASE_URL')) {
    define('OPENAI_BASE_URL', 'https://api.openai.com/v1');
}

// Load core classes
if ($isIntegrated && file_exists($appRoot . '/classes/TradingAI.php')) {
    require_once $appRoot . '/classes/TradingAI.php';
} elseif (file_exists($projectRoot . '/src/TradingAI.php')) {
    require_once $projectRoot . '/src/TradingAI.php';
} else {
    throw new RuntimeException('TradingAI class not found. Check integration setup.');
}

require_once $projectRoot . '/src/ChatSummaryService.php';

// Return configuration object for easy access
return [
    'projectRoot' => $projectRoot,
    'appRoot' => $appRoot,
    'isIntegrated' => $isIntegrated,
    'apiKey' => OPENAI_API_KEY,
    'model' => OPENAI_MODEL,
    'baseUrl' => OPENAI_BASE_URL,
];
