/** Creates controls through DOM APIs so account data is never interpreted as HTML. */
export function userRow(user, groups) {
    const form = document.createElement('form');
    form.className = 'user-row';
    form.dataset.userId = user.id;
    const label = document.createElement('label');
    label.htmlFor = `group-${user.id}`;
    label.textContent = user.email;
    const select = document.createElement('select');
    select.id = label.htmlFor;
    select.name = 'group';
    select.setAttribute('aria-label', `Gruppe für ${user.email}`);
    groups.forEach(group => { select.add(new Option(group.label, group.value)); });
    select.value = user.group;
    const button = document.createElement('button');
    button.type = 'submit';
    button.className = 'button button-secondary';
    button.textContent = 'Speichern';
    form.append(label, select, button);
    return form;
}
