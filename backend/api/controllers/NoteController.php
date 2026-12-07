<?php
/**
 * Note Controller
 * Simple note management (Phase 3)
 */

require_once __DIR__ . '/../helpers/Response.php';
require_once __DIR__ . '/../helpers/Auth.php';
require_once __DIR__ . '/../../config/database.php';

class NoteController {

    /** Strip dangerous markup from rich text (no scripts, no attributes). */
    private static function cleanHtml(string $html): string {
        $clean = strip_tags($html, '<p><br><b><strong><i><em><u><ul><ol><li><div><h1><h2><h3>');
        return preg_replace('/<(\w+)\s[^>]*>/', '<$1>', $clean);
    }

    private static function readJson(): array {
        return json_decode(file_get_contents('php://input'), true) ?? [];
    }

    private static function cleanColor($color): string {
        $allowed = ['default', 'lavender', 'butter', 'mint', 'rose', 'sky'];

        return in_array($color, $allowed, true) ? $color : 'default';
    }

        /** note id => number of files, for this user's notes */
    private static function fileCounts(PDO $db, int $uid): array {
        $s = $db->prepare("SELECT a.note_id, COUNT(*) AS c FROM attachments a
                           JOIN notes n ON n.id = a.note_id WHERE n.owner_id = :u GROUP BY a.note_id");
        $s->execute([':u' => $uid]);
        $map = [];
        foreach ($s->fetchAll() as $r) { $map[(int)$r['note_id']] = (int)$r['c']; }
        return $map;
    }

    private static function filesFor(PDO $db, int $noteId): array {
        $s = $db->prepare("SELECT id, file_name, file_path, file_size, mime_type FROM attachments WHERE note_id = :n ORDER BY id");
        $s->execute([':n' => $noteId]);
        return array_map(fn($r) => [
            'id' => (int)$r['id'], 'name' => $r['file_name'], 'size' => (int)$r['file_size'],
            'url' => $r['file_path'], 'type' => $r['mime_type'],
        ], $s->fetchAll());
    }

    /** note id => [label names] for this user */
    private static function labelMap(PDO $db, int $uid): array {
        $s = $db->prepare("SELECT nl.note_id, l.name FROM note_labels nl
                           JOIN labels l ON l.id = nl.label_id
                           WHERE l.user_id = :u ORDER BY l.name");
        $s->execute([':u' => $uid]);
        $map = [];
        foreach ($s->fetchAll() as $r) {
            $map[(int)$r['note_id']][] = $r['name'];
        }
        return $map;
    }

    /** Replace a note's labels with the given names (creates missing labels). */
    private static function syncLabels(PDO $db, int $noteId, int $uid, array $names): void {
        $clean = [];
        foreach ($names as $n) {
            $n = mb_substr(trim((string)$n), 0, 30);
            if ($n !== '' && !in_array(mb_strtolower($n), array_map('mb_strtolower', $clean), true)) {
                $clean[] = $n;
            }
        }
        $db->prepare("DELETE FROM note_labels WHERE note_id = :n")->execute([':n' => $noteId]);
        foreach ($clean as $name) {
            $s = $db->prepare("SELECT id FROM labels WHERE user_id = :u AND name = :n");
            $s->execute([':u' => $uid, ':n' => $name]);
            $lid = $s->fetchColumn();
            if (!$lid) {
                $db->prepare("INSERT INTO labels (user_id, name) VALUES (:u, :n)")->execute([':u' => $uid, ':n' => $name]);
                $lid = $db->lastInsertId();
            }
            $db->prepare("INSERT IGNORE INTO note_labels (note_id, label_id) VALUES (:n, :l)")
               ->execute([':n' => $noteId, ':l' => $lid]);
        }
    }

    /** GET /api/notes?q= */
    public static function getAll(): void {
        $user = Auth::requireAuth();
        $db = getDb();

        $sql = "SELECT id, title, plain_text_content, color, is_pinned, pinned_at, is_locked, updated_at
                FROM notes WHERE owner_id = :uid AND deleted_at IS NULL";
        $params = [':uid' => $user['id']];

        $q = trim((string)($_GET['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $sql .= " AND (title LIKE :q1 OR (is_locked = 0 AND plain_text_content LIKE :q2))";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }

        $sql .= " ORDER BY is_pinned DESC, pinned_at DESC, updated_at DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        $labelMap = self::labelMap($db, $user['id']);
        $fileCounts = self::fileCounts($db, (int)$user['id']);

        $notes = [];
        foreach ($rows as $r) {
            $locked = (bool)$r['is_locked'];
            $notes[] = [
                'id'          => (int)$r['id'],
                'title'       => $r['title'],
                'body'        => $locked ? '' : mb_substr((string)$r['plain_text_content'], 0, 200),
                'pinned'      => (bool)$r['is_pinned'],
                'pinned_at'   => $r['pinned_at'],
                'locked'      => $locked,
                'shared'      => null,   // Phase 4
                'color'       => $r['color'] ?: 'default',
                'attachments' => $fileCounts[(int)$r['id']] ?? 0,
                'labels'      => $labelMap[(int)$r['id']] ?? [],
                'updated'     => date('c', strtotime($r['updated_at'])),
            ];
        }

        Response::json(['notes' => $notes]);
    }

    /** GET /api/notes/{id} */
    public static function getOne(int $id): void {
        $user = Auth::requireAuth();
        Auth::startSession();

        $db = getDb();

        $stmt = $db->prepare("
            SELECT id, title, content_rich, plain_text_content, color,
                is_pinned, is_locked, updated_at
            FROM notes
            WHERE id = :id AND owner_id = :uid AND deleted_at IS NULL
        ");
        $stmt->execute([':id' => $id, ':uid' => $user['id']]);
        $r = $stmt->fetch();

        if (!$r) {
            Response::error('Note not found.', 404);
        }

        $locked = (bool)$r['is_locked'];

        // Check whether this note has been unlocked in the current session.
        $unlocked = !$locked ||
            !empty($_SESSION['unlocked_notes'][$id]);

        // Only load note contents and attachments after unlocking.
        $files = $unlocked ? self::filesFor($db, $id) : [];

        Response::json(['note' => [
            'id'          => (int)$r['id'],
            'title'       => $r['title'],
            'html'        => $unlocked
                ? self::cleanHtml((string)$r['content_rich'])
                : '',
            'body'        => $unlocked
                ? (string)$r['plain_text_content']
                : '',
            'pinned'      => (bool)$r['is_pinned'],
            'locked'      => $locked,
            'unlocked'    => $unlocked,
            'shared'      => null,
            'color'       => $r['color'] ?: 'default',
            'attachments' => count($files),
            'labels'      => self::labelMap($db, $user['id'])[$id] ?? [],
            'files'       => $files,
            'updated'     => date('c', strtotime($r['updated_at'])),
        ]]);
    }


    /** POST /api/notes */
    public static function create(): void {
        $user = Auth::requireAuth();
        $data = self::readJson();

        $title = trim((string)($data['title'] ?? ''));
        $rich  = self::cleanHtml((string)($data['content_rich'] ?? ''));
        $plain = trim(html_entity_decode(strip_tags($rich)));
        $color = self::cleanColor($data['color'] ?? 'default');

        if (mb_strlen($title) > 255) {
            Response::error('Title is too long.', 400);
        }

        $db = getDb();
        $stmt = $db->prepare("
            INSERT INTO notes (
                owner_id,
                title,
                content_rich,
                plain_text_content,
                color
            )
            VALUES (
                :uid,
                :title,
                :rich,
                :plain,
                :color
            )
        ");

        $stmt->execute([
            ':uid' => $user['id'],
            ':title' => $title,
            ':rich' => $rich,
            ':plain' => $plain,
            ':color' => $color
        ]);

        $newId = (int)$db->lastInsertId();

        if (isset($data['labels']) && is_array($data['labels'])) {
            self::syncLabels($db, $newId, (int)$user['id'], $data['labels']);
        }

        Response::json(['id' => $newId], 201, 'Note created');
    }

    /** PUT /api/notes/{id} */
    public static function update(int $id): void {
        $user = Auth::requireAuth();
        Auth::startSession();

        $data = self::readJson();
        $db = getDb();

        $check = $db->prepare("
            SELECT id, is_locked FROM notes
            WHERE id = :id AND owner_id = :uid AND deleted_at IS NULL
        ");
        $check->execute([
            ':id' => $id,
            ':uid' => $user['id']
        ]);

        $existing = $check->fetch();

        if (!$existing) {
            Response::error('Note not found.', 404);
        }

        // Prevent editing a locked note before it has been unlocked.
        if (
            (bool)$existing['is_locked'] &&
            empty($_SESSION['unlocked_notes'][$id])
        ) {
            Response::error('Please unlock this note before editing.', 403);
        }

        $title = trim((string)($data['title'] ?? ''));
        $rich  = self::cleanHtml((string)($data['content_rich'] ?? ''));
        $plain = trim(html_entity_decode(strip_tags($rich)));
        $color = self::cleanColor($data['color'] ?? 'default');

        if (mb_strlen($title) > 255) {
            Response::error('Title is too long.', 400);
        }

        $stmt = $db->prepare("
            UPDATE notes
            SET title = :title,
                content_rich = :rich,
                plain_text_content = :plain,
                color = :color,
                version = version + 1
            WHERE id = :id AND owner_id = :uid
        ");

        $stmt->execute([
            ':title' => $title,
            ':rich' => $rich,
            ':plain' => $plain,
            ':color' => $color,
            ':id' => $id,
            ':uid' => $user['id']
        ]);

        if (isset($data['labels']) && is_array($data['labels'])) {
            self::syncLabels($db, $id, (int)$user['id'], $data['labels']);
        }

        Response::json(['id' => $id], 200, 'Note saved');
    }

    /** DELETE /api/notes/{id} (soft delete) */
    public static function delete(int $id): void {
        $user = Auth::requireAuth();
        $db = getDb();

        $stmt = $db->prepare("UPDATE notes SET deleted_at = NOW() WHERE id = :id AND owner_id = :uid AND deleted_at IS NULL");
        $stmt->execute([':id' => $id, ':uid' => $user['id']]);

        if ($stmt->rowCount() === 0) {
            Response::error('Note not found.', 404);
        }
        Response::json(null, 200, 'Note deleted');
    }

    /** POST /api/notes/{id}/pin (toggle) */
    public static function togglePin(int $id): void {
        $user = Auth::requireAuth();
        $db = getDb();

        $stmt = $db->prepare("SELECT is_pinned FROM notes WHERE id = :id AND owner_id = :uid AND deleted_at IS NULL");
        $stmt->execute([':id' => $id, ':uid' => $user['id']]);
        $r = $stmt->fetch();
        if (!$r) {
            Response::error('Note not found.', 404);
        }

        $pin = !$r['is_pinned'];
        $upd = $db->prepare("UPDATE notes SET is_pinned = :p, pinned_at = " . ($pin ? 'NOW()' : 'NULL') . " WHERE id = :id AND owner_id = :uid");
        $upd->execute([':p' => $pin ? 1 : 0, ':id' => $id, ':uid' => $user['id']]);

        Response::json(['pinned' => $pin]);
    }


    /** Check that the note belongs to the logged-in user. */
    private static function checkNoteOwnership(PDO $db, int $id, int $uid): void {
        $stmt = $db->prepare("
            SELECT id FROM notes
            WHERE id = :id AND owner_id = :uid AND deleted_at IS NULL
        ");
        $stmt->execute([':id' => $id, ':uid' => $uid]);

        if (!$stmt->fetch()) {
            Response::error('Note not found.', 404);
        }
    }

    /** POST /api/notes/{id}/password */
    public static function setPassword(int $id): void {
        $user = Auth::requireAuth();
        Auth::startSession();

        $data = self::readJson();
        $newPassword = (string)($data['new_password'] ?? '');
        $currentPassword = (string)($data['current_password'] ?? '');

        if (strlen($newPassword) < 4) {
            Response::error('Password must be at least 4 characters.', 400);
        }

        $db = getDb();
        self::checkNoteOwnership($db, $id, (int)$user['id']);

        $stmt = $db->prepare("
            SELECT password_hash FROM note_passwords WHERE note_id = :id
        ");
        $stmt->execute([':id' => $id]);
        $existing = $stmt->fetch();

        if ($existing) {
            if (
                $currentPassword === '' ||
                !Auth::verifyPassword($currentPassword, $existing['password_hash'])
            ) {
                Response::error('Current password is incorrect.', 401);
            }
        }

        $hash = Auth::hashPassword($newPassword);

        $db->beginTransaction();
        try {
            $stmt = $db->prepare("
                INSERT INTO note_passwords
                    (note_id, password_hash, failed_attempts, locked_until)
                VALUES (:id, :hash, 0, NULL)
                ON DUPLICATE KEY UPDATE
                    password_hash = VALUES(password_hash),
                    failed_attempts = 0,
                    locked_until = NULL
            ");
            $stmt->execute([':id' => $id, ':hash' => $hash]);

            $stmt = $db->prepare("
                UPDATE notes SET is_locked = 1
                WHERE id = :id AND owner_id = :uid
            ");
            $stmt->execute([':id' => $id, ':uid' => $user['id']]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        $_SESSION['unlocked_notes'][$id] = true;

        Response::json(['locked' => true], 200, 'Note password saved.');
    }

    /** DELETE /api/notes/{id}/password */
    public static function removePassword(int $id): void {
        $user = Auth::requireAuth();
        Auth::startSession();

        $data = self::readJson();
        $currentPassword = (string)($data['current_password'] ?? '');

        $db = getDb();
        self::checkNoteOwnership($db, $id, (int)$user['id']);

        $stmt = $db->prepare("
            SELECT password_hash FROM note_passwords WHERE note_id = :id
        ");
        $stmt->execute([':id' => $id]);
        $existing = $stmt->fetch();

        if (
            !$existing ||
            !Auth::verifyPassword($currentPassword, $existing['password_hash'])
        ) {
            Response::error('Current password is incorrect.', 401);
        }

        $db->beginTransaction();
        try {
            $db->prepare("DELETE FROM note_passwords WHERE note_id = :id")
                ->execute([':id' => $id]);

            $db->prepare("
                UPDATE notes SET is_locked = 0
                WHERE id = :id AND owner_id = :uid
            ")->execute([':id' => $id, ':uid' => $user['id']]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        unset($_SESSION['unlocked_notes'][$id]);

        Response::json(['locked' => false], 200, 'Note password removed.');
    }

    /** POST /api/notes/{id}/unlock */
    public static function unlock(int $id): void {
        $user = Auth::requireAuth();
        Auth::startSession();

        $data = self::readJson();
        $password = (string)($data['password'] ?? '');

        $db = getDb();
        self::checkNoteOwnership($db, $id, (int)$user['id']);

        $stmt = $db->prepare("
            SELECT password_hash, failed_attempts, locked_until
            FROM note_passwords WHERE note_id = :id
        ");
        $stmt->execute([':id' => $id]);
        $record = $stmt->fetch();

        if (!$record) {
            Response::error('This note does not have a password.', 400);
        }

        if ($record['locked_until'] && strtotime($record['locked_until']) > time()) {
            Response::error('Too many failed attempts. Please try again later.', 429);
        }

        if (!Auth::verifyPassword($password, $record['password_hash'])) {
            $attempts = (int)$record['failed_attempts'] + 1;
            $lockedUntil = null;

            if ($attempts >= 5) {
                $attempts = 0;
                $lockedUntil = date('Y-m-d H:i:s', time() + 30);
            }

            $stmt = $db->prepare("
                UPDATE note_passwords
                SET failed_attempts = :attempts, locked_until = :until
                WHERE note_id = :id
            ");
            $stmt->execute([
                ':attempts' => $attempts,
                ':until' => $lockedUntil,
                ':id' => $id
            ]);

            Response::error('Incorrect password.', 401);
        }

        $stmt = $db->prepare("
            UPDATE note_passwords
            SET failed_attempts = 0, locked_until = NULL
            WHERE note_id = :id
        ");
        $stmt->execute([':id' => $id]);

        $_SESSION['unlocked_notes'][$id] = true;

        Response::json(['unlocked' => true], 200, 'Note unlocked.');
    }

}
