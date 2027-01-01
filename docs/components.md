# Components

Create components with `defineComponent()`:

```js
import { defineComponent, h } from './js/core/index.js';

export default defineComponent({
    setup(props) {
        return { count: 0 };
    },
    render({ props, state, emit, on }) {
        return h('button', {
            key: props.id,
            onClick: () => {
                state.count++;
                emit('changed', state.count);
            },
        }, `${props.label}: ${state.count}`);
    },
});
```

## Props

Props are frozen at the component instance. Mount state or props changes require remounting or application-level state updates.

## Events

Use `emit()` and `on()` for component-instance events. `on()` returns an unsubscribe function.

## Lifecycle

- `mounted`: runs after the first render.
- `updated`: runs after reactive updates.
- `unmounted`: runs during cleanup.
- `onCleanup`: registers setup-time cleanup callbacks.

Lifecycle hook failures use the EARJON error handler.

## Keyed lists

Virtual nodes support `key` values for direct keyed child reconciliation. Keyed children use `data-earjon-key` internally and retain matching top-level DOM nodes.
