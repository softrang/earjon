import { effect, reactive, stop } from './reactivity.js';

export class Store {
    #state;

    constructor(initialState) {
        if (!isPlainObject(initialState)) {
            throw new TypeError('Store state must be a plain object.');
        }
        this.#state = reactive(initialState);
    }

    get state() {
        return this.#state;
    }

    subscribe(listener, options = {}) {
        if (typeof listener !== 'function') {
            throw new TypeError('Store subscribers must be functions.');
        }

        let firstRun = true;
        const runner = effect(() => {
            traverse(this.#state, new WeakSet());
            if (!firstRun || options.immediate !== false) {
                listener(this.#state);
            }
            firstRun = false;
        }, { lazy: true });

        runner();
        return () => stop(runner);
    }

    replace(nextState) {
        if (!isPlainObject(nextState)) {
            throw new TypeError('Replacement store state must be a plain object.');
        }

        for (const key of Object.keys(this.#state)) {
            if (!Object.prototype.hasOwnProperty.call(nextState, key)) {
                delete this.#state[key];
            }
        }
        Object.assign(this.#state, nextState);
    }

    transaction(callback) {
        if (typeof callback !== 'function') {
            throw new TypeError('Store transactions must be functions.');
        }
        return callback(this.#state);
    }
}

export function createStore(initialState) {
    return new Store(initialState);
}

function traverse(value, seen) {
    if (value === null || typeof value !== 'object' || seen.has(value)) {
        return;
    }
    seen.add(value);

    for (const key of Reflect.ownKeys(value)) {
        traverse(value[key], seen);
    }
}

function isPlainObject(value) {
    if (value === null || typeof value !== 'object') {
        return false;
    }
    const prototype = Object.getPrototypeOf(value);
    return prototype === Object.prototype || prototype === null;
}
