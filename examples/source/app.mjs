import { greeting } from 'demo/messages';

document.querySelector('[data-greeting]')?.replaceChildren(greeting);
