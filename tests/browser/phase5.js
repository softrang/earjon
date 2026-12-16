import {
    ComponentRegistry,
    computed,
    createApp,
    createComponent,
    createStore,
    defineComponent,
    DOMRenderer,
    EventEmitter,
    FormController,
    FrontendRouter,
    h,
    html,
    HttpClient,
    nextTick,
    reactive,
    setErrorHandler,
    validate,
    watch,
} from '../../js/core/index.js';

const results = document.querySelector('#test-results');
const root = document.querySelector('#test-root');
const completed = [];

function assert(condition, message) {
    if (!condition) {
        throw new Error(message);
    }
}

function equal(actual, expected, message) {
    assert(actual === expected, `${message}: expected ${String(expected)}, received ${String(actual)}`);
}

function throws(callback, pattern, message) {
    try {
        callback();
    } catch (error) {
        assert(pattern.test(error.message), `${message}: ${error.message}`);
        return;
    }
    throw new Error(`${message}: expected an exception`);
}

async function run() {
    const renderer = new DOMRenderer();
    renderer.render(html`<p>${'<img src=x onerror=alert(1)>'}</p>`, root);
    equal(root.querySelector('p').textContent, '<img src=x onerror=alert(1)>', 'Template values render as text');
    equal(root.querySelector('img'), null, 'Template values do not become markup');
    throws(
        () => renderer.render(html`<a href="${'javascript:alert(1)'}">unsafe</a>`, root),
        /Unsafe URL/,
        'Unsafe template URLs are rejected'
    );
    throws(
        () => renderer.render(html`<img onerror="alert(1)">`, root),
        /Inline event handlers/,
        'Inline template handlers are rejected'
    );
    throws(
        () => renderer.render(html`<style>${'body { background: url(https://attacker.test) }'}</style>`, root),
        /<style> element is not allowed/,
        'Dynamic CSS injection through style elements is rejected'
    );
    throws(
        () => renderer.render(h('style', {}, 'body { color: red }'), root),
        /<style> element is not allowed/,
        'Style elements are rejected by the virtual DOM renderer'
    );
    completed.push('safe templates and DOM rendering');

    let clicks = 0;
    renderer.render(h('button', { onClick: () => clicks++ }, 'Click'), root);
    root.querySelector('button').dispatchEvent(new MouseEvent('click', { bubbles: true }));
    equal(clicks, 1, 'Delegated event handlers run');
    completed.push('delegated events');

    const lifecycle = [];
    const counter = defineComponent({
        setup(_props, { onCleanup }) {
            onCleanup(() => lifecycle.push('cleanup'));
            return { count: 0 };
        },
        render({ state }) {
            return h('button', { onClick: () => state.count++ }, `Count ${state.count}`);
        },
        mounted() {
            lifecycle.push('mounted');
        },
        updated() {
            lifecycle.push('updated');
        },
        unmounted() {
            lifecycle.push('unmounted');
        },
    });
    const instance = createComponent(counter, { renderer }).mount(root);
    await nextTick();
    equal(root.querySelector('button').textContent, 'Count 0', 'Component initially renders');
    root.querySelector('button').click();
    await nextTick();
    equal(root.querySelector('button').textContent, 'Count 1', 'Reactive component updates');
    instance.unmount();
    equal(lifecycle.join(','), 'mounted,updated,cleanup,unmounted', 'Component lifecycle ordering');
    completed.push('component lifecycle and reactivity');

    const registry = new ComponentRegistry();
    registry.register('counter', counter);
    equal(registry.create('counter').definition, counter, 'Component registry resolves definitions');
    const app = createApp(counter);
    let pluginCalls = 0;
    const plugin = (application, options) => {
        pluginCalls++;
        application.provide('plugin-option', options.value);
        application.component('counter', counter);
    };
    app.use(plugin, { value: 'ready' }).use(plugin, { value: 'ignored' });
    equal(pluginCalls, 1, 'Plugins install once');
    equal(app.inject('plugin-option'), 'ready', 'Plugins can provide app services');
    completed.push('component registry and plugins');

    const store = createStore({ user: { name: 'Ada' } });
    const observed = [];
    const unsubscribe = store.subscribe((state) => observed.push(state.user.name));
    store.state.user.name = 'Grace';
    await nextTick();
    unsubscribe();
    equal(observed.join(','), 'Ada,Grace', 'Store subscriptions observe nested changes');
    completed.push('global store');

    const profile = reactive({ name: 'Ada' });
    const label = computed(() => `User: ${profile.name}`);
    const changes = [];
    const stopWatching = watch(() => label.value, (value, oldValue) => changes.push([oldValue, value]));
    profile.name = 'Grace';
    await nextTick();
    equal(label.value, 'User: Grace', 'Computed values recalculate after state changes');
    equal(changes.length, 1, 'Watchers report changed computed values');
    equal(changes[0].join(' -> '), 'User: Ada -> User: Grace', 'Watchers receive old and new values');
    stopWatching();
    completed.push('computed values and watchers');

    const errors = [];
    setErrorHandler((error) => errors.push(error.message));
    const emitter = new EventEmitter();
    emitter.once('save', () => {
        throw new Error('handled listener');
    });
    emitter.emit('save');
    emitter.emit('save');
    equal(errors.join(','), 'handled listener', 'Event errors reach the configured handler');
    setErrorHandler(null);
    completed.push('component event communication and errors');

    const router = new FrontendRouter({ window, linkRoot: document.body });
    router.add('/users/:id', () => {}, { mode: 'hybrid' });
    router.start();
    const route = router.navigate('/users/42?tag=a&tag=b');
    equal(route.parameters.id, '42', 'Frontend route parameters resolve');
    equal(route.query.tag.length, 2, 'Repeated query values are preserved');
    equal(route.mode, 'hybrid', 'Frontend routes expose their configured rendering mode');
    throws(
        () => router.navigate('https://outside.example/'),
        /current origin/,
        'The router rejects cross-origin SPA navigation'
    );
    const link = document.createElement('a');
    link.href = '/users/99';
    link.dataset.earjonLink = '';
    document.body.append(link);
    link.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }));
    equal(router.currentRoute.parameters.id, '99', 'SPA links navigate without a page reload');
    router.stop();
    link.remove();
    completed.push('frontend router');

    equal(validate({ email: 'bad' }, { email: { required: true, email: true } }).email.length, 1,
        'Client validation returns field errors');
    const form = document.createElement('form');
    form.innerHTML = '<input name="name" value="Ada">';
    document.body.append(form);
    let submitted = null;
    const controller = new FormController(form, {
        rules: { name: { required: true } },
        onSubmit: (values) => {
            submitted = values.name;
        },
    });
    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    await Promise.resolve();
    equal(submitted, 'Ada', 'Form engine serializes and submits valid values');
    controller.destroy();
    form.remove();
    completed.push('form engine and validation');

    const client = new HttpClient({
        fetch: async (_url, options) => new Response(options.body, {
            status: 200,
            headers: { 'content-type': 'application/json' },
        }),
    });
    const response = await client.post('/echo', { value: 'safe' });
    equal(response.data.value, 'safe', 'HTTP client encodes JSON and parses JSON responses');
    const failingClient = new HttpClient({
        fetch: async () => new Response('{"error":"invalid"}', {
            status: 422,
            headers: { 'content-type': 'application/json' },
        }),
    });
    let httpError = null;
    try {
        await failingClient.get('/items');
    } catch (error) {
        httpError = error;
    }
    assert(httpError?.name === 'HttpError' && httpError.status === 422
        && httpError.data.error === 'invalid', 'HTTP failures preserve status and response data');
    completed.push('HTTP client');

    results.dataset.status = 'passed';
    results.textContent = `Passed ${completed.length} browser checks:\n${completed.join('\n')}`;
}

run().catch((error) => {
    results.dataset.status = 'failed';
    results.textContent = `${error.name}: ${error.message}\n${error.stack}`;
    console.error(error);
});
