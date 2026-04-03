<?php
// Web interface for Chat Summary upload + instant summarization
// Can run integrated with /var/www OR standalone

// Try to load integrated config if available
$integratedConfig = dirname(__DIR__, 2) . '/var/www/config.php';
if (file_exists($integratedConfig)) {
    require_once $integratedConfig;
    if (function_exists('requireLogin')) {
        requireLogin();
    }
}

$projectRoot = dirname(__DIR__);
$config = require $projectRoot . '/bootstrap.php';

// Data directories - use /var/www if integrated, otherwise use project-local dirs
$base = $config['appRoot'] ?: $projectRoot;
$uploadDir = $base . '/chat-exports/uploads-web';
$summaryDir = $base . '/chat-summaries';

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}
if (!is_dir($summaryDir)) {
    mkdir($summaryDir, 0777, true);
}

$ai = new TradingAI(OPENAI_API_KEY, OPENAI_MODEL, OPENAI_BASE_URL);
$service = new ChatSummaryService($ai);

// Retention policy cleanup on each page load.
$service->cleanupFiles([
    ['dir' => $base . '/chat-exports/processed', 'retentionDays' => 7, 'extensions' => ['txt', 'json']],
    ['dir' => $base . '/chat-exports/failed', 'retentionDays' => 7, 'extensions' => ['txt', 'json']],
    ['dir' => $summaryDir, 'retentionDays' => 7, 'extensions' => ['md']],
    ['dir' => $uploadDir, 'retentionDays' => 30, 'extensions' => ['txt', 'json']],
]);

$error = '';
$summaryOutput = '';
$summaryFilePath = '';
$messagesAnalyzed = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $language = trim((string)($_POST['language'] ?? 'Bahasa Indonesia'));
    $maxMessages = (int)($_POST['max_messages'] ?? 300);
    $title = trim((string)($_POST['title'] ?? 'Chat Summary'));
    $nameTemplate = trim((string)($_POST['name_template'] ?? '{date}-{stem}-summary'));

    if (!isset($_FILES['chat_file']) || !is_array($_FILES['chat_file'])) {
        $error = 'File upload tidak ditemukan.';
    } elseif ((int)$_FILES['chat_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Upload gagal. Silakan coba lagi.';
    } else {
        $originalName = (string)$_FILES['chat_file']['name'];
        $tmpName = (string)$_FILES['chat_file']['tmp_name'];
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($ext, ['txt', 'json'], true)) {
            $error = 'Format file harus .txt atau .json.';
        } elseif ($maxMessages <= 0 || $maxMessages > 2000) {
            $error = 'Max messages harus antara 1 sampai 2000.';
        } else {
            $safeOriginal = preg_replace('/[^a-zA-Z0-9._-]+/', '-', pathinfo($originalName, PATHINFO_FILENAME));
            $safeOriginal = trim((string)$safeOriginal, '-_.');
            if ($safeOriginal === '') {
                $safeOriginal = 'chat-export';
            }

            $storedName = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '-' . $safeOriginal . '.' . $ext;
            $storedPath = $uploadDir . '/' . $storedName;

            if (!move_uploaded_file($tmpName, $storedPath)) {
                $error = 'Gagal menyimpan file upload.';
            } else {
                try {
                    $result = $service->summarizeExport($storedPath, [
                        'language' => $language,
                        'maxMessages' => $maxMessages,
                        'title' => $title,
                        'outputDir' => $summaryDir,
                        'nameTemplate' => $nameTemplate,
                    ]);

                    $summaryOutput = (string)$result['fullOutput'];
                    $summaryFilePath = (string)$result['outputPath'];
                    $messagesAnalyzed = (int)$result['messagesAnalyzed'];
                } catch (Throwable $e) {
                    $error = 'Gagal merangkum: ' . $e->getMessage();
                }
            }
        }
    }
}

$summaryFiles = [];
$all = glob($summaryDir . '/*.md');
if (is_array($all)) {
    usort($all, static function ($a, $b) {
        return filemtime($b) <=> filemtime($a);
    });
    $summaryFiles = array_slice($all, 0, 20);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Chat Summary Uploader</title>
    <style>
        :root {
            --bg: #f4f7f4;
            --card: #ffffff;
            --text: #1f2933;
            --muted: #5b6773;
            --accent: #0f766e;
            --accent-2: #115e59;
            --border: #d7dee4;
            --error-bg: #fee2e2;
            --error-text: #991b1b;
            --ok-bg: #dcfce7;
            --ok-text: #166534;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text);
            background: radial-gradient(circle at top right, #d1fae5 0%, var(--bg) 35%);
        }

        .wrap {
            max-width: 1100px;
            margin: 32px auto;
            padding: 0 16px;
            display: grid;
            grid-template-columns: 1fr;
            gap: 16px;
        }

        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 16px;
        }

        h1 {
            margin: 0 0 8px;
            font-size: 24px;
        }

        p.meta {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
        }

        form {
            display: grid;
            gap: 12px;
            margin-top: 12px;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }

        label {
            display: block;
            font-size: 13px;
            color: var(--muted);
            margin-bottom: 4px;
        }

        input, select {
            width: 100%;
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 10px 12px;
            font-size: 14px;
        }

        button {
            border: 0;
            border-radius: 8px;
            padding: 10px 14px;
            background: var(--accent);
            color: #fff;
            font-weight: 600;
            cursor: pointer;
        }

        button:hover {
            background: var(--accent-2);
        }

        .msg {
            border-radius: 8px;
            padding: 10px 12px;
            font-size: 14px;
        }

        .msg.error {
            background: var(--error-bg);
            color: var(--error-text);
        }

        .msg.ok {
            background: var(--ok-bg);
            color: var(--ok-text);
        }

        pre {
            margin: 0;
            white-space: pre-wrap;
            word-break: break-word;
            background: #0b1020;
            color: #d8e3ff;
            border-radius: 10px;
            padding: 14px;
            max-height: 420px;
            overflow: auto;
            font-size: 13px;
        }

        ul {
            margin: 0;
            padding-left: 18px;
        }

        li {
            margin: 6px 0;
            font-size: 14px;
        }

        @media (max-width: 820px) {
            .grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1>Chat Summary Web Upload</h1>
        <p class="meta">Upload .txt/.json export, summary langsung muncul di halaman ini. Retensi: summary 7 hari, upload 30 hari.</p>

        <?php if ($error !== ''): ?>
            <div class="msg error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <?php if ($summaryOutput !== ''): ?>
            <div class="msg ok">
                Summary berhasil dibuat. Messages analyzed: <?php echo (int)$messagesAnalyzed; ?>
                <?php if ($summaryFilePath !== ''): ?>
                    | File: <?php echo htmlspecialchars(basename($summaryFilePath), ENT_QUOTES, 'UTF-8'); ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data">
            <div>
                <label for="chat_file">File Export (.txt / .json)</label>
                <input type="file" id="chat_file" name="chat_file" accept=".txt,.json" required>
            </div>

            <div class="grid">
                <div>
                    <label for="title">Title Summary</label>
                    <input type="text" id="title" name="title" value="<?php echo htmlspecialchars((string)($_POST['title'] ?? 'Chat Summary'), ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label for="language">Language</label>
                    <input type="text" id="language" name="language" value="<?php echo htmlspecialchars((string)($_POST['language'] ?? 'Bahasa Indonesia'), ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label for="max_messages">Max Messages</label>
                    <input type="number" id="max_messages" name="max_messages" min="1" max="2000" value="<?php echo (int)($_POST['max_messages'] ?? 300); ?>">
                </div>
                <div>
                    <label for="name_template">Name Template</label>
                    <input type="text" id="name_template" name="name_template" value="<?php echo htmlspecialchars((string)($_POST['name_template'] ?? '{date}-{stem}-summary'), ENT_QUOTES, 'UTF-8'); ?>">
                </div>
            </div>

            <button type="submit">Upload & Summarize</button>
        </form>

        <?php if ($summaryOutput !== ''): ?>
            <div style="margin-top: 12px;">
                <pre><?php echo htmlspecialchars($summaryOutput, ENT_QUOTES, 'UTF-8'); ?></pre>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2 style="margin-top:0; font-size:18px;">Recent Summary Files (max 20)</h2>
        <?php if (empty($summaryFiles)): ?>
            <p class="meta">Belum ada summary file.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($summaryFiles as $file): ?>
                    <li>
                        <?php echo htmlspecialchars(basename($file), ENT_QUOTES, 'UTF-8'); ?>
                        (<?php echo date('Y-m-d H:i', (int)filemtime($file)); ?>)
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
