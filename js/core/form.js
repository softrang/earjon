export function serializeForm(form) {
    if (!form || typeof form !== 'object' || form.localName !== 'form') {
        throw new TypeError('serializeForm() requires a form element.');
    }
    const FormDataConstructor = form.ownerDocument?.defaultView?.FormData ?? globalThis.FormData;
    if (typeof FormDataConstructor !== 'function') {
        throw new Error('FormData is not available in this environment.');
    }

    const values = Object.create(null);
    for (const [name, value] of new FormDataConstructor(form)) {
        if (Object.prototype.hasOwnProperty.call(values, name)) {
            values[name] = Array.isArray(values[name]) ? [...values[name], value] : [values[name], value];
        } else {
            values[name] = value;
        }
    }

    return values;
}

export function validate(values, rules = {}) {
    if (values === null || typeof values !== 'object' || Array.isArray(values)
        || rules === null || typeof rules !== 'object' || Array.isArray(rules)) {
        throw new TypeError('Validation values and rules must be objects.');
    }

    const errors = Object.create(null);
    for (const [field, fieldRules] of Object.entries(rules)) {
        const checks = normalizeRules(fieldRules);
        const value = values[field];
        const messages = [];
        const empty = value === null || value === undefined || value === ''
            || Array.isArray(value) && value.length === 0;

        if (checks.required && empty) {
            messages.push('This field is required.');
        }
        if (empty && !checks.required) {
            continue;
        }

        const stringValue = Array.isArray(value) ? value.join(',') : String(value);
        if (checks.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(stringValue)) {
            messages.push('Enter a valid email address.');
        }
        if (checks.minLength !== undefined && stringValue.length < checks.minLength) {
            messages.push(`Must contain at least ${checks.minLength} characters.`);
        }
        if (checks.maxLength !== undefined && stringValue.length > checks.maxLength) {
            messages.push(`Must contain no more than ${checks.maxLength} characters.`);
        }
        if (checks.pattern !== undefined) {
            const pattern = toRegExp(checks.pattern);
            pattern.lastIndex = 0;
            if (!pattern.test(stringValue)) {
                messages.push('The value has an invalid format.');
            }
        }
        if (checks.validate) {
            const result = checks.validate(value, values);
            if (typeof result === 'string' && result !== '') {
                messages.push(result);
            } else if (result === false) {
                messages.push('The value is invalid.');
            }
        }
        if (messages.length > 0) {
            errors[field] = messages;
        }
    }

    return errors;
}

export class FormController {
    constructor(form, options = {}) {
        if (!form || form.localName !== 'form') {
            throw new TypeError('FormController requires a form element.');
        }
        if (typeof options.onSubmit !== 'function') {
            throw new TypeError('FormController requires an onSubmit callback.');
        }

        this.form = form;
        this.rules = options.rules ?? {};
        this.onSubmit = options.onSubmit;
        this.onInvalid = options.onInvalid ?? (() => {});
        this.onError = options.onError ?? ((error) => console.error('[EARJON] Form submission failed', error));
        this.handleSubmit = (event) => {
            void this.submit(event).catch(this.onError);
        };
        this.form.addEventListener('submit', this.handleSubmit);
    }

    async submit(event) {
        event?.preventDefault();
        const values = serializeForm(this.form);
        const errors = validate(values, this.rules);
        if (Object.keys(errors).length > 0) {
            this.onInvalid(errors, this.form);
            return { submitted: false, values, errors };
        }

        await this.onSubmit(values, event);
        return { submitted: true, values, errors };
    }

    destroy() {
        this.form.removeEventListener('submit', this.handleSubmit);
    }
}

function normalizeRules(rules) {
    if (typeof rules === 'function') {
        return { validate: rules };
    }
    if (rules === null || typeof rules !== 'object' || Array.isArray(rules)) {
        throw new TypeError('Each field rule must be an object or validation function.');
    }
    if (rules.minLength !== undefined && (!Number.isInteger(rules.minLength) || rules.minLength < 0)) {
        throw new TypeError('minLength must be a non-negative integer.');
    }
    if (rules.maxLength !== undefined && (!Number.isInteger(rules.maxLength) || rules.maxLength < 0)) {
        throw new TypeError('maxLength must be a non-negative integer.');
    }
    if (rules.validate !== undefined && typeof rules.validate !== 'function') {
        throw new TypeError('Custom validators must be functions.');
    }

    return rules;
}

function toRegExp(pattern) {
    if (pattern instanceof RegExp) {
        return pattern;
    }
    if (typeof pattern !== 'string') {
        throw new TypeError('Validation patterns must be strings or regular expressions.');
    }
    return new RegExp(pattern);
}
