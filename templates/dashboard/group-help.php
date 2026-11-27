<?php declare(strict_types=1);
/** Collapsible overview of the fixed groups; texts come from UserGroup, the single source of permissions. */
?>
<details class="group-help">
    <summary>Was dürfen die Gruppen?</summary>
    <dl>
        <?php foreach (\Vizyon\Feature\Auth\Model\UserGroup::options() as $group): ?>
            <div>
                <dt><?= $escape($group['label']) ?></dt>
                <dd><?= $escape($group['description']) ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <p class="general-hint">Jeder Benutzer gehört genau einer Gruppe an. Eine Änderung wirkt sofort, ohne erneute Anmeldung. Das eigene Passwort kann jede Gruppe ändern.</p>
</details>
