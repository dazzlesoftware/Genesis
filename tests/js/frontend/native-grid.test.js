import { describe, expect, it, vi } from 'vitest';
import { html } from '../helpers.js';

// assets/common/js/native-grid.js (Latest News, Team, Social Feed grids of the themes): the items became
// position: absolute without left/top, so they kept their static position (the themes float them) and the
// translate3d() offset was added to it: at 1440 px the third and fourth columns sat beyond the grid, off the page
// (particle showcase, layout checks, 218 findings in 9 themes). The transform alone positions an item.

async function load() {
    vi.resetModules();
    window.requestAnimationFrame = (callback) => { callback(); return 1; };
    window.cancelAnimationFrame = () => {};
    await import('../../../assets/common/js/native-grid.js');
}

describe('native-grid.js', () => {
    it('anchors every item at the top left of the grid, so the transform is the whole offset', async () => {
        html(`
            <div class="grid">
                <div data-groups='["a"]'>One</div>
                <div data-groups='["a"]'>Two</div>
                <div data-groups='["b"]'>Three</div>
            </div>`);
        await load();

        const grid = document.querySelector('.grid');
        new window.NativeGrid(grid, { itemSelector: '[data-groups]' });

        const items = [...grid.children];
        for (const item of items) {
            expect(item.style.position).toBe('absolute');
            expect(item.style.left).toBe('0px');
            expect(item.style.top).toBe('0px');
        }
    });
});
