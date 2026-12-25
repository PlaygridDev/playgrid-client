<?php

namespace Modules\Plugins\Support\Attachments;

class AttachmentStorage
{

    const DIR = 'Files/support/';
    const MAX_SIDE = 8000;
    const TYPES = array(
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
    );

    private $root;

    public function __construct(string $root)
    {
        $this->root = rtrim($root, '/\\') . '/';
    }

    public function save(array $uploads, int $maxFiles, int $maxSizeMb): array
    {
        if (count($uploads) > $maxFiles) {
            throw new AttachmentException(AttachmentException::COUNT);
        }

        $extensions = array();
        foreach ($uploads as $i => $upload) {
            $this->assertUploaded($upload);
            $this->assertChecksum($upload);
            $extensions[$i] = $this->assertImage($upload, $maxSizeMb);
        }

        $paths = array();
        foreach ($uploads as $i => $upload) {
            try {
                $paths[] = $this->store($upload, $extensions[$i]);
            } catch (AttachmentException $e) {
                $this->delete($paths);
                throw $e;
            }
        }

        return $paths;
    }

    public function delete(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && preg_match('~^' . preg_quote(self::DIR, '~') . '[0-9a-f]{32}\.(jpg|png|gif)\z~', $path)) {
                @unlink($this->root . $path);
            }
        }
    }

    private function assertUploaded(array $upload): void
    {
        $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($error !== UPLOAD_ERR_OK) {
            throw new AttachmentException(AttachmentException::UPLOAD, $upload['name'] ?? '', (int) $error);
        }

        if (!is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
            throw new AttachmentException(AttachmentException::UPLOAD, $upload['name'] ?? '');
        }
    }

    private function assertChecksum(array $upload): void
    {
        if (!isset($upload['checksum'])) {
            return;
        }

        if (!hash_equals((string) $upload['checksum'], (string) hash_file('sha256', $upload['tmp_name']))) {
            throw new AttachmentException(AttachmentException::CHECKSUM, $upload['name'] ?? '');
        }
    }

    private function assertImage(array $upload, int $maxSizeMb): string
    {
        $file = $upload['tmp_name'];
        $name = $upload['name'] ?? '';

        if (filesize($file) > $maxSizeMb * 1048576) {
            throw new AttachmentException(AttachmentException::SIZE, $name);
        }

        $info = @getimagesize($file);
        $mime = is_array($info) ? ($info['mime'] ?? '') : '';

        if (!isset(self::TYPES[$mime]) || $info[0] < 1 || $info[1] < 1) {
            throw new AttachmentException(AttachmentException::TYPE, $name);
        }

        if ($info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            throw new AttachmentException(AttachmentException::SIZE, $name);
        }

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $detected = $finfo ? finfo_file($finfo, $file) : false;

            if ($finfo) {
                finfo_close($finfo);
            }

            if ($detected !== $mime) {
                throw new AttachmentException(AttachmentException::TYPE, $name);
            }
        }

        return self::TYPES[$mime];
    }

    private function store(array $upload, string $extension): string
    {
        $dir = $this->root . self::DIR;

        if (!is_dir($dir) || !is_writable($dir)) {
            throw new AttachmentException(AttachmentException::STORAGE);
        }

        $path = self::DIR . bin2hex(random_bytes(16)) . '.' . $extension;

        if (!@move_uploaded_file($upload['tmp_name'], $this->root . $path)) {
            throw new AttachmentException(AttachmentException::STORAGE);
        }

        return $path;
    }

}
