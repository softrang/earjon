import { DOMRenderer } from './dom-renderer.js';
import { EventEmitter } from './events.js';
import { handleError } from './errors.js';
import { effect, reactive, stop } from './reactivity.js';
import { queueJob } from './scheduler.js';

const componentMarker = Symbol('earjon.component');

export function defineComponent(options) {
    if (options === null || typeof options !== 'object' || typeof options.render !== 'function') {
        throw new TypeError('Component definitions require a render function.');
    }
    if (options.setup !== undefined && typeof options.setup !== 'function') {
        throw new TypeError('Component setup must be a function.');
    }

    return Object.freeze({
        [componentMarker]: true,
        setup: options.setup ?? (() => ({})),
        render: options.render,
        mounted: options.mounted ?? null,
        updated: options.updated ?? null,
        unmounted: options.unmounted ?? null,
    });
}

export function isComponentDefinition(value) {
    return value !== null && typeof value === 'object' && value[componentMarker] === true;
}

export function lazyComponent(loader) {
    if (typeof loader !== 'function') {
        throw new TypeError('Lazy component loaders must be functions.');
    }

    let pending = null;
    return () => {
        if (pending === null) {
            pending = Promise.resolve()
                .then(loader)
                .then((module) => {
                    const definition = module?.default ?? module;
                    if (!isComponentDefinition(definition)) {
                        throw new TypeError('A lazy component module must export a component definition.');
                    }
                    return definition;
                })
                .catch((error) => {
                    pending = null;
                    throw error;
                });
        }
        return pending;
    };
}

export class ComponentInstance {
    #events = new EventEmitter();
    #cleanups = [];
    #runner = null;
    #status = 'new';
    #container = null;

    constructor(definition, options = {}) {
        if (!isComponentDefinition(definition)) {
            throw new TypeError('ComponentInstance requires a definition created by defineComponent().');
        }

        this.definition = definition;
        this.renderer = options.renderer ?? new DOMRenderer();
        this.props = Object.freeze({});
        this.state = null;
        this.hydrated = null;
    }

    mount(container, props = {}, mountOptions = {}) {
        if (this.#status !== 'new') {
            throw new Error('A component instance can only be mounted once.');
        }
        if (!container || typeof container.replaceChildren !== 'function') {
            throw new TypeError('Components must be mounted into a DOM element.');
        }
        if (props === null || typeof props !== 'object' || Array.isArray(props)) {
            throw new TypeError('Component props must be a plain object.');
        }
        if (mountOptions === null || typeof mountOptions !== 'object' || Array.isArray(mountOptions)
            || mountOptions.state !== undefined && !isPlainObject(mountOptions.state)
            || mountOptions.hydrate !== undefined && typeof mountOptions.hydrate !== 'boolean') {
            throw new TypeError('Component mount options must contain a boolean hydrate flag and plain-object state.');
        }

        this.#status = 'mounting';
        this.#container = container;
        this.props = Object.freeze({ ...props });

        try {
            const setupState = this.definition.setup(this.props, this.#context());
            if (setupState !== null && setupState !== undefined && typeof setupState !== 'object') {
                throw new TypeError('Component setup must return an object or nothing.');
            }
            if (mountOptions.state !== undefined) {
                const initialState = setupState ?? {};
                if (!isPlainObject(initialState)) {
                    throw new TypeError('Restored component state can only be merged with plain-object setup state.');
                }
                this.state = reactive({ ...initialState, ...mountOptions.state });
            } else if (setupState === null || setupState === undefined) {
                this.state = reactive({});
            } else {
                this.state = reactive(setupState);
            }

            let firstRender = true;
            this.#runner = effect(() => {
                const output = this.definition.render({
                    props: this.props,
                    state: this.state,
                    emit: this.emit.bind(this),
                    on: this.on.bind(this),
                });
                if (firstRender && mountOptions.hydrate === true) {
                    if (typeof this.renderer.hydrate !== 'function') {
                        throw new TypeError('The configured renderer does not support hydration.');
                    }
                    this.hydrated = this.renderer.hydrate(output, this.#container);
                } else {
                    this.renderer.render(output, this.#container);
                }
                const hook = firstRender ? 'mounted' : 'updated';
                firstRender = false;
                queueJob(() => {
                    if (this.#status === 'mounted' || this.#status === 'mounting') {
                        this.#callHook(hook);
                    }
                });
            }, { lazy: true });

            this.#runner();
            this.#status = 'mounted';
            return this;
        } catch (error) {
            if (this.#runner) {
                stop(this.#runner);
                this.#runner = null;
            }
            this.renderer.unmount(this.#container);
            this.#runCleanups();
            this.#status = 'unmounted';
            throw error;
        }
    }

    emit(name, ...arguments_) {
        return this.#events.emit(name, ...arguments_);
    }

    on(name, listener) {
        return this.#events.on(name, listener);
    }

    unmount() {
        if (this.#status !== 'mounted') {
            return;
        }

        this.#status = 'unmounted';
        stop(this.#runner);
        this.#runner = null;
        this.renderer.unmount(this.#container);
        this.#runCleanups();
        this.#callHook('unmounted');
        this.#events.clear();
    }

    #context() {
        return {
            emit: this.emit.bind(this),
            on: this.on.bind(this),
            onCleanup: (callback) => {
                if (typeof callback !== 'function') {
                    throw new TypeError('Component cleanup handlers must be functions.');
                }
                this.#cleanups.push(callback);
            },
        };
    }

    #callHook(name) {
        const hook = this.definition[name];
        if (typeof hook !== 'function') {
            return;
        }

        try {
            hook({
                props: this.props,
                state: this.state,
                element: this.#container,
                emit: this.emit.bind(this),
            });
        } catch (error) {
            handleError(error, { source: 'component-lifecycle', hook: name });
        }
    }

    #runCleanups() {
        for (const cleanup of this.#cleanups.splice(0).reverse()) {
            try {
                cleanup();
            } catch (error) {
                handleError(error, { source: 'component-cleanup' });
            }
        }
    }
}

export function createComponent(definition, options = {}) {
    return new ComponentInstance(definition, options);
}

function isPlainObject(value) {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) {
        return false;
    }
    const prototype = Object.getPrototypeOf(value);
    return prototype === Object.prototype || prototype === null;
}
