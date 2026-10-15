import { WebsitePopups } from './public.js';
for (const root of document.querySelectorAll('[data-website-popups]')) new WebsitePopups(root).load();
