import { ComponentInstance, isComponentDefinition } from './component.js';

export class ComponentRegistry {
    #components = new Map();

    register(name, definition) {
        if (typeof name !== 'string' || !/^[A-Za-z][A-Za-z0-9._-]*$/.test(name)) {
            throw new TypeError('Component names must be non-empty identifiers.');
        }
        if (!isComponentDefinition(definition)) {
            throw new TypeError('Registered components must be created with defineComponent().');
        }
        if (this.#components.has(name)) {
            throw new Error(`Component "${name}" is already registered.`);
        }

        this.#components.set(name, definition);
        return definition;
    }

    resolve(name) {
        const definition = this.#components.get(name);
        if (!definition) {
            throw new Error(`Component "${name}" is not registered.`);
        }
        return definition;
    }

    create(name, options = {}) {
        return new ComponentInstance(this.resolve(name), options);
    }

    has(name) {
        return this.#components.has(name);
    }

    names() {
        return [...this.#components.keys()];
    }
}
