import { handleError } from './errors.js';

export class FrontendRouter {
    #routes = [];
    #listeners = new Set();
    #started = false;
    #onPopState;
    #onClick;
    #globalGuards = [];

    constructor(options = {}) {
        this.window = options.window ?? globalThis.window;
        this.linkRoot = options.linkRoot ?? this.window?.document;
        if (!this.window?.location || !this.window?.history) {
            throw new TypeError('FrontendRouter requires a browser window with history and location.');
        }

        this.#onPopState = () => this.#publish();
        this.#onClick = (event) => this.#handleClick(event);
        this.currentRoute = null;
    }

    add(path, handler, options = {}) {
        if (typeof handler !== 'function' && (handler === null || typeof handler !== 'object')) {
            throw new TypeError('Route handlers must be functions or objects.');
        }
        if (options === null || typeof options !== 'object' || Array.isArray(options)) {
            throw new TypeError('Frontend route options must be an object.');
        }
        const mode = options.mode ?? 'csr';
        if (!['ssr', 'csr', 'hybrid'].includes(mode)) {
            throw new TypeError('Frontend route mode must be ssr, csr, or hybrid.');
        }

        const guards = normalizeGuards(options.beforeEnter);
        const route = compileRoute(path, handler, mode);
        route.guards = guards;
        if (this.#routes.some((existing) => existing.signature === route.signature)) {
            throw new Error(`Route "${path}" is already registered.`);
        }
        this.#routes.push(route);
        return this;
    }

    resolve(location = this.window.location.href) {
        const url = new URL(location, this.window.location.href);
        const path = normalizePath(url.pathname);
        const matched = this.#routes
            .filter((route) => route.pattern.test(path))
            .sort((left, right) => right.specificity - left.specificity)[0];
        if (!matched) {
            return null;
        }

        const match = matched.pattern.exec(path);
        const parameters = {};
        for (const name of matched.parameters) {
            try {
                parameters[name] = decodeURIComponent(match.groups[name]);
            } catch {
                return null;
            }
        }

        const query = Object.create(null);
        for (const [name, value] of url.searchParams) {
            if (Object.prototype.hasOwnProperty.call(query, name)) {
                query[name] = Array.isArray(query[name]) ? [...query[name], value] : [query[name], value];
            } else {
                query[name] = value;
            }
        }

        return {
            path,
            parameters,
            query,
            hash: url.hash,
            url,
            handler: matched.handler,
            mode: matched.mode,
        };
    }

    navigate(destination, options = {}) {
        const url = new URL(destination, this.window.location.href);
        if (url.origin !== this.window.location.origin) {
            throw new TypeError('Client-side navigation must remain on the current origin.');
        }
        const route = this.resolve(url.href);
        const guardResult = this.#runGuards(route);
        if (guardResult !== true) {
            if (typeof guardResult === 'string') {
                return this.navigate(guardResult, { replace: options.replace === true });
            }
            return null;
        }
        if (route?.mode === 'ssr') {
            if (typeof this.window.location.assign !== 'function') {
                throw new Error('The browser does not support full-page navigation for SSR routes.');
            }
            this.window.location.assign(url.href);
            return route;
        }

        const method = options.replace === true ? 'replaceState' : 'pushState';
        this.window.history[method]({}, '', `${url.pathname}${url.search}${url.hash}`);
        return this.#publish();
    }

    beforeEach(guard) {
        if (typeof guard !== 'function') {
            throw new TypeError('Route guards must be functions.');
        }
        this.#globalGuards.push(guard);
        return () => {
            const index = this.#globalGuards.indexOf(guard);
            if (index !== -1) {
                this.#globalGuards.splice(index, 1);
            }
        };
    }

    subscribe(listener, options = {}) {
        if (typeof listener !== 'function') {
            throw new TypeError('Router subscribers must be functions.');
        }
        this.#listeners.add(listener);
        if (options.immediate === true) {
            listener(this.currentRoute ?? this.resolve());
        }
        return () => this.#listeners.delete(listener);
    }

    start() {
        if (this.#started) {
            return this;
        }
        if (!this.linkRoot?.addEventListener) {
            throw new TypeError('The router link root must support DOM events.');
        }

        this.window.addEventListener('popstate', this.#onPopState);
        this.linkRoot.addEventListener('click', this.#onClick);
        this.#started = true;
        this.#publish();

        return this;
    }

    stop() {
        if (!this.#started) {
            return;
        }
        this.window.removeEventListener('popstate', this.#onPopState);
        this.linkRoot.removeEventListener('click', this.#onClick);
        this.#started = false;
    }

    #runGuards(route) {
        if (!route) {
            return true;
        }
        const guards = [...this.#globalGuards, ...(route.guards ?? [])];
        for (const guard of guards) {
            let result;
            try {
                result = guard(route);
            } catch (error) {
                handleError(error, { source: 'frontend-router-guard' });
                return false;
            }
            if (result instanceof Promise) {
                throw new TypeError('Route guards must be synchronous.');
            }
            if (result === false || result === null) {
                return false;
            }
            if (typeof result === 'string') {
                return result;
            }
            if (result !== true && result !== undefined) {
                throw new TypeError('Route guards must return true, false, null, or a redirect path.');
            }
        }
        return true;
    }

    #publish() {
        this.currentRoute = this.resolve();
        const guardResult = this.#runGuards(this.currentRoute);
        if (guardResult !== true) {
            if (typeof guardResult === 'string') {
                this.navigate(guardResult, { replace: true });
            }
            return null;
        }
        for (const listener of [...this.#listeners]) {
            try {
                listener(this.currentRoute);
            } catch (error) {
                handleError(error, { source: 'frontend-router' });
            }
        }
        return this.currentRoute;
    }

    #handleClick(event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey
            || event.shiftKey || event.altKey) {
            return;
        }

        const target = event.target?.nodeType === 1 ? event.target : event.target?.parentElement;
        const anchor = target?.closest('a[data-earjon-link]');
        if (!anchor || (anchor.target && anchor.target !== '_self') || anchor.hasAttribute('download')) {
            return;
        }

        const url = new URL(anchor.href, this.window.location.href);
        if (url.origin !== this.window.location.origin) {
            return;
        }
        if (this.resolve(url.href)?.mode === 'ssr') {
            return;
        }

        event.preventDefault();
        try {
            this.navigate(url.href);
        } catch (error) {
            handleError(error, { source: 'frontend-router-click', href: anchor.href });
        }
    }
}

function compileRoute(path, handler, mode) {
    if (typeof path !== 'string' || path === '' || !path.startsWith('/')
        || /[\u0000-\u001f\u007f\\?#]/.test(path)) {
        throw new TypeError('Frontend route paths must be absolute paths without query or fragment data.');
    }

    const normalizedPath = normalizePath(path);
    const parameters = [];
    let pattern = '';
    let offset = 0;
    const placeholders = [...normalizedPath.matchAll(/:([A-Za-z_][A-Za-z0-9_]*)/g)];
    for (const placeholder of placeholders) {
        const index = placeholder.index;
        const name = placeholder[1];
        if (parameters.includes(name)) {
            throw new TypeError(`Route parameter "${name}" is declared more than once.`);
        }
        pattern += escapeRegExp(normalizedPath.slice(offset, index)) + `(?<${name}>[^/]+)`;
        parameters.push(name);
        offset = index + placeholder[0].length;
    }
    const remainder = normalizedPath.slice(offset);
    if (remainder.includes(':')) {
        throw new TypeError('Route parameters must use the ":name" syntax.');
    }
    pattern += escapeRegExp(remainder);

    return {
        path: normalizedPath,
        handler,
        mode,
        parameters,
        pattern: new RegExp(`^${pattern}$`),
        signature: normalizedPath.replace(/:[A-Za-z_][A-Za-z0-9_]*/g, ':'),
        specificity: normalizedPath.replace(/:[A-Za-z_][A-Za-z0-9_]*/g, '').length,
    };
}

function normalizeGuards(value) {
    if (value === undefined) {
        return [];
    }
    const guards = Array.isArray(value) ? value : [value];
    if (guards.some((guard) => typeof guard !== 'function')) {
        throw new TypeError('Route guards must be functions or arrays of functions.');
    }
    return guards;
}

function normalizePath(path) {
    const collapsed = path.replace(/\/+/g, '/');
    return collapsed.length > 1 ? collapsed.replace(/\/+$/, '') : collapsed;
}

function escapeRegExp(value) {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}
