import assert from 'node:assert/strict';
import test from 'node:test';
import {
    ApiClient,
    ApiError,
    computed,
    createStore,
    defineComponent,
    effect,
    EventEmitter,
    FrontendRouter,
    HttpClient,
    HttpError,
    lazyComponent,
    nextTick,
    reactive,
    setErrorHandler,
    stop,
    validate,
    watch,
} from '../../js/core/index.js';

test('reactive effects track nested state and batch scheduled updates', async () => {
    const state = reactive({ count: 0, nested: { value: 'a' } });
    const observed = [];
    const runner = effect(() => observed.push([state.count, state.nested.value]));

    state.count = 1;
    state.nested.value = 'b';
    await nextTick();

    assert.deepEqual(observed, [[0, 'a'], [1, 'b']]);
    stop(runner);
    state.count = 2;
    await nextTick();
    assert.equal(observed.length, 2);
});

test('computed values and watchers invalidate only when dependencies change', async () => {
    const state = reactive({ first: 'Ada', last: 'Lovelace' });
    const fullName = computed(() => `${state.first} ${state.last}`);
    const changes = [];
    const unwatch = watch(() => fullName.value, (value, oldValue) => changes.push([oldValue, value]));

    assert.equal(fullName.value, 'Ada Lovelace');
    state.first = 'Grace';
    state.last = 'Hopper';
    await nextTick();

    assert.equal(fullName.value, 'Grace Hopper');
    assert.deepEqual(changes, [['Ada Lovelace', 'Grace Hopper']]);
    unwatch();
});

test('reactive arrays notify length-dependent effects', async () => {
    const items = reactive([]);
    let length = -1;
    effect(() => {
        length = items.length;
    });

    items.push('first');
    await nextTick();
    assert.equal(length, 1);

    items['4294967295'] = 'ordinary-property';
    await nextTick();
    assert.equal(length, 1);
});

test('reactivity preserves user properties that resemble internal metadata', () => {
    const raw = { __earjon_raw__: 'application value' };
    const state = reactive(raw);

    assert.equal(state.__earjon_raw__, 'application value');
});

test('store subscriptions observe nested changes and stop cleanly', async () => {
    const store = createStore({ user: { name: 'Ada' } });
    const names = [];
    const unsubscribe = store.subscribe((state) => names.push(state.user.name));

    store.state.user.name = 'Grace';
    await nextTick();
    unsubscribe();
    store.state.user.name = 'Katherine';
    await nextTick();

    assert.deepEqual(names, ['Ada', 'Grace']);
});

test('event emitter supports one-time listeners and reports listener failures', () => {
    const emitter = new EventEmitter();
    const errors = [];
    const calls = [];
    setErrorHandler((error, context) => errors.push([error.message, context.event]));
    emitter.once('save', () => {
        throw new Error('listener failure');
    });
    emitter.on('save', (value) => calls.push(value));

    assert.equal(emitter.emit('save', 1), 2);
    assert.equal(emitter.emit('save', 2), 1);
    assert.deepEqual(calls, [1, 2]);
    assert.deepEqual(errors, [['listener failure', 'save']]);
    setErrorHandler(null);
});

test('lazy component loaders defer imports and share concurrent loading', async () => {
    let loads = 0;
    const component = defineComponent({ render: () => null });
    const loader = lazyComponent(async () => {
        loads++;
        return { default: component };
    });

    assert.equal(loads, 0);
    assert.deepEqual(await Promise.all([loader(), loader()]), [component, component]);
    assert.equal(loads, 1);
});

test('client validation returns field-scoped messages', () => {
    const errors = validate(
        { email: 'not-an-email', password: 'short' },
        {
            email: { required: true, email: true },
            password: { minLength: 8, pattern: /[0-9]/ },
            repeated: { required: true },
        }
    );

    assert.equal(errors.email.length, 1);
    assert.equal(errors.password.length, 2);
    assert.equal(errors.repeated.length, 1);
});

test('HTTP client serializes JSON, merges query parameters, and rejects HTTP failures', async () => {
    const requests = [];
    const client = new HttpClient({
        baseURL: 'https://api.example.test/v1/',
        fetch: async (url, options) => {
            requests.push({ url, options });
            return new Response(JSON.stringify({ ok: true }), {
                status: 200,
                headers: { 'content-type': 'application/json' },
            });
        },
    });

    const response = await client.post('items', { name: 'Ada' }, { params: { tag: ['a', 'b'] } });
    assert.deepEqual(response.data, { ok: true });
    assert.equal(requests[0].url, 'https://api.example.test/v1/items?tag=a&tag=b');
    assert.equal(requests[0].options.headers.get('content-type'), 'application/json; charset=UTF-8');
    assert.equal(requests[0].options.body, '{"name":"Ada"}');

    const failingClient = new HttpClient({
        fetch: async () => new Response('{"error":"invalid"}', {
            status: 422,
            headers: { 'content-type': 'application/json' },
        }),
    });
    await assert.rejects(failingClient.get('/items'), (error) => {
        assert.ok(error instanceof HttpError);
        assert.equal(error.status, 422);
        assert.deepEqual(error.data, { error: 'invalid' });
        return true;
    });
});

test('API client unwraps REST envelopes, preserves metadata, and maps API errors', async () => {
    const api = new ApiClient({
        fetch: async (url, options) => {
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

    const result = await api.get('/users/8');
    assert.deepEqual(result.data, { id: 8 });
    assert.deepEqual(result.meta, { request_id: 'req-8' });
    assert.equal((await api.delete('/users/8')).data, null);
    await assert.rejects(api.get('/missing'), (error) => {
        assert.ok(error instanceof ApiError);
        assert.equal(error.status, 404);
        assert.equal(error.code, 'not_found');
        assert.deepEqual(error.details, { id: 'missing' });
        return true;
    });
});

test('frontend router resolves named parameters and repeated query values', () => {
    let assignedUrl = null;
    const window = {
        location: new URL('https://earjon.example.test/'),
        history: {
            pushState(_state, _title, path) {
                window.location = new URL(path, window.location);
            },
            replaceState(_state, _title, path) {
                window.location = new URL(path, window.location);
            },
        },
    };
    window.location.assign = (url) => {
        assignedUrl = url;
    };
    const router = new FrontendRouter({ window });
    router.add('/users/:id', () => {}, { mode: 'hybrid' });
    router.add('/server', () => {}, { mode: 'ssr' });

    const route = router.resolve('/users/42?tag=a&tag=b');
    assert.equal(route.parameters.id, '42');
    assert.deepEqual(route.query.tag, ['a', 'b']);
    assert.equal(route.mode, 'hybrid');
    assert.throws(() => router.navigate('https://outside.example/'), /current origin/);
    router.navigate('/server');
    assert.equal(assignedUrl, 'https://earjon.example.test/server');
});

test('frontend router supports route guards and global guards', () => {
    const window = {
        location: new URL('https://earjon.example.test/private'),
        history: {
            pushState(_state, _title, path) {
                window.location = new URL(path, window.location);
            },
            replaceState(_state, _title, path) {
                window.location = new URL(path, window.location);
            },
        },
    };
    const router = new FrontendRouter({ window });
    let authenticated = false;
    router.beforeEach((route) => route.path === '/private' && !authenticated ? '/login' : true);
    router.add('/private', () => {}, { mode: 'csr' });
    router.add('/login', () => {}, { mode: 'csr' });

    assert.equal(router.navigate('/private')?.path, '/login');
    assert.equal(window.location.pathname, '/login');

    authenticated = true;
    assert.equal(router.navigate('/private')?.path, '/private');
    assert.equal(window.location.pathname, '/private');
});
