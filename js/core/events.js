import { handleError } from './errors.js';

export class EventEmitter {
    #listeners = new Map();

    on(name, listener) {
        this.#assertListener(name, listener);
        const entry = { listener, once: false, active: true };
        this.#entries(name).add(entry);
        return () => this.#remove(name, entry);
    }

    once(name, listener) {
        this.#assertListener(name, listener);
        const entry = { listener, once: true, active: true };
        this.#entries(name).add(entry);
        return () => this.#remove(name, entry);
    }

    emit(name, ...arguments_) {
        const entries = this.#listeners.get(name);
        if (!entries) {
            return 0;
        }

        let invoked = 0;
        for (const entry of [...entries]) {
            if (!entry.active) {
                continue;
            }
            if (entry.once) {
                this.#remove(name, entry);
            }
            invoked++;
            try {
                entry.listener(...arguments_);
            } catch (error) {
                handleError(error, { source: 'event-emitter', event: name });
            }
        }

        return invoked;
    }

    clear(name = undefined) {
        if (name === undefined) {
            for (const entries of this.#listeners.values()) {
                for (const entry of entries) {
                    entry.active = false;
                }
            }
            this.#listeners.clear();
            return;
        }

        const entries = this.#listeners.get(name);
        if (entries) {
            for (const entry of entries) {
                entry.active = false;
            }
            this.#listeners.delete(name);
        }
    }

    #entries(name) {
        if (!this.#listeners.has(name)) {
            this.#listeners.set(name, new Set());
        }
        return this.#listeners.get(name);
    }

    #remove(name, entry) {
        entry.active = false;
        const entries = this.#listeners.get(name);
        entries?.delete(entry);
        if (entries?.size === 0) {
            this.#listeners.delete(name);
        }
    }

    #assertListener(name, listener) {
        if (typeof name !== 'string' || name === '' || typeof listener !== 'function') {
            throw new TypeError('Event names must be non-empty strings and listeners must be functions.');
        }
    }
}
