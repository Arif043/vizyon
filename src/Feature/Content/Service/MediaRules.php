<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Service;

use Vizyon\Feature\Content\Model\ElementValue;
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\MediaStorage;

/** Checks the actual optimized derivative, never browser-supplied dimensions or duration. */
final class MediaRules
{
    /** Receives private media storage and the configured local ffprobe binary. */
    public function __construct(private MediaStorage $storage, private string $ffprobe) {}
    /** Applies config limits only after successful conversion. */
    public function check(Media $media, array $definition, string $path): void
    {
        if (!$media->ready() || $media->kind() !== $definition['type']) ElementValue::fail($path, 'Bitte eine Datei des passenden Typs auswählen.');
        $file = $this->storage->path($media->id(), $media->kind() === 'image' ? 'webp' : 'mp4');
        $rules = $definition['validation'] ?? [];
        if (!is_file($file) || filesize($file) > ($rules['maxBytes'] ?? ($media->kind() === 'image' ? 20971520 : 104857600))) ElementValue::fail($path, 'Die verarbeitete Datei überschreitet die erlaubte Dateigröße.');
        if ($media->kind() === 'image') {
            $size = getimagesize($file);
            if (!$size || $size[0] > ($rules['maxWidth'] ?? PHP_INT_MAX) || $size[1] > ($rules['maxHeight'] ?? PHP_INT_MAX)) ElementValue::fail($path, 'Das Bild überschreitet die erlaubten Abmessungen.');
        } elseif (isset($rules['maxDuration']) && $this->duration($file) > $rules['maxDuration']) ElementValue::fail($path, 'Das Video überschreitet die erlaubte Dauer.');
    }
    private function duration(string $file): float
    {
        $process = proc_open([$this->ffprobe, '-v', 'error', '-protocol_whitelist', 'file,pipe', '-show_entries', 'format=duration', '-of', 'default=noprint_wrappers=1:nokey=1', $file],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($process)) throw new \RuntimeException('Video inspection unavailable.');
        stream_set_blocking($pipes[1], false); $output = ''; $deadline = microtime(true) + 10;
        try {
            do {
                $output .= stream_get_contents($pipes[1], 1024); $status = proc_get_status($process);
                if (!$status['running']) break;
                if (microtime(true) > $deadline) throw new \RuntimeException('Video inspection timed out.');
                usleep(10000);
            } while (true);
            $output .= stream_get_contents($pipes[1], 1024);
            if ($status['exitcode'] !== 0 || !is_numeric(trim($output))) throw new \RuntimeException('Invalid video duration.');
            return (float) trim($output);
        } finally { fclose($pipes[1]); if (proc_get_status($process)['running']) proc_terminate($process, 9); proc_close($process); }
    }
}
