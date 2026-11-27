<?php

declare(strict_types=1);

namespace Vizyon\Shared\Http;

use Psr\Http\Message\StreamInterface;
use RuntimeException;

/** Read-only window onto an open file: serves a byte range without copying it to memory or disk. */
final class RangeStream implements StreamInterface
{
    private int $remaining;
    /** @var resource|null */
    private $file;

    /** @param resource $file readable handle; reading starts at $start and stops after $length bytes */
    public function __construct($file, int $start, private readonly int $length)
    {
        if (fseek($file, $start) !== 0) throw new RuntimeException('Unable to position file range.');
        $this->file = $file; $this->remaining = $length;
    }

    /** Returns the unread rest of the window. */
    public function __toString(): string
    {
        try { return $this->getContents(); } catch (RuntimeException) { return ''; }
    }

    /** Releases the file handle. */
    public function close(): void
    {
        $file = $this->detach();
        if (is_resource($file)) fclose($file);
    }

    /** Hands the raw handle to the caller and makes this stream unusable. */
    public function detach()
    {
        $file = $this->file; $this->file = null; $this->remaining = 0;
        return $file;
    }

    /** Returns the window length, not the file size. */
    public function getSize(): int { return $this->length; }

    /** Returns the position inside the window. */
    public function tell(): int { return $this->length - $this->remaining; }

    /** Reports the end of the window, even when the file continues. */
    public function eof(): bool { return $this->remaining <= 0 || !is_resource($this->file) || feof($this->file); }

    /** Forward-only, so response emitters never rewind to the start of the file. */
    public function isSeekable(): bool { return false; }

    /** Always fails: the window is forward-only. */
    public function seek(int $offset, int $whence = SEEK_SET): void { throw new RuntimeException('Range streams are not seekable.'); }

    /** Always fails: the window is forward-only. */
    public function rewind(): void { throw new RuntimeException('Range streams are not seekable.'); }

    /** Read-only. */
    public function isWritable(): bool { return false; }

    /** Always fails: the window is read-only. */
    public function write(string $string): int { throw new RuntimeException('Range streams are read-only.'); }

    /** Readable until closed or detached. */
    public function isReadable(): bool { return is_resource($this->file); }

    /** Reads at most $length bytes and never past the end of the window. */
    public function read(int $length): string
    {
        if (!is_resource($this->file)) throw new RuntimeException('Range stream is closed.');
        $length = min($length, $this->remaining);
        if ($length <= 0) return '';
        $data = fread($this->file, $length);
        if ($data === false) throw new RuntimeException('Unable to read file range.');
        $this->remaining -= strlen($data);
        return $data;
    }

    /** Reads the rest of the window. */
    public function getContents(): string
    {
        $contents = '';
        while (!$this->eof()) {
            $chunk = $this->read(65536);
            if ($chunk === '') break;
            $contents .= $chunk;
        }
        return $contents;
    }

    /** Exposes the underlying file metadata. */
    public function getMetadata(?string $key = null)
    {
        $metadata = is_resource($this->file) ? stream_get_meta_data($this->file) : [];
        return $key === null ? $metadata : ($metadata[$key] ?? null);
    }
}
