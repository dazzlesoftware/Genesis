import __module0 from '../utils/dom-effects.js';
import __module1 from '../utils/create-element.js';
import __module2 from '../utils/dom.js';
import __module3 from '../utils/request.js';

"use strict";
// Based on Vex (https://github.com/hubspot/vex)

let dom        = __module0,
    zen      = __module1,
    domready = __module2.ready,

    request  = __module3;

let stored = new WeakMap(),
    storage = {
        get: function(key) { return stored.get(key && key[0] ? key[0] : key); },
        set: function(key, value) { stored.set(key && key[0] ? key[0] : key, value); return this; },
        delete: function(key) { return stored.delete(key && key[0] ? key[0] : key); }
    },
    animationEndEvents = ['animationend', 'webkitAnimationEnd', 'mozAnimationEnd', 'MSAnimationEnd', 'oanimationend'],
    animationEndSupport = (function() {
        let style = document.documentElement.style,
            names = ['animation', 'WebkitAnimation', 'MozAnimation', 'MsAnimation', 'OAnimation'];

        for (let index = 0; index < names.length; index++) {
            if (style[names[index]] !== undefined) {
                return animationEndEvents[index];
            }
        }
        return false;
    }()),
    defaults = {
        baseClassNames: {
            container: 'genesis-dialog',
            content: 'genesis-content',
            overlay: 'genesis-overlay',
            close: 'genesis-close',
            closing: 'genesis-closing',
            open: 'genesis-dialog-open'
        },

        content: '',
        remote: '',
        showCloseButton: true,
        escapeToClose: true,
        overlayClickToClose: true,
        appendNode: '[data-genesis-container]',
        className: 'genesis-dialog-theme-default',
        css: {},
        overlayClassName: '',
        overlayCSS: '',
        contentClassName: '',
        contentCSS: '',
        closeClassName: 'genesis-dialog-close',
        closeCSS: '',

        afterOpen: null,
        afterClose: null
    };

const FOCUSABLE = 'a[href], button, input:not([type="hidden"]), select, textarea, iframe, details > summary:first-of-type, [tabindex], [contenteditable="true"]';

// The controls Tab visits in a dialog, in document order: visible, enabled and not taken out with tabindex="-1", with
// one stop per radio group (its checked radio, or its first), as browsers do.
const tabStops = function(node) {
    let elements = Array.prototype.filter.call(node.querySelectorAll(FOCUSABLE), function(element) {
        return !element.disabled && element.getAttribute('tabindex') !== '-1' && (element.offsetWidth || element.offsetHeight || element.getClientRects().length);
    });

    return elements.filter(function(element) {
        if (element.type !== 'radio' || !element.name) { return true; }
        let group = elements.filter((other) => other.type === 'radio' && other.name === element.name && other.form === element.form);
        return element === (group.find((other) => other.checked) || group[0]);
    });
};

// Moves the focus into the opened dialog, unless a control inside it already has it: a dialog's own code (the menu
// item search, for example) may focus a field before this timer runs on a slow machine.
const focusDialog = function(content) {
    if (!content.contains(document.activeElement)) {
        content.focus();
    }
};

// Names the dialog after its first heading (or the `label` option): role="dialog" needs a name.
const labelDialog = function(content, options) {
    let heading = content.querySelector('h1, h2, h3, h4, .g-modal-title, legend');
    let description = content.querySelector('#g-modal-describedby');
    if (description) { content.setAttribute('aria-describedby', description.id); }
    if (heading && heading.textContent.trim()) {
        if (!heading.id) { heading.id = 'genesis-dialog-title-' + options.id; }
        content.setAttribute('aria-labelledby', heading.id);
        content.removeAttribute('aria-label');
    } else {
        content.removeAttribute('aria-labelledby');
        content.setAttribute('aria-label', options.label || 'Dialog');
    }
};

class Modal {
    constructor(options) {
        this.options = Object.assign({}, defaults, options || {});
        this.defaults = this.options;
        this.globalID = 1;
        this.animationEndEvent = animationEndSupport;
        this._bound = Object.create(null);
        this._events = new Map();

        let self = this;
        domready(function() {
            dom(window).on('keydown', function(event) {
                if (event.keyCode === 27) {
                    return self.closeByEscape();
                }
                if (event.key === 'Tab') {
                    return self.trapFocus(event);
                }
            });
        });

        this
            .on('dialogOpen', function(options) {
                dom('body').addClass(options.baseClassNames.open);
                dom('html').addClass(options.baseClassNames.open);
            })
            .on('dialogAfterClose', function(options) {
                let all = this.getAll();
                if (!all || !all.length) {
                    dom('body').removeClass(options.baseClassNames.open);
                    dom('html').removeClass(options.baseClassNames.open);
                }
            }.bind(this));
    }

    bound(method) {
        if (!this._bound[method]) {
            this._bound[method] = this[method].bind(this);
        }
        return this._bound[method];
    }

    on(name, callback) {
        let listeners = this._events.get(name) || [];
        listeners.push(callback);
        this._events.set(name, listeners);
        return this;
    }

    emit(name, value) {
        (this._events.get(name) || []).slice().forEach(function(callback) {
            callback.call(this, value);
        }, this);
        return this;
    }

    storage() {
        return storage;
    }

    element(value) {
        return value && value.nodeType ? value : value && value[0] ? value[0] : null;
    }

    open(options) {
        options = Object.assign({}, this.options, options || {});
        options.id = this.globalID++;

        let elements = {};

        // container
        elements.container = zen('div')
            .addClass(options.baseClassNames.container)
            .addClass(options.className)
            .style(options.css)
            .attribute('aria-hidden', 'true');

        storage.set(elements.container, { dialog: options });

        // overlay
        elements.overlay = zen('div')
            .addClass(options.baseClassNames.overlay)
            .addClass(options.overlayClassName)
            .style(options.overlayCSS);

        storage.set(elements.overlay, { dialog: options });

        if (options.overlayClickToClose) {
            elements.container.on('click', this._overlayClick.bind(this, elements.container[0]));
            elements.overlay.on('click', this._overlayClick.bind(this, elements.overlay[0]));
        }

        elements.container.appendChild(elements.overlay);

        // content
        elements.content = zen('div')
            .addClass(options.baseClassNames.content)
            .addClass(options.contentClassName)
            .style(options.contentCSS)
            .attribute('role', 'dialog')
            .attribute('aria-modal', 'true')
            .attribute('tabindex', '-1')
            .html(options.content);

        // Focus goes back where it was when the dialog closes.
        options.returnFocus = document.activeElement && document.activeElement !== document.body ? document.activeElement : null;

        storage.set(elements.content, { dialog: options });
        elements.container.appendChild(elements.content);

        if (options.overlayClickToClose) {
            elements.content.on('click', function(/*e*/){
                return true;
            });
        }

        // remote
        if (options.remote && options.remote.length > 1) {
            this.showLoading();

            options.method = options.method || 'get';
            let agent = request();
            agent.method(options.method);
            agent.url(options.remote);
            if (options.data) { agent.data(options.data); }

            agent.send(function(error, response) {
                if (elements.container.hasClass(options.baseClassNames.closing)) {
                    this.hideLoading();
                    return;
                }

                elements.content.html(response.body.html || response.body.message || response.body);

                if (!response.body.success) {
                    if (!response.body.html && !response.body.message) { elements.content.style({ width: '90%' }); }
                }

                this.hideLoading();
                if (options.remoteLoaded && !elements.container.hasClass(options.baseClassNames.closing)) {
                    options.remoteLoaded(response, options);
                }

                elements.container.attribute('aria-hidden', 'false');
                labelDialog(elements.content[0], options);
                setTimeout(function(){ focusDialog(elements.content[0]); }, 0);

                let selects = dom('[data-selectize]');
                if (selects) { selects.selectize(); }
            }.bind(this));
        } else {
            elements.container.attribute('aria-hidden', 'false');
            labelDialog(elements.content[0], options);
            setTimeout(function(){ focusDialog(elements.content[0]); }, 0);
        }

        // close button
        if (options.showCloseButton) {
            elements.closeButton = zen('button')
                .attribute('type', 'button')
                .addClass(options.baseClassNames.close)
                .addClass(options.closeClassName)
                .attribute('aria-label', 'Close')
                .style(options.closeCSS);

            storage.set(elements.closeButton, { dialog: options });
            elements.content.appendChild(elements.closeButton);
        }

        // delegate container to pick genesis-close clicks
        elements.container.delegate('click', '.genesis-dialog-close', function(event){
            event.preventDefault();
            this._closeButtonClick(elements.container);
        }.bind(this));

        // inject the dialog in the DOM
        let container = dom(options.appendNode);

        // wordpress workaround for out-of-scope cases
        if (GENESIS_PLATFORM == 'wordpress') {
            container = dom('#widgets-editor') || dom('#customize-preview') || dom('#widgets-right') || dom(options.appendNode);
            if ('#' + container.id() != options.appendNode) {
                let wpwrap = dom('#wpwrap') || dom('.wp-customizer'), sibling, workaround;
                if (wpwrap.id() == 'wpwrap') {
                    sibling = wpwrap.nextSibling(options.appendNode);
                    workaround =  sibling ? sibling : zen('div.g5wp-out-of-scope' + options.appendNode).after(wpwrap);
                } else {
                    sibling = wpwrap.find('> ' + options.appendNode);
                    workaround =  sibling ? sibling : zen('div.g5wp-out-of-scope' + options.appendNode).top(wpwrap);
                }
                container = workaround;
            }
        }

        container.appendChild(elements.container);

        options.elements = elements;

        if (options.afterOpen) {
            options.afterOpen(elements.content, options);
        }

        setTimeout(function() {
            return this.emit('dialogOpen', options);
        }.bind(this), 0);

        return elements.content;
    }

    getAll() {
        let options = this.options;
        // Direct children only: the admin markup loaded into a dialog has .genesis-content elements too.
        let all = dom("." + options.baseClassNames.container + ":not(." + options.baseClassNames.closing + ") > ." + options.baseClassNames.content);
        if (!all) { return all; }
        // Only dialogs opened through this module (they carry its options).
        let own = all.filter(function(element) { return !!storage.get(element); });
        return own.length ? dom(own) : null;
    }

    getByID(id) {
        let all = this.getAll();
        if (!all) { return []; }

        return dom(all.filter(function(element) {
            element = dom(element);
            return storage.get(element).dialog.id === id;
        }));
    }

    getLast() {
        let ids, id;

        ids = Array.prototype.map.call(this.getAll() || [], function(element) {
            element = dom(element);

            return storage.get(element).dialog.id;
        });

        if (!ids.length) {
            return false;
        }

        return Math.max.apply(Math, ids);
    }

    close(id) {
        if (!id) {
            let all = this.getAll(),
                element;
            if (!all || !all.length) {
                return false;
            }
            element = dom(all[all.length - 1]);

            id = storage.get(element).dialog.id;
        }

        return this.closeByID(id);
    }

    closeAll() {
        let ids;

        ids = Array.prototype.map.call(this.getAll() || [], function(element) {
            element = dom(element);

            return storage.get(element).dialog.id;
        });

        if (!ids.length) {
            return false;
        }

        ids.reverse().forEach(function(id) {
            return this.closeByID(id);
        }, this);

        return true;
    }

    closeByID(id) {
        let content = this.getByID(id);
        if (!content || !content.length) {
            return false;
        }

        let container, options;

        container = storage.get(content).dialog.elements.container;
        options = Object.assign({}, storage.get(content).dialog);

        let beforeClose = function() {
                if (options.beforeClose) {
                    return options.beforeClose(content, options);
                }
            },
            close = function() {
                if (options.remoteLoaded) { options.remoteLoaded = function(){}; }
                content.emit('dialogClose', options);
                container.remove();
                this.emit('dialogAfterClose', options);
                if (options.returnFocus && options.returnFocus.isConnected && typeof options.returnFocus.focus === 'function') {
                    options.returnFocus.focus();
                }
                if (options.afterClose) {
                    return options.afterClose(content, options);
                }

            }.bind(this);

        if (animationEndSupport) {
            beforeClose();
            container.off(this.animationEndEvent).on(this.animationEndEvent, function() {
                return close();
            }).addClass(options.baseClassNames.closing);
        } else {
            beforeClose();
            close();
        }

        return true;
    }

    // Keeps Tab and Shift+Tab inside the topmost dialog (aria-modal). The dialog moves the focus itself, through
    // tabStops() in document order: the browser's own order can skip controls the list has (Safari leaves links out
    // by default), and a Shift+Tab the browser handled then left the dialog. A Tab the focused control used itself
    // (defaultPrevented) is left alone.
    trapFocus(event) {
        if (event.defaultPrevented) { return true; }
        let id = this.getLast();
        if (id === false) { return true; }
        let content = this.getByID(id);
        if (!content || !content[0]) { return true; }
        let node = content[0], stops = tabStops(node), active = document.activeElement;
        event.preventDefault();
        if (!stops.length) {
            node.focus();
            return false;
        }

        let index = stops.indexOf(active), next;
        if (index !== -1) {
            next = index + (event.shiftKey ? -1 : 1);
        } else if (active !== node && node.contains(active)) {
            // A focused element that is not a stop (a container with tabindex="-1"): continue from where it is.
            let following = stops.findIndex((stop) => active.compareDocumentPosition(stop) & Node.DOCUMENT_POSITION_FOLLOWING);
            following = following === -1 ? stops.length : following;
            next = event.shiftKey ? following - 1 : following;
        } else {
            // The dialog box itself, or the focus is outside the dialog.
            next = event.shiftKey ? stops.length - 1 : 0;
        }

        stops[(next + stops.length) % stops.length].focus();
        return false;
    }

    closeByEscape() {
        let id = this.getLast();

        if (id === false) {
            return false;
        }

        let element = this.getByID(id);

        if (!storage.get(element).dialog.escapeToClose) {
            return false;
        }

        return this.closeByID(id);

    }

    enableCloseByOverlay() {
        let id = this.getLast();

        if (id === false) {
            return false;
        }

        let elements = storage.get(this.getByID(id)).dialog.elements;

        elements.container.on('click', this._overlayClick.bind(this, elements.container[0]));
        elements.overlay.on('click', this._overlayClick.bind(this, elements.overlay[0]));

        elements.content.on('click', function(/*e*/){
            return true;
        });
    }

    showLoading() {
        this.hideLoading();
        return dom('[data-genesis-container]').appendChild(zen('div.genesis-dialog-loading-spinner.' + this.options.className));
    }

    hideLoading() {
        let spinner = dom('.genesis-dialog-loading-spinner');
        return spinner ? spinner.remove() : false;
    }

    // private
    _overlayClick(element, event) {
        if (event.target !== element) {
            return;
        }

        return this.close(storage.get(dom(element)).dialog.id);
    }

    _closeButtonClick(element) {
        return this.close(storage.get(dom(element)).dialog.id);
    }
}

let modal = new Modal();

export default modal;
