<?php
require_once 'config.php';
require_once 'database.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$db = new Database();
$db->cleanupExpiredNotes();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $uploadedFiles = [];

    if (stripos($contentType, 'multipart/form-data') === 0) {
        $input = $_POST;
        $uploadedFiles = normalizeUploadedFiles($_FILES['files'] ?? null);
        if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            echo json_encode(['success' => false, 'error' => 'Превышен максимальный размер запроса']);
            $db->close();
            exit;
        }
    } else {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = [];
        }
    }

    if (isset($input['action'])) {
        switch ($input['action']) {
            case 'create':
                $content = isset($input['content']) ? (string)$input['content'] : '';
                $language = isset($input['language']) ? $input['language'] : 'text';
                $expiration = isset($input['expiration']) ? intval($input['expiration']) : 0;

                if ($content === '' && count($uploadedFiles) === 0) {
                    echo json_encode(['success' => false, 'error' => 'Content or files are required']);
                    break;
                }

                if (count($uploadedFiles) > MAX_FILES_PER_NOTE) {
                    echo json_encode(['success' => false, 'error' => 'Можно прикрепить не более ' . MAX_FILES_PER_NOTE . ' файлов']);
                    break;
                }

                $filesToStore = [];
                $fileError = null;
                foreach ($uploadedFiles as $file) {
                    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    if ($file['error'] !== UPLOAD_ERR_OK) {
                        $fileError = uploadErrorMessage($file['error']);
                        break;
                    }
                    $size = @filesize($file['tmp_name']);
                    if ($size === false || $size > MAX_FILE_SIZE) {
                        $fileError = 'Размер файла превышает 25 МБ';
                        break;
                    }
                    if (!is_uploaded_file($file['tmp_name'])) {
                        $fileError = 'Некорректная загрузка файла';
                        break;
                    }
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file($file['tmp_name']) ?: 'application/octet-stream';
                    $filesToStore[] = [
                        'id' => generateUniqueId(),
                        'tmp_name' => $file['tmp_name'],
                        'filename' => sanitizeFileName($file['name']),
                        'mime' => mb_substr($mime, 0, 100),
                        'size' => $size
                    ];
                }

                if ($fileError !== null) {
                    echo json_encode(['success' => false, 'error' => $fileError]);
                    break;
                }

                    $id = generateUniqueId();

                    // Calculate expiration time if specified
                    $expiresAt = null;
                    if ($expiration > 0) {
                        $expiresAt = date('Y-m-d H:i:s', time() + $expiration);
                        error_log("Creating note with expiration: $expiration seconds, expires at: $expiresAt");
                    }

                    $created = count($filesToStore) > 0
                        ? $db->createNoteWithFiles($id, $content, $language, $expiresAt, $filesToStore)
                        : $db->createNote($id, $content, $language, $expiresAt);

                    if ($created) {
                        echo json_encode([
                            'success' => true,
                            'id' => $id,
                            'url' => SITE_URL . '/view.php?id=' . $id,
                            'expires_at' => $expiresAt
                        ]);
                    } else {
                        echo json_encode(['success' => false, 'error' => 'Failed to create note']);
                    }
                break;

            case 'check_status':
                if (isset($input['id']) && !empty($input['id'])) {
                    $note = $db->checkNoteStatus($input['id']);
                    if ($note) {
                        error_log("Note status check - expires_at: " . ($note['expires_at'] ?? 'null'));
                        echo json_encode([
                            'success' => true,
                            'note' => $note
                        ]);
                    } else {
                        echo json_encode(['success' => false, 'error' => 'Note not found, already used, or expired']);
                    }
                } else {
                    echo json_encode(['success' => false, 'error' => 'ID is required']);
                }
                break;

            case 'get':
                if (isset($input['id']) && !empty($input['id'])) {
                    $note = $db->getNote($input['id']);
                    if ($note) {
                        unset($note['download_token']);
                        $note['files'] = [];
                        $noteFiles = $db->getNoteFiles($input['id']);
                        if (count($noteFiles) > 0) {
                            $token = $db->generateDownloadToken($input['id']) ?? '';
                            foreach ($noteFiles as $noteFile) {
                                $noteFile['url'] = 'file.php?id=' . rawurlencode($input['id'])
                                    . '&file=' . rawurlencode($noteFile['id'])
                                    . '&token=' . rawurlencode($token);
                                $note['files'][] = $noteFile;
                            }
                        }
                        echo json_encode([
                            'success' => true,
                            'note' => $note
                        ]);
                    } else {
                        echo json_encode(['success' => false, 'error' => 'Note not found, already used, or expired']);
                    }
                } else {
                    echo json_encode(['success' => false, 'error' => 'ID is required']);
                }
                break;

            case 'mark_used':
                if (isset($input['id']) && !empty($input['id'])) {
                    if ($db->markNoteAsUsed($input['id'])) {
                        echo json_encode(['success' => true]);
                    } else {
                        echo json_encode(['success' => false, 'error' => 'Failed to mark note as used']);
                    }
                } else {
                    echo json_encode(['success' => false, 'error' => 'ID is required']);
                }
                break;

            default:
                echo json_encode(['success' => false, 'error' => 'Invalid action']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Action is required']);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
}

$db->close();

function generateUniqueId($length = 16) {
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $id = '';
    for ($i = 0; $i < $length; $i++) {
        $id .= $characters[rand(0, strlen($characters) - 1)];
    }
    return $id;
}

function normalizeUploadedFiles($files) {
    if (!is_array($files) || !isset($files['name'])) {
        return [];
    }

    if (!is_array($files['name'])) {
        return [$files];
    }

    $normalized = [];
    foreach ($files['name'] as $index => $name) {
        $normalized[] = [
            'name' => $name,
            'type' => $files['type'][$index] ?? '',
            'tmp_name' => $files['tmp_name'][$index] ?? '',
            'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
            'size' => $files['size'][$index] ?? 0
        ];
    }
    return $normalized;
}

function uploadErrorMessage($error) {
    switch ($error) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'Размер файла превышает 25 МБ';
        case UPLOAD_ERR_PARTIAL:
            return 'Файл загружен не полностью';
        case UPLOAD_ERR_NO_FILE:
            return 'Файл не выбран';
        default:
            return 'Ошибка загрузки файла';
    }
}
?>
