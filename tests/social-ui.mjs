import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { platformName, profileHost } from '../public/assets/js/dashboard/social-platforms.js';
import { SocialProfiles } from '../public/assets/js/dashboard/social-profiles.js';

test('profile URLs reveal host and known platform, including subdomains', () => {
    assert.equal(profileHost('https://www.instagram.com/gartenwerk'), 'instagram.com');
    assert.equal(platformName('https://de.linkedin.com/company/x'), 'LinkedIn');
    assert.equal(platformName('https://youtu.be/abc'), 'YouTube');
    assert.equal(platformName('https://notinstagram.com/x'), null);
    assert.equal(profileHost('instagram'), '');
});

function row(label = '', url = '') {
    const nodes = { label: { value: label, dataset: { input: 'label' } }, url: { value: url, dataset: { input: 'url' } },
        visible: { checked: true, dataset: { input: 'visible' } }, title: { textContent: '' }, host: { textContent: '' },
        badge: { textContent: '' }, 'hidden-chip': { hidden: true } };
    const element = { dataset: {}, querySelector: selector => nodes[selector.match(/data-(?:input="(\w+)"|([\w-]+))/).slice(1).find(Boolean)] };
    for (const key of ['label', 'url', 'visible']) nodes[key].closest = () => element;
    return { element, nodes };
}

test('the URL suggests a name only until the editor writes an own one', () => {
    const social = Object.create(SocialProfiles.prototype);
    const { nodes } = row();
    nodes.url.value = 'https://www.tiktok.com/@garten';
    social.edited({ target: nodes.url });
    assert.equal(nodes.label.value, 'TikTok');
    assert.equal(nodes.title.textContent, 'TikTok');
    assert.equal(nodes.host.textContent, 'tiktok.com');
    assert.equal(nodes.badge.textContent, 'T');
    nodes.label.value = 'Unser Kanal';
    social.edited({ target: nodes.label });
    nodes.url.value = 'https://www.youtube.com/@garten';
    social.edited({ target: nodes.url });
    assert.equal(nodes.label.value, 'Unser Kanal');
    assert.equal(nodes.title.textContent, 'Unser Kanal');
});

test('unknown hosts stay a neutral new profile', () => {
    const social = Object.create(SocialProfiles.prototype);
    const { nodes } = row('', 'https://gartenwerk.example/news');
    social.edited({ target: nodes.url });
    assert.equal(nodes.label.value, '');
    assert.equal(nodes.title.textContent, 'Neues Profil');
});

test('hidden profiles are marked in the row head and sent as visible: false', () => {
    const social = Object.create(SocialProfiles.prototype);
    const { element, nodes } = row('Instagram', 'https://www.instagram.com/garten');
    nodes.visible.checked = false;
    social.edited({ target: nodes.visible });
    assert.equal(nodes['hidden-chip'].hidden, false);
    assert.equal(element.dataset.hidden, 'true');
    social.get = () => ({ children: [{ dataset: { id: 'a' }, querySelector: element.querySelector }] });
    assert.deepEqual(social.payload().profiles[0], { id: 'a', label: 'Instagram', url: 'https://www.instagram.com/garten', visible: false });
});

test('template offers an empty state, a counted add action and labelled icon actions', async () => {
    const html = await readFile(new URL('../templates/dashboard/preferences.php', import.meta.url), 'utf8');
    assert.match(html, /id="social-empty" class="social-empty"/);
    assert.match(html, /<ol id="social-list"/);
    assert.match(html, /id="social-count"[^>]*aria-live="polite"/);
    assert.match(html, /data-action="remove"[^>]*aria-label="Profil entfernen"/);
    assert.match(html, /<label class="social-visible"[^>]*><input data-input="visible" type="checkbox" checked>/);
    const index = await readFile(new URL('../templates/dashboard/index.php', import.meta.url), 'utf8');
    assert.match(index, /css\/social\.css/);
});
