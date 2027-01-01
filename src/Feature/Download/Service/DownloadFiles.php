<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use finfo;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;
use Vizyon\Feature\Download\Model\StoredFile;
use Vizyon\Shared\Http\ApiException;

/** Keeps offered files in a private directory outside the document root; only allow-listed document types are accepted. */
final class DownloadFiles
{
    /** Largest accepted upload in bytes. */
    public const MAX_BYTES = 52428800;
    /** Extension => [type served to visitors, types the content may be detected as]. */
    private const TYPES = [
        'pdf' => ['application/pdf', ['application/pdf']],
        'zip' => ['application/zip', ['application/zip', 'application/x-zip-compressed']],
        'epub' => ['application/epub+zip', ['application/epub+zip', 'application/zip']],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream']],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream']],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream']],
        'odt' => ['application/vnd.oasis.opendocument.text', ['application/vnd.oasis.opendocument.text', 'application/zip']],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip']],
        'txt' => ['text/plain; charset=utf-8', ['text/plain']],
        'csv' => ['text/csv; charset=utf-8', ['text/csv', 'text/plain', 'application/csv']],
        'mp3' => ['audio/mpeg', ['audio/mpeg']],
        'png' => ['image/png', ['image/png']],
        'jpg' => ['image/jpeg', ['image/jpeg']],
    ];

    /** Uses a fixed private directory, for example var/downloads. */
    public function __construct(private string $directory) {}

    /** Lists the accepted extensions for hints in the dashboard. */
    public static function extensions(): array { return array_keys(self::TYPES); }

    /** Checks name, size and detected content, then moves the upload under a random name. */
    public function store(UploadedFileInterface $upload): StoredFile
    {
        if ($upload->getError() === UPLOAD_ERR_INI_SIZE || $upload->getError() === UPLOAD_ERR_FORM_SIZE || ($upload->getSize() ?? 0) > self::MAX_BYTES) {
            throw self::invalid('Die Datei ist zu groß. Erlaubt sind höchstens 50 MB.');
        }
        if ($upload->getError() !== UPLOAD_ERR_OK) throw self::invalid('Die Datei konnte nicht hochgeladen werden. Bitte erneut versuchen.');
        $name = self::fileName((string) $upload->getClientFilename());
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        if (!isset(self::TYPES[$extension])) throw self::invalid('Dieser Dateityp wird nicht angenommen. Erlaubt: ' . implode(', ', self::extensions()) . '.');
        $storageName = bin2hex(random_bytes(32)); $path = $this->path($storageName);
        $this->prepare(); $upload->moveTo($path);
        return $this->accept($path, $storageName, $name, $extension);
    }

    /** Returns the absolute path of a stored file. */
    public function path(string $storageName): string
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $storageName)) throw new RuntimeException('Invalid download storage name.');
        return $this->directory . '/' . $storageName;
    }

    /** Returns path, name and type of a stored file, ready to be sent. */
    public function delivery(StoredFile $file): array
    {
        $path = $this->path($file->storageName);
        if (!is_file($path)) throw new ApiException(404, 'download_file_missing', 'Die Datei ist gerade nicht verfügbar. Bitte später erneut versuchen.');
        return ['path' => $path, 'name' => $file->fileName, 'mime' => $file->mimeType];
    }

    /** Removes a stored file; a missing file is fine. */
    public function delete(string $storageName): void
    {
        $path = $this->path($storageName);
        if (is_file($path) && !unlink($path)) error_log('Vizyon could not delete download file ' . $storageName);
    }

    private function accept(string $path, string $storageName, string $name, string $extension): StoredFile
    {
        $detected = (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $size = (int) filesize($path);
        if ($size === 0 || $size > self::MAX_BYTES || !in_array($detected, self::TYPES[$extension][1], true)) {
            @unlink($path);
            throw self::invalid($size === 0 ? 'Die Datei ist leer.' : 'Der Inhalt passt nicht zur Dateiendung .' . $extension . '.');
        }
        chmod($path, 0600);
        return new StoredFile($storageName, $name, self::TYPES[$extension][0], $size);
    }

    private function prepare(): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Could not create the download directory.');
        }
    }

    /** Keeps a readable name without paths, control characters or quotes. */
    private static function fileName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F"\/\\\\<>:|?*]+/u', '', mb_check_encoding($name, 'UTF-8') ? $name : ''));
        if ($name === '' || str_starts_with($name, '.')) $name = 'download' . $name;
        return mb_substr($name, max(0, mb_strlen($name) - 200));
    }

    private static function invalid(string $message): ApiException
    {
        return new ApiException(422, 'invalid_download_file', $message, ['file' => $message]);
    }
}
