<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Funnel\Model\{Funnel, FunnelTarget};

/** Turns a button that names another funnel into the address of that funnel's first page. */
trait FunnelPageTargets
{
    /**
     * The step as visitors get it: a funnel target becomes the path of that funnel's entry page with its origin. Null
     * when the other funnel cannot be visited (deleted, draft, other language or without an address).
     */
    public function linked(?array $step, Funnel $from): ?array
    {
        $id = FunnelTarget::funnelId($step['url'] ?? '');
        if ($step === null || $id === '') return $step;
        $target = ($this->manager)()->find(Funnel::class, $id);
        $path = $target === null || !$target->published() || !$target->requiresEmail() || $target->locale() !== $from->locale() ? '' : $this->entryPath($target);
        return $path === '' ? null : [...$step, 'url' => $path . '?utm_source=' . FunnelTarget::source($from->id())];
    }

    /** The offer right after signing up; an application funnel without one of its own leads to the application. */
    public function welcome(Funnel $funnel): ?array
    {
        $step = $this->linked($funnel->welcome(), $funnel);
        if ($step !== null || !$funnel->isApplication()) return $step;
        return ['heading' => 'Du kannst dich direkt bewerben', 'text' => '', 'label' => 'Zur Bewerbung', 'url' => $this->localPath($funnel, 'apply')];
    }

    /** The offer on the thank-you page; in an application funnel it always leads to the application. */
    public function thanks(Funnel $funnel): ?array
    {
        if (!$funnel->isApplication()) return $this->linked($funnel->nextStep(), $funnel);
        $step = $funnel->view()['nextStep'];
        return ['heading' => $step['heading'] ?: 'Jetzt bewerben', 'text' => $step['text'], 'label' => $step['label'] ?: 'Zur Bewerbung', 'url' => $this->localPath($funnel, 'apply')];
    }
}
