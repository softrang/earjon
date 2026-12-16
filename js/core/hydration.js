import { createApp } from './app.js';

const modes = new Set(['ssr', 'csr', 'hybrid']);

export function readHydrationState(target) {
    const root = resolveRoot(target);
    const scriptId = root.getAttribute('data-earjon-state-id');
    if (!scriptId) {
        throw new Error('The application root does not identify a hydration state script.');
    }

    const script = root.ownerDocument.getElementById(scriptId);
    if (!script || script.localName !== 'script' || script.type !== 'application/json') {
        throw new Error(`Hydration state script "${scriptId}" was not found or has an invalid type.`);
    }

    let manifest;
    try {
        manifest = JSON.parse(script.textContent ?? '');
    } catch (error) {
        throw new SyntaxError('The hydration state script contains invalid JSON.', { cause: error });
    }
    if (!isPlainObject(manifest) || !modes.has(manifest.mode)) {
        throw new TypeError('Hydration state must be an object with a valid rendering mode.');
    }
    if (manifest.component !== null && manifest.component !== undefined
        && (typeof manifest.component !== 'string' || manifest.component === '')) {
        throw new TypeError('Hydration component names must be non-empty strings or null.');
    }
    if (root.getAttribute('data-earjon-mode') !== manifest.mode
        || (root.getAttribute('data-earjon-component') ?? null) !== (manifest.component ?? null)) {
        throw new TypeError('Hydration root metadata does not match its state manifest.');
    }

    return {
        mode: manifest.mode,
        component: manifest.component ?? null,
        props: requirePlainObject(manifest.props === undefined ? {} : manifest.props, 'props'),
        state: requirePlainObject(manifest.state === undefined ? {} : manifest.state, 'state'),
    };
}

export function hydrateApp(rootComponent, target, appOptions = {}) {
    if (appOptions === null || typeof appOptions !== 'object' || Array.isArray(appOptions)) {
        throw new TypeError('Application hydration options must be an object.');
    }
    const manifest = readHydrationState(target);
    if (appOptions.componentName !== undefined && manifest.component !== appOptions.componentName) {
        throw new Error(`Hydration component mismatch: expected "${appOptions.componentName}", received "${manifest.component}".`);
    }
    if (manifest.mode === 'ssr') {
        throw new Error('SSR-only pages are not mounted by the client engine.');
    }

    const app = createApp(rootComponent, appOptions.app ?? {});
    if (manifest.mode === 'csr') {
        app.mount(target, manifest.props, { state: manifest.state });
    } else {
        app.hydrate(target, { props: manifest.props, state: manifest.state });
    }
    return app;
}

function resolveRoot(target) {
    if (typeof target === 'string') {
        if (!globalThis.document) {
            throw new Error('A document is required to resolve the hydration root.');
        }
        const root = document.querySelector(target);
        if (!root) {
            throw new Error(`Hydration root "${target}" was not found.`);
        }
        return root;
    }
    if (!target || target.nodeType !== 1 || typeof target.getAttribute !== 'function') {
        throw new TypeError('Hydration requires an application root element or selector.');
    }
    return target;
}

function requirePlainObject(value, name) {
    if (!isPlainObject(value)) {
        throw new TypeError(`Hydration ${name} must be a plain object.`);
    }
    return value;
}

function isPlainObject(value) {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) {
        return false;
    }
    const prototype = Object.getPrototypeOf(value);
    return prototype === Object.prototype || prototype === null;
}
