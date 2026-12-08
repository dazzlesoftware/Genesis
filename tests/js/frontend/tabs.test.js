import { describe, expect, it, vi } from 'vitest';
import { html } from '../helpers.js';

// assets/common/js/tabs.js (Header Tabs, Link Tabs, Feature Tabs, Showcase Tabs, News Tabs, Article Tabs of the
// themes): panels were looked up with querySelector(link.hash). A bare "#" link (Cognita's News Tabs and Article
// Tabs have pagination and "read more" links like that) threw "The provided selector is empty", and an id that is
// not a valid selector threw too: the tab set after it was never set up (particle showcase, layout checks).

async function load() {
    vi.resetModules();
    await import('../../../assets/common/js/tabs.js');
}

describe('tabs.js', () => {
    it('ignores bare "#" links and finds panels whose id is not a valid selector', async () => {
        html(`
            <div data-articletabs-id="tabs-1">
                <ul>
                    <li><a href="#1-%C3%A9t%C3%A9">Été</a></li>
                    <li><a href="#tab-2">Two</a></li>
                </ul>
                <div id="1-été"><a href="#">Read more</a></div>
                <div id="tab-2">Two</div>
            </div>`);

        await expect(load()).resolves.toBeUndefined();

        const tabs = [...document.querySelectorAll('[role="tab"]')];
        expect(tabs.map((tab) => tab.textContent)).toEqual(['Été', 'Two']);
        expect(document.getElementById('1-été').hidden).toBe(false);
        expect(document.getElementById('tab-2').hidden).toBe(true);

        tabs[1].click();
        expect(document.getElementById('1-été').hidden).toBe(true);
        expect(document.getElementById('tab-2').hidden).toBe(false);
        expect(document.querySelector('a[href="#"]').getAttribute('role')).toBeNull();

        // The tabs are owned by the tablist: the list items between are presentation.
        expect(document.querySelector('ul').getAttribute('role')).toBe('tablist');
        expect([...document.querySelectorAll('li')].map((li) => li.getAttribute('role'))).toEqual(['presentation', 'presentation']);
    });
});
