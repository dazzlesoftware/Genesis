import { afterEach, describe, expect, it, vi } from 'vitest';
import { html } from '../helpers.js';

// assets/common/js/particles.min.js (the Particles JS particle of Axiom, Pelagia, ...): the themes' particlesjs.js
// calls particlesJS.load(id, jsonPath, callback), which the bundled rewrite did not have ("particlesJS.load is not a
// function" on every page with the particle).

afterEach(() => {
    vi.unstubAllGlobals();
    delete window.particlesJS;
});

async function load() {
    vi.resetModules();
    // jsdom has no canvas: a stub context, enough for the field to start.
    HTMLCanvasElement.prototype.getContext = () => new Proxy({}, { get: () => () => {} });
    window.requestAnimationFrame = () => 0;
    window.cancelAnimationFrame = () => {};
    await import('../../../assets/common/js/particles.min.js');
}

describe('particles.min.js particlesJS.load()', () => {
    it('fetches the JSON configuration and starts the field', async () => {
        html('<div id="particles-1"></div>');
        const configuration = { particles: { number: { value: 3 } } };
        vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, json: async () => configuration })));
        await load();

        const done = vi.fn();
        window.particlesJS.load('particles-1', '/json/particlejs/preset1.json', done);
        await vi.waitFor(() => expect(done).toHaveBeenCalled());

        expect(fetch).toHaveBeenCalledWith('/json/particlejs/preset1.json');
        expect(window.particlesJS.instances.has('particles-1')).toBe(true);
        expect(document.querySelector('#particles-1 .particles-js-canvas-el')).not.toBeNull();
    });

    it('warns instead of throwing when the file is missing, and skips a missing element', async () => {
        html('<div id="particles-2"></div>');
        vi.stubGlobal('fetch', vi.fn(async () => ({ ok: false, status: 404 })));
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        await load();

        window.particlesJS.load('particles-2', '/missing.json');
        await vi.waitFor(() => expect(warn).toHaveBeenCalled());
        expect(window.particlesJS.instances.has('particles-2')).toBe(false);

        window.particlesJS.load('no-such-element', '/missing.json');
        expect(fetch).toHaveBeenCalledTimes(1);
        warn.mockRestore();
    });
});
