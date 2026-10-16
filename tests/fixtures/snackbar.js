import { snackbar } from '/snackbar.js';

snackbar.mount(document.querySelector('#cms-snackbar')); snackbar.enable(true);
for (const button of document.querySelectorAll('[data-message]')) {
    button.addEventListener('click', () => snackbar.show(button.dataset.message));
}
const dialog = document.querySelector('#test-dialog');
document.querySelector('#open-dialog').addEventListener('click', () => dialog.showModal());
document.querySelector('#close-dialog').addEventListener('click', () => dialog.close());
document.querySelector('#logout-test').addEventListener('click', () => snackbar.enable(false));
