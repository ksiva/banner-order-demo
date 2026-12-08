<?php
declare(strict_types=1);

namespace Banner;

/**
 * Artwork upload checks: size, extension, and the file's real content type.
 * Files are stored under storage/uploads (outside the web root) with a random name,
 * and only the admin can download them (admin/download.php).
 */
final class Upload
{
    /** Content types we accept for each extension (checked with finfo, not the browser's claim). */
    public const MIME = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'tif' => ['image/tiff'],
        'tiff' => ['image/tiff'],
        'ai' => ['application/pdf', 'application/postscript', 'application/illustrator'],
        'eps' => ['application/postscript', 'image/x-eps', 'application/eps'],
        'svg' => ['image/svg+xml', 'text/xml', 'application/xml'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
    ];

    /** Message for the shopper, or null when the file is fine. */
    public static function check(string $name, int $size, ?string $mime, array $uploadCfg): ?string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $types = $uploadCfg['types'];
        if ($ext === '' || !in_array($ext, $types, true)) {
            return 'That file type is not accepted. Allowed: ' . strtoupper(implode(', ', $types)) . '.';
        }
        $max = $uploadCfg['max_mb'] * 1024 * 1024;
        if ($size > $max) {
            return 'The file is ' . self::mb($size) . '; the limit is ' . $uploadCfg['max_mb'] . ' MB.';
        }
        if ($size === 0) {
            return 'The file is empty.';
        }
        $allowed = self::MIME[$ext] ?? [];
        if ($mime !== null && !in_array($mime, $allowed, true)) {
            return 'The file says .' . $ext . ' but its content is not a ' . strtoupper($ext) . ' file.';
        }
        return null;
    }

    /**
     * Content type from the file's first bytes, for hosts built without the fileinfo extension.
     * Covers the accepted types only; anything else is application/octet-stream (and so rejected).
     */
    public static function sniff(string $path): string
    {
        $head = (string) file_get_contents($path, false, null, 0, 512);
        $signatures = [
            '%PDF-' => 'application/pdf',
            "\x89PNG\r\n\x1A\n" => 'image/png',
            "\xFF\xD8\xFF" => 'image/jpeg',
            "II*\x00" => 'image/tiff',
            "MM\x00*" => 'image/tiff',
            '%!PS' => 'application/postscript',
            "\xC5\xD0\xD3\xC6" => 'application/postscript',
            "PK\x03\x04" => 'application/zip',
        ];
        foreach ($signatures as $magic => $type) {
            if (str_starts_with($head, $magic)) {
                return $type;
            }
        }
        $text = ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $head) ?? '');
        if (preg_match('/^(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE svg[^>]*>\s*)?<svg[\s>]/is', $text)) {
            return 'image/svg+xml';
        }
        return 'application/octet-stream';
    }

    public static function mb(int $bytes): string
    {
        return number_format($bytes / 1048576, 1) . ' MB';
    }

    /**
     * Check and store $_FILES[$field]. Returns [storedName, originalName, error].
     * @return array{0:string,1:string,2:?string}
     */
    public static function store(string $field, array $uploadCfg, string $dir): array
    {
        $f = $_FILES[$field] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['', '', null];
        }
        if (is_array($f['error'])) {
            return ['', '', 'Please upload one file.'];
        }
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
            return ['', '', 'The file is larger than the ' . $uploadCfg['max_mb'] . ' MB limit.'];
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return ['', '', 'The upload did not finish. Please try again.'];
        }
        $original = basename(str_replace('\\', '/', (string) $f['name']));
        $mime = class_exists(\finfo::class)
            ? ((new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: null)
            : self::sniff($f['tmp_name']);
        $ext0 = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (in_array($ext0, ['eps', 'ai'], true) && !in_array($mime, self::MIME[$ext0], true)) {
            // Older EPS/AI files (DOS preview header) often read as octet-stream: check the PostScript magic bytes.
            $head = (string) file_get_contents($f['tmp_name'], false, null, 0, 4);
            if ($head === '%!PS' || $head === "\xC5\xD0\xD3\xC6") {
                $mime = 'application/postscript';
            }
        }
        $err = self::check($original, (int) $f['size'], $mime, $uploadCfg);
        if ($err !== null) {
            return ['', '', $err];
        }
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $stored = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $stored)) {
            return ['', '', 'The file could not be saved. Please try again.'];
        }
        return [$stored, mb_substr($original, 0, 200), null];
    }
}
