<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

use Vizyon\Feature\Auth\Model\SetupClaim;
use Vizyon\Feature\Auth\Model\FullName;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Model\UserGroup;
use Vizyon\Feature\Auth\Model\UserRepository;
use Vizyon\Shared\Http\ApiException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/** Authorizes membership management and preserves at least one administrator. */
final class UserManagementService
{
    /** Receives the shared ORM connection and repository. */
    public function __construct(private EntityManagerInterface $manager, private UserRepository $users)
    {
    }

    /** Returns a bounded administrator-only account list without secrets. */
    public function listing(User $actor, int $page): array
    {
        $this->requireAdmin($actor);
        if ($page < 1 || $page > 10000) {
            throw new ApiException(422, 'invalid_page', 'Ungültige Seitennummer.');
        }
        $total = $this->users->count([]);

        return ['users' => array_map(fn (User $user): array => $user->toArray(),
            $this->users->findBy([], ['id' => 'ASC'], 50, ($page - 1) * 50)),
            'groups' => UserGroup::options(), 'page' => $page, 'pages' => max(1, (int) ceil($total / 50)), 'total' => $total];
    }

    /** Serializes assignments so two concurrent demotions cannot remove all admins. */
    public function assign(User $actor, int $id, UserGroup $group): User
    {
        return $this->mutate($actor, $id, function (User $user) use ($group): void {
            $this->protectLastAdmin($user, $group);
            $user->changeGroup($group);
        });
    }

    /** Updates name and membership atomically after administrator authorization. */
    public function update(User $actor, int $id, FullName $name, UserGroup $group): User
    {
        return $this->mutate($actor, $id, function (User $user) use ($name, $group): void {
            $this->protectLastAdmin($user, $group);
            $user->changeName($name);
            $user->changeGroup($group);
        });
    }

    /** Permanently deletes an account, sharing the membership consistency lock. */
    public function delete(User $actor, int $id): void
    {
        $this->mutate($actor, $id, function (User $user): void {
            $this->protectLastAdmin($user, UserGroup::Editor);
            $this->manager->remove($user);
        });
    }

    private function mutate(User $actor, int $id, callable $operation): User
    {
        $this->requireAdmin($actor);

        return $this->manager->wrapInTransaction(function () use ($actor, $id, $operation): User {
            $claim = $this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE);
            if ($claim === null) {
                throw new ApiException(409, 'setup_required', 'Die Ersteinrichtung ist nicht abgeschlossen.');
            }
            $this->manager->refresh($actor);
            $this->requireAdmin($actor);
            $user = $this->users->findUser($id) ?? throw new ApiException(404, 'user_not_found', 'Benutzer nicht gefunden.');
            $this->manager->refresh($user);
            $operation($user);

            return $user;
        });
    }

    private function requireAdmin(User $actor): void
    {
        if (!$actor->isActive() || !$actor->isAdmin()) {
            throw new ApiException(403, 'admin_required', 'Diese Aktion erfordert Administratorrechte.');
        }
    }

    private function protectLastAdmin(User $user, UserGroup $group): void
    {
        if ($user->isActive() && $user->isAdmin() && $group !== UserGroup::Administrator
            && $this->users->count(['group' => UserGroup::Administrator, 'active' => true]) <= 1) {
            throw new ApiException(409, 'last_administrator', 'Der letzte aktive Administrator muss erhalten bleiben.');
        }
    }
}
