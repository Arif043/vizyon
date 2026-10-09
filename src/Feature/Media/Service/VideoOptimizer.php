<?php

declare(strict_types=1);

namespace Vizyon\Feature\Media\Service;

use Vizyon\Feature\Media\Model\Media;
use RuntimeException;

/** Runs a bounded, shell-free local encoder with external protocols disabled. */
final class VideoOptimizer
{
    /** Receives operator configuration rather than any browser-supplied commands. */
    public function __construct(private MediaStorage $storage, private string $ffmpeg) {}

    /** Produces H.264/AAC MP4 with streaming-friendly metadata placement. */
    public function optimize(Media $media): void
    {
        $target = $this->storage->path($media->id(), 'mp4');
        $output = $target . '.' . bin2hex(random_bytes(8)) . '.part.mp4';
        try {
            $this->execute($this->command($media, $output));
            if (!is_file($output) || filesize($output) === 0
                || (new \finfo(FILEINFO_MIME_TYPE))->file($output) !== 'video/mp4') {
                throw new RuntimeException('Video encoding produced invalid output.');
            }
            chmod($output, 0600);
            if (!rename($output, $target)) throw new RuntimeException('Unable to publish video derivative.');
        } finally {
            if (is_file($output)) unlink($output);
        }
    }

    private function command(Media $media, string $output): array
    {
        $command = [$this->ffmpeg, '-nostdin', '-hide_banner', '-loglevel', 'error', '-y',
            '-protocol_whitelist', 'file,pipe', '-format_whitelist', 'mov,mp4,m4a,3gp,3g2,mj2,matroska,webm',
            '-i', $this->storage->path($media->id(), 'source'), '-map', '0:v:0', '-map', '0:a:0?',
            '-map_metadata', '-1', '-map_chapters', '-1', '-vf',
            "scale=w='min(1920,iw)':h='min(1080,ih)':force_original_aspect_ratio=decrease:force_divisible_by=2",
            '-c:v', 'libx264', '-preset', 'medium', '-crf', '28', '-pix_fmt', 'yuv420p', '-threads', '2',
            '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', '-f', 'mp4', $output];
        return $command;
    }

    private function execute(array $command): void
    {
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'],
            2 => ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Video encoder unavailable.');
        $deadline = microtime(true) + 180;
        try {
            do {
                $status = proc_get_status($process);
                if (!$status['running']) break;
                if (microtime(true) > $deadline) throw new RuntimeException('Video encoding timed out.');
                usleep(100000);
            } while (true);
            if ($status['exitcode'] !== 0) throw new RuntimeException('Video encoding failed.');
        } finally {
            if (proc_get_status($process)['running']) proc_terminate($process, 9);
            proc_close($process);
        }
    }
}
