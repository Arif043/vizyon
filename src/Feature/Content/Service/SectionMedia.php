<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Service;

use Vizyon\Feature\Content\Model\ElementValue;
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\{MediaService, MediaStorage, VideoOptimizer};
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/** Request-scoped staging of media before any content database mutation. */
final class SectionMedia
{
    private array $files = [], $allowed = [], $requests = [], $prepared = [], $used = [];
    /** Receives the shared, trusted optimizers and the bounded metadata inspector. */
    public function __construct(private MediaService $media, private VideoOptimizer $videos, private MediaStorage $storage, private MediaRules $rules) {}
    /** Creates an isolated batch; service instances never retain uploads across saves. */
    public function batch(array $files, array $allowed): self
    {
        $batch = clone $this; $batch->files = $files; $batch->allowed = $allowed;
        return $batch;
    }
    /** Validates references without processing files while other fields may still be invalid. */
    public function accept(array $definition, mixed $value, string $path): ?array
    {
        if ($value === null) return null;
        if (!is_array($value)) ElementValue::fail($path, 'Bitte eine gültige Datei auswählen.');
        $mobile = $value['mobile'] ?? null; unset($value['mobile']);
        $result = $this->acceptOne($definition, $value, $path);
        if ($mobile !== null) $result['mobile'] = $this->acceptOne($definition, $mobile, $path . '.mobile');
        return $result;
    }
    private function acceptOne(array $definition, mixed $value, string $path): array
    {
        if (!is_array($value) || array_diff(array_keys($value), ['mediaId', 'upload', 'alt'])
            || isset($value['mediaId']) === isset($value['upload'])) ElementValue::fail($path, 'Bitte eine gültige Datei auswählen.');
        $result = $definition['type'] === 'image' ? ['alt' => ElementValue::text($value['alt'] ?? '', [], $path . '.alt')] : [];
        if ($definition['type'] === 'image' && !($definition['decorative'] ?? false) && !($definition['optionalAlt'] ?? false) && trim($result['alt']) === '') ElementValue::fail($path . '.alt', 'Bitte einen Alternativtext eingeben.');
        if (($definition['decorative'] ?? false) && ($result['alt'] ?? '') !== '') ElementValue::fail($path . '.alt', 'Dekorative Bilder benötigen einen leeren Alternativtext.');
        if (isset($value['upload'])) {
            $token = $value['upload'];
            if (!is_string($token) || !preg_match('/\Af[0-9]{1,2}\z/', $token) || !($this->files[$token] ?? null) instanceof UploadedFileInterface || isset($this->used[$token])) ElementValue::fail($path, 'Die ausgewählte Datei fehlt oder wurde mehrfach zugeordnet.');
            $this->used[$token] = true; $this->requests[$token] = [$definition, $path];
            return [...$result, 'upload' => $token];
        }
        $id = $value['mediaId'];
        if (!is_string($id) || !isset($this->allowed[$id])) ElementValue::fail($path, 'Dieses Medium gehört nicht zu den geladenen Inhalten.');
        $this->rules->check($this->media->find($id), $definition, $path);
        return [...$result, 'mediaId' => $id];
    }
    /** Completes every optimizer and deletes originals before returning canonical values. */
    public function prepare(array $values, array $definitions): array
    {
        if (count($this->files) > 20 || array_diff(array_keys($this->files), array_keys($this->used))) ElementValue::fail('elements', 'Maximal 20 eindeutig zugeordnete Dateien pro Speichervorgang erlaubt.');
        $bytes = 0; $videos = 0;
        foreach ($this->requests as $token => [$definition]) { $bytes += $this->files[$token]->getSize() ?? 104857601; if ($definition['type'] === 'video') $videos++; }
        if ($bytes > 104857600 || $videos > 2) ElementValue::fail('elements', 'Pro Speichervorgang maximal 100 MB Uploads und zwei neue Videos erlaubt.');
        foreach ($this->requests as $token => [$definition, $path]) {
            try {
                $item = $this->media->prepare($this->files[$token]); $this->prepared[$token] = $item;
                if ($item->kind() === 'video') {
                    $this->videos->optimize($item); $this->storage->removeSource($item->id()); $item->complete();
                }
                $this->rules->check($item, $definition, $path);
            } catch (Throwable $error) { ElementValue::fail($path, $error instanceof \Vizyon\Shared\Http\ApiException ? $error->getMessage() : 'Die Datei konnte nicht verarbeitet werden. Bitte eine andere Datei auswählen.'); }
        }
        return $this->replace($values, $definitions);
    }
    private function replace(array $values, array $definitions): array
    {
        foreach ($definitions as $key => $definition) {
            $value = $values[$key];
            if ($definition['type'] === 'container') {
                $instances = ($definition['repeatable'] ?? false) ? $value : [$value];
                foreach ($instances as &$instance) $instance['elements'] = $this->replace($instance['elements'], $definition['elements']);
                unset($instance); $values[$key] = ($definition['repeatable'] ?? false) ? $instances : $instances[0];
            } elseif ($definition['type'] === 'image_series') $values[$key] = array_map($this->reference(...), $value);
            elseif (in_array($definition['type'], ['image', 'video'], true)) $values[$key] = $value === null ? null : $this->reference($value);
        }
        return $values;
    }
    private function reference(array $value): array
    {
        if (isset($value['upload'])) { $value['mediaId'] = $this->prepared[$value['upload']]->id(); unset($value['upload']); }
        if (isset($value['mobile'])) $value['mobile'] = $this->reference($value['mobile']);
        return $value;
    }
    /** Replaces one accepted upload token with its stored media ID, after prepare(). */
    public function resolve(array $value): array { return $this->reference($value); }
    /** Pixel size of a stored image, so pages can reserve its space before it loads. */
    public function dimensions(string $id): array
    {
        $size = @getimagesize($this->storage->path($id, 'webp'));
        return $size ? ['width' => $size[0], 'height' => $size[1]] : [];
    }
    /** Supplies staged ORM entities for the atomic draft commit. */
    public function items(): array { return $this->prepared; }
    /** Compensates all staged filesystem writes, including after a failed Doctrine flush. */
    public function discard(): void { foreach ($this->prepared as $item) $this->media->discard($item); }
}
