<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\General\Model\GeneralInput;
use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Media\Model\Media;
use Doctrine\ORM\EntityManager;

[, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin,
    ['X-CSRF-Token' => $login['data']['csrfToken']]);
$csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
[$status, $body] = mediaRequest($app, '/api/v1/admin/general', ['defaultTitle' => 'Preserved title'],
    ['favicon' => fixtureImage($directory . '/before-rollback.png')], $csrf);
authCheck($status === 200, 'Rollback fixture failed.');
$preserved = $body['data'];
$before = glob($directory . '/storage/*');
$count = $manager->getRepository(Media::class)->count([]);
$actor = $manager->getRepository(User::class)->findOneBy(['username' => $admin['username']]);
$listener = new class {
    public function onFlush(): void { throw new RuntimeException('Injected persistence failure.'); }
};
$manager->getEventManager()->addEventListener(['onFlush'], $listener);
try {
    $container->get(GeneralService::class)->save($actor, GeneralInput::fromInput(['defaultTitle' => 'Must roll back']),
        fixtureImage($directory . '/rollback.png'));
    throw new LogicException('A failed database write must not succeed.');
} catch (RuntimeException $error) {
    authCheck($error->getMessage() === 'Injected persistence failure.', 'Expected an injected database failure.');
}
$manager->getEventManager()->removeEventListener(['onFlush'], $listener);
authCheck(glob($directory . '/storage/*') === $before, 'Rollback must discard new outputs but preserve the previous icon.');
$verifier = new EntityManager($manager->getConnection(), $manager->getConfiguration());
authCheck($verifier->find(WebsiteSettings::class, 1)->toArray() === $preserved,
    'Title and favicon references must roll back together.');
authCheck($verifier->getRepository(Media::class)->count([]) === $count, 'Rolled-back staging must leave no media metadata.');
