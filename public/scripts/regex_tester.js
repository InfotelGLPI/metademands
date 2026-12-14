/**
 * -------------------------------------------------------------------------
 * metademands plugin for GLPI
 * Copyright (C) 2018-2026 by the metademands Development Team.
 *
 * https://github.com/InfotelGLPI/metademands
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of metademands.
 *
 * metademands is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * metademands is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with metademands. If not, see <http://www.gnu.org/licenses/>.
 * --------------------------------------------------------------------------
 */

/**
 * Regex of a text or phone field (templates/fields/field_parameter_regex.html.twig): the
 * models fill the regex and its example, the tester tells whether a value matches, as the
 * browser runs the attribute pattern of the input in the wizard: on the whole value, in the
 * unicode sets mode (v flag) where the browser knows it. The server checks the same way
 * (FieldParameter::matchesRegex()) and refuses a regex PHP cannot run.
 *
 * Loaded as a module (setup.php, ADD_JAVASCRIPT_MODULE); the parameters are injected after
 * load, hence the delegated listeners.
 */

/** Flags of the attribute pattern: v where supported, u before */
const PATTERN_FLAGS = 'unicodeSets' in RegExp.prototype ? 'v' : 'u';

/**
 * @param {string} regex
 * @returns {{regexp: ?RegExp, error: string}}
 */
export function compilePattern(regex) {
    try {
        return {regexp: new RegExp(`^(?:${regex})$`, PATTERN_FLAGS), error: ''};
    } catch (error) {
        return {regexp: null, error: error instanceof Error ? error.message : String(error)};
    }
}

/**
 * Check the regex and test the value of one regex block
 *
 * @param {Element} block element carrying data-md-regex
 */
function refresh(block) {
    const input = block.querySelector('[data-md-regex-input]');
    const test = block.querySelector('[data-md-regex-test]');
    const error = block.querySelector('[data-md-regex-error]');
    const result = block.querySelector('[data-md-regex-result]');
    if (!(input instanceof HTMLInputElement)) {
        return;
    }

    const regex = input.value.trim();
    const {regexp, error: message} = regex === '' ? {regexp: null, error: ''} : compilePattern(regex);

    input.classList.toggle('is-invalid', message !== '');
    if (error instanceof HTMLElement) {
        error.hidden = message === '';
        error.textContent = message === '' ? '' : `${block.dataset.mdRegexInvalid ?? ''}: ${message}`;
    }

    if (!(test instanceof HTMLInputElement) || !(result instanceof HTMLElement)) {
        return;
    }
    test.classList.remove('is-valid', 'is-invalid');
    result.classList.remove('text-success', 'text-danger');
    result.textContent = '';
    if (regexp === null || test.value === '') {
        return;
    }
    const ok = regexp.test(test.value);
    test.classList.add(ok ? 'is-valid' : 'is-invalid');
    result.classList.add(ok ? 'text-success' : 'text-danger');
    result.textContent = (ok ? '✔ ' : '✘ ') + ((ok ? block.dataset.mdRegexOk : block.dataset.mdRegexKo) ?? '');
}

document.addEventListener('input', (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }
    const block = event.target.closest('[data-md-regex]');
    if (block !== null && event.target.matches('[data-md-regex-input], [data-md-regex-test]')) {
        refresh(block);
    }
});

// A model: its regex, its example, and the example tested
document.addEventListener('change', (event) => {
    if (!(event.target instanceof HTMLSelectElement) || !event.target.matches('[data-md-regex-preset]')) {
        return;
    }
    const select = event.target;
    const block = select.closest('[data-md-regex]');
    const option = select.selectedOptions[0];
    if (block === null || option === undefined || option.value === '') {
        return;
    }
    const fill = (selector, value) => {
        const input = block.querySelector(selector);
        if (input instanceof HTMLInputElement) {
            input.value = value;
        }
    };
    fill('[data-md-regex-input]', option.dataset.regex ?? '');
    fill('[data-md-regex-example]', option.dataset.example ?? '');
    fill('[data-md-regex-test]', option.dataset.example ?? '');
    // Back to "Insert a model": the same model may be inserted again
    select.value = '';
    refresh(block);
});

// The regex of a field opened: checked at once
document.addEventListener('focusin', (event) => {
    if (event.target instanceof Element) {
        const block = event.target.closest('[data-md-regex]');
        if (block !== null) {
            refresh(block);
        }
    }
});
