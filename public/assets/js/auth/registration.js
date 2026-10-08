export function presentSession(view, session, mode, basePath) {
    if (mode === 'login' && session.user) return signedIn(view, session.user);
    if (mode === 'login' && !session.registration.setupAvailable) return view.showForm();
    if (mode === 'login') {
        return view.empty('Noch kein Zugang eingerichtet', 'Erstelle den ersten Administrator, um dein CMS zu starten.',
            'Administrator registrieren', `${basePath}/register`);
    }
    if (session.user?.admin) return registrationForm(view, false);
    if (!session.registration.setupAvailable) {
        return view.empty('Die Registrierung ist geschlossen', 'Neue Zugänge werden von deinem Administrator angelegt.',
            'Zur Anmeldung', `${basePath}/login`);
    }
    if (!session.registration.setupConfigured) {
        return view.empty('Einrichtung noch nicht freigegeben', 'Bitte lass den Einrichtungsschlüssel von deinem Website-Betreiber konfigurieren.',
            'Status aktualisieren', `${basePath}/register`);
    }
    return registrationForm(view, true);
}

function registrationForm(view, setup) {
    view.showForm(setup);
    view.get('page-intro').textContent = setup ? 'Erstelle den ersten Administrator für dein CMS.' : 'Lege einen neuen Zugang für dein Team an.';
    view.get('submit-button').firstChild.textContent = setup ? 'Administrator registrieren' : 'Benutzer anlegen';
    view.get('form-caption').textContent = setup ? 'Der erste Zugang erhält Administratorrechte.' : 'Neue Benutzer erhalten keine Administratorrechte.';
}

export function signedIn(view, user) {
    view.success('Du bist angemeldet.', `Dein Zugang: ${user.email}`,
        user.admin ? ['create-user-link', 'logout-button'] : ['logout-button']);
}
