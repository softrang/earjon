const handlers = new Set();

export function setErrorHandler(handler) {
    if (handler !== null && typeof handler !== 'function') {
        throw new TypeError('The error handler must be a function or null.');
    }

    handlers.clear();
    if (handler !== null) {
        handlers.add(handler);
    }
}

export function addErrorHandler(handler) {
    if (typeof handler !== 'function') {
        throw new TypeError('The error handler must be a function.');
    }

    handlers.add(handler);
    return () => handlers.delete(handler);
}

export function handleError(error, context = {}) {
    const normalized = error instanceof Error ? error : new Error(String(error));
    if (handlers.size === 0) {
        console.error('[EARJON]', normalized, context);
        return;
    }

    for (const handler of [...handlers]) {
        try {
            handler(normalized, context);
        } catch (handlerError) {
            console.error('[EARJON] Error handler failed', handlerError, { cause: normalized, context });
        }
    }
}
