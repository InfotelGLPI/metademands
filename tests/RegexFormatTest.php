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

namespace GlpiPlugin\Metademands\Tests;

use Glpi\Tests\DbTestCase;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\FieldParameter;
use GlpiPlugin\Metademands\Fields\Tel;
use GlpiPlugin\Metademands\Fields\Text;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Wizard;

/**
 * Regex of a text or phone field: the models offered with their example, the check of the
 * regex when it is saved, the example of the expected format given to the requester, and
 * the same check in the browser (attribute pattern) and on the server: on the whole answer.
 */
class RegexFormatTest extends DbTestCase
{
    public function tearDown(): void
    {
        unset($_SESSION['plugin_metademands'], $_SESSION['MESSAGE_AFTER_REDIRECT']);

        parent::tearDown();
    }

    /**
     * @return array{Metademand, Field, FieldParameter}
     */
    private function createRegexField(string $type, array $parameters): array
    {
        $this->login();
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Regex ' . mt_rand(),
            'entities_id'      => 0,
            'object_to_create' => 'Ticket',
            'type'             => 0,
        ]);
        $field = $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'entities_id'                       => 0,
            'type'                              => $type,
            'item'                              => '',
            'name'                              => 'VERSIONFIELD',
            'rank'                              => 1,
        ], ['item', 'rank']);
        $parameter = $this->createItem(
            FieldParameter::class,
            ['plugin_metademands_fields_id' => $field->getID()] + $parameters,
            array_keys($parameters),
        );

        return [$metademand, $field, $parameter];
    }

    public function testEachModelAcceptsItsExample(): void
    {
        $presets = FieldParameter::getRegexPresets();
        $this->assertArrayHasKey('phone_fr', $presets);
        $this->assertArrayHasKey('uppercase', $presets);
        $this->assertArrayHasKey('lowercase', $presets);
        $this->assertArrayHasKey('glpi_version', $presets);
        $this->assertArrayHasKey('plugin_version', $presets);

        foreach ($presets as $key => $preset) {
            $this->assertTrue(FieldParameter::isValidRegex($preset['regex']), $key);
            $this->assertTrue(FieldParameter::matchesRegex($preset['regex'], $preset['example']), $key);
        }
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function modelValuesProvider(): iterable
    {
        yield 'phone with spaces' => ['phone_fr', '01 23 45 67 89', true];
        yield 'phone with dots' => ['phone_fr', '01.23.45.67.89', true];
        yield 'international phone' => ['phone_fr', '+33 1 23 45 67 89', true];
        yield 'phone too short' => ['phone_fr', '01 23 45 67', false];
        yield 'upper case with accent' => ['uppercase', 'ÉLODIE DUPONT-MARTIN', true];
        yield 'upper case refuses lower' => ['uppercase', 'Dupont', false];
        yield 'lower case' => ['lowercase', 'jean-pierre', true];
        yield 'lower case refuses upper' => ['lowercase', 'Dupont', false];
        yield 'GLPI version' => ['glpi_version', '12.0.3', true];
        yield 'GLPI version incomplete' => ['glpi_version', '12.0', false];
        yield 'GLPI version in a text' => ['glpi_version', 'GLPI 12.0.3', false];
        yield 'plugin version' => ['plugin_version', '2.4', true];
        yield 'plugin version with suffix' => ['plugin_version', '2.4.1-beta1', true];
        yield 'plugin version letters' => ['plugin_version', 'v2', false];
        yield 'postcode' => ['postcode_fr', '44000', true];
        yield 'postcode too long' => ['postcode_fr', '440000', false];
        yield 'IPv4' => ['ipv4', '192.168.1.10', true];
        yield 'IPv4 out of range' => ['ipv4', '256.1.1.1', false];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('modelValuesProvider')]
    public function testModelValues(string $key, string $value, bool $expected): void
    {
        $this->assertSame($expected, FieldParameter::matchesRegex(FieldParameter::getRegexPresets()[$key]['regex'], $value));
    }

    public function testTheWholeAnswerIsCheckedAndSlashesAreAllowed(): void
    {
        // As the browser runs the attribute pattern: anchored, whatever the regex says
        $this->assertFalse(FieldParameter::matchesRegex('\d+', 'abc123'));
        $this->assertTrue(FieldParameter::matchesRegex('^\d+$', '123'));
        $this->assertTrue(FieldParameter::matchesRegex('a|b', 'b'));
        $this->assertFalse(FieldParameter::matchesRegex('a|b', 'ab'));
        // A slash, escaped or not, broke the delimiters of preg_match()
        $this->assertTrue(FieldParameter::matchesRegex('\d+/\d+', '1/2'));
        $this->assertTrue(FieldParameter::matchesRegex('\d+\/\d+', '1/2'));
        $this->assertTrue(FieldParameter::matchesRegex('\\\\/x', '\\/x'));
        // Unicode
        $this->assertTrue(FieldParameter::matchesRegex('\p{Lu}+', 'ÉTÉ'));

        $this->assertFalse(FieldParameter::isValidRegex('(abc'));
        $this->assertFalse(FieldParameter::matchesRegex('(abc', '(abc'));
    }

    public function testAnInvalidRegexIsRefusedAndTheExampleIsCleaned(): void
    {
        [, , $parameter] = $this->createRegexField('text', [
            'regex'         => ' \d+\.\d+\.\d+ ',
            'regex_example' => ' <b>12.0.3</b> ',
        ]);
        $this->assertSame('\d+\.\d+\.\d+', $parameter->fields['regex']);
        $this->assertSame('12.0.3', $parameter->fields['regex_example']);

        $this->assertFalse($parameter->update(['id' => $parameter->getID(), 'regex' => '(abc']));
        $this->hasSessionMessages(ERROR, ['The regular expression is not valid: (abc']);
        $this->assertTrue($parameter->getFromDB($parameter->getID()));
        $this->assertSame('\d+\.\d+\.\d+', $parameter->fields['regex']);

        $this->assertFalse((new FieldParameter())->add([
            'plugin_metademands_fields_id' => $parameter->fields['plugin_metademands_fields_id'],
            'regex'                        => '[a-',
        ]));
        $this->hasSessionMessages(ERROR, ['The regular expression is not valid: [a-']);
    }

    public function testTheParametersOfferTheModelsAndTheTester(): void
    {
        foreach ([Text::class, Tel::class] as $class) {
            $html = $class::showFieldParameters([
                'plugin_metademands_metademands_id' => 0,
                'link_to_user'                      => 0,
                'used_by_ticket'                    => 0,
                'object_to_create'                  => 'Ticket',
                'regex'                             => '\d+"><b>x</b>',
                'regex_example'                     => '12.0.3',
            ]);

            $this->assertStringContainsString('data-md-regex-preset', $html, $class);
            $this->assertStringContainsString('value="glpi_version" data-regex="\d+\.\d+\.\d+" data-example="12.0.3"', $html, $class);
            $this->assertStringContainsString('name="regex_example"', $html, $class);
            $this->assertStringContainsString('value="12.0.3"', $html, $class);
            $this->assertStringContainsString('data-md-regex-test', $html, $class);
            // The tester is not posted with the parameters
            $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="[^"]*"[^>]*data-md-regex-test/', $html, $class);
            // The regex is escaped
            $this->assertStringContainsString('value="\d+&quot;&gt;&lt;b&gt;x&lt;/b&gt;"', $html, $class);
        }
    }

    public function testTheRequesterIsToldTheExpectedFormat(): void
    {
        foreach ([Text::class, Tel::class] as $class) {
            ob_start();
            $class::showWizardField([
                'id'            => 42,
                'comment'       => '',
                'row_display'   => 0,
                'regex'         => '\d+\.\d+\.\d+',
                'regex_example' => '12.0.3',
                'is_mandatory'  => 0,
                'link_to_user'  => 0,
            ], 'field', '', false);
            $html = (string) ob_get_clean();

            $this->assertStringContainsString('pattern="\d+\.\d+\.\d+"', $html, $class);
            $this->assertStringContainsString('title="Expected format: 12.0.3"', $html, $class);
        }
    }

    public function testTheServerChecksTheFormatOfAnOptionalAnswerToo(): void
    {
        [$metademand, $field] = $this->createRegexField('text', [
            'is_mandatory'  => 0,
            'regex'         => '\d+\.\d+\.\d+',
            'regex_example' => '12.0.3',
        ]);
        $id = $field->getID();
        $post = static fn(string $answer): array => [
            'field'               => [$id => $answer],
            'metademands_id'      => $metademand->getID(),
            'form_metademands_id' => $metademand->getID(),
        ];

        // Not in the format: refused, the format given in the message
        $check = Wizard::checkvalues(['id' => $id], $id, $post('GLPI 12.0.3'), 'field');
        $this->assertTrue($check['result']);
        $this->hasSessionMessages(ERROR, [
            'Field do not correspond to the expected format. Please correct: VERSIONFIELD (expected format: 12.0.3)',
        ]);

        // In the format, or not answered
        $this->assertFalse(Wizard::checkvalues(['id' => $id], $id, $post('12.0.3'), 'field')['result']);
        $this->assertFalse(Wizard::checkvalues(['id' => $id], $id, $post(''), 'field')['result']);
    }

    public function testTheServerChecksAPhoneFieldToo(): void
    {
        [$metademand, $field] = $this->createRegexField('tel', [
            'is_mandatory' => 1,
            'regex'        => FieldParameter::getRegexPresets()['phone_fr']['regex'],
        ]);
        $id = $field->getID();
        $post = [
            'field'               => [$id => '12345'],
            'metademands_id'      => $metademand->getID(),
            'form_metademands_id' => $metademand->getID(),
        ];

        $this->assertTrue(Wizard::checkvalues(['id' => $id], $id, $post, 'field')['result']);
        $this->hasSessionMessages(ERROR, ['Field do not correspond to the expected format. Please correct: VERSIONFIELD']);

        $post['field'][$id] = '01 23 45 67 89';
        $this->assertFalse(Wizard::checkvalues(['id' => $id], $id, $post, 'field')['result']);
    }
}
