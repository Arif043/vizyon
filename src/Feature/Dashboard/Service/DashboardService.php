<?php

declare(strict_types=1);

namespace Vizyon\Feature\Dashboard\Service;

use Vizyon\Feature\Appointment\Service\AppointmentAccess;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Model\UserRepository;
use Vizyon\Feature\General\Service\GeneralService;

/** Provides only real overview data from implemented modules. */
final class DashboardService
{
    /** Receives overview persistence and automatic publication of saved routing settings. */
    public function __construct(private UserRepository $users, private GeneralService $general, private AppointmentAccess $appointments)
    {
    }

    /** Keeps installation-wide account counts restricted to administrators; appointments only when enabled and allowed. */
    public function overview(User $user): array
    {
        $this->general->synchronizeRouting();
        return [
            'user' => $user->toArray(),
            'userCount' => $user->isAdmin() ? $this->users->count([]) : null,
            'appointments' => $user->can('manageAppointments') && $this->appointments->enabled(),
        ];
    }
}
