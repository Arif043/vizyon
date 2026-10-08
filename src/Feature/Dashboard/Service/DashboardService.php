<?php

declare(strict_types=1);

namespace App\Feature\Dashboard\Service;

use App\Feature\Auth\Model\User;
use App\Feature\Auth\Model\UserRepository;

/** Provides only real overview data from implemented modules. */
final class DashboardService
{
    /** Receives the Doctrine user repository. */
    public function __construct(private UserRepository $users)
    {
    }

    /** Keeps installation-wide account counts restricted to administrators. */
    public function overview(User $user): array
    {
        return [
            'user' => $user->toArray(),
            'userCount' => $user->isAdmin() ? $this->users->count([]) : null,
        ];
    }
}
