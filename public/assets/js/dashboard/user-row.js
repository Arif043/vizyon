/** Creates linked, visible labels without interpreting account data as HTML. */
function field(labelText, control) {
    const container = document.createElement('div');
    container.className = 'user-field';
    const label = document.createElement('label');
    label.htmlFor = control.id;
    label.textContent = labelText;
    container.append(label, control);
    return container;
}

function nameInput(user) {
    const input = document.createElement('input');
    input.id = `name-${user.id}`;
    input.name = 'fullName';
    input.type = 'text';
    input.autocomplete = 'off';
    input.maxLength = 200;
    input.required = true;
    input.value = user.fullName ?? '';
    return input;
}

function groupInput(user, groups) {
    const select = document.createElement('select');
    select.id = `group-${user.id}`;
    select.name = 'group';
    groups.forEach(group => { select.add(new Option(group.label, group.value)); });
    select.value = user.group;
    return select;
}

function action(text, type) {
    const button = document.createElement('button');
    button.type = type;
    button.className = 'button button-secondary';
    button.textContent = text;
    return button;
}

/** Renders an editable account with a separate, explicitly destructive action. */
export function userRow(user, groups) {
    const form = document.createElement('form');
    form.className = 'user-row';
    form.dataset.userId = user.id;
    form.dataset.username = user.username;
    const username = document.createElement('p');
    username.className = 'user-row-username';
    username.textContent = user.username;
    const remove = action('Löschen', 'button');
    remove.dataset.action = 'delete';
    remove.className = 'button button-delete';
    remove.setAttribute('aria-label', `Benutzer ${user.username} löschen`);
    const actions = document.createElement('div');
    const tokens = action('API-Zugänge', 'button');
    tokens.dataset.action = 'tokens';
    tokens.setAttribute('aria-label', `API-Zugänge für ${user.username} verwalten`);
    const password = action('Passwort ändern', 'button'); password.dataset.action = 'password';
    password.setAttribute('aria-label', `Passwort für ${user.username} ändern`); password.setAttribute('aria-controls', 'password-dialog');
    actions.className = 'user-actions';
    actions.append(action('Speichern', 'submit'), password, remove, tokens);
    form.setAttribute('aria-label', `Benutzer ${user.username} bearbeiten`);
    form.append(username, field('Vollständiger Name', nameInput(user)),
        field('Gruppe', groupInput(user, groups)), actions);
    return form;
}
