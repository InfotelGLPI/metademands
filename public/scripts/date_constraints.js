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
 * Limits of the date fields of the wizard, read from the page:
 * - the end of a date or date & hour interval (Fields/Dateinterval.php, Fields/Datetimeinterval.php)
 *   cannot be earlier than its start: the end input is named like the start one with a "-2"
 *   suffix on the field id (field[12] / field[12-2]);
 * - a date or date & hour field compared with another date field of the form (Fields/Date.php
 *   getCompareAttributes()): data-md-date-compare-field (field id) and
 *   data-md-date-compare-operator (>=, >, <=, <) around its picker.
 *
 * The picker of a constrained date only offers the allowed dates, without going beyond its own
 * limits (option "Day greater or equal to now"); a date that a new reference date made invalid
 * is emptied. The server checks them again (Wizard::checkvalues()).
 */

/** End input of an interval: the "-2" suffix on the field id */
const INTERVAL_END = /^(.*)\[(\d+)-2\]$/;
/** Input of a field: the field id between brackets */
const FIELD_NAME = /^(.*)\[(\d+)\]$/;
const COMPARE_SELECTOR = '[data-md-date-compare-field]';
const DAY = 24 * 60 * 60 * 1000;

/** @type {WeakMap<object, {min: ?Date, max: ?Date}>} own limits of each picker, before any reference */
const ownLimits = new WeakMap();

/**
 * @param {?Element} input
 * @returns {?object} the flatpickr instance of a date input of the wizard
 */
function getPicker(input) {
    return input?.closest('.flatpickr')?._flatpickr ?? null;
}

/**
 * @param {HTMLInputElement} input
 * @param {string} name
 * @returns {?HTMLInputElement} the date input of that name, in the form of the given one
 */
function findInput(input, name) {
    const scope = input.form ?? document;

    return Array.from(scope.querySelectorAll('.flatpickr input[name]'))
        .find((candidate) => candidate.name === name) ?? null;
}

/**
 * @param {HTMLInputElement} input
 * @returns {Array<{reference: HTMLInputElement, operator: string}>} dates the input depends on
 */
function getConstraints(input) {
    const constraints = [];

    const end = INTERVAL_END.exec(input.name);
    if (end !== null) {
        const start = findInput(input, `${end[1]}[${end[2]}]`);
        if (start !== null) {
            constraints.push({reference: start, operator: '>='});
        }
    }

    const holder = input.closest(COMPARE_SELECTOR);
    const field = FIELD_NAME.exec(input.name);
    if (holder !== null && field !== null) {
        const reference = findInput(input, `${field[1]}[${holder.dataset.mdDateCompareField}]`);
        if (reference !== null) {
            constraints.push({reference: reference, operator: holder.dataset.mdDateCompareOperator});
        }
    }

    return constraints;
}

/**
 * @param {HTMLInputElement} input
 * @returns {HTMLInputElement[]} date inputs depending on the given one
 */
function getDependents(input) {
    const field = FIELD_NAME.exec(input.name);
    if (field === null) {
        return [];
    }
    const [, prefix, id] = field;
    const dependents = [];

    const end = findInput(input, `${prefix}[${id}-2]`);
    if (end !== null) {
        dependents.push(end);
    }
    const scope = input.form ?? document;
    scope.querySelectorAll(`[data-md-date-compare-field="${CSS.escape(id)}"] .flatpickr input[name]`)
        .forEach((candidate) => {
            if (candidate.name.startsWith(`${prefix}[`)) {
                dependents.push(candidate);
            }
        });

    return dependents;
}

/**
 * Limit given by a reference date.
 *
 * @param {Date} reference
 * @param {string} operator
 * @param {boolean} withTime both dates have an hour: otherwise the day of the reference counts
 * @param {boolean} ownTime the constrained date has an hour
 * @returns {{min?: Date, max?: Date}}
 */
function getLimit(reference, operator, withTime, ownTime) {
    if (withTime) {
        const minute = 60 * 1000;
        switch (operator) {
            case '>':
                return {min: new Date(reference.getTime() + minute)};
            case '<=':
                return {max: new Date(reference.getTime())};
            case '<':
                return {max: new Date(reference.getTime() - minute)};
            default:
                return {min: new Date(reference.getTime())};
        }
    }

    const day = new Date(reference.getFullYear(), reference.getMonth(), reference.getDate());
    switch (operator) {
        case '>':
            return {min: new Date(day.getTime() + DAY)};
        case '<=':
            return {max: ownTime ? new Date(day.getTime() + DAY - 1000) : day};
        case '<':
            return {max: ownTime ? new Date(day.getTime() - 1000) : new Date(day.getTime() - DAY)};
        default:
            return {min: day};
    }
}

/**
 * Apply the reference dates as the limits of a date input.
 *
 * @param {HTMLInputElement} input
 */
function applyConstraints(input) {
    const picker = getPicker(input);
    const constraints = getConstraints(input);
    if (picker === null || constraints.length === 0) {
        return;
    }

    if (!ownLimits.has(picker)) {
        ownLimits.set(picker, {min: picker.config.minDate ?? null, max: picker.config.maxDate ?? null});
    }
    let {min, max} = ownLimits.get(picker);
    const ownTime = Boolean(picker.config.enableTime);

    constraints.forEach(({reference, operator}) => {
        const referencePicker = getPicker(reference);
        const date = referencePicker?.selectedDates[0] ?? null;
        if (date === null) {
            return;
        }
        const limit = getLimit(date, operator, ownTime && Boolean(referencePicker.config.enableTime), ownTime);
        if (limit.min !== undefined && (min === null || limit.min > min)) {
            min = limit.min;
        }
        if (limit.max !== undefined && (max === null || limit.max < max)) {
            max = limit.max;
        }
    });

    picker.set('minDate', min);
    picker.set('maxDate', max);

    const value = picker.selectedDates[0] ?? null;
    if (value !== null && ((min !== null && value < min) || (max !== null && value > max))) {
        picker.clear();
    }
}

// A date changed: the dates depending on it follow.
document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.name || getPicker(input) === null) {
        return;
    }
    getDependents(input).forEach(applyConstraints);
});

// A picker about to open: a reference date restored from a draft or the session was never
// "changed" on this page.
document.addEventListener('focusin', (event) => {
    const wrapper = event.target instanceof Element ? event.target.closest('.flatpickr') : null;
    const input = wrapper?._flatpickr?.input;
    if (input instanceof HTMLInputElement && input.name) {
        applyConstraints(input);
    }
});
