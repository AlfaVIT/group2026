<?php

/**
 * Конспекты встреч: текст (в т.ч. ссылки), изображения и аудиозаписи.
 *
 * Заметка одна на участника и встречу. Видимость: «личная» (по умолчанию) —
 * видит только автор, «для всех» — видят все авторизованные участники.
 * Файлы лежат в data/notes (каталог закрыт от HTTP), отдаются через file().
 */
class NoteController
{
    // лимиты общие с шаблоном (см. helpers.php): их же знает браузер
    private const MAX_IMAGE = NOTE_MAX_IMAGE;
    private const MAX_AUDIO = NOTE_MAX_AUDIO;
    private const MAX_PDF = NOTE_MAX_PDF;
    private const MAX_FILES = NOTE_MAX_FILES;

    /** mime => [kind, extension] */
    private const TYPES = [
        'image/jpeg' => ['image', 'jpg'],
        'image/png'  => ['image', 'png'],
        'image/gif'  => ['image', 'gif'],
        'image/webp' => ['image', 'webp'],
        'audio/webm' => ['audio', 'webm'],
        'video/webm' => ['audio', 'webm'], // MediaRecorder в Chrome отдаёт video/webm
        'audio/ogg'  => ['audio', 'ogg'],
        'audio/mpeg' => ['audio', 'mp3'],
        'audio/mp4'  => ['audio', 'm4a'],
        'audio/x-m4a' => ['audio', 'm4a'],
        'audio/wav'  => ['audio', 'wav'],
        'audio/x-wav' => ['audio', 'wav'],
        'application/pdf' => ['pdf', 'pdf'],
    ];

    private const MIME_BY_EXT = [
        'jpg'  => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'webm' => 'audio/webm',
        'ogg'  => 'audio/ogg',
        'mp3'  => 'audio/mpeg',
        'm4a'  => 'audio/mp4',
        'wav'  => 'audio/wav',
        'pdf'  => 'application/pdf',
    ];

    private static function dir(): string
    {
        $dir = BASE_PATH . '/data/notes';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    public function save(): void
    {
        $meetingId = (int)($_POST['meeting_id'] ?? 0);
        if (!Db::fetch('SELECT id FROM meetings WHERE id = ? AND group_id = ?', [$meetingId, current_group_id()])) {
            http_response_code(404);
            exit('Встреча не найдена');
        }
        $userId = (int)Auth::id();
        $back = url('meeting', ['id' => $meetingId]) . '#note';

        $rawBody = (string)($_POST['body'] ?? '');
        $visibility = (string)($_POST['visibility'] ?? 'private') === 'public' ? 'public' : 'private';

        $errors = [];
        if (mb_strlen($rawBody) > 100000) {
            $errors[] = 'Текст конспекта слишком большой';
        }
        // пришёл HTML из редактора — храним только безопасную разметку
        $body = sanitize_html($rawBody);
        $format = 'html';
        $plainBody = trim(html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (mb_strlen($plainBody) > 20000) {
            $errors[] = 'Текст конспекта — не длиннее 20 000 символов';
        }
        $emptyBody = note_is_empty($body, $format);

        $note = Db::fetch('SELECT * FROM meeting_notes WHERE meeting_id = ? AND user_id = ?', [$meetingId, $userId]);
        $noteId = $note ? (int)$note['id'] : 0;
        $existing = $noteId
            ? (int)Db::value('SELECT COUNT(*) FROM meeting_note_files WHERE note_id = ?', [$noteId])
            : 0;

        $uploads = $this->collectUploads($errors);
        if ($existing + count($uploads) > self::MAX_FILES) {
            $errors[] = 'К конспекту можно приложить не больше ' . self::MAX_FILES . ' файлов';
            $uploads = [];
        }
        if ($emptyBody && $existing === 0 && !$uploads) {
            if ($noteId) {
                // конспект очистили — удаляем, чтобы он не висел пустым (тем более для всех)
                Db::delete('meeting_notes', ['id' => $noteId]);
                set_flash('Пустой конспект удалён', 'info');
                redirect($back);
            }
            $errors[] = 'Добавьте текст, изображение или запись звука';
        }

        if ($errors) {
            set_flash(implode('<br>', $errors), 'danger');
            redirect($back);
        }

        $now = date('Y-m-d H:i:s');
        if ($noteId) {
            Db::update('meeting_notes', [
                'body' => $body,
                'format' => $format,
                'visibility' => $visibility,
                'updated_at' => $now,
            ], ['id' => $noteId]);
        } else {
            $noteId = Db::insert('meeting_notes', [
                'meeting_id' => $meetingId,
                'user_id' => $userId,
                'body' => $body,
                'format' => $format,
                'visibility' => $visibility,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ($uploads as $file) {
            $name = 'note-' . date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $file['ext'];
            if (@move_uploaded_file($file['tmp'], self::dir() . '/' . $name)) {
                Db::insert('meeting_note_files', [
                    'note_id' => $noteId,
                    'kind' => $file['kind'],
                    'file_path' => $name,
                    'created_at' => $now,
                ]);
            }
        }

        set_flash($visibility === 'public' ? 'Конспект сохранён и доступен участникам' : 'Личный конспект сохранён');
        redirect($back);
    }

    public function delete(): void
    {
        $meetingId = (int)($_POST['meeting_id'] ?? 0);
        $note = Db::fetch(
            'SELECT n.* FROM meeting_notes n JOIN meetings m ON m.id = n.meeting_id
             WHERE n.meeting_id = ? AND n.user_id = ? AND m.group_id = ?',
            [$meetingId, (int)Auth::id(), current_group_id()]
        );
        if ($note) {
            foreach (Db::fetchAll('SELECT file_path FROM meeting_note_files WHERE note_id = ?', [(int)$note['id']]) as $f) {
                $path = self::dir() . '/' . $f['file_path'];
                if (is_file($path)) {
                    @unlink($path);
                }
            }
            Db::delete('meeting_notes', ['id' => (int)$note['id']]);
            set_flash('Конспект удалён', 'info');
        }
        redirect(url('meeting', ['id' => $meetingId]) . '#note');
    }

    public function fileDelete(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        $back = url('home');
        $file = Db::fetch(
            'SELECT f.*, n.user_id, n.meeting_id FROM meeting_note_files f
             JOIN meeting_notes n ON n.id = f.note_id
             JOIN meetings m ON m.id = n.meeting_id
             WHERE f.id = ? AND m.group_id = ?',
            [$id, current_group_id()]
        );
        if (!$file) {
            http_response_code(404);
            exit('Файл не найден');
        }
        $back = url('meeting', ['id' => (int)$file['meeting_id']]) . '#note';
        if ((int)$file['user_id'] !== (int)Auth::id()) {
            http_response_code(403);
            exit('Доступ запрещён');
        }
        $path = self::dir() . '/' . $file['file_path'];
        if (is_file($path)) {
            @unlink($path);
        }
        Db::delete('meeting_note_files', ['id' => $id]);
        set_flash('Файл удалён', 'info');
        redirect($back);
    }

    /** Отдача файла конспекта с проверкой доступа (личный конспект — только автору). */    public function file(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $file = Db::fetch(
            'SELECT f.*, n.user_id, n.visibility FROM meeting_note_files f
             JOIN meeting_notes n ON n.id = f.note_id
             JOIN meetings m ON m.id = n.meeting_id
             WHERE f.id = ? AND m.group_id = ?',
            [$id, current_group_id()]
        );
        if (!$file) {
            http_response_code(404);
            exit('Файл не найден');
        }
        $isOwner = (int)$file['user_id'] === (int)Auth::id();
        if ($file['visibility'] !== 'public' && !$isOwner) {
            http_response_code(403);
            exit('Доступ запрещён');
        }
        $path = self::dir() . '/' . $file['file_path'];
        if (!is_file($path)) {
            http_response_code(404);
            exit('Файл не найден');
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = self::MIME_BY_EXT[$ext] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="note-' . (int)$file['id'] . '.' . $ext . '"');
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    /** Проверка загруженных файлов (поля files[] и audio) до записи в БД. */
    private function collectUploads(array &$errors): array
    {
        $out = [];
        foreach (['files', 'audio'] as $field) {
            if (empty($_FILES[$field]) || !isset($_FILES[$field]['name'])) {
                continue;
            }
            $names = (array)$_FILES[$field]['name'];
            $tmps = (array)$_FILES[$field]['tmp_name'];
            $sizes = (array)$_FILES[$field]['size'];
            $errs = (array)$_FILES[$field]['error'];
            foreach ($names as $i => $_) {
                $err = $errs[$i] ?? UPLOAD_ERR_NO_FILE;
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                    $errors[] = 'Файл больше допустимого размера на сервере';
                    continue;
                }
                if ($err !== UPLOAD_ERR_OK) {
                    $errors[] = 'Не удалось загрузить файл (код ' . (int)$err . ')';
                    continue;
                }
                $detected = self::detectUpload(
                    (string)($tmps[$i] ?? ''),
                    (int)($sizes[$i] ?? 0)
                );
                if (isset($detected['error'])) {
                    $errors[] = $detected['error'];
                    continue;
                }
                $out[] = [
                    'tmp' => (string)($tmps[$i] ?? ''),
                    'kind' => $detected['kind'],
                    'ext' => $detected['ext'],
                ];
            }
        }
        return $out;
    }

    /**
     * Определяет вид и расширение загруженного файла (или причину отказа).
     *
     * PDF проверяем дважды: по MIME (finfo) и по сигнатуре «%PDF-» — так
     * переименованный файл или подмена типа не пройдут.
     *
     * @return array{kind: string, ext: string}|array{error: string}
     */
    public static function detectUpload(string $tmp, int $size): array
    {
        if ($tmp === '' || !is_file($tmp)) {
            return ['error' => 'Файл не загружен'];
        }
        $mime = (string)finfo_file(finfo_open(FILEINFO_MIME_TYPE), $tmp);
        if (!isset(self::TYPES[$mime])) {
            return ['error' => 'Неподдерживаемый тип файла: ' . $mime];
        }
        [$kind, $ext] = self::TYPES[$mime];
        if ($kind === 'pdf' && !self::looksLikePdf($tmp)) {
            return ['error' => 'Файл не является PDF'];
        }
        $max = self::maxSizeFor($kind);
        if ($size > $max) {
            return ['error' => 'Файл больше ' . human_size($max)];
        }
        return ['kind' => $kind, 'ext' => $ext];
    }

    /** Сигнатура PDF в начале файла: «%PDF-» (допускаем небольшой мусор до неё). */
    private static function looksLikePdf(string $path): bool
    {
        $fh = @fopen($path, 'rb');
        if ($fh === false) {
            return false;
        }
        $head = (string)fread($fh, 1024);
        fclose($fh);
        return strpos($head, '%PDF-') !== false;
    }

    private static function maxSizeFor(string $kind): int
    {
        return match ($kind) {
            'image' => self::MAX_IMAGE,
            'pdf'   => self::MAX_PDF,
            default => self::MAX_AUDIO,
        };
    }
}
