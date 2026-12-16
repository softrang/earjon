import { ApiClient, ApiError, HttpClient } from '../../js/core/index.js';

const results = document.querySelector('#test-results');
const completed = [];

function assert(condition, message) {
    if (!condition) {
        throw new Error(message);
    }
}

async function run() {
    const calls = [];
    const api = new ApiClient({
        baseURL: 'https://api.example.test/v1/',
        fetch: async (url, options) => {
            calls.push({ url, options });
            if (url.endsWith('/missing')) {
                return new Response(JSON.stringify({
                    error: {
                        code: 'not_found',
                        message: 'No matching record.',
                        details: { id: 'missing' },
                    },
                }), {
                    status: 404,
                    headers: { 'content-type': 'application/json' },
                });
            }
            if (options.method === 'DELETE') {
                return new Response(null, { status: 204 });
            }
            return new Response(JSON.stringify({
                data: { id: 8 },
                meta: { request_id: 'req-8' },
            }), {
                status: 200,
                headers: { 'content-type': 'application/json' },
            });
        },
    });

    const created = await api.post('/users', { name: 'Ada' });
    assert(created.data.id === 8 && created.meta.request_id === 'req-8',
        'REST response data and metadata are unwrapped');
    assert(calls[0].options.body === '{"name":"Ada"}', 'REST request payloads are serialized as JSON');
    assert((await api.delete('/users/8')).data === null, '204 responses resolve without a payload');
    let apiError = null;
    try {
        await api.get('/missing');
    } catch (error) {
        apiError = error;
    }
    assert(apiError instanceof ApiError && apiError.status === 404
        && apiError.code === 'not_found' && apiError.details.id === 'missing',
    'API error envelopes become typed client errors');
    completed.push('REST envelope, methods, and typed errors');

    const raw = new HttpClient({
        fetch: async () => new Response('{"ok":true}', {
            status: 200,
            headers: { 'content-type': 'application/json' },
        }),
    });
    assert((await raw.get('/status')).data.ok, 'The low-level HTTP client remains available');
    completed.push('HTTP client compatibility');

    results.dataset.status = 'passed';
    results.textContent = `Passed ${completed.length} browser checks:\n${completed.join('\n')}`;
}

run().catch((error) => {
    results.dataset.status = 'failed';
    results.textContent = `${error.name}: ${error.message}\n${error.stack}`;
    console.error(error);
});
