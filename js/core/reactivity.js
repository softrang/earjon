import { queueJob } from './scheduler.js';

const targetMap = new WeakMap();
const proxyToRaw = new WeakMap();
const rawToProxy = new WeakMap();
const reactiveTargets = new WeakSet();
const iterateKey = Symbol('earjon.iterate');

let activeEffect = null;
const effectStack = [];

class ReactiveEffect {
    constructor(callback, scheduler) {
        this.callback = callback;
        this.scheduler = scheduler;
        this.dependencies = [];
        this.active = true;
        this.runner = this.run.bind(this);
    }

    run() {
        if (!this.active) {
            return this.callback();
        }
        if (effectStack.includes(this)) {
            return undefined;
        }

        cleanupEffect(this);
        try {
            effectStack.push(this);
            activeEffect = this;
            return this.callback();
        } finally {
            effectStack.pop();
            activeEffect = effectStack.at(-1) ?? null;
        }
    }

    schedule() {
        if (this.scheduler) {
            this.scheduler(this.runner);
        } else {
            queueJob(this.runner);
        }
    }

    stop() {
        if (!this.active) {
            return;
        }
        cleanupEffect(this);
        this.active = false;
    }
}

export function reactive(target) {
    if (target === null || typeof target !== 'object') {
        throw new TypeError('Reactive state must be an object or array.');
    }
    if (!isObservable(target)) {
        return target;
    }
    if (proxyToRaw.has(target)) {
        return target;
    }
    const existing = rawToProxy.get(target);
    if (existing) {
        return existing;
    }

    const proxy = new Proxy(target, {
        get(raw, key, receiver) {
            track(raw, key);
            return reactiveValue(Reflect.get(raw, key, receiver));
        },
        set(raw, key, value, receiver) {
            const oldValue = raw[key];
            const oldLength = Array.isArray(raw) ? raw.length : null;
            const hadKey = Object.prototype.hasOwnProperty.call(raw, key);
            const rawValue = toRaw(value);
            const result = Reflect.set(raw, key, rawValue, receiver);

            if (result && raw === toRaw(receiver) && !Object.is(oldValue, rawValue)) {
                trigger(raw, key, hadKey ? 'set' : 'add');
                if (oldLength !== null && !hadKey && isArrayIndex(key) && Number(key) >= oldLength) {
                    trigger(raw, 'length', 'set');
                }
            }
            return result;
        },
        deleteProperty(raw, key) {
            const hadKey = Object.prototype.hasOwnProperty.call(raw, key);
            const result = Reflect.deleteProperty(raw, key);
            if (result && hadKey) {
                trigger(raw, key, 'delete');
            }
            return result;
        },
        ownKeys(raw) {
            track(raw, iterateKey);
            return Reflect.ownKeys(raw);
        },
        has(raw, key) {
            track(raw, key);
            return Reflect.has(raw, key);
        },
    });

    rawToProxy.set(target, proxy);
    proxyToRaw.set(proxy, target);
    reactiveTargets.add(proxy);
    return proxy;
}

export function isReactive(value) {
    return reactiveTargets.has(value);
}

export function toRaw(value) {
    return proxyToRaw.get(value) ?? value;
}

export function effect(callback, options = {}) {
    if (typeof callback !== 'function') {
        throw new TypeError('Reactive effects must be functions.');
    }

    const reactiveEffect = new ReactiveEffect(callback, options.scheduler);
    const runner = reactiveEffect.runner;
    runner.effect = reactiveEffect;
    if (!options.lazy) {
        try {
            runner();
        } catch (error) {
            reactiveEffect.stop();
            throw error;
        }
    }

    return runner;
}

export function stop(runner) {
    if (typeof runner !== 'function' || !(runner.effect instanceof ReactiveEffect)) {
        throw new TypeError('stop() requires a runner returned by effect().');
    }
    runner.effect.stop();
}

export function computed(getter) {
    if (typeof getter !== 'function') {
        throw new TypeError('Computed values require a getter function.');
    }

    const computedTarget = {};
    let dirty = true;
    let value;
    const runner = effect(getter, {
        lazy: true,
        scheduler() {
            if (!dirty) {
                dirty = true;
                trigger(computedTarget, 'value', 'set');
            }
        },
    });

    return {
        get value() {
            track(computedTarget, 'value');
            if (dirty) {
                value = runner();
                dirty = false;
            }
            return value;
        },
    };
}

export function watch(source, callback, options = {}) {
    if (typeof callback !== 'function') {
        throw new TypeError('Watch callbacks must be functions.');
    }

    const isGetter = typeof source === 'function';
    const deep = options.deep ?? !isGetter;
    const getter = isGetter
        ? source
        : () => deepTraverse(source, new WeakSet());
    let oldValue;

    const runner = effect(getter, {
        lazy: true,
        scheduler: () => queueJob(job),
    });
    const job = () => {
        const newValue = runner();
        if (deep || !Object.is(newValue, oldValue)) {
            callback(newValue, oldValue);
            oldValue = newValue;
        }
    };

    if (options.immediate) {
        job();
    } else {
        oldValue = runner();
    }

    return () => stop(runner);
}

function reactiveValue(value) {
    return isObservable(value) ? reactive(value) : value;
}

function isArrayIndex(key) {
    if (typeof key !== 'string') {
        return false;
    }

    const index = Number(key);
    return Number.isInteger(index)
        && index >= 0
        && index < 0xffffffff
        && String(index) === key;
}

function isObservable(value) {
    if (Array.isArray(value)) {
        return true;
    }
    if (value === null || typeof value !== 'object') {
        return false;
    }

    const prototype = Object.getPrototypeOf(value);
    return prototype === Object.prototype || prototype === null;
}

function track(target, key) {
    if (activeEffect === null) {
        return;
    }

    let dependencies = targetMap.get(target);
    if (!dependencies) {
        dependencies = new Map();
        targetMap.set(target, dependencies);
    }

    let effects = dependencies.get(key);
    if (!effects) {
        effects = new Set();
        dependencies.set(key, effects);
    }
    if (!effects.has(activeEffect)) {
        effects.add(activeEffect);
        activeEffect.dependencies.push(effects);
    }
}

function trigger(target, key, operation) {
    const dependencies = targetMap.get(target);
    if (!dependencies) {
        return;
    }

    const effects = new Set(dependencies.get(key) ?? []);
    if (operation === 'add' || operation === 'delete') {
        for (const effect of dependencies.get(iterateKey) ?? []) {
            effects.add(effect);
        }
        if (Array.isArray(target) && operation === 'add' && isArrayIndex(key)) {
            for (const effect of dependencies.get('length') ?? []) {
                effects.add(effect);
            }
        }
    }
    if (Array.isArray(target) && key === 'length') {
        for (const [dependencyKey, dependencyEffects] of dependencies) {
            if (isArrayIndex(dependencyKey) && Number(dependencyKey) >= target.length) {
                for (const effect of dependencyEffects) {
                    effects.add(effect);
                }
            }
        }
    }

    for (const reactiveEffect of effects) {
        if (reactiveEffect !== activeEffect) {
            reactiveEffect.schedule();
        }
    }
}

function cleanupEffect(reactiveEffect) {
    for (const dependency of reactiveEffect.dependencies) {
        dependency.delete(reactiveEffect);
    }
    reactiveEffect.dependencies.length = 0;
}

function deepTraverse(value, seen) {
    if (value === null || typeof value !== 'object' || seen.has(value)) {
        return value;
    }

    seen.add(value);
    for (const key of Reflect.ownKeys(value)) {
        deepTraverse(value[key], seen);
    }
    return value;
}
