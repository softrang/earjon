const vnodeMarker = Symbol('earjon.vnode');

export function h(tag, props = {}, ...children) {
    if (props === null || typeof props !== 'object' || Array.isArray(props) || isNodeLike(props)) {
        children.unshift(props);
        props = {};
    }
    if (typeof tag !== 'string' || !/^[A-Za-z][A-Za-z0-9-]*$/.test(tag)) {
        throw new TypeError('Element names must be valid HTML tag names.');
    }

    return Object.freeze({
        [vnodeMarker]: true,
        tag: tag.toLowerCase(),
        props: Object.freeze({ ...props }),
        children: Object.freeze(children.flat(Infinity)),
    });
}

export function isVNode(value) {
    return value !== null && typeof value === 'object' && value[vnodeMarker] === true;
}

function isNodeLike(value) {
    return value !== null && typeof value === 'object' && typeof value.nodeType === 'number';
}
