import __module0 from '../ui/index.js';
import __module1 from '../fields/index.js';
import __module2 from '../utils/dom.js';
import __module3 from '../fields/submit.js';
import __module4 from '../utils/request.js';
import __module5 from '../utils/get-ajax-url.js';
import __module6 from '../utils/get-ajax-suffix.js';
import '../ui/popover.js';

'use strict';

const modal = __module0.modal;
const fields = __module1;
const { ready, delegate } = __module2;
const serializeFields = __module3;
const request = __module4;
const parseAjaxURI = __module5.parse;
const getAjaxSuffix = __module6;

/*
 * Styles page (docs/architecture/particle-design-system.md, "Styles page"): a sidebar shows one
 * panel at a time; a Particle Styles panel has a live preview of the particle, palette swatches
 * for its colours and sliders for its sizes.
 */
const PANEL_KEY = 'genesis-styles-panel';
const previewTimers = new WeakMap();

const storage = () => {
    try { return window.sessionStorage; } catch (error) { return null; }
};

const showPanel = (shell, id) => {
    const panel = shell.querySelector(`[data-g-styles-panel="${escapeSelector(id)}"]`);
    if (!panel) return false;

    shell.querySelectorAll('[data-g-styles-panel]').forEach((element) => { element.hidden = element !== panel; });
    shell.querySelectorAll('[data-g-styles-nav]').forEach((link) => {
        const active = link.dataset.gStylesNav === id;
        link.classList.toggle('is-active', active);
        if (active) link.setAttribute('aria-current', 'true');
        else link.removeAttribute('aria-current');
    });
    const store = storage();
    if (store) store.setItem(PANEL_KEY, id);

    const particle = panel.querySelector('[data-g-particle-style]');
    if (particle) {
        initParticlePanel(particle);
        refreshPreview(particle);
    }
    return true;
};

const initStylesPage = () => {
    const shell = document.querySelector('[data-g-styles-shell]');
    if (!shell) return;
    const store = storage();
    const saved = store ? store.getItem(PANEL_KEY) : null;
    if (!saved || !showPanel(shell, saved)) {
        const first = shell.querySelector('[data-g-styles-nav]');
        if (first) showPanel(shell, first.dataset.gStylesNav);
    }
};

// The key settings of a Particle Styles panel: the sliders follow their field and the reverse.
const keyInput = (key) => key.querySelector('[name]:not([type="range"]):not([type="checkbox"])');

const initParticlePanel = (root) => {
    if (root.dataset.gParticleStyleReady) return;
    root.dataset.gParticleStyleReady = '1';
    root.querySelectorAll('[data-g-style-key="range"]').forEach((key) => {
        const input = keyInput(key);
        const range = key.querySelector('[data-g-style-range]');
        if (!input || !range) return;
        const sync = () => {
            const number = Number.parseFloat(input.value);
            if (!Number.isNaN(number)) range.value = String(number);
        };
        sync();
        input.addEventListener('input', sync);
        input.addEventListener('change', sync);
    });
};

const setFieldValue = (input, value) => {
    if (input.value === String(value)) return;
    if (input.selectizeInstance) input.selectizeInstance.setValue(value);
    else input.value = value;
    emitFieldEvent(input, 'input');
    emitFieldEvent(input, 'change');
    emitFieldEvent(input, 'keyup');
};

// The values of a panel as the save posts them (overridden fields only on an outline).
const panelValues = (root) => {
    const { valid } = serializeFields(root.querySelectorAll('[name^="styles["]'), root);
    const values = {};
    valid.forEach((pair) => {
        const index = pair.indexOf('=');
        values[decodeURIComponent(pair.slice(0, index))] = decodeURIComponent(pair.slice(index + 1));
    });
    return values;
};

// The preview frame is created on the panel's first preview, not rendered in every hidden panel.
// allow-same-origin: the preview is rendered from the admin's own settings, and without it the frame's
// origin is "null", so the browser refuses the theme's fonts and icons (CORS). The sandbox still blocks
// navigating the admin, popups and forms.
const previewFrame = (root) => {
    let frame = root.querySelector('[data-g-preview-frame]');
    const slot = root.querySelector('[data-g-preview-slot]');
    if (frame || !slot) return frame;
    frame = document.createElement('iframe');
    frame.className = 'g-particle-style-frame';
    frame.setAttribute('data-g-preview-frame', '');
    frame.setAttribute('sandbox', 'allow-scripts allow-same-origin');
    frame.title = slot.dataset.title || '';
    slot.replaceWith(frame);
    return frame;
};

const refreshPreview = (root) => {
    const url = root.dataset.gPreviewUrl;
    if (!url || root.closest('[data-g-styles-panel]')?.hidden) return;
    const frame = previewFrame(root);
    if (!frame) return;

    const data = panelValues(root);
    // Not "mode": phpBB reads its ACP module mode from POST too (Module not accessible).
    data.colormode = root.dataset.gPreviewMode || 'light';
    root.classList.add('is-loading');
    request('post', parseAjaxURI(url + getAjaxSuffix()), data, (error, response) => {
        root.classList.remove('is-loading');
        const body = response && response.body;
        if (!error && body && typeof body.html === 'string') {
            frame.srcdoc = body.html;
        } else {
            frame.srcdoc = '<p style="font:14px system-ui;padding:1rem">' + ((body && (body.message || body.html)) || 'Preview not available.').toString().replace(/</g, '&lt;') + '</p>';
        }
    });
};

const schedulePreview = (root) => {
    clearTimeout(previewTimers.get(root));
    previewTimers.set(root, setTimeout(() => refreshPreview(root), 350));
};


const escapeSelector = (value) => window.CSS && CSS.escape
    ? CSS.escape(value)
    : String(value).replace(/["\\]/g, '\\$&');

const emitFieldEvent = (input, type) => {
    const event = new Event(type, { bubbles: true });
    event.forceOverride = true;
    input.dispatchEvent(event);
};

ready(() => {
    initStylesPage();
    document.body.addEventListener('statechangeEnd', initStylesPage);

    delegate(document.body, 'click', '[data-g-styles-nav]', (event, link) => {
        const shell = link.closest('[data-g-styles-shell]');
        if (!shell) return;
        event.preventDefault();
        if (showPanel(shell, link.dataset.gStylesNav)) {
            const panel = shell.querySelector(`[data-g-styles-panel="${escapeSelector(link.dataset.gStylesNav)}"]`);
            if (panel && panel.getBoundingClientRect().top < 0) panel.scrollIntoView({ block: 'start' });
        }
    });

    delegate(document.body, 'input', '[data-g-styles-filter]', (event, input) => {
        const nav = input.closest('.g-styles-nav');
        if (!nav) return;
        const query = input.value.trim().toLowerCase();
        nav.querySelectorAll('.g-styles-nav-list').forEach((list) => {
            let visible = 0;
            list.querySelectorAll('li').forEach((item) => {
                const match = !query || item.textContent.toLowerCase().includes(query);
                item.hidden = !match;
                if (match) visible++;
            });
            list.hidden = !visible;
            const heading = list.previousElementSibling;
            if (heading && heading.matches('.g-styles-nav-group')) heading.hidden = !visible;
        });
    });

    // Particle Styles panels: preview after every change, swatches and sliders set their field.
    ['input', 'change'].forEach((type) => {
        document.body.addEventListener(type, (event) => {
            const root = event.target.closest && event.target.closest('[data-g-particle-style]');
            if (!root || event.target.matches('[data-g-styles-filter]')) return;
            if (event.target.matches('[data-g-style-range]')) {
                const input = keyInput(event.target.closest('[data-g-style-key]'));
                if (input) {
                    const unit = (input.value.match(/[a-z%]+$/i) || [''])[0];
                    setFieldValue(input, event.target.value + unit);
                }
                return;
            }
            if (event.target.matches('[data-g-style-preset-input]')) {
                event.target.closest('.g-style-presets').querySelectorAll('.g-style-preset-option').forEach((option) => {
                    option.classList.toggle('is-checked', option.contains(event.target) && event.target.checked);
                });
            }
            schedulePreview(root);
        });
    });

    delegate(document.body, 'click', '[data-g-style-swatch]', (event, swatch) => {
        event.preventDefault();
        const input = keyInput(swatch.closest('[data-g-style-key]'));
        if (input) setFieldValue(input, swatch.dataset.gStyleSwatch);
    });

    delegate(document.body, 'click', '[data-g-preview-mode]', (event, button) => {
        const root = button.closest('[data-g-particle-style]');
        if (!root) return;
        root.dataset.gPreviewMode = button.dataset.gPreviewMode;
        root.querySelectorAll('[data-g-preview-mode]').forEach((element) => {
            element.setAttribute('aria-pressed', String(element === button));
        });
        refreshPreview(root);
    });

    delegate(document.body, 'click', '[data-g-styles]', (event, presetElement) => {
        event.preventDefault();
        if (event.target.closest('.swatch-preview')) return;

        const data = JSON.parse(presetElement.dataset.gStyles || '{}');
        Object.entries(data).forEach(([name, preset]) => {
            const input = document.querySelector(`[name="${escapeSelector(name)}"]`);
            if (!input || input.value === String(preset)) return;

            if (input.selectizeInstance) input.selectizeInstance.setValue(preset);
            else input.value = preset;

            const type = input.tagName === 'SELECT' || ['hidden', 'checkbox'].includes(input.type)
                ? 'change'
                : 'input';
            emitFieldEvent(input, type);
            emitFieldEvent(input, 'keyup');
        });

        // Re-evaluate once after every preset value, including the hidden
        // styles[preset] field, has been applied.
        fields.compare.presets();
    });

    delegate(document.body, 'click', '[data-g-styles] .swatch-preview', (event, swatch) => {
        event.preventDefault();
        const preset = swatch.closest('[data-g-styles]');
        const image = preset ? preset.querySelector('img') : null;
        if (!image) return;

        modal.open({
            content: image.outerHTML,
            afterOpen(container) {
                const element = container && container[0] ? container[0] : container;
                const styles = getComputedStyle(element);
                const padding = Number.parseFloat(styles.paddingLeft) + Number.parseFloat(styles.paddingRight);
                element.style.maxWidth = '80%';
                element.style.width = `${padding + (image.naturalWidth || image.width)}px`;
            }
        });
    });
});

export default {};
