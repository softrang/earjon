let templateSequence = 0;

export class TemplateResult {
    constructor(strings, values) {
        this.strings = [...strings];
        this.values = values;
        Object.freeze(this.strings);
        Object.freeze(this.values);
    }

    toFragment(document, renderValue) {
        const tokenPrefix = `__earjon_part_${++templateSequence}_`;
        let markup = '';
        for (let index = 0; index < this.strings.length; index++) {
            markup += this.strings[index];
            if (index < this.values.length) {
                markup += `${tokenPrefix}${index}__`;
            }
        }

        const template = document.createElement('template');
        template.innerHTML = markup;
        const markerPattern = new RegExp(`${escapeRegExp(tokenPrefix)}(\\d+)__`, 'g');
        const elements = [];

        const collectElements = (node) => {
            for (const child of [...node.childNodes]) {
                if (child.nodeType === 1) {
                    elements.push(child);
                }
                collectElements(child);
            }
        };
        collectElements(template.content);

        for (const element of elements) {
            assertSafeTemplateElement(element);
            for (const attribute of [...element.attributes]) {
                if (markerPattern.test(attribute.name)) {
                    markerPattern.lastIndex = 0;
                    throw new TypeError('Template expressions cannot be used in attribute names.');
                }
                const matches = [...attribute.value.matchAll(markerPattern)];
                if (matches.length === 0) {
                    assertSafeUrlAttribute(attribute.name, attribute.value);
                    continue;
                }
                if (attribute.name.toLowerCase() === 'style') {
                    throw new TypeError('Dynamic style attributes are not supported in templates.');
                }
                const isBooleanAttribute = booleanAttributes.has(attribute.name.toLowerCase());
                if (isBooleanAttribute && (matches.length !== 1 || matches[0].index !== 0
                    || matches[0][0].length !== attribute.value.length)) {
                    throw new TypeError('Boolean template attributes must use a single expression.');
                }
                if (isBooleanAttribute) {
                    const expression = this.values[Number(matches[0][1])];
                    if (expression === true) {
                        element.setAttribute(attribute.name, '');
                    } else if (expression === false || expression === null || expression === undefined) {
                        element.removeAttribute(attribute.name);
                    } else {
                        throw new TypeError('Boolean template attributes require boolean expressions.');
                    }
                    continue;
                }

                let result = '';
                let offset = 0;
                for (const match of matches) {
                    result += attribute.value.slice(offset, match.index);
                    result += attributeValue(this.values[Number(match[1])]);
                    offset = match.index + match[0].length;
                }
                result += attribute.value.slice(offset);
                assertSafeUrlAttribute(attribute.name, result);
                element.setAttribute(attribute.name, result);
            }
        }

        const replaceText = (node) => {
            if (node.nodeType === 8 && markerPattern.test(node.nodeValue ?? '')) {
                markerPattern.lastIndex = 0;
                throw new TypeError('Template expressions cannot be placed inside HTML comments.');
            }
            if (node.nodeType === 3 && markerPattern.test(node.nodeValue ?? '')) {
                markerPattern.lastIndex = 0;
                const source = node.nodeValue;
                const fragment = document.createDocumentFragment();
                let offset = 0;
                for (const match of source.matchAll(markerPattern)) {
                    fragment.append(document.createTextNode(source.slice(offset, match.index)));
                    fragment.append(renderValue(
                        this.values[Number(match[1])],
                        document,
                        node.parentElement?.namespaceURI ?? node.parentNode?.namespaceURI
                    ));
                    offset = match.index + match[0].length;
                }
                fragment.append(document.createTextNode(source.slice(offset)));
                node.replaceWith(fragment);
                return;
            }

            for (const child of [...node.childNodes]) {
                replaceText(child);
            }
        };
        replaceText(template.content);

        return template.content;
    }
}

export function html(strings, ...values) {
    if (!Array.isArray(strings) || !Object.prototype.hasOwnProperty.call(strings, 'raw')) {
        throw new TypeError('html() must be used as a template literal tag.');
    }
    return new TemplateResult(strings, values);
}

function assertSafeTemplateElement(element) {
    const tagName = element.localName.toLowerCase();
    if (/__earjon_part_\d+_\d+__/.test(tagName)) {
        throw new TypeError('Template expressions cannot be used in element names.');
    }
    if (['script', 'style', 'template', 'iframe', 'object', 'embed', 'base', 'meta', 'link'].includes(tagName)) {
        throw new TypeError(`The <${tagName}> element is not allowed in EARJON templates.`);
    }
    for (const attribute of element.attributes) {
        if (/^on/i.test(attribute.name)
            || ['srcdoc', 'data-earjon-event-id', 'srcset'].includes(attribute.name.toLowerCase())) {
            throw new TypeError('Inline event handlers and srcdoc attributes are not allowed in templates.');
        }
    }
}

function assertSafeUrlAttribute(name, value) {
    if (!['href', 'src', 'action', 'formaction', 'poster', 'xlink:href'].includes(name.toLowerCase())) {
        return;
    }
    if (/^(?:javascript|vbscript|data):/i.test(value.replace(/[\u0000-\u0020\u007f]/g, ''))) {
        throw new TypeError('Unsafe URL protocols are not allowed in templates.');
    }
}

function attributeValue(value) {
    if (value === null || value === undefined) {
        return '';
    }
    if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean' || typeof value === 'bigint') {
        return String(value);
    }
    throw new TypeError('Template attribute expressions must be primitive values.');
}

function escapeRegExp(value) {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

const booleanAttributes = new Set([
    'allowfullscreen', 'async', 'autofocus', 'autoplay', 'checked', 'controls', 'disabled',
    'hidden', 'loop', 'multiple', 'muted', 'open', 'readonly', 'required', 'selected',
]);
