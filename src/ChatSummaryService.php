<?php

class ChatExportParser
{
    public function parseFile($inputPath)
    {
        if (!file_exists($inputPath)) {
            throw new InvalidArgumentException('Input file not found: ' . $inputPath);
        }

        $ext = strtolower(pathinfo($inputPath, PATHINFO_EXTENSION));
        if ($ext === 'json') {
            return $this->parseJsonExport($inputPath);
        }

        return $this->parseTextExport($inputPath);
    }

    private function parseJsonExport($inputPath)
    {
        $raw = file_get_contents($inputPath);
        $data = json_decode($raw, true);

        if (!is_array($data)) {
            throw new RuntimeException('Invalid JSON export format.');
        }

        $entries = [];

        if (isset($data['messages']) && is_array($data['messages'])) {
            foreach ($data['messages'] as $msg) {
                if (!is_array($msg)) {
                    continue;
                }

                $text = $this->normalizeMessageText($msg['text'] ?? '');
                if ($text === '') {
                    continue;
                }

                $sender = trim((string)($msg['from'] ?? 'Unknown'));
                if ($sender === '') {
                    $sender = 'Unknown';
                }

                $entries[] = [
                    'timestamp' => $this->normalizeTimestamp($msg['date'] ?? ''),
                    'sender' => $sender,
                    'text' => $text,
                ];
            }
        }

        return $entries;
    }

    private function parseTextExport($inputPath)
    {
        $lines = file($inputPath, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new RuntimeException('Unable to read input text file.');
        }

        $entries = [];
        $current = null;

        foreach ($lines as $line) {
            $line = trim((string)$line);
            if ($line === '') {
                continue;
            }

            $parsed = $this->parseMessageLine($line);
            if ($parsed !== null) {
                if ($current !== null) {
                    $entries[] = $current;
                }
                $current = $parsed;
                continue;
            }

            if ($current !== null) {
                $current['text'] .= ' ' . $line;
            }
        }

        if ($current !== null) {
            $entries[] = $current;
        }

        return $entries;
    }

    private function parseMessageLine($line)
    {
        if (preg_match('/^\[(\d{1,2}\/\d{1,2}\/\d{2,4}),\s*(\d{1,2}[:.]\d{2}(?::\d{2})?)\]\s+([^:]+):\s*(.+)$/', $line, $m)) {
            return [
                'timestamp' => $this->normalizeTimestamp($m[1] . ' ' . str_replace('.', ':', $m[2])),
                'sender' => trim($m[3]),
                'text' => trim($m[4]),
            ];
        }

        if (preg_match('/^(\d{1,2}\/\d{1,2}\/\d{2,4}),\s*(\d{1,2}[:.]\d{2}(?::\d{2})?)\s+-\s+([^:]+):\s*(.+)$/', $line, $m)) {
            return [
                'timestamp' => $this->normalizeTimestamp($m[1] . ' ' . str_replace('.', ':', $m[2])),
                'sender' => trim($m[3]),
                'text' => trim($m[4]),
            ];
        }

        if (preg_match('/^\[(.*?)\]\s+([^:]+):\s*(.+)$/', $line, $m)) {
            return [
                'timestamp' => $this->normalizeTimestamp($m[1]),
                'sender' => trim($m[2]),
                'text' => trim($m[3]),
            ];
        }

        return null;
    }

    private function normalizeMessageText($text)
    {
        if (is_array($text)) {
            $parts = [];
            foreach ($text as $part) {
                if (is_string($part)) {
                    $parts[] = $part;
                } elseif (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                    $parts[] = $part['text'];
                }
            }
            $text = implode(' ', $parts);
        }

        $text = trim((string)$text);
        if ($text === '') {
            return '';
        }

        $ignored = [
            '<Media omitted>',
            'image omitted',
            'video omitted',
            'sticker omitted',
            'this message was deleted',
            'pesan ini telah dihapus',
        ];

        if (in_array(strtolower($text), $ignored, true)) {
            return '';
        }

        return preg_replace('/\s+/', ' ', $text);
    }

    private function normalizeTimestamp($raw)
    {
        $raw = trim((string)$raw);
        if ($raw === '') {
            return '';
        }

        $time = strtotime($raw);
        if ($time === false) {
            return '';
        }

        return date('Y-m-d H:i:s', $time);
    }
}

class ChatSummaryService
{
    private $tradingAI;
    private $parser;

    public function __construct(TradingAI $tradingAI, ChatExportParser $parser = null)
    {
        $this->tradingAI = $tradingAI;
        $this->parser = $parser ?: new ChatExportParser();
    }

    public function summarizeExport($inputPath, array $options = [])
    {
        $language = (string)($options['language'] ?? 'Bahasa Indonesia');
        $maxMessages = (int)($options['maxMessages'] ?? 300);
        $title = (string)($options['title'] ?? 'Chat Summary');
        $outputPath = isset($options['outputPath']) ? (string)$options['outputPath'] : '';
        $outputDir = isset($options['outputDir']) ? (string)$options['outputDir'] : '';
        $nameTemplate = (string)($options['nameTemplate'] ?? '{date}-{stem}-summary');

        if ($maxMessages <= 0) {
            throw new InvalidArgumentException('maxMessages must be greater than zero.');
        }

        $entries = $this->parser->parseFile($inputPath);
        if (empty($entries)) {
            throw new RuntimeException('No parsable messages found in input file.');
        }

        $messages = [];
        foreach ($entries as $entry) {
            $sender = trim((string)($entry['sender'] ?? 'Unknown'));
            $text = trim((string)($entry['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $messages[] = $sender . ': ' . $text;
        }

        if (count($messages) > $maxMessages) {
            $messages = array_slice($messages, -$maxMessages);
        }

        if (empty($messages)) {
            throw new RuntimeException('No valid text messages found after filtering.');
        }

        $summary = $this->tradingAI->summarizeChatMessages($messages, $language);

        $header = '# ' . $title . "\n\n"
            . 'Generated at: ' . date('Y-m-d H:i:s') . "\n"
            . 'Source file: ' . $inputPath . "\n"
            . 'Messages analyzed: ' . count($messages) . "\n\n";

        $result = $header . $summary . "\n";

        if ($outputPath === '' && $outputDir !== '') {
            $outputPath = rtrim($outputDir, '/') . '/' . $this->buildOutputFilename($inputPath, $nameTemplate);
        }

        if ($outputPath !== '') {
            $dir = dirname($outputPath);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents($outputPath, $result);
        }

        return [
            'summaryText' => $summary,
            'fullOutput' => $result,
            'messagesAnalyzed' => count($messages),
            'outputPath' => $outputPath,
        ];
    }

    public function buildOutputFilename($inputPath, $template)
    {
        $stem = pathinfo($inputPath, PATHINFO_FILENAME);
        $stem = $this->slugify($stem);

        $replacements = [
            '{stem}' => $stem,
            '{date}' => date('Ymd'),
            '{time}' => date('His'),
            '{datetime}' => date('Ymd-His'),
        ];

        $name = strtr($template, $replacements);
        $name = $this->slugify($name);
        if ($name === '') {
            $name = date('Ymd-His') . '-chat-summary';
        }

        return $name . '.md';
    }

    public function cleanupFiles(array $rules)
    {
        $deleted = [];

        foreach ($rules as $rule) {
            $dir = rtrim((string)($rule['dir'] ?? ''), '/');
            $retentionDays = (int)($rule['retentionDays'] ?? 0);
            $extensions = isset($rule['extensions']) && is_array($rule['extensions']) ? $rule['extensions'] : [];

            if ($dir === '' || $retentionDays <= 0 || !is_dir($dir)) {
                continue;
            }

            $cutoff = time() - ($retentionDays * 86400);
            $files = scandir($dir);
            if ($files === false) {
                continue;
            }

            foreach ($files as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }

                $path = $dir . '/' . $file;
                if (!is_file($path)) {
                    continue;
                }

                if (!empty($extensions)) {
                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    if (!in_array($ext, $extensions, true)) {
                        continue;
                    }
                }

                $mtime = filemtime($path);
                if ($mtime !== false && $mtime < $cutoff) {
                    if (@unlink($path)) {
                        $deleted[] = $path;
                    }
                }
            }
        }

        return $deleted;
    }

    private function slugify($text)
    {
        $text = strtolower((string)$text);
        $text = preg_replace('/[^a-z0-9._-]+/', '-', $text);
        $text = trim((string)$text, '-_.');
        return $text;
    }
}
