const selector = 'input[data-number-input]';
const format = value => new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 10 }).format(value);

export function normalizeNumber(value, decimal = false) {
    const text = String(value).trim();
    return decimal ? text.replace(',', '.') : text;
}

export function numberInputError(value, { required = false, min, max, step = '1' } = {}) {
    const text = String(value).trim();
    if (text === '') return required ? 'Vui lòng nhập giá trị.' : '';
    const integer = Number(step) === 1;
    if (!(integer ? /^-?\d+$/ : /^-?(?:\d+(?:\.\d+)?|\.\d+)$/).test(text)) {
        return integer ? 'Vui lòng nhập số nguyên.' : 'Vui lòng nhập số hợp lệ, ví dụ: 25,5.';
    }
    const number = Number(text);
    if (!Number.isFinite(number) || Math.abs(number) > Number.MAX_SAFE_INTEGER) return 'Giá trị quá lớn.';
    if (min !== undefined && min !== '' && number < Number(min)) return `Giá trị phải từ ${format(min)} trở lên.`;
    if (max !== undefined && max !== '' && number > Number(max)) return `Giá trị không được vượt quá ${format(max)}.`;
    if (step !== 'any' && Number(step) > 0) {
        const increments = (number - Number(min || 0)) / Number(step);
        if (Math.abs(increments - Math.round(increments)) > 0.000001) return `Vui lòng nhập theo bước ${format(step)}.`;
    }
    return '';
}

let errorIndex = 0;
const errors = new WeakMap();

export function validateNumberInput(input, reveal = false) {
    if (!input.matches(selector)) return true;
    const decimal = input.inputMode === 'decimal';
    const normalized = normalizeNumber(input.value, decimal);
    if (input.value !== normalized) {
        const start = input.selectionStart;
        const end = input.selectionEnd;
        input.value = normalized;
        if (document.activeElement === input && start !== null) input.setSelectionRange(start, end);
    }
    const minimumField = input.dataset.numberMinField && document.getElementById(input.dataset.numberMinField);
    const minimum = minimumField ? normalizeNumber(minimumField.value, true) : input.dataset.min;
    const belowPrevious = minimumField && normalized !== '' && minimum !== '' && Number(normalized) < Number(minimum);
    const message = input.disabled || input.readOnly ? '' : belowPrevious
        ? 'Chỉ số mới phải bằng hoặc lớn hơn chỉ số cũ.'
        : numberInputError(normalized, {
            required: input.required,
            min: minimum,
            max: input.dataset.max,
            step: input.dataset.step || '1',
        });
    input.setCustomValidity(message);
    if (reveal) input.dataset.numberTouched = 'true';
    const visible = input.dataset.numberTouched === 'true';
    if (visible) {
        input.setAttribute('aria-invalid', message ? 'true' : 'false');
        let error = errors.get(input);
        if (!error && message) {
            error = document.createElement('span');
            error.id = `number-input-error-${++errorIndex}`;
            error.className = 'number-input-error';
            const parent = input.closest('.input-group');
            if (parent) parent.append(error);
            else input.after(error);
            input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), error.id].filter(Boolean).join(' '));
            errors.set(input, error);
        }
        if (error) {
            error.textContent = message;
            error.hidden = !message;
        }
    }
    return !message;
}

function validateForm(form, reveal = false) {
    form?.querySelectorAll(selector).forEach(input => validateNumberInput(input, reveal));
}

export function initNumberInputs() {
    document.querySelectorAll(selector).forEach(input => validateNumberInput(input));
    // Capture before page-specific calculations read the entered value.
    for (const eventName of ['input', 'change', 'focusout']) {
        document.addEventListener(eventName, event => {
            if (!event.target.matches(selector)) return;
            validateNumberInput(event.target, true);
            validateForm(event.target.form);
        }, true);
    }
    document.addEventListener('invalid', event => {
        if (event.target.matches(selector)) validateNumberInput(event.target, true);
    }, true);
    document.addEventListener('click', event => {
        const button = event.target.closest('button, input[type="submit"]');
        if (button?.type === 'submit' && !button.formNoValidate) validateForm(button.form, true);
    }, true);
    document.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target instanceof HTMLInputElement) validateForm(event.target.form, true);
    }, true);
    document.addEventListener('submit', event => {
        if (!event.target.querySelector(selector) || event.target.noValidate || event.submitter?.formNoValidate) return;
        validateForm(event.target, true);
        if (!event.target.checkValidity()) {
            event.preventDefault();
            event.stopImmediatePropagation();
            event.target.reportValidity();
        }
    }, true);
    document.addEventListener('reset', event => {
        setTimeout(() => event.target.querySelectorAll(selector).forEach(input => {
            delete input.dataset.numberTouched;
            input.removeAttribute('aria-invalid');
            const error = errors.get(input);
            if (error) error.hidden = true;
            validateNumberInput(input);
        }));
    });
    window.addEventListener('pageshow', () => document.querySelectorAll(selector).forEach(input => validateNumberInput(input)));
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initNumberInputs, { once: true });
    else initNumberInputs();
}
