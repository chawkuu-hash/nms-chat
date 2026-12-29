<?php
declare(strict_types=1);

final class Upload
{
    private const IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    private const VIDEO_MIMES = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
        'video/3gpp' => '3gp',
    ];

    private const AUDIO_MIMES = [
        'audio/webm' => 'webm',
        'audio/ogg' => 'ogg',
        'application/ogg' => 'ogg',
        'audio/mpeg' => 'mp3',
        'audio/mp3' => 'mp3',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/aac' => 'aac',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/opus' => 'opus',
        'audio/3gpp' => '3gp',
    ];

    private const AUDIO_EXTENSIONS = ['webm', 'ogg', 'oga', 'mp3', 'm4a', 'wav', 'aac', 'opus', '3gp'];

    private const BLOCKED_EXTENSIONS = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8',
        'phar', 'pl', 'py', 'rb', 'jsp', 'asp', 'aspx', 'sh', 'cgi', 'exe', 'bat', 'cmd'
    ];

    public static function handle(string $field, string $category, string $mode = 'image', ?string $hintType = null): array
    {
        if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
            Response::error("Missing file field: {$field}", 400);
        }

        $file = $_FILES[$field];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::error('File upload failed with error code ' . ($file['error'] ?? -1), 400);
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > NMS_MAX_UPLOAD_BYTES) {
            Response::error('Invalid file size (max 50MB)', 400);
        }

        $tmpPath = $file['tmp_name'];
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpPath) ?: 'application/octet-stream';

        $origName = basename((string)($file['name'] ?? 'file'));
        $origExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

        $ext = null;
        $detectedType = 'file';

        if ($mode === 'image') {
            if (!isset(self::IMAGE_MIMES[$mime])) {
                Response::error('Only JPG, PNG, GIF, or WEBP images are allowed', 400);
            }
            $ext = self::IMAGE_MIMES[$mime];
            $detectedType = 'image';
        } elseif ($mode === 'media') {
            if (isset(self::IMAGE_MIMES[$mime])) {
                $ext = self::IMAGE_MIMES[$mime];
                $detectedType = 'image';
            } elseif (isset(self::VIDEO_MIMES[$mime])) {
                $ext = self::VIDEO_MIMES[$mime];
                $detectedType = 'video';
            } else {
                Response::error('Only image or video files are allowed', 400);
            }
        } elseif ($mode === 'any') {
            // Handle Voice Note / Audio explicitly first (finfo often labels webm/ogg audio as video/webm)
            if ($hintType === 'audio' && (
                isset(self::AUDIO_MIMES[$mime])
                || $mime === 'video/webm'
                || $mime === 'video/ogg'
                || in_array($origExt, self::AUDIO_EXTENSIONS, true)
            )) {
                $ext = self::AUDIO_MIMES[$mime]
                    ?? (in_array($origExt, self::AUDIO_EXTENSIONS, true) ? $origExt : 'webm');
                $detectedType = 'audio';
            } elseif (isset(self::AUDIO_MIMES[$mime])) {
                $ext = self::AUDIO_MIMES[$mime];
                $detectedType = 'audio';
            } elseif (isset(self::IMAGE_MIMES[$mime])) {
                $ext = self::IMAGE_MIMES[$mime];
                $detectedType = 'image';
            } elseif (isset(self::VIDEO_MIMES[$mime])) {
                $ext = self::VIDEO_MIMES[$mime];
                $detectedType = 'video';
            } else {
                if ($origExt === '' || in_array($origExt, self::BLOCKED_EXTENSIONS, true)) {
                    $ext = 'bin';
                } else {
                    $ext = preg_replace('/[^a-z0-9]/', '', $origExt) ?: 'bin';
                }
                $detectedType = 'file';
            }
        }

        $subDir = $category . '/' . gmdate('Ym');
        $targetDir = NMS_UPLOAD_DIR . '/' . $subDir;
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        $destPath = $targetDir . '/' . $filename;

        if (!move_uploaded_file($tmpPath, $destPath)) {
            Response::error('Failed to save uploaded file', 500);
        }

        return [
            'url' => 'uploads/' . $subDir . '/' . $filename,
            'type' => $detectedType,
            'name' => $origName,
            'size' => $size,
            'mime' => $mime,
        ];
    }
}
