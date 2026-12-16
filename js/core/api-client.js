import { HttpClient, HttpError } from './http-client.js';

export class ApiError extends HttpError {
    constructor(httpError) {
        const error = isRecord(httpError.data?.error) ? httpError.data.error : {};
        super(
            typeof error.message === 'string' ? error.message : httpError.message,
            httpError.response,
            httpError.data
        );
        this.name = 'ApiError';
        this.code = typeof error.code === 'string' ? error.code : 'http_error';
        this.details = isRecord(error.details) ? error.details : {};
    }
}

export class ApiClient {
    constructor(options = {}) {
        this.http = options.client ?? new HttpClient(options);
        if (typeof this.http.request !== 'function') {
            throw new TypeError('ApiClient requires an HTTP client with a request() method.');
        }
    }

    async request(url, options = {}) {
        let response;
        try {
            response = await this.http.request(url, options);
        } catch (error) {
            if (error instanceof HttpError) {
                throw new ApiError(error);
            }
            throw error;
        }

        if (response.status === 204 || response.status === 205) {
            return { ...response, data: null, meta: {} };
        }
        if (!isRecord(response.data) || !Object.prototype.hasOwnProperty.call(response.data, 'data')) {
            throw new TypeError('The API response must contain a data property.');
        }
        const meta = response.data.meta ?? {};
        if (!isRecord(meta)) {
            throw new TypeError('The API response meta property must be an object.');
        }

        return { ...response, data: response.data.data, meta };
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

function isRecord(value) {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) {
        return false;
    }
    const prototype = Object.getPrototypeOf(value);
    return prototype === Object.prototype || prototype === null;
}
