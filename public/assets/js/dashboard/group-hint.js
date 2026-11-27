/** Shows what the selected group may do directly below the select; texts come from the server. */
export function groupHint(select, hint) {
    const update = () => { hint.textContent = select.selectedOptions?.[0]?.dataset.description ?? ''; };
    select.addEventListener('change', update);
    update();
    return update;
}
