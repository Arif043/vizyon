import { startDashboard } from './page.js';
import { snackbar } from './snackbar.js';
snackbar.mount(document.querySelector('#cms-snackbar'));
startDashboard(document.querySelector('[data-dashboard]'));
