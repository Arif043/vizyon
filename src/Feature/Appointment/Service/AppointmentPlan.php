<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, AppointmentClosure, AppointmentSlot, AppointmentType, PlanInput, WeeklyPlan};
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Shared\Http\ApiException;

/** Adds and deletes weekly slots and blocked dates; booked dates stay booked when their slot changes. */
final class AppointmentPlan
{
    private const SLOT_LIMIT = 500;
    private const CLOSURE_LIMIT = 1000;

    /** Receives persistence, access rules and the serialized writer. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access, private AppointmentWriter $writer) {}

    /** Adds a weekly slot; it must not overlap another slot of the same weekday. */
    public function addSlot(User $actor, mixed $input): void
    {
        $this->access->context($actor); [$weekday, $start, $typeId] = PlanInput::slot($input);
        $this->writer->run(function () use ($weekday, $start, $typeId): ?ApiException {
            $type = $this->manager->find(AppointmentType::class, $typeId);
            if ($type === null) return $this->field('typeId', 'Diese Terminart gibt es nicht mehr.');
            if ($this->slots()->count([]) >= self::SLOT_LIMIT) return new ApiException(422, 'appointment_limit', 'Höchstens ' . self::SLOT_LIMIT . ' Slots sind möglich.');
            if ($this->slots()->findOneBy(['type' => $type, 'weekday' => $weekday, 'startMinute' => $start]) !== null) return $this->field('start', 'Diesen Slot gibt es schon.');
            $problem = $this->problem([[$weekday, $start, $type->view()['duration']]]);
            if ($problem === null) $this->manager->persist(new AppointmentSlot($type, $weekday, $start));
            return $problem;
        });
    }

    /** Deletes a weekly slot; its bookings stay, its blocked dates go. */
    public function deleteSlot(User $actor, int $id): void
    {
        $this->access->context($actor); $slot = $this->slots()->find($id) ?? throw $this->missing('Diesen Slot');
        $this->writer->run(fn () => $this->release([$slot]));
    }

    /** Removes slots under the lock: their bookings stay without a slot, their blocked dates go. */
    public function release(array $slots): void
    {
        foreach ($slots as $slot) {
            foreach ($this->manager->getRepository(AppointmentBooking::class)->findBy(['slot' => $slot]) as $booking) $booking->forget($slot);
            foreach ($this->manager->getRepository(AppointmentClosure::class)->findBy(['slot' => $slot]) as $closure) $this->manager->remove($closure);
            $this->manager->remove($slot);
        }
    }

    /** Blocks a whole date or one slot on it; at most 1000 blocked dates exist. */
    public function addClosure(User $actor, mixed $input): void
    {
        $this->access->context($actor); [$day, $slotId, $note] = PlanInput::closure($input);
        $this->writer->run(function () use ($day, $slotId, $note): ?ApiException {
            $slot = $slotId === null ? null : $this->slots()->find($slotId);
            if ($slotId !== null && $slot === null) return $this->field('slotId', 'Diesen Slot gibt es nicht mehr.');
            if ($slot !== null && $slot->when()[0] !== (int) $day->format('N')) return $this->field('slotId', 'Dieser Slot liegt nicht auf dem gewählten Wochentag.');
            if ($this->manager->getRepository(AppointmentClosure::class)->count([]) >= self::CLOSURE_LIMIT) return new ApiException(422, 'appointment_limit', 'Höchstens 1000 gesperrte Termine sind möglich. Bitte alte löschen.');
            if ($this->blocked($day->format('Y-m-d'), $slot?->id())) return $this->field('date', 'Dieser Tag oder Slot ist bereits gesperrt.');
            $this->manager->persist(new AppointmentClosure($day, $slot, $note));
            return null;
        });
    }

    /** Releases a blocked date. */
    public function deleteClosure(User $actor, int $id): void
    {
        $this->access->context($actor); $closure = $this->manager->find(AppointmentClosure::class, $id) ?? throw $this->missing('Diese Sperre');
        $this->writer->run(fn () => $this->manager->remove($closure));
    }

    /** Returns the 422 for a plan that, with $extra slots and an optional new duration for one type, would overlap; null when it fits. */
    public function problem(array $extra = [], ?AppointmentType $type = null, ?int $duration = null): ?ApiException
    {
        $slots = $extra;
        foreach ($this->slots()->findAll() as $slot) {
            $length = $type !== null && $slot->type()->id() === $type->id() ? $duration : $slot->type()->view()['duration'];
            $slots[] = [...$slot->when(), $length];
        }
        $problem = WeeklyPlan::problem($slots);
        return $problem === null ? null : new ApiException(422, 'appointment_slot_overlap', $problem);
    }

    private function blocked(string $day, ?int $slotId): bool
    {
        foreach ($this->manager->getRepository(AppointmentClosure::class)->findBy(['day' => new \DateTimeImmutable($day)]) as $closure) {
            [, $blocked] = $closure->blocks();
            if ($blocked === null || $blocked === $slotId) return true;
        }
        return false;
    }

    private function slots(): \Doctrine\ORM\EntityRepository { return $this->manager->getRepository(AppointmentSlot::class); }

    private function missing(string $what): ApiException
    {
        return new ApiException(404, 'appointment_plan_not_found', "{$what} gibt es nicht mehr. Bitte neu laden.");
    }

    private function field(string $key, string $message): ApiException
    {
        return new ApiException(422, 'invalid_appointment_input', 'Bitte die markierten Felder prüfen.', [$key => $message]);
    }
}
