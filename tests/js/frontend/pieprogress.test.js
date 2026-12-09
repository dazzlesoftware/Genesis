import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { html } from '../helpers.js';

// assets/common/js/genesis-pieprogress.js (Pie Progress particle): fills the ring when it scrolls into view.
// jsdom has no IntersectionObserver: the stub reports every observed element as visible at once.
const markup = (attributes = '') => html(`<div data-pie-progress data-value="75"${attributes}>
    <svg><circle class="g-pie-active"></circle></svg><span data-pie-value>0%</span></div>`);

const load = async () => {
    vi.resetModules();
    await import('../../../assets/common/js/genesis-pieprogress.js');
};

// Animation frames at chosen times, so the test decides how far the fill has run.
const frames = [];
const runFrame = (time) => frames.splice(0).forEach((callback) => callback(time));

let reducedMotion = false;
beforeEach(() => {
    frames.length = 0;
    reducedMotion = false;
    vi.spyOn(performance, 'now').mockReturnValue(0);
    vi.stubGlobal('requestAnimationFrame', (callback) => frames.push(callback));
    vi.stubGlobal('IntersectionObserver', class {
        constructor(callback) { this.callback = callback; }
        observe(target) { this.callback([{ isIntersecting: true, target }]); }
        disconnect() {}
    });
    vi.stubGlobal('matchMedia', (query) => ({ matches: reducedMotion && query === '(prefers-reduced-motion: reduce)', media: query }));
});
afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

const shown = () => document.querySelector('[data-pie-value]').textContent;

describe('Pie Progress', () => {
    it('fills the ring over the default duration', async () => {
        markup();
        await load();
        runFrame(900);
        expect(shown()).not.toBe('75%');
        runFrame(1800);
        expect(shown()).toBe('75%');
    });

    it('shows the final value at once when the visitor asks for reduced motion (WCAG 2.3.3)', async () => {
        reducedMotion = true;
        markup(' data-duration="1800"');
        await load();
        runFrame(1);
        expect(shown()).toBe('75%');
        expect(frames).toHaveLength(0);
    });

    it('honours data-duration="0" instead of falling back to the default', async () => {
        markup(' data-duration="0"');
        await load();
        runFrame(1);
        expect(shown()).toBe('75%');
    });
});
