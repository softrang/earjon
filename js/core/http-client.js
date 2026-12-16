export class HttpError extends Error {
    constructor(message, response, data) {
        super(message);
        this.name = 'HttpError';
        this.status = response.status;
        this.data = data;
        this.response = response;
    }
}

export class HttpClient {
    constructor(options = {}) {
        this.baseURL = options.baseURL ?? '';
        this.defaultHeaders = new Headers(options.headers ?? {});
        this.fetchImplementation = options.fetch ?? globalThis.fetch;
        if (typeof this.fetchImplementation !== 'function') {
            throw new TypeError('HttpClient requires a fetch implementation.');
        }
    }

    async request(input, options = {}) {
        const { params, headers: requestHeaders, body: originalBody, ...fetchOptions } = options;
        const url = createRequestUrl(input, this.baseURL, params);
        const headers = new Headers(this.defaultHeaders);
        new Headers(requestHeaders ?? {}).forEach((value, name) => headers.set(name, value));

        let body = originalBody;
        if (isJsonBody(body)) {
            body = JSON.stringify(body);
            if (!headers.has('content-type')) {
                headers.set('content-type', 'application/json; charset=UTF-8');
            }
        }
        if (!headers.has('accept')) {
            headers.set('accept', 'application/json, text/plain;q=0.9, */*;q=0.8');
        }

        const response = await this.fetchImplementation(url, {
            ...fetchOptions,
            headers,
            body,
        });
        const data = await parseResponse(response);
        if (!response.ok) {
            throw new HttpError(
                `HTTP ${response.status}${response.statusText ? ` ${response.statusText}` : ''}`,
                response,
                data
            );
        }

        return {
            data,
            status: response.status,
            headers: response.headers,
            response,
        };
    }

    get(url, options = {}) {
        return this.request(url, { ...options, method: 'GET' });
    }

    post(url, body, options = {}) {
        return this.request(url, { ...options, method: 'POST', body });
    }

    put(url, body, options = {}) {
        return this.request(url, { ...options, method: 'PUT', body });
    }

    patch(url, body, options = {}) {
        return this.request(url, { ...options, method: 'PATCH', body });
    }

    delete(url, options = {}) {
        return this.request(url, { ...options, method: 'DELETE' });
    }
}

function createRequestUrl(input, baseURL, params) {
    if (typeof input !== 'string' || input === '') {
        throw new TypeError('Request URLs must be non-empty strings.');
    }

    const absoluteInput = /^[A-Za-z][A-Za-z\d+.-]*:/.test(input);
    const browserBase = globalThis.location?.href;
    const fallbackBase = baseURL || browserBase || 'http://localhost/';
    const url = new URL(input, fallbackBase);

    if (baseURL && url.origin !== new URL(baseURL, fallbackBase).origin) {
        throw new TypeError('Requests must remain on the configured base URL origin.');
    }
    if (params !== undefined) {
        if (params === null || typeof params !== 'object') {
            throw new TypeError('Request parameters must be an object.');
        }
        for (const [name, value] of Object.entries(params)) {
            url.searchParams.delete(name);
            for (const item of Array.isArray(value) ? value : [value]) {
                if (item !== null && item !== undefined) {
                    url.searchParams.append(name, String(item));
                }
            }
        }
    }

    if (baseURL || browserBase || absoluteInput) {
        return url.href;
    }
    return `${url.pathname}${url.search}${url.hash}`;
}

function isJsonBody(body) {
    if (body === null || body === undefined || typeof body !== 'object') {
        return false;
    }
    return ![
        'FormData',
        'Blob',
        'File',
        'URLSearchParams',
        'ArrayBuffer',
        'ReadableStream',
    ].some((constructorName) => {
        const Constructor = globalThis[constructorName];
        return typeof Constructor === 'function' && body instanceof Constructor;
    }) && !ArrayBuffer.isView(body);
}

async function parseResponse(response) {
    if (response.status === 204 || response.status === 205) {
        return null;
    }

    const body = await response.text();
    if (body === '') {
        return null;
    }

    const contentType = response.headers.get('content-type') ?? '';
    if (/\bjson\b/i.test(contentType) || /\+json\b/i.test(contentType)) {
        try {
            return JSON.parse(body);
        } catch (error) {
            throw new TypeError('The server returned invalid JSON.', { cause: error });
        }
    }

    return body;
}
