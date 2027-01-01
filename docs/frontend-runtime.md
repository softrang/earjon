# Frontend runtime

EARJON's frontend engine uses native JavaScript ES modules. It is independent of application-server PHP classes and can be bundled by esbuild or imported as source modules.

## Components

```js
import { defineComponent, h } from './js/core/index.js';

export default defineComponent({
    setup(props, { onCleanup }) {
        onCleanup(() => console.log('unmounted'));
        return { count: 0 };
    },
    render({ props, state, emit }) {
        return h('button', {
            onClick: () => state.count++,
        }, props.label ?? `Count: ${state.count}`);
    },
});
```

Components support props, reactive setup state, event emission/listeners, cleanup callbacks, and mounted/updated/unmounted hooks.

## Lazy components

```js
import { lazyComponent } from './js/core/index.js';

const loadAdmin = lazyComponent(() => import('./admin.js'));
```

Concurrent loads share the same promise and failed loads can be retried.

## Router guards

```js
router.beforeEach((route) => authenticated ? true : '/login');

router.add('/admin', handler, {
    mode: 'csr',
    beforeEnter: [
        (route) => userHasAccess(route),
    ],
});
```

Guards must be synchronous and return `true`, `false`, `null`, or a redirect path. Asynchronous guard promises are rejected deliberately to avoid navigation state races.

## Hydration

CSR pages mount with serialized state. Hybrid pages hydrate matching server markup and preserve matching DOM nodes and refs. SSR-only pages are not mounted by the client runtime.

The hydration manifest must match the application root component and rendering mode.

## Package metadata

The source module entry exports ES modules. The package manifest also declares `earjon.d.ts` type information and a browser-targeted `dist/earjon.js` bundle.
