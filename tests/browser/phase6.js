const enginePath = new URLSearchParams(location.search).get('engine') === 'dist'
    ? '../../dist/earjon.js'
    : '../../js/core/index.js';
const {
    createApp,
    defineComponent,
    FrontendRouter,
    h,
    hydrateApp,
    lazyComponent,
    readHydrationState,
    nextTick,
} = await import(enginePath);

const results = document.querySelector('#test-results');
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
    const refNodes = [];
    const counter = defineComponent({
        setup() {
            return { count: 0 };
        },
        render({ state }) {
            return h('button', {
                class: 'counter',
                onClick: () => state.count++,
                ref: (node) => refNodes.push(node),
            }, `Count: ${state.count}`);
        },
    });

    const root = document.querySelector('#hydrate-root');
    const serverButton = root.firstElementChild;
    const app = hydrateApp(counter, root, { componentName: 'Counter' });
    equal(readHydrationState(root).state.count, 3, 'Serialized server state is restored');
    equal(app.hydrationMatched, true, 'Matching server markup is hydrated');
    equal(root.firstElementChild, serverButton, 'Hydration preserves the server DOM nodes');
    equal(refNodes[0], serverButton, 'Hydrated refs point to preserved DOM elements');
    serverButton.click();
    await nextTick();
    equal(root.textContent, 'Count: 4', 'Hydrated event handlers update reactive state');
    completed.push('state restoration and DOM-preserving hydration');

    const mismatchRoot = document.querySelector('#mismatch-root');
    const mismatchApp = createApp(counter).hydrate(mismatchRoot, { state: { count: 5 } });
    equal(mismatchApp.hydrationMatched, false, 'DOM mismatches are detected');
    equal(mismatchRoot.textContent, 'Count: 5', 'A mismatch falls back to client rendering');
    completed.push('mismatch detection and fallback rendering');

    const csrRoot = document.querySelector('#csr-root');
    const csrApp = hydrateApp(counter, csrRoot, { componentName: 'Counter' });
    equal(csrApp.hydrationMatched, null, 'CSR does not claim to hydrate server DOM');
    equal(csrRoot.textContent, 'Count: 8', 'CSR mounts with serialized initial state');
    throws(
        () => hydrateApp(counter, '#ssr-root'),
        /SSR-only pages/,
        'SSR-only routes do not start a client application'
    );
    completed.push('per-page CSR and SSR modes');

    let assignedUrl = null;
    const location = new URL('https://earjon.example.test/');
    location.assign = (url) => {
        assignedUrl = url;
    };
    const router = new FrontendRouter({ window: { location, history: {} } });
    router.add('/legacy', () => {}, { mode: 'ssr' });
    equal(router.navigate('/legacy').mode, 'ssr', 'SSR routes are identified during navigation');
    equal(assignedUrl, 'https://earjon.example.test/legacy', 'SSR routes use full-page navigation');
    completed.push('route rendering modes');

    let loads = 0;
    const lazyCounter = lazyComponent(async () => {
        loads++;
        return { default: counter };
    });
    equal(loads, 0, 'Lazy component modules are not requested before use');
    const [loadedCounter, loadedAgain] = await Promise.all([lazyCounter(), lazyCounter()]);
    equal(loadedCounter, counter, 'Lazy component loader resolves the component definition');
    equal(loadedAgain, counter, 'Concurrent imports share the cached promise');
    equal(loads, 1, 'Concurrent lazy imports execute once');
    completed.push('lazy component loading');

    results.dataset.status = 'passed';
    results.textContent = `Passed ${completed.length} browser checks:\n${completed.join('\n')}`;
}

run().catch((error) => {
    results.dataset.status = 'failed';
    results.textContent = `${error.name}: ${error.message}\n${error.stack}`;
    console.error(error);
});
