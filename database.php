<?php
require_once 'config.php';

class Database {
    private $connection;

    public function __construct() {
        $this->connect();
        $this->createTables();
        $this->migrateTables();
    }

    private function connect() {
        $this->connection = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

        if ($this->connection->connect_error) {
            die("Connection failed: " . $this->connection->connect_error);
        }

        $this->connection->set_charset("utf8mb4");
    }

    private function createTables() {
        $sql = "CREATE TABLE IF NOT EXISTS notes (
            id VARCHAR(32) PRIMARY KEY,
            content TEXT NOT NULL,
            language VARCHAR(20) DEFAULT 'text',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            expires_at TIMESTAMP NULL,
            is_viewed BOOLEAN DEFAULT FALSE,
            download_token VARCHAR(64) NULL
        )";

        if (!$this->connection->query($sql)) {
            die("Error creating table: " . $this->connection->error);
        }

        $filesSql = "CREATE TABLE IF NOT EXISTS note_files (
            id VARCHAR(32) PRIMARY KEY,
            note_id VARCHAR(32) NOT NULL,
            filename VARCHAR(255) NOT NULL,
            mime_type VARCHAR(100) NOT NULL,
            size BIGINT UNSIGNED NOT NULL,
            data LONGBLOB NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_note_files_note_id (note_id),
            CONSTRAINT fk_note_files_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        if (!$this->connection->query($filesSql)) {
            die("Error creating note_files table: " . $this->connection->error);
        }
    }

    private function migrateTables() {
        // Check if is_used column exists and migrate to is_viewed
        $result = $this->connection->query("SHOW COLUMNS FROM notes LIKE 'is_used'");
        if ($result && $result->num_rows > 0) {
            // Column exists, migrate data and rename
            $this->connection->query("ALTER TABLE notes ADD COLUMN is_viewed BOOLEAN DEFAULT FALSE");
            $this->connection->query("UPDATE notes SET is_viewed = is_used");
            $this->connection->query("ALTER TABLE notes DROP COLUMN is_used");
        }

        $result = $this->connection->query("SHOW COLUMNS FROM notes LIKE 'download_token'");
        if ($result && $result->num_rows === 0) {
            $this->connection->query("ALTER TABLE notes ADD COLUMN download_token VARCHAR(64) NULL");
        }
    }

    public function createNote($id, $content, $language = 'text', $expiresAt = null) {
        $stmt = $this->connection->prepare("INSERT INTO notes (id, content, language, expires_at) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $id, $content, $language, $expiresAt);
        return $stmt->execute();
    }

    public function createNoteWithFiles($id, $content, $language, $expiresAt, $files) {
        try {
            $this->connection->begin_transaction();

            if (!$this->createNote($id, $content, $language, $expiresAt)) {
                throw new RuntimeException('Failed to create note');
            }

            $stmt = $this->connection->prepare("INSERT INTO note_files (id, note_id, filename, mime_type, size, data) VALUES (?, ?, ?, ?, ?, ?)");
            foreach ($files as $file) {
                $data = file_get_contents($file['tmp_name']);
                if ($data === false) {
                    throw new RuntimeException('Failed to read uploaded file');
                }
                $fileId = $file['id'];
                $filename = $file['filename'];
                $mime = $file['mime'];
                $size = $file['size'];
                $stmt->bind_param("ssssis", $fileId, $id, $filename, $mime, $size, $data);
                if (!$stmt->execute()) {
                    throw new RuntimeException('Failed to store file');
                }
                unset($data);
            }

            $this->connection->commit();
            return true;
        } catch (Throwable $e) {
            $this->connection->rollback();
            error_log('createNoteWithFiles failed: ' . $e->getMessage());
            return false;
        }
    }

    public function getNoteFiles($noteId) {
        $stmt = $this->connection->prepare("SELECT id, filename, mime_type, size FROM note_files WHERE note_id = ? ORDER BY created_at ASC, id ASC");
        $stmt->bind_param("s", $noteId);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function generateDownloadToken($noteId) {
        $token = bin2hex(random_bytes(32));
        $stmt = $this->connection->prepare("UPDATE notes SET download_token = ? WHERE id = ?");
        $stmt->bind_param("ss", $token, $noteId);
        if (!$stmt->execute()) {
            return null;
        }
        return $token;
    }

    public function getFile($noteId, $fileId, $token) {
        $stmt = $this->connection->prepare("SELECT f.id, f.filename, f.mime_type, f.size, f.data
            FROM note_files f
            JOIN notes n ON n.id = f.note_id
            WHERE f.id = ? AND f.note_id = ? AND n.download_token = ?
              AND (n.expires_at IS NULL OR n.expires_at > NOW()) LIMIT 1");
        $stmt->bind_param("sss", $fileId, $noteId, $token);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }

    public function cleanupExpiredNotes() {
        $this->connection->query("DELETE FROM notes WHERE expires_at IS NOT NULL AND expires_at < NOW()");
    }

    public function checkNoteStatus($id) {
        $stmt = $this->connection->prepare("SELECT id, language, created_at, expires_at FROM notes WHERE id = ? AND is_viewed = FALSE AND (expires_at IS NULL OR expires_at > NOW())");
        $stmt->bind_param("s", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }

    public function getNote($id) {
        $stmt = $this->connection->prepare("SELECT * FROM notes WHERE id = ? AND is_viewed = FALSE AND (expires_at IS NULL OR expires_at > NOW())");
        $stmt->bind_param("s", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }

    public function markNoteAsUsed($id) {
        $stmt = $this->connection->prepare("UPDATE notes SET is_viewed = TRUE WHERE id = ?");
        $stmt->bind_param("s", $id);
        return $stmt->execute();
    }

    public function deleteExpiredNotes() {
        $sql = "DELETE FROM notes WHERE (expires_at IS NOT NULL AND expires_at < NOW()) OR is_viewed = TRUE";
        return $this->connection->query($sql);
    }

    public function close() {
        $this->connection->close();
    }
}
?>
