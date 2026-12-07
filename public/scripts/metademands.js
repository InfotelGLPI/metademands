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
 * Content of a rich text field, or null when its TinyMCE editor is not usable.
 *
 * tinymce.get() returns null for a textarea without editor (not undefined, as the callers
 * tested), and getContent() throws "Cannot read properties of undefined (reading 'serialize')"
 * while the editor is still initialising: either way the conditions and the validation of the
 * wizard stopped on an exception.
 *
 * @param {string} id textarea id
 * @returns {string|null}
 */
function plugin_metademands_getRichtextContent(id)
{
    if (typeof tinymce === 'undefined') {
        return null;
    }
    const editor = tinymce.get(id);
    if (!editor || !editor.initialized) {
        return null;
    }
    try {
        return editor.getContent();
    } catch (e) {
        return null;
    }
}

/**
 * metademandWizard
 *
 * @param  options
 */

(function ($) {
    $.fn.metademandWizard = function (options) {

        var object = this;
        init();

        /**
         * Start the plugin
         */
        function init()
        {
            object.params = [];
            object.params.lang = '';
            object.params.root_doc = '';

            if (options != undefined) {
                $.each(options, function (index, val) {
                    if (val != undefined && val != null) {
                        object.params[index] = val;
                    }
                });
            }
        }


        /**
         * metademands_add_custom_values : add text input
         */
        this.metademands_add_custom_values = function (field_name, field_id) {
            var count = $('#count_custom_values').val();
            $('#count_custom_values').val(parseInt(count) + 1);

            var display_comment = $('#display_comment').val();
            var display_default = $('#display_default').val();
            var display_icon = $('#display_icon').val();
            $.ajax({
                url: object.params.root_doc + '/ajax/addnewvalue.php',
                type: "POST",
                dataType: "html",
                data: {
                    'action': 'add',
                    'display_comment': display_comment,
                    'display_default': display_default,
                    'display_icon': display_icon,
                    'field_id': field_id,
                    'count': $('#count_custom_values').val()
                },
                success: function (response) {
                    var item_bloc = $('#' + field_name);
                    item_bloc.append(response);
                    $('#add_custom_values').show();
                }
            });
        };

        return this;
    };
}(jQuery));


function basketSearchInit(fieldId) {
    const table = document.getElementById('tablesearch-' + fieldId);
    if (!table) return;

    // The reference and description columns are optional (basket custom values):
    // only the inputs rendered are bound, and each one filters the cells flagged
    // with the matching data-md-search, whatever their position in the row.
    const filters = ['ref', 'name', 'description']
        .map((column) => ({column, input: document.getElementById('search' + column + '-' + fieldId)}))
        .filter((filter) => filter.input !== null);
    const rows = table.getElementsByTagName('tr');

    function filterTable() {
        for (const row of rows) {
            const visible = filters.every(({column, input}) => {
                const cell = row.querySelector('td[data-md-search="' + column + '"]');
                return cell === null
                    || cell.textContent.toUpperCase().includes(input.value.toUpperCase());
            });
            row.style.display = visible ? '' : 'none';
        }
    }

    filters.forEach(({input}) => input.addEventListener('input', filterTable));
}


function plugin_metademands_wizard_validateForm(metademandparams)
{

    // This function deals with validation of the form fields
    var x, y = 0, w = 0, z = 0, i, valid = true, ko = 0, kop = 0;
    var fieldid, fieldname, fieldtype, fieldmandatory, isswitch, isnumber, ismultiplenumber, minimal_mandatory, alert_mandatory_fields_list, alert_msg;

    if (metademandparams.use_as_step == 1) {
        var x = document.getElementsByClassName('tab-step');
        // var x = {};
        //
        // for (var i = 0; i < tabs.length; i++) {
        //     x[i + 1] = tabs[i];
        // }
    } else {
        var x = document.getElementsByClassName('tab-nostep');
    }

    // A tab a previous actor filled is consulted read only: nothing of it to validate
    if (metademandparams.use_as_step == 1
        && plugin_metademands_wizard_isLockedTab(x[metademandparams.currentTab])) {
        return true;
    }

    if (typeof x[metademandparams.currentTab] !== 'undefined') {
        //only inputs with div visible
        const inputs = x[metademandparams.currentTab].getElementsByTagName('input');
        y = Array.from(inputs).filter(input => {
            const bloc = input.closest('[bloc-id]');
            return bloc && bloc.style.display !== 'none';
        });
        const selects = x[metademandparams.currentTab].getElementsByTagName('select');
        z = Array.from(selects).filter(select => {
            const bloc = select.closest('[bloc-id]');
            return bloc && bloc.style.display !== 'none';
        });

        const textareas = x[metademandparams.currentTab].getElementsByTagName('textarea');
        w = Array.from(textareas).filter(select => {
            const bloc = select.closest('[bloc-id]');
            return bloc && bloc.style.display !== 'none';
        });
    }

    var mandatory = [];

    var mandatory_regex = [];

    //check mandatory signature
    let keys = Object.keys(sessionStorage);
    for (let key of keys) {
        if (key == 'mandatory_sign') {
            mandatory.push(sessionStorage.getItem(key));
            ko++;
        }
    }

    // A loop that checks every input field in the current tab:
    for (i = 0; i < y.length; i++) {
        // If a field is empty...
        fieldid = y[i].id;
        fieldname = y[i].name;
        fieldtype = y[i].type;

        if ((fieldtype == 'email'
                || fieldtype == 'tel'
                || fieldtype == 'url')
            && document.getElementById(fieldid) != null
            && !document.getElementById(fieldid).checkValidity()) {
            document.getElementById(fieldid).reportValidity();
            return false;
        }

        fieldmandatory = y[i].required;
        if (fieldname != '_uploader_filename[]'
            && fieldname != '_uploader_content[]'
            && fieldtype != 'file'
            && fieldtype != 'informations'
            && !y[i].classList.contains('flatpickr-alt-input') // skip flatpickr display input (no name, duplicate of hidden below)
            && (fieldtype != 'hidden' || y[i].classList.contains('flatpickr-input')) // allow flatpickr date hidden input; exclude dropdown_multiple hidden inputs
            && fieldmandatory == true) {
            var res = $('[name=\"' + fieldname + '\"]').closest('[bloc-id]').css('display');

            if (res != 'none') {
                //ignore for hidden inputs below file inputs
                if (!y[i].parentElement.querySelector('input[type=\"file\"]')) {
                    if (y[i].value == '') {
                        $('[name=\"' + fieldname + '\"]').addClass('invalid');
                        $('[name=\"' + fieldname + '\"]').attr('required', 'required');
                        //                              $('[for=\"' + fieldname + '\"]').css('color', 'red');
                        //hack for date
                        $('[name=\"' + fieldname + '\"]').next('input').addClass('invalid');
                        $('[name=\"' + fieldname + '\"]').next('input').attr('required', 'required');
                        var newfieldname = fieldname.match(/\[(.*?)\]/);
                        if (newfieldname) {
                            mandatory.push(newfieldname[1]);
                        }
                        ko++;
                    } else {
                        $('[name=\"' + fieldname + '\"]').removeClass('invalid');
                        // $('[name=\"' + fieldname + '\"]').removeAttr('required');
                        if (y[i].type === 'text') {
                            if (y[i].pattern) {

                                let regex = new RegExp(y[i].pattern);
                                if (!regex.test(y[i].value)) {

                                    $('[name=\"' + fieldname + '\"]').addClass('invalid');
                                    $('[name=\"' + fieldname + '\"]').attr('required', 'required');
                                    var newfieldname = fieldname.match(/\[(.*?)\]/);
                                    if (newfieldname) {
                                        mandatory_regex.push(newfieldname[1]);
                                    }
                                    ko++;
                                }
                            }
                        }
                        //hack for date
                        $('[name=\"' + fieldname + '\"]').next('input').removeClass('invalid');
                        // $('[name=\"' + fieldname + '\"]').next('input').removeAttr('required');

                        //                              $('[for=\"' + fieldname + '\"]').css('color', 'unset');
                    }
                }
            } else {
                $('[name=\"' + fieldname + '\"]').removeClass('invalid');
                $('[name=\"' + fieldname + '\"]').removeAttr('required');
//                                hack for date
                $('[name=\"' + fieldname + '\"]').next('input').removeClass('invalid');
                $('[name=\"' + fieldname + '\"]').next('input').removeAttr('required');
            }
        }
        if (y[i].type == 'file'
            && fieldname == '_uploader_filename[]'
            && fieldname.indexOf('_uploader_field') == -1
            && y[i].required) {
            var inputPieceJointe = document.getElementById(fieldid);
            let fileIndicator = inputPieceJointe.parentElement.getElementsByClassName('fileupload_info')[0];

            if (fileIndicator.getElementsByTagName('p').length > 0) {
                $('#' + y[i].id).removeClass('invalid');
                $('#' + y[i].id).removeAttr('required');
//                         $('[for=\"' + fieldname + '\"]').css('color', 'unset');
            } else {
                $('#' + y[i].id).addClass('invalid');
                $('#' + y[i].id).attr('required', 'required');
//                         $('[for=\"' + fieldname + '\"]').css('color', 'red');
                var newfieldname = fileIndicator.id.match(/\d+$/);
                if (newfieldname) {
                    mandatory.push(newfieldname[0]);
                }
                ko++;
            }
        }


        if (y[i].type == 'radio'
            && fieldmandatory == true) {
            var boutonsRadio = document.querySelectorAll('input[name=\"' + fieldname + '\"]');
            var check = false;
            for (var b = 0; b < boutonsRadio.length; b++) {
                if (boutonsRadio[b].checked) {
                    check = true;
                    break;
                }
            }
            // Vérifier le résultat
            if (check) {
                $('[name=\"' + fieldname + '\"]').removeClass('invalid');
                $('[name=\"' + fieldname + '\"]').removeAttr('required');
//                              $('[for=\"' + fieldname + '\"]').css('color', 'unset');
            } else {
                $('[name=\"' + fieldname + '\"]').addClass('invalid');
                $('[name=\"' + fieldname + '\"]').attr('required', 'required');
//                              $('[for=\"' + fieldname + '\"]').css('color', 'red');
                var newfieldname = fieldid.match(/\[(.*?)\]/);
                if (newfieldname) {
                    mandatory.push(newfieldname[1]);
                }
                ko++;
            }
        }
        if (y[i].type == 'checkbox'
            && fieldmandatory == true) {
            isswitch = y[i].getAttribute('isswitch');
            if (isswitch == null) {
                var newfieldname = fieldname.match(/^(.*?)\[\w+\]/)[0];
                var casesACocher = document.querySelectorAll('input[name*=\"' + newfieldname + '\"]');

                // Parcourir les cases à cocher pour vérifier s'il y en a au moins une de cochée
                var check = false;
                for (var c = 0; c < casesACocher.length; c++) {
                    if (casesACocher[c].checked) {
                        check = true;
                        break;
                    }
                }
                if (check) {
                    $('[name*=\"' + newfieldname + '\"]').removeClass('invalid');
                    $('[name*=\"' + newfieldname + '\"]').removeAttr('required');
//                              $('[for*=\"' + newfieldname + '\"]').css('color', 'unset');
                } else {
                    $('[name*=\"' + newfieldname + '\"]').addClass('invalid');
                    $('[name*=\"' + newfieldname + '\"]').attr('required', 'required');
//                              $('[for*=\"' + newfieldname + '\"]').css('color', 'red');
                    var mandfieldname = fieldid.match(/\[(.*?)\]/);
                    if (mandfieldname) {
                        mandatory.push(mandfieldname[1]);
                    }
                    ko++;
                }
            }
        }

        if (y[i].type == 'range'
            && fieldmandatory == true) {
            minimal_mandatory = y[i].getAttribute('minimal_mandatory');
            var fieldname = y[i].name;
            var res = $('[name=\"' + fieldname + '\"]').closest('[bloc-id]').css('display');
            if (res != 'none' && parseInt(y[i].value) < parseInt(minimal_mandatory)) {
                $('[name=\"' + fieldname + '\"]').addClass('invalid');
                $('[name=\"' + fieldname + '\"]').attr('required', 'required');
                var newfieldname = fieldname.match(/\[(.*?)\]/);
                if (newfieldname) {
                    mandatory.push(newfieldname[1]);
                }
                ko++;
            } else {
                $('[name=\"' + fieldname + '\"]').removeClass('invalid');
                $('[name=\"' + fieldname + '\"]').removeAttr('required');
            }
        }
    }


    // Mandatory free tables: at least one validated line, checked here before the step is left
    // (the server only checked it once the whole form was posted)
    for (const flag of Array.from(y).filter((input) => /^is_freetable_mandatory\[\d+\]$/.test(input.name))) {
        if (flag.value !== '1') {
            continue;
        }
        const tableId = flag.name.match(/\[(\d+)\]/)[1];
        const wrapper = document.querySelector('[id-field="field' + tableId + '"]');
        // A table hidden by an option of another field is not asked for
        if (wrapper !== null && wrapper.style.display === 'none') {
            continue;
        }
        if (document.querySelectorAll('tr[name="data"][id^="line_' + tableId + '_"]').length === 0) {
            mandatory.push(tableId);
            ko++;
        }
    }

    //for textarea
    if (w.length > 0) {
        for (var y = 0; y < w.length; y++) {
            fieldmandatory = w[y].required;
            var fieldname = w[y].name;
            var fieldid = w[y].id;

            var textarea = w[y];
            var res = $('[name=\"' + fieldname + '\"]').closest('[bloc-id]').css('display');
            //hack for tinymce

            if (document.querySelector('div[id-field=\"' + fieldid + '\"] > .tox-tinymce') !== null) {
                if (document.querySelector('div[id-field=\"' + fieldid + '\"] > .tox-tinymce').classList.contains('required')) {
                    fieldmandatory = true;
                }
            }
            const richtextarea = document.querySelector('textarea[id=\"' + fieldid + '\"]');
            const nextDiv = richtextarea.nextElementSibling;

            if (nextDiv && nextDiv.tagName.toLowerCase() === 'div') {
                if (nextDiv.classList.contains('required')) {
                    fieldmandatory = true;
                }
            }
            if (res != 'none'
                && fieldmandatory == true) {
                // Editor not ready: fall back to the textarea value (else branch below)
                var richtext = plugin_metademands_getRichtextContent(textarea.id);
                if (richtext !== null) {
                    var contenu = richtext;
                    // Vérifier si le contenu est vide
                    if (contenu.trim().length) {
                        $('[name=\"' + fieldname + '\"]').removeClass('invalid');
                    } else {
                        $('[name=\"' + fieldname + '\"]').addClass('invalid');
                        $('[name=\"' + fieldname + '\"]').attr('required', 'required');
                        $('[name=\"' + fieldname + '\"]').next().css('border', 'solid 1px red');
                        var newfieldname = fieldname.match(/\[(.*?)\]/);

                        if (newfieldname) {
                            mandatory.push(newfieldname[1]);
                        }
                        ko++;
                    }
                } else {
                    var contenu = textarea.value.trim();
                    // Vérifier si le contenu est vide
                    if (contenu.length) {
                        $('[name=\"' + fieldname + '\"]').removeClass('invalid');
                    } else {
                        $('[name=\"' + fieldname + '\"]').addClass('invalid');
                        $('[name=\"' + fieldname + '\"]').attr('required', 'required');
                        var newfieldname = fieldid.match(/\[(.*?)\]/);
                        if (newfieldname) {
                            mandatory.push(newfieldname[1]);
                        }
                        ko++;
                    }
                }
            }
        }
    }
    //for select
    if (z.length > 0) {
        for (i = 0; i < z.length; i++) {
            fieldmandatory = z[i].required;
            // If a field is empty...
            isnumber = z[i].getAttribute('isnumber');
            ismultiplenumber = z[i].getAttribute('ismultiplenumber');
            minimal_mandatory = z[i].getAttribute('minimal_mandatory');
            var fieldname = z[i].name;
            var idfield = fieldname.replace(/[\[\]]/g, '')
            var visible = $('[id-field=\"' + idfield + '\"]').css('display');

            if (fieldname.endsWith('-dropdown')) {
                if (fieldmandatory == true) {
                    const realName = fieldname.replace(/-dropdown$/, '');
                    const hiddenInput = document.querySelector('[name="' + realName + '"]');
                    const realValue = hiddenInput ? hiddenInput.value : '';
                    const res = $('[name="' + fieldname + '"]').closest('[bloc-id]').css('display');
                    if (res != 'none' && (realValue === '' || realValue === '0' || parseInt(realValue) === 0)) {
                        $('[name="' + fieldname + '"]').addClass('invalid');
                        $('[name="' + fieldname + '"]').attr('required', 'required');
                        const newfieldname = realName.match(/\[(.*?)\]/);
                        if (newfieldname) {
                            mandatory.push(newfieldname[1]);
                        }
                        ko++;
                    } else {
                        $('[name="' + fieldname + '"]').removeClass('invalid');
                        $('[name="' + fieldname + '"]').removeAttr('required');
                    }
                }
                continue;
            }

            if (z[i].value == 0 && isnumber == null
                && ismultiplenumber == null
                && fieldmandatory == true
                && visible != 'none') {
                // add an 'invalid' class to the field:

                var fieldname = z[i].name;

                var res = $('[name=\"' + fieldname + '\"]').closest('[bloc-id]').css('display');
                if (res != 'none') {
                    $('[name*=\"' + fieldname + '\"]').addClass('invalid');
                    $('[name*=\"' + fieldname + '\"]').attr('required', 'required');
//                                 $('[for=\"' + fieldname + '\"]').css('color', 'red');

                    var newfieldname = fieldname.match(/\[(.*?)\]/);
                    if (newfieldname) {
                        mandatory.push(newfieldname[1]);
                    }
                    ko++;
                } else {
                    $('[name*=\"' + fieldname + '\"]').removeClass('invalid');
                    $('[name*=\"' + fieldname + '\"]').removeAttr('required');
//                                 $('[for=\"' + fieldname + '\"]').css('color', 'unset');
                }
            } else if (isnumber == 'isnumber'
                && ismultiplenumber == null
                && fieldmandatory == true) {
                // add an 'invalid' class to the field:
                var fieldname = z[i].name;
                var res = $('[name=\"' + fieldname + '\"]').closest('[bloc-id]').css('display');
                if (res != 'none' && parseInt(z[i].value) < parseInt(minimal_mandatory)) {
                    $('[name=\"' + fieldname + '\"]').addClass('invalid');
                    $('[name=\"' + fieldname + '\"]').attr('required', 'required');
                    var newfieldname = fieldname.match(/\[(.*?)\]/);
                    if (newfieldname) {
                        mandatory.push(newfieldname[1]);
                    }
                    ko++;
                } else {
                    $('[name=\"' + fieldname + '\"]').removeClass('invalid');
                    $('[name=\"' + fieldname + '\"]').removeAttr('required');
                }
            } else if (z[i].value == 0
                && ismultiplenumber == 'ismultiplenumber'
                && fieldmandatory == true) {
                // add an 'invalid' class to the field:
                var fieldname = z[i].name;
                var newfieldname = fieldname.match(/^(.*?)\[\w+\]/)[0];

                var numbers = document.querySelectorAll('[name*=\"' + newfieldname + '\"]');
                var check = false;
                for (var n = 0; n < numbers.length; n++) {
                    var myval = $('[name*=\"' + numbers[n].name + '\"]').children('option:selected').val();
                    if (myval > 0) {
                        check = true;
                        break;
                    }
                }

                if (check) {
                    $('[name*=\"' + newfieldname + '\"]').removeClass('invalid');
                    $('[name*=\"' + newfieldname + '\"]').removeAttr('required');
                    //                              $('[for*=\"' + fieldname + '\"]').css('color', 'unset');
                } else {
                    $('[name*=\"' + newfieldname + '\"]').addClass('invalid');
                    $('[name*=\"' + newfieldname + '\"]').attr('required', 'required');
                    //                              $('[for*=\"' + fieldname + '\"]').css('color', 'red');
                    var mandfieldname = fieldname.match(/\[(.*?)\]/);
                    if (mandfieldname) {
                        mandatory.push(mandfieldname[1]);
                    }
                    ko++;
                }
            } else {
                z[i].classList.remove('invalid');
            }
        }
    }

    if (ko > 0 && metademandparams.edit_model == 0) {
        valid = false;

        const fields_mandatory = mandatory.filter(element => element !== '' && element !== null && element !== undefined);
        const fields_mandatory_regex = mandatory_regex.filter(element => element !== '' && element !== null && element !== undefined);

        const fields_mandatory_unique = fields_mandatory.filter((element, index) => fields_mandatory.indexOf(element) === index);
        const fields_mandatory_unique_regex = fields_mandatory_regex.filter((element, index) => fields_mandatory_regex.indexOf(element) === index);

        fields_mandatory_unique.sort((a, b) => a - b);
        //json_all_meta_fields
        // The labels are text: the dialog of alert() renders its message as HTML
        const escapeLabel = (label) => String(label).replace(/[&<>"']/g, (c) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        }[c]));
        var alert_mandatory_fields = [];
        $.each(fields_mandatory_unique, function (k, v) {
            $.each(metademandparams.json_all_meta_fields, function (key, value) {
                if (v == key) {
                    alert_mandatory_fields.push(escapeLabel(value));
                }
            });
        });
        $.each(fields_mandatory_unique_regex, function (k, v) {
            $.each(metademandparams.json_all_meta_fields, function (key, value) {
                if (v == key) {
                    alert_mandatory_fields.push(metademandparams.msg_regex + " : " + escapeLabel(value));
                }
            });
        });
        alert_mandatory_fields_list = alert_mandatory_fields.join('<br> ');
        alert_msg = metademandparams.msg + ' : <br><br>' + alert_mandatory_fields_list;
        alert(alert_msg);
    }
    return valid;
}

/**
 * Titles of #nextBtn by kind, rendered by templates/wizard/form_nav_buttons.html.twig
 * from Wizard::getButtonTitles(): {before: icon class, label: text, after: icon class}.
 */
function plugin_metademands_wizard_getNextBtnTitles(btn)
{
    try {
        return JSON.parse(btn.dataset.mdTitles || '{}');
    } catch (e) {
        return {};
    }
}

/**
 * Set the title of #nextBtn from its kind: the icons are created as elements and the
 * label as text, no markup is injected.
 */
function plugin_metademands_wizard_setNextBtnTitle(kind)
{
    const btn = document.getElementById('nextBtn');
    if (btn === null) {
        return;
    }
    const title = plugin_metademands_wizard_getNextBtnTitles(btn)[kind];
    if (title === undefined) {
        return;
    }
    const icon = function (css_class) {
        const i = document.createElement('i');
        i.className = css_class;
        return i;
    };
    const parts = [];
    if (title.before) {
        parts.push(icon(title.before), '\u00a0');
    }
    parts.push(title.label);
    if (title.after) {
        parts.push('\u00a0', icon(title.after));
    }
    btn.replaceChildren(...parts);
    btn.dataset.mdTitleKind = kind;
}

/**
 * Whether #nextBtn currently shows the same title as the given kind. Two kinds may
 * share a title ("Save & Post" is both the submit title and the one of the fields
 * which trigger a task): the titles are compared, as the legacy innerHTML check did.
 */
function plugin_metademands_wizard_nextBtnHasTitle(kind)
{
    const btn = document.getElementById('nextBtn');
    if (btn === null) {
        return false;
    }
    const titles = plugin_metademands_wizard_getNextBtnTitles(btn);
    const current = titles[btn.dataset.mdTitleKind];
    const expected = titles[kind];
    return current !== undefined && expected !== undefined
        && current.before === expected.before
        && current.label === expected.label
        && current.after === expected.after;
}

function plugin_metademands_wizard_showTab(firstnumTab, metademandparams, metademandconditionsparams)
{
    // This function will display the specified tab of the form...

    if (metademandconditionsparams.use_condition == true) {
        if (metademandconditionsparams.show_rule == 2) {
            if (plugin_metademands_wizard_nextBtnHasTitle('conditions_submit')) {
                document.getElementById('nextBtn').style.display = 'none';
            }
        }

        plugin_metademands_wizard_checkConditions(metademandconditionsparams);
    }

    if (metademandparams.use_as_step == 1) {
        var x = document.getElementsByClassName('tab-step');
        // var x = {};
        //
        // for (var i = 0; i < tabs.length; i++) {
        //     x[i + 1] = tabs[i];
        // }
    } else {
        var x = document.getElementsByClassName('tab-nostep');
    }


    //First loading of first tab
    // "Previous" goes back to any tab before, the start tab of a step form included: the tabs the
    // previous actors filled are consulted read only (data-md-locked), firstnumTab only tells
    // where the actor starts
    if (metademandparams.currentTab == 0) {
        document.getElementById('prevBtn').style.display = 'none';
    } else {
        document.getElementById('prevBtn').style.display = 'inline';
    }
    if (typeof x[metademandparams.currentTab] !== 'undefined') {
        x[metademandparams.currentTab].style.display = 'block';
        plugin_metademands_wizard_resizeLockedEditors(x[metademandparams.currentTab]);
    }

    // A request already sent is no draft of the actor
    if (metademandparams.updatestepform == 1) {
        if (document.getElementById('button_save_draft') != null) {
            document.getElementById('button_save_draft').style.display = 'none';
        }
    }

    if (metademandparams.currentTab == 0) {
        document.getElementById('prevBtn').style.display = 'none';
    }


    plugin_metademands_wizard_setNextBtnTitle('next');

    if (metademandparams.currentTab == (x.length - 1)) {
        if (metademandparams.seeform == 0) {
            plugin_metademands_wizard_setNextBtnTitle('submit');
        } else {
            document.getElementById('nextBtn').style.display = 'none';
        }
    }

    //... and run a function that will display the correct step indicator:
    if (metademandparams.use_as_step == 1) {
        plugin_metademands_wizard_displayStepButton(metademandparams);
        plugin_metademands_wizard_displayStepMsg(metademandparams);
        plugin_metademands_wizard_refreshStepTabs(metademandparams);
    }
}

function plugin_metademands_wizard_displayStepButton(metademandparams)
{

    //for next user button change
    if (typeof metademandparams !== 'undefined') {
        var x = document.getElementsByClassName('tab-step');
        // var x = {};
        //
        // for (var i = 0; i < tabs.length; i++) {
        //     x[i + 1] = tabs[i];
        // }

        const asArray = Array.from(x);
        const current = asArray.findIndex(e => e.style.display == 'block');

        let nextTab = current + 1;

        while (nextTab < x.length && x[nextTab].firstChild.style.display == 'none') {
            nextTab = nextTab + 1;
        }

        // The next tab is the one of another actor: "Next" hands the request over (the same rule
        // as plugin_metademands_wizard_nextBtn()), the request is created only when none is left
        const boundary = plugin_metademands_wizard_stepBoundary(x, metademandparams);
        const forwards = nextTab >= boundary && boundary < x.length;
        // A tab a previous actor filled, or any tab before the start (the information of the form),
        // consulted only: "Next" moves on to the start at most (plugin_metademands_wizard_nextBtn())
        const start = plugin_metademands_wizard_stepStart(x, metademandparams);
        const consulted = plugin_metademands_wizard_isLockedTab(x[current]) || current < start;
        // The change option hands the request over from a tab the actor fills only
        const editable = !consulted;

        if (metademandparams.seeform == 0) {
            document.getElementById('nextBtn').style.display = 'inline';
            if (consulted) {
                plugin_metademands_wizard_setNextBtnTitle('next');
                document.getElementById('nextBtn2').style.display = 'none';
            } else if (nextTab >= x.length && !forwards) {
                plugin_metademands_wizard_setNextBtnTitle('submit');
            } else {
                if (forwards) {
                    plugin_metademands_wizard_setNextBtnTitle('submitstep');
                    document.getElementById('nextBtn2').style.display = 'none';
                } else if (metademandparams.changestepbystepoption && editable) {
                    plugin_metademands_wizard_setNextBtnTitle('submitstep');
                    document.getElementById('nextBtn2').style.display = 'inline';
                } else {
                    plugin_metademands_wizard_setNextBtnTitle('next');
                    document.getElementById('nextBtn2').style.display = 'none';
                }
            }
        } else {
            document.getElementById('nextBtn').style.display = 'none';
        }
    }
}

function plugin_metademands_wizard_displayStepMsg(metademandparams)
{
    // This function removes the 'active' class of all steps...
    var i, x = document.getElementsByClassName('step_wizard');
    for (i = 0; i < x.length; i++) {
        x[i].className = x[i].className.replace(' active', '');
    }
    //... and adds the 'active' class on the current step:

    if (x[metademandparams.currentTab] != undefined && x[metademandparams.currentTab].className) {
        x[metademandparams.currentTab].className += ' active';
    }

    var x = document.getElementsByClassName('tab-step');
    // var x = {};
    //
    // for (var i = 0; i < tabs.length; i++) {
    //     x[i + 1] = tabs[i];
    // }

    let bloc = x[metademandparams.currentTab].firstChild.getAttribute('bloc-id');
    let id_bloc = parseInt(bloc.replace('bloc', ''));

    $(document).ready(function () {
        $.ajax({
            url: metademandparams.root_doc + '/ajax/getNextMessage.php',
            type: 'POST',
            data:
                {
                    '_glpi_csrf_token': metademandparams.token,
                    plugin_metademands_metademands_id: metademandparams.id,
                    block_id: id_bloc
            },
            success: function (response) {
                if (response.length == 0) {
                    document.getElementById('nextMsg').style.display = 'none';
                } else {
                    document.getElementById('nextMsg').style.display = 'block';
                    document.getElementById('nextMsg').innerHTML = response;
                }
            },
            error: function (xhr, status, error) {
                // console.log(xhr);
                // console.log(status);
                // console.log(error);
            }
        });
    });
}

function plugin_metademands_wizard_checkConditions(metademandconditionsparams)
{

    var formDatas;

    if (metademandconditionsparams.show_rule != 1) {
        formDatas = $('#wizard_form').serializeArray();

        if (typeof tinyMCE !== 'undefined' && metademandconditionsparams.use_richtext) {
            for (let i = 0; i < metademandconditionsparams.richtext_ids.length; i++) {
                let field = 'field' + metademandconditionsparams.richtext_ids[i];

                // Editor not ready: the serialized textarea value stays in formDatas
                let content = plugin_metademands_getRichtextContent(field);
                if (content !== null) {
                    let name = 'field[' + metademandconditionsparams.richtext_ids[i] + ']';
                    formDatas.push({
                        name: name,
                        value: content
                    });
                }
            }
        }

        $.ajax({
            url: metademandconditionsparams.root_doc + '/ajax/condition.php',
            type: 'POST',
            dataType: 'JSON',
            data: formDatas,
            success: function (response) {
                const btn = document.getElementById('nextBtn');

                if (!plugin_metademands_wizard_nextBtnHasTitle('conditions_submit')) {
                    return;
                }

                const valid_condition = Boolean(response);
                const shouldShow = (metademandconditionsparams.show_button == 1) ? !valid_condition : valid_condition;
                btn.style.display = shouldShow ? 'inline' : 'none';
            },
            error: function (xhr, status, error) {
                console.log(xhr);
                console.log(status);
                console.log(error);
            }
        });
    }

}


async function plugin_metademands_wizard_nextBtn(n, firstnumTab, metademandparams, metademandconditionsparams, ischangestepbystepoption)
{

    // This function will figure out which tab to display
    if (metademandparams.use_as_step == 1) {
        var x = document.getElementsByClassName('tab-step');
        // var x = {};
        //
        // for (var i = 0; i < tabs.length; i++) {
        //     x[i + 1] = tabs[i];
        // }
    } else {
        var x = document.getElementsByClassName('tab-nostep');
    }

    // Exit the function if any field in the current tab is invalid:
    if (n == 1 && !plugin_metademands_wizard_validateForm(metademandparams)) {
        return false;
    }

    if (metademandparams.useconfirm > 0
        && metademandparams.edit_model == 0
            && metademandparams.use_as_step == 1) {
        const currentBlocAttr = x[metademandparams.currentTab]?.firstChild?.getAttribute('bloc-id');
        const id_bloc = currentBlocAttr ? parseInt(currentBlocAttr.replace('bloc', '')) : 0;
        const div = document.querySelector('[bloc-id="bloc' + id_bloc + '"]');

        if (!plugin_metademands_wizard_stepHasInput(div)) {
            const confirmation = await showBootstrapConfirmationModal(metademandparams.confirmmsg);
            if (!confirmation) {
                return false;
            }
        }
    }
    // Step by step, judged before leaving the tab on what the browser shows, as the server judges
    // the route (Step::getRoute()): the boundary is the first tab of another actor after the start
    const step_mode = metademandparams.use_as_step == 1;
    const leaving = metademandparams.currentTab;
    const boundary = step_mode ? plugin_metademands_wizard_stepBoundary(x, metademandparams) : x.length;
    // The change option hands the request over from a tab the actor fills only, never from a tab a
    // previous actor filled
    const leaving_editable = step_mode
        && !plugin_metademands_wizard_isLockedTab(x[leaving])
        && leaving >= plugin_metademands_wizard_stepStart(x, metademandparams);

    // Increase or decrease the current tab by 1:
    let nextTab = metademandparams.currentTab + n;
    // Hide the current tab:
    if (x[metademandparams.currentTab] !== undefined) {
        x[metademandparams.currentTab].style.display = 'none';
    }

    // Increase or decrease the current tab by 1:

    metademandparams.currentTab = metademandparams.currentTab + n;

    let create = false;
    let createNow = false;

    if (metademandparams.use_as_step == 1) {
        var finded = false;

        while (finded == false) {
            if (true) {
                if (x[metademandparams.currentTab] == undefined || x[metademandparams.currentTab].firstChild == undefined) {
                    createNow = true;
                    finded = true;
                } else {
                    if (x[metademandparams.currentTab].firstChild.style.display != 'none') {
                        finded = true;
                        nextTab = metademandparams.currentTab + n;
                        while (nextTab >= firstnumTab && nextTab < x.length && x[nextTab].firstChild.style.display == 'none') {
                            nextTab = nextTab + n;
                        }
                        if (nextTab >= x.length) {
                            create = true;
                        }
                    } else {
                        metademandparams.currentTab = metademandparams.currentTab + n;
                    }
                }
            } else {
                finded = true;
            }
        }
    }

    // From a tab consulted only (filled by a previous actor, or before the start: the information of the
    // form), "Next" goes to the start of the actor at most, shown even when its block is hidden as on
    // loading (plugin_metademands_wizard_findFirstTab()): neither handed over nor created from there
    if (step_mode && n > 0) {
        const start = plugin_metademands_wizard_stepStart(x, metademandparams);
        if ((plugin_metademands_wizard_isLockedTab(x[leaving]) || leaving < start)
            && (createNow || metademandparams.currentTab >= boundary || metademandparams.currentTab >= x.length)) {
            metademandparams.currentTab = start;
            createNow = false;
        }
    }

    // The tab of another actor reached: the request is handed over there. The end of the form creates
    // the request only when no such tab is left on the way.
    let forward_tab = null;
    if (step_mode && boundary < x.length
        && (metademandparams.currentTab >= boundary || createNow)) {
        forward_tab = boundary;
    }

    // if you have reached the end of the form...
    if (forward_tab === null && (metademandparams.currentTab >= x.length || createNow)) {
        document.getElementById('nextBtn').style.display = 'none';
        // ... the form gets submitted:
        if (typeof tinyMCE !== 'undefined') {
            tinyMCE.triggerSave();
        }
        jQuery('.resume_builder_input').trigger('change');
        $('select[id$=\"_to\"] option').each(function () {
            $(this).prop('selected', true);
        });
        $('#ajax_loader').show();
        let arrayDatas = $('#wizard_form').serializeArray();
        arrayDatas.push({name: 'save_form', value: true});
        arrayDatas.push({name: 'step', value: 2});
        arrayDatas.push({name: 'form_name', value: metademandparams.nameform});

        if (metademandparams.seesummary == 1) {
            $.ajax({
                url: metademandparams.root_doc + '/ajax/createmetademands.php?metademands_id=' + metademandparams.id + '&step=2' + metademandparams.paramUrl,
                type: 'POST',
                datatype: 'html',
                data: $('#wizard_form').serializeArray(),
                success: function (response) {
                    $('#ajax_loader').hide();
                    $('.md-wizard').append(response);
                },
                error: function (xhr, status, error) {
                    // console.log(xhr);
                    // console.log(status);
                    // console.log(error);
                }
            });
            //add to basket
        } else if (metademandparams.is_order == 1) {

            $.ajax({
                url: metademandparams.root_doc + '/ajax/addtobasket.php?metademands_id=' + metademandparams.id + '&step=2' + metademandparams.paramUrl,
                type: 'POST',
                datatype: 'html',
                data: $('#wizard_form').serializeArray(),
                success: function (response) {
                    if (response != 1) {
                        window.location.href = metademandparams.root_doc + '/front/wizard.form.php?metademands_id=' + metademandparams.id + '&step=2';
                    } else {
                        location.reload();
                    }
                },
                error: function (xhr, status, error) {
                    // console.log(xhr);
                    // console.log(status);
                    // console.log(error);
                }
            });
        } else {
            $.ajax({
                url: metademandparams.root_doc + '/ajax/addform.php',
                type: 'POST',
                datatype: 'html',
                data: arrayDatas,
                success: function (response) {
                    if (response != 1) {
                        $.ajax({
                            url: metademandparams.root_doc + '/ajax/createmetademands.php?' + metademandparams.paramUrl,
                            type: 'POST',
                            data: arrayDatas,
                            success: function (response) {
                                if (response != 1) {
                                    window.location.href = metademandparams.root_doc + '/front/wizard.form.php?metademands_id=' + metademandparams.id + '&step=create_metademands';
                                } else {
                                    location.reload();
                                }
                            },
                            error: function (xhr, status, error) {
                                // console.log(xhr);
                                // console.log(status);
                                // console.log(error);
                            }
                        });
                    } else {
                        location.reload();
                    }
                },
                error: function (xhr, status, error) {
                    // console.log(xhr);
                    // console.log(status);
                    // console.log(error);
                }
            });
        }

        return false;
    }

    if (metademandparams.use_as_step == 1
        && typeof metademandparams !== 'undefined') {
        // The change option: the main button hands the request over at the next tab, one of the actor
        // up to the boundary, from a tab he fills
        if (forward_tab === null
            && x[metademandparams.currentTab] !== undefined
            && metademandparams.changestepbystepoption
            && !ischangestepbystepoption
            && leaving_editable) {
            forward_tab = metademandparams.currentTab;
        }
        if (forward_tab !== null) {
            metademandparams.currentTab = forward_tab;
        }

        if (x[metademandparams.currentTab] !== undefined) {
            let bloc = x[metademandparams.currentTab].firstChild.getAttribute('bloc-id');
            let id_bloc = parseInt(bloc.replace('bloc', ''));

            document.querySelectorAll('a[id^=\"ablock\"]').forEach(a => a.classList.remove('active'));
            document.getElementById('ablock' + id_bloc)?.classList.add('active');
            if (document.querySelector('.scrollable-tabs')) {
                document.querySelector('.scrollable-tabs').scrollBy({left: 150, behavior: 'smooth'});
            }

            if (forward_tab !== null) {
                if (typeof tinyMCE !== 'undefined') {
                    tinyMCE.triggerSave();
                }
                jQuery('.resume_builder_input').trigger('change');
                $('select[id$=\"_to\"] option').each(function () {
                    $(this).prop('selected', true);
                });
                let arrayDatas = $('#wizard_form').serializeArray();
                arrayDatas.push({name: 'block_id', value: id_bloc});
                arrayDatas.push({name: 'action', value: 'nextUser'});
                arrayDatas.push({name: 'form_name', value: metademandparams.nameform});
                arrayDatas.push({name: 'update_stepform', value: metademandparams.updatestepform});

                // The server may refuse to hand the request over: the tab left is shown again, with
                // the answers of the actor as he entered them
                const back = () => plugin_metademands_wizard_backToTab(
                    leaving,
                    firstnumTab,
                    metademandparams,
                    metademandconditionsparams,
                );
                if (metademandparams.havenextuser == true && ischangestepbystepoption == false) {
                    plugin_metademands_wizard_showStep(metademandparams.root_doc, arrayDatas, back);
                    return false;
                } else {
                    plugin_metademands_wizard_nextUser(metademandparams.root_doc, arrayDatas, back);
                }
            }
        } else {
            location.href = metademandparams.root_doc + '/front/wizard.form.php';
        }
    }
}

/**
 * Show again the tab "Next" left, once the server refused to hand the request over (Step::showStep(),
 * Step::nextUser()): the answers of the actor are still in the page.
 *
 * @param {number} leaving    index of the .tab-step left
 * @param {number} firstnumTab
 * @param {Object} metademandparams
 * @param {Object} metademandconditionsparams
 */
function plugin_metademands_wizard_backToTab(leaving, firstnumTab, metademandparams, metademandconditionsparams)
{
    const tabs = document.getElementsByClassName(metademandparams.use_as_step == 1 ? 'tab-step' : 'tab-nostep');
    if (tabs[metademandparams.currentTab] !== undefined) {
        tabs[metademandparams.currentTab].style.display = 'none';
    }
    metademandparams.currentTab = leaving;
    const block = plugin_metademands_wizard_tabBlock(tabs[leaving]);
    document.querySelectorAll('a[id^="ablock"]').forEach(a => a.classList.remove('active'));
    if (block !== null) {
        document.getElementById('ablock' + block)?.classList.add('active');
    }
    plugin_metademands_wizard_showTab(firstnumTab, metademandparams, metademandconditionsparams);
}

/**
 * Fit the rich text editors of a block a previous actor filled to their answer once its tab is shown:
 * measured while the tab was hidden, the height may be wrong, and nothing scrolls in an inert block.
 *
 * @param {Element} tab a .tab-step
 */
function plugin_metademands_wizard_resizeLockedEditors(tab)
{
    if (typeof tinyMCE === 'undefined' || !plugin_metademands_wizard_isLockedTab(tab)) {
        return;
    }
    tab.querySelectorAll('textarea[id]').forEach(textarea => {
        tinyMCE.get(textarea.id)?.execCommand('mceAutoResize');
    });
}

/**
 * Open the wizard at the tab the actor starts at: the block of the step form he holds, as the
 * server set it (Wizard::getDefaultParams()), the first tab otherwise.
 *
 * @param {number|string} block_id
 * @param {Object} metademandparams
 * @returns {number} the index of that tab, window.firstnumTab
 */
function plugin_metademands_wizard_findFirstTab(block_id, metademandparams)
{
    if (metademandparams.use_as_step == 1 && parseInt(block_id, 10) > 0) {
        const tabs = document.getElementsByClassName('tab-step');
        for (let t = 0; t < tabs.length; t++) {
            if (plugin_metademands_wizard_tabBlock(tabs[t]) === parseInt(block_id, 10)) {
                metademandparams.currentTab = t;
                break;
            }
        }
    }

    return metademandparams.currentTab;
}

function plugin_metademands_wizard_prevBtn(n, firstnumTab, metademandparams, metademandconditionsparams)
{

    var firstnumTab = 0;
    // This function will figure out which tab to display
    if (metademandparams.use_as_step == 1) {
        var x = document.getElementsByClassName('tab-step');
        // var x = {};
        //
        // for (var i = 0; i < tabs.length; i++) {
        //     x[i + 1] = tabs[i];
        // }
    } else {
        var x = document.getElementsByClassName('tab-nostep');
    }

    // Increase or decrease the current tab by 1:
    let nextTab = metademandparams.currentTab + n;
    // Hide the current tab:
    if (x[metademandparams.currentTab] !== undefined) {
        x[metademandparams.currentTab].style.display = 'none';
    }

    // Increase or decrease the current tab by 1:
    if (metademandparams.currentTab >= 1) {
        metademandparams.currentTab = metademandparams.currentTab + n;
    }

    if (metademandparams.use_as_step == 1) {
        if (metademandparams.currentTab >= 1) {
            var finded = false;
            while (finded == false) {
                if (true) {
                    if (x[metademandparams.currentTab] == undefined || x[metademandparams.currentTab].firstChild == undefined) {
                        finded = true;
                    } else {
                        if (x[metademandparams.currentTab].firstChild.style.display != 'none') {
                            finded = true;
                            nextTab = metademandparams.currentTab + n;
                            while (nextTab >= firstnumTab && nextTab < x.length && x[nextTab].firstChild.style.display == 'none') {
                                nextTab = nextTab + n;
                            }
                        } else {
                            metademandparams.currentTab = metademandparams.currentTab + n;
                        }
                    }
                } else {
                    finded = true;
                }
            }
        }


        if (x[metademandparams.currentTab] !== undefined) {
            let bloc = x[metademandparams.currentTab].firstChild.getAttribute('bloc-id');
            let id_bloc = parseInt(bloc.replace('bloc', ''));

            document.querySelectorAll('a[id^=\"ablock\"]').forEach(a => a.classList.remove('active'));
            document.getElementById('ablock' + id_bloc)?.classList.add('active');
            if (document.querySelector('.scrollable-tabs')) {
                document.querySelector('.scrollable-tabs').scrollBy({left: -150, behavior: 'smooth'});
            }

            plugin_metademands_wizard_showTab(firstnumTab, metademandparams, metademandconditionsparams);
        } else {
            location.href = metademandparams.root_doc + '/front/wizard.form.php';
        }
    }
}

/**
 * Hand the request over without the "Next recipient" modal (ajax/nextUser.php).
 *
 * @param {string}   root_doc
 * @param {Array}    arrayDatas the wizard, serialized
 * @param {Function} [back]     shows the tab left again when the server refuses (Step::nextUser()):
 *                              the answers stay in the page, the message telling why is displayed
 */
function plugin_metademands_wizard_nextUser(root_doc, arrayDatas, back)
{
    $.ajax(
        {
            type: 'POST',
            url: root_doc + '/ajax/nextUser.php',
            data: arrayDatas,
            dataType: 'JSON',
            success: function (ret) {

                if (ret == 0) {
                    location.href = root_doc + '/front/wizard.form.php';
                } else if (typeof back === 'function') {
                    if (typeof window.displayAjaxMessageAfterRedirect === 'function') {
                        window.displayAjaxMessageAfterRedirect();
                    }
                    back();
                } else {
                    window.location.reload();
                }
            },
            error: function () {
                // A forwarding the server refused (403): the page shows why once reloaded, instead of
                // leaving the tab hidden with nothing displayed
                window.location.reload();
            }
        }
    );
}

/**
 * Open the "Next recipient" modal (ajax/showStep.php).
 *
 * @param {string}   root_doc
 * @param {Array}    arrayDatas the wizard, serialized
 * @param {Function} [back]     shows the tab left again when the server answers with the alert of the
 *                              setup instead of the modal (Step::showStep()), the alert kept in view
 */
function plugin_metademands_wizard_showStep(root_doc, arrayDatas, back)
{
    $.ajax(
        {
            type: 'POST',
            url: root_doc + '/ajax/showStep.php',
            data: arrayDatas,
            dataType: 'JSON',
            success: function (response) {
                try {
                    // For modern browsers except IE:
                    var event = new Event('show.bs.modal');
                } catch (err) {
                    // If IE 11 (or 10 or 9...?) do it this way:

                    // Create the event.
                    var event = document.createEvent('Event');
                }
                $('#modalgroupspan').html(response);
                // ajax/showStep.php returns the HTML alone, whose scripts .html() already ran:
                // the eval only applies to a response holding a separate script, which needs
                // the nonce of the page under the Content Security Policy
                if (typeof response.js === 'string') {
                    $.globalEval(response.js, {nonce: CFG_GLPI.csp_nonce});
                }
                const span = document.getElementById('modalgroupspan');
                if (typeof back === 'function' && span !== null && span.querySelector('#modalgroup') === null) {
                    // Refused: no modal, the tab left comes back under the alert
                    back();
                    span.scrollIntoView({block: 'nearest'});
                    return;
                }
                $('#modalgroup').modal('show');
                document.dispatchEvent(event);
            },
            error: function () {
                // A forwarding the server refused (403): the page shows why once reloaded
                window.location.reload();
            }

        }
    );

}

/**
 * Returns true when at least one *visible* field of the given block holds a
 * user-entered value. Fields located in a collapsed sub-block (bloc-id in
 * display:none) are ignored, so a hidden dropdown keeping its default value no
 * longer prevents the "no value entered" confirmation popup from showing.
 * Mirrors the visibility filter of plugin_metademands_wizard_validateForm().
 *
 * @param {Element|null} div block wrapper ([bloc-id="blocN"]) to inspect
 * @returns {boolean}
 */
function plugin_metademands_wizard_stepHasInput(div)
{
    // Block not found: keep previous behaviour (do not prompt, let navigation proceed).
    // The information of the form has nothing to fill (Fields/Forminformation.php), nor a block
    // a previous actor filled, consulted read only.
    if (!div || div.hasAttribute('data-md-form-information') || div.closest('[data-md-locked]') !== null) {
        return true;
    }

    let hasInput = false;
    div.querySelectorAll('input, select, textarea').forEach(input => {
        // Skip fields sitting in a hidden (collapsed) sub-block
        const bloc = input.closest('[bloc-id]');
        if (!bloc || bloc.style.display === 'none') {
            return;
        }

        if ((input.type === 'checkbox' || input.type === 'radio') && input.checked) {
            hasInput = true;
        } else if (input.tagName === 'SELECT') {
            const isYesNo = input.classList.contains('yesno');
            const value = input.value;

            if ((isYesNo && value === '2') || (!isYesNo && (value !== '0' && value !== ''))) {
                hasInput = true;
            }
        } else if (input.tagName === 'TEXTAREA') {
            let value = input.value;

            if (window.tinymce && tinymce.get(input.id)) {
                value = tinymce.get(input.id).getContent({ format: 'text' });
            }

            if (value.trim() !== '') {
                hasInput = true;
            }
        }
    });

    return hasInput;
}

function showBootstrapConfirmationModal(message)
{
    return new Promise((resolve) => {
        const modalElement = document.getElementById('confirmationModal');
        const modalBody = modalElement.querySelector('.modal-body');
        const yesBtn = modalElement.querySelector('#confirmYes');
        const noBtn = modalElement.querySelector('#confirmNo');

        modalBody.textContent = message;

        const modal = new bootstrap.Modal(modalElement);
        modal.show();

        const cleanup = () => {
            yesBtn.removeEventListener('click', onYes);
            noBtn.removeEventListener('click', onNo);
        };

        const onYes = () => {
            cleanup();
            resolve(true);
        };
        const onNo = () => {
            cleanup();
            resolve(false);
        };

        yesBtn.addEventListener('click', onYes);
        noBtn.addEventListener('click', onNo);
    });
}

function updateActiveTab(rank)
{
    document.querySelectorAll('a[id^=\"ablock\"]').forEach(a => a.classList.remove('active'));
    document.querySelectorAll('div[id^=\"block\"]').forEach(div => div.classList.remove('active'));

    document.getElementById('ablock' + rank)?.classList.add('active');
    $('div[id^=\"block\"]').hide();
    $('#block' + rank).show();

    document.getElementById('ablock' + rank)?.scrollIntoView({behavior: 'smooth', inline: 'center', block: 'nearest'});
}

/**
 * Rank of the block a .tab-step holds.
 *
 * @param {Element|undefined} tab
 * @returns {?number}
 */
function plugin_metademands_wizard_tabBlock(tab)
{
    const bloc = tab?.firstChild?.getAttribute?.('bloc-id');
    return bloc ? parseInt(bloc.replace('bloc', ''), 10) : null;
}

/**
 * Whether a .tab-step holds a block a previous actor of the step form filled: consulted in place,
 * read only (data-md-locked, set by templates/wizard/form_blocks.html.twig). Nothing of it is
 * validated, and "Next" from it never hands the request over.
 *
 * @param {Element|undefined} tab
 * @returns {boolean}
 */
function plugin_metademands_wizard_isLockedTab(tab)
{
    return tab instanceof Element && tab.hasAttribute('data-md-locked');
}

/**
 * Index of the .tab-step the actor starts at: the block of the step form he holds, as the server
 * computed it (step_start_block, Step::getRoute()), the first tab of a new request. The tabs
 * before it are the locked ones.
 *
 * @param {HTMLCollectionOf<Element>} tabs
 * @param {Object} metademandparams
 * @returns {number}
 */
function plugin_metademands_wizard_stepStart(tabs, metademandparams)
{
    const start_block = parseInt(metademandparams.step_start_block ?? metademandparams.block_id, 10) || 0;
    if (start_block > 0) {
        for (let t = 0; t < tabs.length; t++) {
            if (plugin_metademands_wizard_tabBlock(tabs[t]) === start_block) {
                return t;
            }
        }
    }
    return 0;
}

/**
 * Index of the first .tab-step the current actor cannot open: the first displayed block after
 * the one they start on (the block a step form resumes on, the first one otherwise) that is not
 * among their step blocks (listStepBlock). That is where "Next" hands the form over to the next
 * actor (plugin_metademands_wizard_nextBtn()), so neither it nor the blocks after it may be
 * opened from the tab bar.
 *
 * @param {HTMLCollectionOf<Element>} tabs
 * @param {Object} metademandparams
 * @returns {number} tabs.length when every block is reachable
 */
function plugin_metademands_wizard_stepBoundary(tabs, metademandparams)
{
    const list = (metademandparams.listStepBlock ?? []).map(Number);
    const start = plugin_metademands_wizard_stepStart(tabs, metademandparams);
    for (let t = start + 1; t < tabs.length; t++) {
        if (tabs[t]?.firstChild?.style.display === 'none') {
            continue;
        }
        if (!list.includes(plugin_metademands_wizard_tabBlock(tabs[t]))) {
            return t;
        }
    }
    return tabs.length;
}

/**
 * Grey out the tabs of the blocks the current actor cannot open (see
 * plugin_metademands_wizard_stepBoundary()), and mark those the previous actors filled: they stay
 * clickable, consulted read only.
 *
 * @param {Object} metademandparams
 */
function plugin_metademands_wizard_refreshStepTabs(metademandparams)
{
    const tabs = document.getElementsByClassName('tab-step');
    const boundary = plugin_metademands_wizard_stepBoundary(tabs, metademandparams);
    for (let t = 0; t < tabs.length; t++) {
        const link = document.getElementById('ablock' + plugin_metademands_wizard_tabBlock(tabs[t]));
        if (link === null) {
            continue;
        }
        const read_only = plugin_metademands_wizard_isLockedTab(tabs[t]);
        if (link.classList.contains('md-tab-locked') !== read_only) {
            link.classList.toggle('md-tab-locked', read_only);
        }
        const locked = t >= boundary;
        if (link.classList.contains('disabled') !== locked) {
            link.classList.toggle('disabled', locked);
            if (locked) {
                link.setAttribute('aria-disabled', 'true');
                link.setAttribute('tabindex', '-1');
            } else {
                link.removeAttribute('aria-disabled');
                link.removeAttribute('tabindex');
            }
        }
    }
}

async function plugin_metademands_wizard_goToTab(targetBlockId, firstnumTab, metademandparams, metademandconditionsparams)
{
    if (metademandparams.use_as_step != 1) return;

    const tabs = document.getElementsByClassName('tab-step');

    // Trouver l'index du tab cible à partir du bloc-id
    let targetTabIndex = -1;
    for (let t = 0; t < tabs.length; t++) {
        const blocAttr = tabs[t]?.firstChild?.getAttribute('bloc-id');
        if (blocAttr && parseInt(blocAttr.replace('bloc', '')) === targetBlockId) {
            targetTabIndex = t;
            break;
        }
    }

    // Bloc introuvable, déjà actif, ou caché : on ignore
    if (targetTabIndex === -1 || targetTabIndex === metademandparams.currentTab) return;
    if (tabs[targetTabIndex]?.firstChild?.style.display === 'none') return;
    // A block of a later actor (the supervisor, another group...): only "Next" leads there,
    // by handing the form over
    if (targetTabIndex >= plugin_metademands_wizard_stepBoundary(tabs, metademandparams)) return;

    const goingForward = targetTabIndex > metademandparams.currentTab;

    if (goingForward) {
        // Valider tous les tabs intermédiaires (du tab courant jusqu'au tab cible exclu). A tab a
        // previous actor filled is consulted read only: plugin_metademands_wizard_validateForm()
        // accepts it as it is
        const originalTab = metademandparams.currentTab;
        for (let checkIdx = originalTab; checkIdx < targetTabIndex; checkIdx++) {
            metademandparams.currentTab = checkIdx;
            if (!plugin_metademands_wizard_validateForm(metademandparams)) {
                // Si le tab défaillant n'est pas le tab courant, naviguer vers lui
                if (checkIdx !== originalTab && tabs[originalTab] !== undefined) {
                    tabs[originalTab].style.display = 'none';
                }
                const failingBlocAttr = tabs[checkIdx]?.firstChild?.getAttribute('bloc-id');
                const failingBlockId = failingBlocAttr ? parseInt(failingBlocAttr.replace('bloc', '')) : null;
                if (failingBlockId !== null) {
                    document.querySelectorAll('a[id^="ablock"]').forEach(a => a.classList.remove('active'));
                    document.getElementById('ablock' + failingBlockId)?.classList.add('active');
                    document.getElementById('ablock' + failingBlockId)?.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
                }
                plugin_metademands_wizard_showTab(firstnumTab, metademandparams, metademandconditionsparams);
                return;
            }
        }
        metademandparams.currentTab = originalTab;

        // Confirmation si aucune valeur saisie dans le step courant, que l'acteur remplit
        if (metademandparams.useconfirm > 0 && metademandparams.edit_model == 0
            && !plugin_metademands_wizard_isLockedTab(tabs[metademandparams.currentTab])) {
            const currentBlocAttr = tabs[metademandparams.currentTab]?.firstChild?.getAttribute('bloc-id');
            const id_bloc = currentBlocAttr ? parseInt(currentBlocAttr.replace('bloc', '')) : 0;
            const div = document.querySelector('[bloc-id="bloc' + id_bloc + '"]');
            if (!plugin_metademands_wizard_stepHasInput(div)) {
                const confirmed = await showBootstrapConfirmationModal(metademandparams.confirmmsg);
                if (!confirmed) return;
            }
        }
    }

    // Cacher le tab courant
    if (tabs[metademandparams.currentTab] !== undefined) {
        tabs[metademandparams.currentTab].style.display = 'none';
    }

    metademandparams.currentTab = targetTabIndex;

    // Mettre à jour l'onglet actif
    document.querySelectorAll('a[id^="ablock"]').forEach(a => a.classList.remove('active'));
    document.getElementById('ablock' + targetBlockId)?.classList.add('active');
    document.getElementById('ablock' + targetBlockId)?.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });

    plugin_metademands_wizard_showTab(firstnumTab, metademandparams, metademandconditionsparams);
}

function plugin_metademands_changeLDAP(root_doc, ldap) {
    var ldap_directory = ldap.value;

    jQuery.ajax({
        url: root_doc + '/ajax/ldap_filter.php',
        type: 'POST',
        data: {
            value: ldap_directory,
        },
    }).done(function(response) {
        document.querySelector('form [name="ldap_filter"]').value = response;
    });
}

// Directory of a LDAP dropdown field (templates/fields/field_parameter_ldapdropdown.html.twig),
// formerly an on_change option: delegated, as the parameters are loaded by AJAX, and with
// jQuery, as select2 only fires jQuery change events
$(document).on('change', '[data-metademands-ldap-webdir] select[name="authldaps_id"]', function () {
    plugin_metademands_changeLDAP(this.closest('[data-metademands-ldap-webdir]').dataset.metademandsLdapWebdir, this);
});
