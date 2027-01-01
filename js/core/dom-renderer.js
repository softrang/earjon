import { EventDelegator } from './event-delegator.js';
import { handleError } from './errors.js';
import { TemplateResult } from './template.js';
import { isVNode } from './vnode.js';

const forbiddenTags = new Set(['script', 'style', 'template', 'iframe', 'object', 'embed', 'base', 'meta', 'link']);
const booleanAttributes = new Set([
    'allowfullscreen', 'async', 'autofocus', 'autoplay', 'checked', 'controls', 'disabled',
    'hidden', 'loop', 'multiple', 'muted', 'open', 'readonly', 'required', 'selected',
]);
const urlAttributes = new Set(['href', 'src', 'action', 'formaction', 'poster', 'xlink:href']);
const svgNamespace = 'http://www.w3.org/2000/svg';

export class DOMRenderer {
    #delegators = new WeakMap();

    render(value, container) {
        if (!container || typeof container.replaceChildren !== 'function' || !container.ownerDocument) {
            throw new TypeError('DOMRenderer.render() requires an element container.');
        }

        const delegator = new EventDelegator(container);
        const refs = [];
        let fragment;
        try {
            fragment = toNode(value, container.ownerDocument, delegator, null, refs);
        } catch (error) {
            delegator.clear();
            throw error;
        }

        this.#delegators.get(container)?.clear();
        reconcileKeyedChildren(container, fragment);
        this.#delegators.set(container, delegator);
        applyRefs(refs);
        return container;
    }

    hydrate(value, container) {
        if (!container || typeof container.replaceChildren !== 'function' || !container.ownerDocument) {
            throw new TypeError('DOMRenderer.hydrate() requires an element container.');
        }

        const delegator = new EventDelegator(container);
        const refs = [];
        let fragment;
        try {
            fragment = toNode(value, container.ownerDocument, delegator, null, refs);
        } catch (error) {
            delegator.clear();
            throw error;
        }

        const existingNodes = [...container.childNodes];
        const expectedNodes = fragment.nodeType === 11 ? [...fragment.childNodes] : [fragment];
        const pairs = [];
        const matches = existingNodes.length === expectedNodes.length
            && expectedNodes.every((node, index) => matchesNode(existingNodes[index], node, pairs));

        this.#delegators.get(container)?.clear();
        if (!matches) {
            container.replaceChildren(fragment);
            this.#delegators.set(container, delegator);
            applyRefs(refs);
            return false;
        }

        const matchedNodes = new Map(pairs.map(([existing, expected]) => [expected, existing]));
        for (const [existing, expected] of pairs) {
            if (expected.hasAttribute?.('data-earjon-event-id')) {
                existing.setAttribute(
                    'data-earjon-event-id',
                    expected.getAttribute('data-earjon-event-id')
                );
            }
        }
        this.#delegators.set(container, delegator);
        applyRefs(refs, matchedNodes);
        return true;
    }

    unmount(container) {
        this.#delegators.get(container)?.clear();
        this.#delegators.delete(container);
        container?.replaceChildren?.();
    }
}

function toNode(value, document, delegator, parentNamespace = null, refs = []) {
    if (value === null || value === undefined || typeof value === 'boolean') {
        return document.createDocumentFragment();
    }
    if (value instanceof TemplateResult) {
        return value.toFragment(document, (child, ownerDocument, namespace) =>
            toNode(child, ownerDocument, delegator, namespace, refs));
    }
    if (isVNode(value)) {
        return createElement(value, document, delegator, parentNamespace, refs);
    }
    if (Array.isArray(value)) {
        const fragment = document.createDocumentFragment();
        for (const child of value) {
            fragment.append(toNode(child, document, delegator, parentNamespace, refs));
        }
        return fragment;
    }
    if (typeof value === 'object' && typeof value.nodeType === 'number') {
        return value;
    }
    if (['string', 'number', 'bigint'].includes(typeof value)) {
        return document.createTextNode(String(value));
    }

    throw new TypeError('Rendered values must be text, nodes, templates, virtual nodes, or arrays of these.');
}

function createElement(vnode, document, delegator, parentNamespace = null, refs = []) {
    if (forbiddenTags.has(vnode.tag)) {
        throw new TypeError(`The <${vnode.tag}> element is not allowed in the DOM renderer.`);
    }

    const element = vnode.tag === 'svg' || parentNamespace === svgNamespace
        ? document.createElementNS(svgNamespace, vnode.tag)
        : document.createElement(vnode.tag);

    setProperties(element, vnode.props, delegator, refs);
    for (const child of vnode.children) {
        element.append(toNode(child, document, delegator, element.namespaceURI, refs));
    }

    return element;
}

function setProperties(element, props, delegator, refs) {
    let eventId = null;
    for (const [name, value] of Object.entries(props)) {
        if (name === 'key') {
            if (value !== null && value !== undefined && ['string', 'number', 'bigint'].includes(typeof value)) {
                element.setAttribute('data-earjon-key', String(value));
            } else if (value !== undefined) {
                throw new TypeError('VNode keys must be strings, numbers, or bigint values.');
            }
            continue;
        }
        if (name === 'ref') {
            if (typeof value !== 'function') {
                throw new TypeError('Element refs must be functions.');
            }
            refs.push({ element, callback: value });
            continue;
        }

        const eventMatch = /^on([A-Z][A-Za-z]*)$/.exec(name);
        if (eventMatch) {
            if (typeof value !== 'function') {
                throw new TypeError(`${name} must be a function.`);
            }
            eventId ??= String(++delegatorEventSequence);
            const eventName = eventMatch[1].toLowerCase();
            element.setAttribute('data-earjon-event-id', eventId);
            delegator.delegate(eventName, `[data-earjon-event-id="${eventId}"]`, value);
            continue;
        }
        if (/^on/i.test(name) || ['innerhtml', 'outerhtml', 'srcdoc', 'data-earjon-event-id', 'srcset']
            .includes(name.toLowerCase())) {
            throw new TypeError(`Unsafe DOM property "${name}" is not supported.`);
        }
        if (name === 'style') {
            setStyle(element, value);
            continue;
        }

        const attribute = name === 'className' ? 'class' : name;
        if (!/^[A-Za-z_:][A-Za-z0-9:._-]*$/.test(attribute)) {
            throw new TypeError(`Invalid DOM attribute name "${attribute}".`);
        }
        if (value === null || value === undefined || (booleanAttributes.has(attribute.toLowerCase()) && value === false)) {
            element.removeAttribute(attribute);
            continue;
        }
        if (booleanAttributes.has(attribute.toLowerCase()) && value === true) {
            element.setAttribute(attribute, '');
            continue;
        }

        const stringValue = String(value);
        if (urlAttributes.has(attribute.toLowerCase()) && !isSafeUrl(stringValue)) {
            throw new TypeError(`Unsafe URL protocol in "${attribute}".`);
        }
        element.setAttribute(attribute, stringValue);
    }
}

let delegatorEventSequence = 0;

function setStyle(element, style) {
    if (style === null || style === undefined) {
        return;
    }
    if (typeof style !== 'object' || Array.isArray(style)) {
        throw new TypeError('Styles must be provided as a property object.');
    }

    for (const [property, value] of Object.entries(style)) {
        if (!/^--[A-Za-z0-9_-]+$|^[A-Za-z][A-Za-z0-9]*$/.test(property)
            || typeof value !== 'string' && typeof value !== 'number') {
            throw new TypeError(`Invalid style property "${property}".`);
        }
        const stringValue = String(value);
        if (/(?:url|expression)\s*\(/i.test(stringValue)) {
            throw new TypeError('CSS URLs and expressions are not supported.');
        }
        element.style.setProperty(toKebabCase(property), stringValue);
    }
}

function isSafeUrl(value) {
    const normalized = value.replace(/[\u0000-\u0020\u007f]/g, '');
    return !/^(?:javascript|vbscript|data):/i.test(normalized);
}

function toKebabCase(property) {
    return property.startsWith('--')
        ? property
        : property.replace(/[A-Z]/g, (letter) => `-${letter.toLowerCase()}`);
}

function matchesNode(existing, expected, pairs) {
    if (!existing || existing.nodeType !== expected.nodeType) {
        return false;
    }
    if (expected.nodeType === 3 || expected.nodeType === 8) {
        return existing.nodeValue === expected.nodeValue;
    }
    if (expected.nodeType !== 1 || existing.localName !== expected.localName
        || existing.namespaceURI !== expected.namespaceURI) {
        return false;
    }

    const eventMarker = 'data-earjon-event-id';
    const expectedAttributes = [...expected.attributes].filter((attribute) => attribute.name !== eventMarker);
    const existingAttributes = [...existing.attributes].filter((attribute) => attribute.name !== eventMarker);
    if (existing.hasAttribute(eventMarker) && !expected.hasAttribute(eventMarker)) {
        return false;
    }
    if (existingAttributes.length !== expectedAttributes.length
        || expectedAttributes.some((attribute) => existing.getAttribute(attribute.name) !== attribute.value)) {
        return false;
    }

    pairs.push([existing, expected]);
    const existingChildren = [...existing.childNodes];
    const expectedChildren = [...expected.childNodes];
    return existingChildren.length === expectedChildren.length
        && expectedChildren.every((child, index) => matchesNode(existingChildren[index], child, pairs));
}

function reconcileKeyedChildren(container, fragment) {
    const expected = fragment.nodeType === 11 ? [...fragment.childNodes] : [fragment];
    const hasKeys = expected.some((node) => node.nodeType === 1 && node.hasAttribute('data-earjon-key'));
    if (!hasKeys) {
        container.replaceChildren(fragment);
        return;
    }

    const existingByKey = new Map();
    for (const node of [...container.childNodes]) {
        if (node.nodeType === 1 && node.hasAttribute('data-earjon-key')) {
            existingByKey.set(node.getAttribute('data-earjon-key'), node);
        }
    }

    const consumed = new Set();
    for (const newNode of expected) {
        if (newNode.nodeType === 1 && newNode.hasAttribute('data-earjon-key')) {
            const key = newNode.getAttribute('data-earjon-key');
            const existing = existingByKey.get(key);
            if (existing) {
                consumed.add(existing);
                container.append(existing);
                continue;
            }
        }
        container.append(newNode);
    }
    for (const existing of [...container.childNodes]) {
        if (!consumed.has(existing) && existing.nodeType === 1 && existing.hasAttribute('data-earjon-key')) {
            existing.remove();
        }
    }
}

function applyRefs(refs, matchedNodes = null) {
    for (const { element, callback } of refs) {
        try {
            callback(matchedNodes?.get(element) ?? element);
        } catch (error) {
            handleError(error, { source: 'dom-renderer', property: 'ref' });
        }
    }
}
