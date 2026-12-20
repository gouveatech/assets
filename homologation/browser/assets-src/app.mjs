import { greeting } from 'lib/greeting';

const status = document.getElementById('module-status');
status.textContent = greeting('Assets');
document.documentElement.dataset.module = 'ok';
