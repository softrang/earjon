export type EarjonProps = Record<string, unknown>;
export type EarjonState = Record<string, unknown>;

export interface ComponentContext {
    emit(name: string, ...args: unknown[]): unknown;
    on(name: string, listener: (...args: unknown[]) => unknown): () => void;
    onCleanup(callback: () => void): void;
}

export interface ComponentRenderContext {
    props: EarjonProps;
    state: EarjonState;
    emit(name: string, ...args: unknown[]): unknown;
    on(name: string, listener: (...args: unknown[]) => unknown): () => void;
}

export interface ComponentDefinition {
    setup?(props: EarjonProps, context: ComponentContext): EarjonState | void;
    render(context: ComponentRenderContext): unknown;
    mounted?(context: ComponentRenderContext & { element: Element }): void;
    updated?(context: ComponentRenderContext & { element: Element }): void;
    unmounted?(context: ComponentRenderContext & { element: Element }): void;
}

export function defineComponent(options: ComponentDefinition): ComponentDefinition;
export function isComponentDefinition(value: unknown): value is ComponentDefinition;
export function lazyComponent(loader: () => Promise<unknown>): () => Promise<ComponentDefinition>;
export function h(tag: string, props?: Record<string, unknown>, ...children: unknown[]): unknown;
export function isVNode(value: unknown): boolean;

export function reactive<T extends Record<string, unknown>>(target: T): T;
export function isReactive(value: unknown): boolean;
export function toRaw<T>(value: T): T;
export function effect(callback: () => unknown, options?: { lazy?: boolean; scheduler?: (runner: () => unknown) => unknown }): (() => unknown);
export function stop(runner: () => unknown): void;
export function computed<T>(getter: () => T): { readonly value: T };
export function watch(source: (() => unknown) | Record<string, unknown>, callback: (value: unknown, oldValue: unknown) => void, options?: { deep?: boolean; immediate?: boolean }): () => void;

export class FrontendRouter {
    constructor(options?: { window?: Window; linkRoot?: Element });
    add(path: string, handler: Function | object, options?: { mode?: 'ssr' | 'csr' | 'hybrid'; beforeEnter?: Function | Function[] }): this;
    beforeEach(guard: (route: unknown) => true | false | null | string): () => void;
    resolve(location?: string): unknown;
    navigate(destination: string, options?: { replace?: boolean }): unknown;
    subscribe(listener: (route: unknown) => void, options?: { immediate?: boolean }): () => void;
    start(): this;
    stop(): void;
}

export function hydrateApp(component: ComponentDefinition, target: Element | string, options?: Record<string, unknown>): unknown;
export function readHydrationState(target: Element | string): {
    mode: 'ssr' | 'csr' | 'hybrid';
    component: string | null;
    props: EarjonProps;
    state: EarjonState;
};
