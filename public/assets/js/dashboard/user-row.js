import { groupHint } from './group-hint.js';

/** Creates linked, visible labels without interpreting account data as HTML. */
function field(labelText, control, ...extra) {
    const container = document.createElement('div');
    container.className = 'user-field';
    const label = document.createElement('label');
    label.htmlFor = control.id;
    label.textContent = labelText;
    container.append(label, control, ...extra);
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
    groups.forEach(group => {
        const option = new Option(group.label, group.value);
        option.dataset.description = group.description ?? '';
        select.add(option);
    });
    select.value = user.group;
    return select;
}

function groupField(user, groups) {
    const select = groupInput(user, groups);
    const hint = document.createElement('p');
    hint.id = `group-${user.id}-hint`;
    hint.className = 'general-hint group-hint';
    hint.setAttribute('aria-live', 'polite');
    select.setAttribute('aria-describedby', hint.id);
    groupHint(select, hint);
    return field('Gruppe', select, hint);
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
        groupField(user, groups), actions);
    return form;
}

/** Initials for the account avatar; falls back to the username. */
export function initials(name) {
    return String(name || '').trim().split(/\s+/).filter(Boolean).slice(0, 2).map(part => part[0]).join('').toUpperCase();
}

/** Renders the selectable list entry for an account without interpreting its text as HTML. */
export function userIndexItem(user, groups) {
    const item = document.createElement('li');
    const button = document.createElement('button');
    button.type = 'button';
    button.dataset.userId = String(user.id);
    const avatar = document.createElement('span');
    avatar.className = 'cms-avatar';
    avatar.setAttribute('aria-hidden', 'true');
    avatar.textContent = initials(user.fullName || user.username);
    const text = document.createElement('span');
    text.className = 'users-index-text';
    const name = document.createElement('span');
    name.className = 'users-index-name';
    name.textContent = user.fullName || user.username;
    const meta = document.createElement('span');
    meta.className = 'users-index-meta';
    meta.textContent = `${user.username} · ${groups.find(group => group.value === user.group)?.label ?? user.group}`;
    text.append(name, meta);
    button.append(avatar, text);
    item.append(button);
    return item;
}
