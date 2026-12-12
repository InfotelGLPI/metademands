<?php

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

namespace GlpiPlugin\Metademands;

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Glpiai\Enum\PermissionEnum;
use GlpiPlugin\Glpiai\Model\TokenUsage\TokenUsageContext;
use GlpiPlugin\Glpiai\Profile as GlpiaiProfile;
use GlpiPlugin\Glpiai\Service\ProviderCallService;
use GlpiPlugin\Glpiai\Service\ProviderService;
use Group;
use Location;
use Plugin;
use Session;
use Ticket;
use User;

/**
 * Text assistant: the blocks and the fields of a meta-demand described in a few sentences, turned
 * into a structure by the AI provider of the glpiai plugin, shown for review, then created.
 *
 * The structure uses the vocabulary of the assistant (TYPES), not the field types of the plugin:
 * it is what the AI answers, what the preview shows and what the confirmation posts back. It is
 * checked again (normalizeStructure()) before anything is created.
 */
class TextAssistant extends CommonGLPI
{
    public static string $rightname = 'plugin_metademands';

    /** Name of the calls in the token usage of the glpiai plugin */
    public const FEATURE_KEY = 'metademands_text_assistant';

    public const MAX_DESCRIPTION_LENGTH = 10000;

    private const MAX_FIELDS_PER_BLOCK = 50;

    private const MAX_VALUES = 100;

    private const MAX_NAME_LENGTH = 255;

    /** Longest wait for the answer of the AI provider, in seconds */
    private const MAX_DURATION = 120.0;

    /**
     * Field types of the assistant: field type and object of the plugin, whether the field takes
     * a list of values, whether it can be mandatory
     */
    private const TYPES = [
        'text'          => ['type' => 'text', 'item' => null, 'values' => false, 'mandatory' => true],
        'textarea'      => ['type' => 'textarea', 'item' => null, 'values' => false, 'mandatory' => true],
        'email'         => ['type' => 'email', 'item' => null, 'values' => false, 'mandatory' => true],
        'tel'           => ['type' => 'tel', 'item' => null, 'values' => false, 'mandatory' => true],
        'url'           => ['type' => 'url', 'item' => null, 'values' => false, 'mandatory' => true],
        'number'        => ['type' => 'number', 'item' => 'number', 'values' => false, 'mandatory' => true],
        'date'          => ['type' => 'date', 'item' => 'date', 'values' => false, 'mandatory' => true],
        'time'          => ['type' => 'time', 'item' => 'time', 'values' => false, 'mandatory' => true],
        'datetime'      => ['type' => 'datetime', 'item' => 'datetime', 'values' => false, 'mandatory' => true],
        'yesno'         => ['type' => 'yesno', 'item' => 'yesno', 'values' => false, 'mandatory' => true],
        'list'          => ['type' => 'dropdown_meta', 'item' => 'other', 'values' => true, 'mandatory' => true],
        'multiple_list' => ['type' => 'dropdown_multiple', 'item' => 'other', 'values' => true, 'mandatory' => true],
        'radio'         => ['type' => 'radio', 'item' => 'radio', 'values' => true, 'mandatory' => true],
        'checkbox'      => ['type' => 'checkbox', 'item' => 'checkbox', 'values' => true, 'mandatory' => true],
        'user'          => ['type' => 'dropdown_object', 'item' => User::class, 'values' => false, 'mandatory' => true],
        'group'         => ['type' => 'dropdown_object', 'item' => Group::class, 'values' => false, 'mandatory' => true],
        'location'      => ['type' => 'dropdown', 'item' => Location::class, 'values' => false, 'mandatory' => true],
        'upload'        => ['type' => 'upload', 'item' => 'upload', 'values' => false, 'mandatory' => true],
        'information'   => ['type' => 'informations', 'item' => 'informations', 'values' => false, 'mandatory' => false],
    ];

    /** Description analyzed by the AI provider of the glpiai plugin */
    public const MODE_AI = 'ai';

    /** Description written with the syntax of the assistant (parseSyntax()), without AI */
    public const MODE_SYNTAX = 'syntax';

    /**
     * Words starting a field line of the syntax, in French and in English => type of the
     * assistant. The longest words are tried first.
     */
    private const SYNTAX_TYPES = [
        'texte'                 => 'text',
        'text'                  => 'text',
        'zone de texte'         => 'textarea',
        'texte long'            => 'textarea',
        'paragraphe'            => 'textarea',
        'textarea'              => 'textarea',
        'email'                 => 'email',
        'e-mail'                => 'email',
        'mail'                  => 'email',
        'courriel'              => 'email',
        'téléphone'             => 'tel',
        'telephone'             => 'tel',
        'tél'                   => 'tel',
        'tel'                   => 'tel',
        'phone'                 => 'tel',
        'url'                   => 'url',
        'lien'                  => 'url',
        'link'                  => 'url',
        'nombre'                => 'number',
        'number'                => 'number',
        'date et heure'         => 'datetime',
        'date/heure'            => 'datetime',
        'datetime'              => 'datetime',
        'date'                  => 'date',
        'heure'                 => 'time',
        'time'                  => 'time',
        'oui/non'               => 'yesno',
        'yes/no'                => 'yesno',
        'yesno'                 => 'yesno',
        'liste multiple'        => 'multiple_list',
        'multiple list'         => 'multiple_list',
        'multiselect'           => 'multiple_list',
        'liste déroulante'      => 'list',
        'liste'                 => 'list',
        'list'                  => 'list',
        'dropdown'              => 'list',
        'boutons radio'         => 'radio',
        'choix unique'          => 'radio',
        'radio'                 => 'radio',
        'cases à cocher'        => 'checkbox',
        'case à cocher'         => 'checkbox',
        'choix multiple'        => 'checkbox',
        'checkboxes'            => 'checkbox',
        'checkbox'              => 'checkbox',
        'utilisateur'           => 'user',
        'user'                  => 'user',
        'groupe'                => 'group',
        'group'                 => 'group',
        'lieu'                  => 'location',
        'location'              => 'location',
        'pièce jointe'          => 'upload',
        'fichier'               => 'upload',
        'file'                  => 'upload',
        'upload'                => 'upload',
        'informations'          => 'information',
        'information'           => 'information',
        'info'                  => 'information',
    ];

    /** Words marking a value of a choice as selected by default */
    private const SYNTAX_DEFAULT_MARKS = ['(défaut)', '(defaut)', '(default)', '(par défaut)'];

    /** Words marking a field as mandatory, besides a final asterisk */
    private const SYNTAX_MANDATORY_MARKS = ['(obligatoire)', '(mandatory)', '(required)'];

    public static function getTypeName($nb = 0)
    {
        return __('Text assistant', 'metademands');
    }

    public static function getIcon()
    {
        return 'ti ti-sparkles';
    }

    public static function canView(): bool
    {
        return Session::haveRight(self::$rightname, UPDATE);
    }

    /**
     * Name of a type of the assistant, as the preview shows it
     */
    public static function getAssistantTypeName(string $type): string
    {
        return match ($type) {
            'user'     => User::getTypeName(1),
            'group'    => Group::getTypeName(1),
            'location' => Location::getTypeName(1),
            default    => isset(self::TYPES[$type]) ? Field::getFieldTypesName(self::TYPES[$type]['type']) : $type,
        };
    }

    /**
     * Whether the AI provider of the glpiai plugin can be called for the current session: the
     * plugin is active, its default provider is configured and active, and the profile has the
     * access to its features
     */
    public static function isAvailable(): bool
    {
        if (!Plugin::isPluginActive('glpiai')
            || !class_exists(ProviderCallService::class)
            || !class_exists(ProviderService::class)) {
            return false;
        }

        if (!GlpiaiProfile::currentProfileHasUse(PermissionEnum::FEATURE_ACCESS)) {
            return false;
        }

        $providers = ProviderService::getInstance();
        $provider  = $providers->getDefaultProvider();
        if ($provider === null || !$providers->isConfigured($provider)) {
            return false;
        }

        return (int) ($providers->getProviderConfig($provider)['is_active'] ?? 0) === 1;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$withtemplate
            && $item instanceof Metademand
            && $item->can($item->getID(), UPDATE)) {
            return self::createTabEntry(self::getTypeName());
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof Metademand) {
            self::showForm(['metademand' => $item]);
        }
        return true;
    }

    /**
     * Description form, alone or with the preview of the analyzed description
     *
     * @param array{metademand?: Metademand, input?: array<string, mixed>, structure?: array<string, mixed>, warnings?: string[], errors?: string[]} $params
     */
    public static function showForm(array $params = []): void
    {
        $metademand = $params['metademand'] ?? null;
        $input      = $params['input'] ?? [];
        $structure  = $params['structure'] ?? null;

        $object_types = [];
        foreach (Metademand::getTypes() as $type) {
            $object_types[$type] = $type::getTypeName(1);
        }

        $first_rank = $metademand instanceof Metademand ? self::getFirstFreeBlock($metademand->getID()) : 1;

        TemplateRenderer::getInstance()->display('@metademands/text_assistant.html.twig', [
            'target'           => self::getFormURL(),
            'available'        => self::isAvailable(),
            'mode'             => self::getMode((string) ($input['mode'] ?? '')),
            'mode_ai'          => self::MODE_AI,
            'mode_syntax'      => self::MODE_SYNTAX,
            'glpiai_active'    => Plugin::isPluginActive('glpiai'),
            'syntax_words'     => self::getSyntaxWords(),
            'syntax_example'   => implode("\n", [
                'Nom : Arrivée d\'un collaborateur',
                'Bloc Identité',
                '- texte Nom *',
                '- texte Prénom *',
                '- liste Service : RH, Compta, DSI (défaut)',
                'Bloc Matériel',
                '- oui/non Besoin d\'un PC portable',
                '- cases à cocher Logiciels : Office (défaut), VPN',
                '- date Date d\'arrivée * | Premier jour de présence',
            ]),
            'metademand'       => $metademand,
            'input'            => $input,
            'object_types'     => $object_types,
            'ticket_types'     => Ticket::getTypes(),
            'max_length'       => self::MAX_DESCRIPTION_LENGTH,
            'first_rank'       => $first_rank,
            'structure'        => $structure,
            'structure_json'   => $structure !== null ? json_encode($structure, JSON_UNESCAPED_UNICODE) : '',
            'type_names'       => array_combine(
                array_keys(self::TYPES),
                array_map(self::getAssistantTypeName(...), array_keys(self::TYPES)),
            ),
            'warnings'         => $params['warnings'] ?? [],
            'errors'           => $params['errors'] ?? [],
        ]);
    }

    /**
     * Words of the syntax, by type of the assistant
     *
     * @return array<string, string[]>
     */
    public static function getSyntaxWords(): array
    {
        $words = [];
        foreach (self::SYNTAX_TYPES as $word => $type) {
            $words[$type][] = $word;
        }
        return $words;
    }

    /**
     * Mode of the analysis: the one asked when it can be used, else the AI when it is available,
     * else the syntax
     */
    public static function getMode(string $asked): string
    {
        if ($asked === self::MODE_SYNTAX) {
            return self::MODE_SYNTAX;
        }
        return self::isAvailable() ? self::MODE_AI : self::MODE_SYNTAX;
    }

    /**
     * Number of the first block after the existing blocks of a meta-demand
     */
    public static function getFirstFreeBlock(int $metademands_id): int
    {
        $max = 0;
        foreach ((new Field())->find(['plugin_metademands_metademands_id' => $metademands_id]) as $field) {
            $max = max($max, (int) $field['rank']);
        }
        return $max + 1;
    }

    /**
     * Structure of a description, read by the AI provider or with the syntax of the assistant
     *
     * The provider call releases the session lock (glpiai): nothing may be written in $_SESSION
     * after it, so the errors are returned and not stored as messages.
     *
     * @return array{structure: array<string, mixed>|null, warnings: string[], errors: string[]}
     */
    public static function analyze(string $description, string $mode, int $first_rank, ?Metademand $metademand = null): array
    {
        $description = trim($description);
        if ($description === '') {
            return ['structure' => null, 'warnings' => [], 'errors' => [__('Describe the form to create.', 'metademands')]];
        }
        if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
            return [
                'structure' => null,
                'warnings'  => [],
                'errors'    => [sprintf(__('The description is limited to %d characters.', 'metademands'), self::MAX_DESCRIPTION_LENGTH)],
            ];
        }

        if ($mode === self::MODE_AI) {
            $result = self::analyzeWithAi($description, $first_rank, $metademand);
        } else {
            $parsed = self::parseSyntax($description);
            $result = self::normalizeStructure($parsed['structure'], $first_rank);
            $result['warnings'] = array_merge($parsed['warnings'], $result['warnings']);
        }

        if ($result['structure'] !== null && $result['structure']['blocks'] === []) {
            $result['errors'][] = $mode === self::MODE_AI
                ? __('No field could be found in the description. Rephrase it and try again.', 'metademands')
                : __('No field could be found in the description. Check its syntax and try again.', 'metademands');
        }
        return $result;
    }

    /**
     * Read a description written with the syntax of the assistant. One line per block or field:
     * - a block starts with "Bloc" (or "Block", or "#"), followed by its title;
     * - a field starts with "-" or "*", its type (texte, liste, oui/non, date...), then its label;
     *   a final "*" makes it mandatory, the values of a choice follow ":" separated by commas, a
     *   value followed by "(défaut)" is selected by default, a comment follows "|";
     * - "Nom :" (or "Name:") before the first block names the meta-demand.
     *
     * @return array{structure: array{name: string, blocks: list<array{title: string, fields: list<array<string, mixed>>}>}, warnings: string[]}
     */
    public static function parseSyntax(string $description): array
    {
        $structure = ['name' => '', 'blocks' => []];
        $warnings  = [];
        $block     = null;

        $keywords = array_keys(self::SYNTAX_TYPES);
        usort($keywords, static fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach (preg_split('/\R/u', $description) ?: [] as $number => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '//')) {
                continue;
            }

            // Name of the meta-demand, before the first block
            if ($block === null && $structure['blocks'] === []
                && preg_match('/^(?:nom|name)\s*:\s*(.+)$/iu', $line, $matches)) {
                $structure['name'] = trim($matches[1]);
                continue;
            }

            // Block
            if (preg_match('/^(?:#+|bloc\b|block\b)\s*(?:\d+\s*)?[:.\-–]?\s*(.*)$/iu', $line, $matches)) {
                if ($block !== null) {
                    $structure['blocks'][] = $block;
                }
                $block = ['title' => trim($matches[1]), 'fields' => []];
                continue;
            }

            // Field
            if (!preg_match('/^[-*•]\s*(.+)$/u', $line, $matches)) {
                $warnings[] = sprintf(__('Line %1$d not understood: %2$s', 'metademands'), $number + 1, $line);
                continue;
            }
            $field = self::parseSyntaxField(trim($matches[1]), $keywords);
            if ($field === null) {
                $warnings[] = sprintf(__('Line %1$d: unknown field type: %2$s', 'metademands'), $number + 1, $line);
                continue;
            }
            $block ??= ['title' => '', 'fields' => []];
            $block['fields'][] = $field;
        }

        if ($block !== null) {
            $structure['blocks'][] = $block;
        }

        return ['structure' => $structure, 'warnings' => $warnings];
    }

    /**
     * @param string[] $keywords words of SYNTAX_TYPES, longest first
     *
     * @return array{label: string, type: string, mandatory: bool, help: string, values: list<string>, default_values: list<string>}|null
     */
    private static function parseSyntaxField(string $text, array $keywords): ?array
    {
        $type = null;
        $lower = mb_strtolower($text);
        foreach ($keywords as $keyword) {
            if ($lower === $keyword || str_starts_with($lower, $keyword . ' ') || str_starts_with($lower, $keyword . ':')) {
                $type = self::SYNTAX_TYPES[$keyword];
                $text = trim(mb_substr($text, mb_strlen($keyword)));
                break;
            }
        }
        if ($type === null) {
            return null;
        }

        $help = '';
        if (($pipe = mb_strpos($text, '|')) !== false) {
            $help = trim(mb_substr($text, $pipe + 1));
            $text = trim(mb_substr($text, 0, $pipe));
        }

        // Only a choice or an information has something after ":", any other label keeps it
        $values_text = null;
        if ((self::TYPES[$type]['values'] || $type === 'information')
            && ($colon = mb_strpos($text, ':')) !== false) {
            $values_text = trim(mb_substr($text, $colon + 1));
            $text = trim(mb_substr($text, 0, $colon));
        }

        $mandatory = false;
        foreach (self::SYNTAX_MANDATORY_MARKS as $mark) {
            if (mb_stripos($text, $mark) !== false) {
                $mandatory = true;
                $text = trim(str_ireplace($mark, '', $text));
            }
        }
        if (str_ends_with($text, '*')) {
            $mandatory = true;
            $text = trim(rtrim($text, '*'));
        }

        $values = [];
        $default_values = [];
        if ($values_text !== null) {
            if ($type === 'information') {
                // The text shown to the requester
                $help = trim($values_text . ($help !== '' ? ' ' . $help : ''));
            } else {
                foreach (preg_split('/[,;]/u', $values_text) ?: [] as $value) {
                    $value = trim($value);
                    $is_default = false;
                    foreach (self::SYNTAX_DEFAULT_MARKS as $mark) {
                        if (mb_stripos($value, $mark) !== false) {
                            $is_default = true;
                            $value = trim(str_ireplace($mark, '', $value));
                        }
                    }
                    if ($value === '') {
                        continue;
                    }
                    $values[] = $value;
                    if ($is_default) {
                        $default_values[] = $value;
                    }
                }
            }
        }

        return [
            'label'          => $text,
            'type'           => $type,
            'mandatory'      => $mandatory,
            'help'           => $help,
            'values'         => $values,
            'default_values' => $default_values,
        ];
    }

    /**
     * Ask the AI provider for the structure of a description
     *
     * @return array{structure: array<string, mixed>|null, warnings: string[], errors: string[]}
     */
    private static function analyzeWithAi(string $description, int $first_rank, ?Metademand $metademand): array
    {
        if (!self::isAvailable()) {
            return ['structure' => null, 'warnings' => [], 'errors' => [self::getUnavailableMessage()]];
        }

        $provider = ProviderService::getInstance()->getDefaultProvider();
        if ($provider === null) {
            return ['structure' => null, 'warnings' => [], 'errors' => [self::getUnavailableMessage()]];
        }

        $result = ProviderCallService::getInstance()->call(
            provider: $provider,
            prompt: self::getSystemPrompt(),
            user_prompt: $description,
            options: ['response_json' => self::getJsonSchema()],
            usage_context: new TokenUsageContext(
                feature_key: self::FEATURE_KEY,
                itemtype: $metademand instanceof Metademand ? Metademand::class : '',
                items_id: $metademand instanceof Metademand ? $metademand->getID() : 0,
            ),
            max_duration: self::MAX_DURATION,
        );

        $raw = $result?->getStructuredOutput();
        if ($raw === null) {
            return [
                'structure' => null,
                'warnings'  => [],
                'errors'    => [__('The AI provider gave no usable answer. Try again, or check the log of the glpiai plugin.', 'metademands')],
            ];
        }

        return self::normalizeStructure($raw, $first_rank);
    }

    public static function getUnavailableMessage(): string
    {
        return __('The text assistant needs the glpiai plugin, with an active and configured default provider, and a profile with access to its features.', 'metademands');
    }

    /**
     * Check a structure and keep what can be created: what the AI answered, or what the
     * confirmation of the preview posts back
     *
     * @param mixed $raw
     *
     * @return array{structure: array{name: string, blocks: list<array{title: string, fields: list<array{label: string, type: string, mandatory: bool, help: string, values: list<string>, default_values: list<string>}>}>}, warnings: string[], errors: string[]}
     */
    public static function normalizeStructure($raw, int $first_rank = 1): array
    {
        $warnings  = [];
        $structure = ['name' => '', 'blocks' => []];
        if (!is_array($raw)) {
            return ['structure' => $structure, 'warnings' => $warnings, 'errors' => []];
        }

        $structure['name'] = self::cleanString($raw['name'] ?? '', self::MAX_NAME_LENGTH);

        $max_blocks = max(0, Field::MAX_FIELDS - $first_rank + 1);
        $blocks     = is_array($raw['blocks'] ?? null) ? array_values($raw['blocks']) : [];
        if (count($blocks) > $max_blocks) {
            $warnings[] = sprintf(
                __('A meta-demand has at most %1$d blocks: the last %2$d blocks were left out.', 'metademands'),
                Field::MAX_FIELDS,
                count($blocks) - $max_blocks,
            );
            $blocks = array_slice($blocks, 0, $max_blocks);
        }

        foreach ($blocks as $block_index => $block) {
            if (!is_array($block)) {
                continue;
            }
            $title  = self::cleanString($block['title'] ?? '', self::MAX_NAME_LENGTH);
            $fields = [];
            foreach (is_array($block['fields'] ?? null) ? array_values($block['fields']) : [] as $field) {
                if (!is_array($field)) {
                    continue;
                }
                $label = self::cleanString($field['label'] ?? '', self::MAX_NAME_LENGTH);
                $type  = is_string($field['type'] ?? null) ? $field['type'] : '';
                if ($label === '') {
                    $warnings[] = sprintf(__('Block %d: a field without a label was left out.', 'metademands'), $block_index + 1);
                    continue;
                }
                if (!isset(self::TYPES[$type])) {
                    $warnings[] = sprintf(__('Field « %s »: unknown type, it was left out.', 'metademands'), $label);
                    continue;
                }

                $values = [];
                $default_values = [];
                if (self::TYPES[$type]['values']) {
                    foreach (is_array($field['values'] ?? null) ? $field['values'] : [] as $value) {
                        $value = self::cleanString($value, self::MAX_NAME_LENGTH);
                        if ($value !== '' && !in_array($value, $values, true)) {
                            $values[] = $value;
                        }
                    }
                    if (count($values) > self::MAX_VALUES) {
                        $warnings[] = sprintf(__('Field « %1$s »: only the first %2$d values were kept.', 'metademands'), $label, self::MAX_VALUES);
                        $values = array_slice($values, 0, self::MAX_VALUES);
                    }
                    if ($values === []) {
                        $warnings[] = sprintf(__('Field « %s »: no value given for its choices, it was left out.', 'metademands'), $label);
                        continue;
                    }
                    foreach (is_array($field['default_values'] ?? null) ? $field['default_values'] : [] as $value) {
                        $value = self::cleanString($value, self::MAX_NAME_LENGTH);
                        if (in_array($value, $values, true) && !in_array($value, $default_values, true)) {
                            $default_values[] = $value;
                        }
                    }
                    // One default value for a single choice (FieldCustomvalue::addInitialValues())
                    if (in_array($type, ['list', 'radio'], true)) {
                        $default_values = array_slice($default_values, 0, 1);
                    }
                }

                if (count($fields) >= self::MAX_FIELDS_PER_BLOCK) {
                    $warnings[] = sprintf(__('Block %1$d: only the first %2$d fields were kept.', 'metademands'), $block_index + 1, self::MAX_FIELDS_PER_BLOCK);
                    break;
                }

                $fields[] = [
                    'label'          => $label,
                    'type'           => $type,
                    'mandatory'      => self::TYPES[$type]['mandatory'] && !empty($field['mandatory']),
                    'help'           => self::cleanString($field['help'] ?? '', 2000),
                    'values'         => $values,
                    'default_values' => $default_values,
                ];
            }

            if ($fields === [] && $title === '') {
                continue;
            }
            $structure['blocks'][] = ['title' => $title, 'fields' => $fields];
        }

        return ['structure' => $structure, 'warnings' => $warnings, 'errors' => []];
    }

    /**
     * Create the blocks and the fields of a structure after the existing blocks of a
     * meta-demand, as the new field form does (front/field.form.php)
     *
     * @param array{name: string, blocks: list<array{title: string, fields: list<array{label: string, type: string, mandatory: bool, help: string, values: list<string>, default_values: list<string>}>}>} $structure normalized
     *
     * @return int number of fields created, block titles included
     */
    public static function createFields(Metademand $metademand, array $structure): int
    {
        $metademands_id = $metademand->getID();
        $rank           = self::getFirstFreeBlock($metademands_id);
        $created        = 0;

        foreach ($structure['blocks'] as $block) {
            if ($rank > Field::MAX_FIELDS) {
                break;
            }
            $previous_id = 0;

            if ($block['title'] !== '') {
                $previous_id = self::addField($metademand, $rank, $previous_id, [
                    'name' => $block['title'],
                    'type' => 'title-block',
                    'item' => null,
                ], false, [], '');
                $created += $previous_id > 0 ? 1 : 0;
            }

            foreach ($block['fields'] as $field) {
                $definition = self::TYPES[$field['type']];
                $id = self::addField($metademand, $rank, $previous_id, [
                    'name' => $field['label'],
                    'type' => $definition['type'],
                    'item' => $definition['item'],
                ], $field['mandatory'], $definition['values'] ? array_map(
                    static fn(string $value): array => [
                        'name'       => $value,
                        'is_default' => in_array($value, $field['default_values'], true) ? 1 : 0,
                    ],
                    $field['values'],
                ) : [], $field['help']);
                if ($id > 0) {
                    $previous_id = $id;
                    $created++;
                }
            }
            $rank++;
        }

        if ($created > 0) {
            unset($_SESSION['glpi_plugin_metademands_fields']);
        }

        return $created;
    }

    /**
     * Create a meta-demand and its fields
     *
     * @param array<string, mixed> $input name, object_to_create, type, is_recursive
     * @param array{name: string, blocks: list<array{title: string, fields: list<array<string, mixed>>}>} $structure normalized
     *
     * @return int id of the meta-demand, 0 when it could not be created
     */
    public static function createMetademand(array $input, array $structure): int
    {
        $object_to_create = (string) ($input['object_to_create'] ?? '');
        if (!in_array($object_to_create, Metademand::getTypes(), true)) {
            Session::addMessageAfterRedirect(__('Object to create is mandatory', 'metademands'), false, ERROR);
            return 0;
        }

        $name = self::cleanString($input['name'] ?? '', self::MAX_NAME_LENGTH);
        if ($name === '') {
            $name = $structure['name'];
        }
        if ($name === '') {
            $name = __('New meta-demand', 'metademands');
        }

        $type = (int) ($input['type'] ?? Ticket::DEMAND_TYPE);
        if (!array_key_exists($type, Ticket::getTypes())) {
            $type = Ticket::DEMAND_TYPE;
        }

        $metademand = new Metademand();
        $id = $metademand->add([
            'name'              => $name,
            'object_to_create'  => $object_to_create,
            'type'              => $type,
            'entities_id'       => Session::getActiveEntity(),
            'is_recursive'      => !empty($input['is_recursive']) ? 1 : 0,
            'itilcategories_id' => '',
        ]);
        if (!$id || !$metademand->getFromDB($id)) {
            return 0;
        }

        self::createFields($metademand, $structure);
        return (int) $id;
    }

    /**
     * @param array{name: string, type: string, item: string|null} $definition
     * @param list<array{name: string, is_default: int}> $values
     *
     * @return int id of the field, 0 when it could not be added
     */
    private static function addField(
        Metademand $metademand,
        int $rank,
        int $previous_id,
        array $definition,
        bool $mandatory,
        array $values,
        string $help,
    ): int {
        $input = [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'entities_id'                       => $metademand->getEntityID(),
            'is_recursive'                      => (int) $metademand->isRecursive(),
            'name'                              => $definition['name'],
            'type'                              => $definition['type'],
            'item'                              => $definition['item'],
            'rank'                              => $rank,
            'plugin_metademands_fields_id'      => $previous_id,
            'comment'                           => $help,
        ];

        $field = new Field();
        if (!$field->can(-1, CREATE, $input)) {
            return 0;
        }
        $id = $field->add($input);
        if (!$id) {
            return 0;
        }

        $parameter = [
            'plugin_metademands_fields_id' => $id,
            'is_mandatory'                 => $mandatory
                && !in_array($definition['type'], Field::$field_title_types, true)
                && !in_array($definition['type'], FieldParameter::NOT_MANDATORY_TYPES, true) ? 1 : 0,
        ];
        // A user is shown by its full name, as the import does (Export::importXmlFile())
        if ($definition['type'] === 'dropdown_object' && $definition['item'] === User::class) {
            $parameter['informations_to_display'] = FieldParameter::_serialize(['full_name']);
        }
        (new FieldParameter())->add($parameter);

        if ($values !== []) {
            FieldCustomvalue::addInitialValues((int) $id, $values);
        }

        $input['id'] = $id;
        $field->recalculateOrder($input);
        Metademand::addLog($input, Metademand::LOG_ADD);

        return (int) $id;
    }

    /**
     * @param mixed $value
     */
    private static function cleanString($value, int $max_length): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $value = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
        return mb_substr($value, 0, $max_length);
    }

    private static function getSystemPrompt(): string
    {
        $types = implode(', ', array_keys(self::TYPES));
        $language = Session::getLanguage() ?? 'en_GB';

        return <<<PROMPT
            You design forms for a GLPI service desk. The user describes, in plain words, the form that requesters will fill.
            Turn the description into blocks of fields.

            Rules:
            - Keep the blocks and the fields in the order of the description. A block groups the fields of one topic.
            - Give each block a short title. Use the title written by the user when there is one.
            - "name" is a short name for the whole form. Leave it empty when the description gives no hint.
            - Each field has a label, written as the requester will read it, in the language of the description (default: {$language}).
            - "type" is one of: {$types}.
              text: one line of text. textarea: several lines. email, tel, url: checked values. number: a number.
              date, time, datetime: a date, an hour, or both. yesno: a yes or no question.
              list: one choice in a dropdown list. multiple_list: several choices in a dropdown list.
              radio: one choice among a few visible options. checkbox: several choices among visible options.
              user: a GLPI user. group: a GLPI group. location: a GLPI location. upload: a file to attach.
              information: a text shown to the requester, not a question. Put that text in "help".
            - For list, multiple_list, radio and checkbox, put every option in "values". Put in "default_values" the options the user wants selected by default. Leave both empty for the other types.
            - "mandatory" is true only when the user asks for it (mandatory, required, obligatoire, etc.).
            - "help" is an optional comment shown under the field. Leave it empty when there is nothing to add.
            - Never invent fields the user did not ask for.

            Answer with this JSON shape:
            {"name": "", "blocks": [{"title": "", "fields": [{"label": "", "type": "text", "mandatory": false, "help": "", "values": [], "default_values": []}]}]}
            PROMPT;
    }

    /**
     * @return array<string, mixed> JSON schema of the answer (strict mode: every property required)
     */
    private static function getJsonSchema(): array
    {
        $strings = ['type' => 'array', 'items' => ['type' => 'string']];

        return [
            'type'                 => 'object',
            'additionalProperties' => false,
            'required'             => ['name', 'blocks'],
            'properties'           => [
                'name'   => ['type' => 'string'],
                'blocks' => [
                    'type'  => 'array',
                    'items' => [
                        'type'                 => 'object',
                        'additionalProperties' => false,
                        'required'             => ['title', 'fields'],
                        'properties'           => [
                            'title'  => ['type' => 'string'],
                            'fields' => [
                                'type'  => 'array',
                                'items' => [
                                    'type'                 => 'object',
                                    'additionalProperties' => false,
                                    'required'             => ['label', 'type', 'mandatory', 'help', 'values', 'default_values'],
                                    'properties'           => [
                                        'label'          => ['type' => 'string'],
                                        'type'           => ['type' => 'string', 'enum' => array_keys(self::TYPES)],
                                        'mandatory'      => ['type' => 'boolean'],
                                        'help'           => ['type' => 'string'],
                                        'values'         => $strings,
                                        'default_values' => $strings,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
