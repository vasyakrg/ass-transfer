<?php
// Database configuration
define('DB_HOST', $_ENV['MYSQL_HOST'] ?? 'db');
define('DB_USER', $_ENV['MYSQL_USER'] ?? 'passuser');
define('DB_PASS', $_ENV['MYSQL_PASSWORD'] ?? 'pass123');
define('DB_NAME', $_ENV['MYSQL_DATABASE'] ?? 'pass_transfer');

// Application settings
define('SITE_URL', $_ENV['SITE_URL'] ?? 'http://localhost:8080');
define('COMPANY_WHITELABEL', $_ENV['COMPANY_WHITELABEL'] ?? 'PassTransfer - Secure Note Sharing');

// Warning messages
define('WARNING_ONE_TIME_LINK', $_ENV['WARNING_ONE_TIME_LINK'] ?? 'Внимание! Эта ссылка одноразовая. После открытия заметки она будет автоматически удалена.');
define('WARNING_CONFIRM_OPEN', $_ENV['WARNING_CONFIRM_OPEN'] ?? 'После открытия заметки она будет удалена и больше не будет доступна. Продолжить?');

// File transfer limits
define('MAX_FILE_SIZE', 25 * 1024 * 1024);
define('MAX_FILES_PER_NOTE', 5);

function sanitizeFileName($name) {
    $name = basename(str_replace('\\', '/', (string)$name));
    $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name);
    $name = trim($name);
    if ($name === '' || $name === '.' || $name === '..') {
        return 'file';
    }
    return mb_substr($name, 0, 255);
}

// Supported code languages for syntax highlighting with auto-detection
$SUPPORTED_LANGUAGES = [
	'auto' => 'Auto-detect',
	'text' => 'Plain Text',
	'javascript' => 'JavaScript',
	'typescript' => 'TypeScript',
	'php' => 'PHP',
	'python' => 'Python',
	'sql' => 'SQL',
	'yaml' => 'YAML',
	'xml' => 'XML',
	'css' => 'CSS',
	'html' => 'HTML',
	'json' => 'JSON',
	'markdown' => 'Markdown',
	'bash' => 'Bash/Shell',
	'ruby' => 'Ruby',
	'go' => 'Go',
	'swift' => 'Swift',
	'java' => 'Java',
	'cpp' => 'C++',
	'csharp' => 'C#',
	'dart' => 'Dart'
];
?>
