import { ComponentInstance, isComponentDefinition } from './component.js';
import { DOMRenderer } from './dom-renderer.js';
import { ComponentRegistry } from './registry.js';

export class FrontendApp {
    #plugins = new Set();
    #services = new Map();
    #rootInstance = null;
    #mounted = false;

    constructor(rootComponent, options = {}) {
        if (!isComponentDefinition(rootComponent)) {
            throw new TypeError('createApp() requires a component definition.');
        }

        this.rootComponent = rootComponent;
        this.renderer = options.renderer ?? new DOMRenderer();
        this.components = options.components ?? new ComponentRegistry();
    }

    use(plugin, options = {}) {
        if (this.#mounted) {
            throw new Error('Plugins must be installed before the application is mounted.');
        }
        if (this.#plugins.has(plugin)) {
            return this;
        }

        const install = typeof plugin === 'function' ? plugin : plugin?.install;
        if (typeof install !== 'function') {
            throw new TypeError('Plugins must be functions or objects with an install() method.');
        }
        const result = install.call(plugin, this, options);
        if (result !== null && typeof result === 'object' && typeof result.then === 'function') {
            throw new TypeError('EARJON plugins must install synchronously.');
        }
        this.#plugins.add(plugin);

        return this;
    }

    component(name, definition = undefined) {
        if (arguments.length === 1) {
            return this.components.resolve(name);
        }
        this.components.register(name, definition);
        return this;
    }

    provide(key, value) {
        if ((typeof key !== 'string' && typeof key !== 'symbol') || key === '') {
            throw new TypeError('Provided service keys must be non-empty strings or symbols.');
        }
        if (this.#services.has(key)) {
            throw new Error(`Service "${String(key)}" is already provided.`);
        }

        this.#services.set(key, value);
        return this;
    }

    inject(key, defaultValue = undefined) {
        return this.#services.has(key) ? this.#services.get(key) : defaultValue;
    }

    mount(target, props = {}, mountOptions = {}) {
        if (this.#mounted) {
            throw new Error('The application is already mounted.');
        }
        const container = resolveContainer(target);
        this.#rootInstance = new ComponentInstance(this.rootComponent, {
            renderer: this.renderer,
        }).mount(container, props, mountOptions);
        this.#mounted = true;

        return this;
    }

    hydrate(target, options = {}) {
        if (this.#mounted) {
            throw new Error('The application is already mounted.');
        }
        if (options === null || typeof options !== 'object' || Array.isArray(options)) {
            throw new TypeError('Hydration options must be an object.');
        }

        const props = options.props ?? {};
        const state = options.state ?? {};
        this.#rootInstance = new ComponentInstance(this.rootComponent, {
            renderer: this.renderer,
        }).mount(resolveContainer(target), props, { hydrate: true, state });
        this.#mounted = true;

        return this;
    }

    get hydrationMatched() {
        return this.#rootInstance?.hydrated ?? null;
    }

    unmount() {
        if (!this.#mounted) {
            return;
        }
        this.#rootInstance.unmount();
        this.#rootInstance = null;
        this.#mounted = false;
    }
}

export function createApp(rootComponent, options = {}) {
    return new FrontendApp(rootComponent, options);
}

function resolveContainer(target) {
    if (typeof target === 'string') {
        if (!globalThis.document) {
            throw new Error('A document is required to mount by selector.');
        }
        const container = document.querySelector(target);
        if (!container) {
            throw new Error(`Application mount target "${target}" was not found.`);
        }
        return container;
    }

    if (!target || typeof target.replaceChildren !== 'function') {
        throw new TypeError('Application mount target must be an element or a selector.');
    }

    return target;
}
