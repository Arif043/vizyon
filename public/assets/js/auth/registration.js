export function presentSession(view, session, mode, basePath) {
    if (mode === 'login' && session.user) return signedIn(view, session.user);
    if (mode === 'login' && !session.registration.setupAvailable) return view.showForm();
    if (mode === 'login') {
        return view.empty('Noch kein Zugang eingerichtet', 'Erstelle den ersten Administrator, um dein CMS zu starten.',
            'Administrator registrieren', `${basePath}/admin/register`);
    }
    if (session.user?.admin) return registrationForm(view, false);
    if (!session.registration.setupAvailable) {
        return view.empty('Die Registrierung ist geschlossen', 'Neue Zugänge werden von deinem Administrator angelegt.',
            'Zur Anmeldung', `${basePath}/admin/login`);
    }
    return registrationForm(view, true, session.registration);
}

function registrationForm(view, setup, registration = {}) {
    view.showForm();
    view.get('setup-progress').hidden = !setup;
    view.get('group-field').hidden = setup;
    view.get('user-group').disabled = setup;
    view.get('table-prefix-field').hidden = !setup;
    view.get('table-prefix').disabled = !setup;
    view.get('table-prefix').readOnly = !!registration.tablePrefixLocked;
    view.get('table-prefix').value = setup ? registration.tablePrefix ?? '' : '';
    view.get('page-intro').textContent = setup ? 'Erstelle den ersten Administrator für dein CMS.' : 'Lege einen neuen Zugang für dein Team an.';
    view.get('submit-button').firstChild.textContent = setup ? 'Weiter' : 'Benutzer anlegen';
    view.get('form-caption').textContent = setup ? 'Der erste Zugang erhält Administratorrechte.' : 'Die ausgewählte Gruppe bestimmt den Zugriff.';
}

export function signedIn(view, user) {
    view.success('Du bist angemeldet.', `Dein Zugang: ${user.username}`,
        user.admin ? ['open-cms', 'create-user-link', 'logout-button'] : ['open-cms', 'logout-button']);
}
