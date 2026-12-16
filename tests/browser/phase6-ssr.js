const enginePath = new URLSearchParams(location.search).get('engine') === 'dist'
    ? '../../dist/earjon.js'
    : '../../js/core/index.js';
const { defineComponent, h, hydrateApp, nextTick } = await import(enginePath);

async function run() {
    const root = document.querySelector('#app');
    const serverNode = root.firstElementChild;
    const counter = defineComponent({
        setup() {
            return { count: 0 };
        },
        render({ state }) {
            return h('button', {
                class: 'server-counter',
                onClick: () => state.count++,
            }, `Count: ${state.count}`);
        },
    });

    const app = hydrateApp(counter, root, { componentName: 'Counter' });
    if (!app.hydrationMatched || root.firstElementChild !== serverNode) {
        throw new Error('PHP-generated SSR markup did not hydrate without replacing its DOM node.');
    }
    serverNode.click();
    await nextTick();
    if (root.textContent !== 'Count: 13') {
        throw new Error(`Hydrated PHP SSR component did not update: ${root.textContent}`);
    }

    const result = document.createElement('pre');
    result.dataset.status = 'passed';
    result.textContent = 'PHP SSR output was hydrated in place and remained reactive.';
    document.body.append(result);
}

run().catch((error) => {
    const result = document.createElement('pre');
    result.dataset.status = 'failed';
    result.textContent = `${error.name}: ${error.message}`;
    document.body.append(result);
    console.error(error);
});
