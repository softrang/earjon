import { handleError } from './errors.js';

const bubblingEventTypes = new Map([
    ['focus', 'focusin'],
    ['blur', 'focusout'],
    ['mouseenter', 'mouseover'],
    ['mouseleave', 'mouseout'],
]);

export class EventDelegator {
    #registrations = new Map();

    constructor(root) {
        if (!root || typeof root.addEventListener !== 'function') {
            throw new TypeError('Event delegation requires an event target root.');
        }
        this.root = root;
    }

    delegate(type, selector, handler, options = {}) {
        if (typeof type !== 'string' || type === '' || typeof selector !== 'string' || selector === ''
            || typeof handler !== 'function') {
            throw new TypeError('Delegated events require an event type, selector, and handler.');
        }
        this.root.querySelector?.(selector);

        const nativeType = bubblingEventTypes.get(type) ?? type;
        const capture = options.capture === true;
        const key = `${nativeType}:${capture}`;
        let registration = this.#registrations.get(key);
        if (!registration) {
            const handlers = new Set();
            const listener = (event) => this.#dispatch(event, handlers);
            registration = { handlers, listener };
            this.#registrations.set(key, registration);
            this.root.addEventListener(nativeType, listener, capture);
        }

        const entry = { selector, handler, once: options.once === true, active: true };
        registration.handlers.add(entry);
        return () => this.#remove(key, registration, entry);
    }

    clear() {
        for (const [key, registration] of this.#registrations) {
            const [type, capture] = splitRegistrationKey(key);
            this.root.removeEventListener(type, registration.listener, capture);
            for (const entry of registration.handlers) {
                entry.active = false;
            }
        }
        this.#registrations.clear();
    }

    #dispatch(event, handlers) {
        for (const entry of [...handlers]) {
            if (!entry.active) {
                continue;
            }

            const target = event.target?.nodeType === 1 ? event.target : event.target?.parentElement;
            const matched = target?.closest(entry.selector);
            if (!matched || (matched !== this.root && !this.root.contains(matched))) {
                continue;
            }

            if (entry.once) {
                for (const [key, registration] of this.#registrations) {
                    if (registration.handlers.has(entry)) {
                        this.#remove(key, registration, entry);
                        break;
                    }
                }
            }
            try {
                entry.handler.call(matched, event, matched);
            } catch (error) {
                handleError(error, { source: 'event-delegator', type: event.type, selector: entry.selector });
            }
        }
    }

    #remove(key, registration, entry) {
        entry.active = false;
        registration.handlers.delete(entry);
        if (registration.handlers.size === 0) {
            const [type, capture] = splitRegistrationKey(key);
            this.root.removeEventListener(type, registration.listener, capture);
            this.#registrations.delete(key);
        }
    }
}

function splitRegistrationKey(key) {
    const separator = key.lastIndexOf(':');
    return [key.slice(0, separator), key.slice(separator + 1) === 'true'];
}
