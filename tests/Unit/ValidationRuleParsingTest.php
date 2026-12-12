<?php

namespace Knuckles\Scribe\Tests\Unit;

use Illuminate\Contracts\Validation\InvokableRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Application;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Knuckles\Scribe\Extracting\ParsesValidationRules;
use Knuckles\Scribe\Tests\BaseLaravelTest;
use Knuckles\Scribe\Tests\Fixtures;
use Knuckles\Scribe\Tools\DocumentationConfig;
use PHPUnit\Framework\Attributes\DataProvider;

$laravel10Rules = version_compare(Application::VERSION, '10.0', '>=');

/**
 * @internal
 *
 * @coversNothing
 */
class ValidationRuleParsingTest extends BaseLaravelTest
{
    private $strategy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->strategy = new class
        {
            use ParsesValidationRules;

            public function parse($validationRules, $customParameterData = []): array
            {
                $this->config = new DocumentationConfig([]);
                $bodyParametersFromValidationRules = $this->getParametersFromValidationRules($validationRules, $customParameterData);

                return $this->normaliseArrayAndObjectParameters($bodyParametersFromValidationRules);
            }
        };
    }

    /**
     * @dataProvider supportedRules
     */
    #[DataProvider('supportedRules')]
    public function test_can_parse_supported_rules(array $ruleset, array $customInfo, array $expected)
    {
        // Needed for `exists` rule
        Schema::create('users', function ($table) {
            $table->id();
        });

        $results = $this->strategy->parse($ruleset, $customInfo);

        $parameterName = array_keys($ruleset)[0];

        $this->assertEquals($expected['description'], $results[$parameterName]['description']);
        if (isset($expected['type'])) {
            $this->assertEquals($expected['type'], $results[$parameterName]['type']);
        }

        // Validate that the generated values actually pass validation (for rules where we can generate some data)
        if (is_string($ruleset[$parameterName]) && str_contains($ruleset[$parameterName], 'exists')) {
            return;
        }

        $exampleData = [$parameterName => $results[$parameterName]['example']];
        $validator = Validator::make($exampleData, $ruleset);

        try {
            $validator->validate();
        } catch (ValidationException $e) {
            dump('Rules: ', $ruleset);
            dump('Generated value: ', $exampleData[$parameterName]);
            dump($e->errors());
            $this->fail('Generated example data from validation rule failed to match actual.');
        }
    }

    public static function supportedRules()
    {
        $description = 'A description';
        // Key is just an identifier
        // First array in each key is the validation ruleset,
        // Second is custom information (from bodyParameters() or comments)
        // Third is expected result

        yield 'string' => [
            ['string_param' => 'string'],
            ['string_param' => ['description' => $description]],
            [
                'type' => 'string',
                'description' => $description.'.',
            ],
        ];

        yield 'boolean' => [
            ['boolean_param' => 'boolean'],
            [],
            [
                'type' => 'boolean',
                'description' => '',
            ],
        ];

        yield 'integer' => [
            ['integer_param' => 'integer'],
            [],
            [
                'type' => 'integer',
                'description' => '',
            ],
        ];

        yield 'numeric' => [
            ['numeric_param' => 'numeric'],
            ['numeric_param' => ['description' => $description]],
            [
                'type' => 'number',
                'description' => $description.'.',
            ],
        ];

        yield 'file' => [
            ['file_param' => 'file|required'],
            ['file_param' => ['description' => $description]],
            [
                'description' => "{$description}. Must be a file.",
                'type' => 'file',
            ],
        ];

        yield 'image' => [
            ['image_param' => 'image|required'],
            [],
            [
                'description' => 'Must be an image.',
                'type' => 'file',
            ],
        ];

        yield 'timezone' => [
            ['timezone_param' => 'timezone|required'],
            [],
            [
                'description' => 'Must be a valid time zone, such as <code>Africa/Accra</code>.',
                'type' => 'string',
            ],
        ];

        yield 'email' => [
            ['email_param' => 'email|required'],
            [],
            [
                'description' => 'Must be a valid email address.',
                'type' => 'string',
            ],
        ];

        yield 'url' => [
            ['url_param' => 'url|required'],
            ['url_param' => ['description' => $description]],
            [
                'description' => "{$description}. Must be a valid URL.",
                'type' => 'string',
            ],
        ];

        yield 'ip' => [
            ['ip_param' => 'ip|required'],
            ['ip_param' => ['description' => $description]],
            [
                'description' => "{$description}. Must be a valid IP address.",
                'type' => 'string',
            ],
        ];

        yield 'json' => [
            ['json_param' => 'json|required'],
            ['json_param' => []],
            [
                'description' => 'Must be a valid JSON string.',
                'type' => 'string',
            ],
        ];

        yield 'date' => [
            ['date_param' => 'date|required'],
            [],
            [
                'description' => 'Must be a valid date.',
                'type' => 'string',
            ],
        ];

        yield 'date_format' => [
            ['date_format_param' => 'date_format:Y-m-d|required'],
            ['date_format_param' => ['description' => $description]],
            [
                'description' => "{$description}. Must be a valid date in the format <code>Y-m-d</code>.",
                'type' => 'string',
            ],
        ];

        yield 'in' => [
            ['in_param' => 'in:3,5,6'],
            ['in_param' => ['description' => $description]],
            [
                'description' => $description.'.',
                'type' => 'string',
                'enumValues' => [3, 5, 6],
            ],
        ];

        yield 'not_in' => [
            ['not_param' => 'not_in:3,5,6'],
            [],
            [
                'description' => 'Must not be one of <code>3</code>, <code>5</code>, or <code>6</code>.',
            ],
        ];

        yield 'digits' => [
            ['digits_param' => 'digits:8'],
            [],
            [
                'description' => 'Must be 8 digits.',
                'type' => 'string',
            ],
        ];

        yield 'digits_between' => [
            ['digits_between_param' => 'digits_between:2,8'],
            [],
            [
                'description' => 'Must be between 2 and 8 digits.',
                'type' => 'string',
            ],
        ];

        yield 'alpha' => [
            ['alpha_param' => 'alpha'],
            [],
            [
                'description' => 'Must contain only letters.',
                'type' => 'string',
            ],
        ];

        yield 'alpha_dash' => [
            ['alpha_dash_param' => 'alpha_dash'],
            [],
            [
                'description' => 'Must contain only letters, numbers, dashes and underscores.',
                'type' => 'string',
            ],
        ];

        yield 'alpha_num' => [
            ['alpha_num_param' => 'alpha_num'],
            [],
            [
                'description' => 'Must contain only letters and numbers.',
                'type' => 'string',
            ],
        ];

        yield 'ends_with' => [
            ['ends_with_param' => 'ends_with:go,ha'],
            [],
            [
                'description' => 'Must end with one of <code>go</code> or <code>ha</code>.',
                'type' => 'string',
            ],
        ];

        yield 'starts_with' => [
            ['starts_with_param' => 'starts_with:go,ha'],
            [],
            [
                'description' => 'Must start with one of <code>go</code> or <code>ha</code>.',
                'type' => 'string',
            ],
        ];

        yield 'uuid' => [
            ['uuid_param' => 'uuid'],
            [],
            [
                'description' => 'Must be a valid UUID.',
                'type' => 'string',
            ],
        ];

        yield 'required_if' => [
            ['required_if_param' => 'required_if:another_field,a_value'],
            [],
            ['description' => 'This field is required when <code>another_field</code> is <code>a_value</code>.'],
        ];

        yield 'required_unless' => [
            ['required_unless_param' => 'string|required_unless:another_field,a_value'],
            [],
            ['description' => 'This field is required unless <code>another_field</code> is in <code>a_value</code>.'],
        ];

        yield 'required_with' => [
            ['required_with_param' => 'required_with:another_field,some_other_field'],
            [],
            ['description' => 'This field is required when <code>another_field</code> or <code>some_other_field</code> is present.'],
        ];

        yield 'required_with_all' => [
            ['required_with_all_param' => 'required_with_all:another_field,some_other_field'],
            [],
            ['description' => 'This field is required when <code>another_field</code> and <code>some_other_field</code> are present.'],
        ];

        yield 'required_without' => [
            ['required_without_param' => 'string|required_without:another_field,some_other_field'],
            [],
            ['description' => 'This field is required when <code>another_field</code> or <code>some_other_field</code> is not present.'],
        ];

        yield 'required_without_all' => [
            ['required_without_all_param' => 'string|required_without_all:another_field,some_other_field'],
            [],
            ['description' => 'This field is required when none of <code>another_field</code> and <code>some_other_field</code> are present.'],
        ];

        yield 'same' => [
            ['same_param' => 'same:other_field'],
            [],
            ['description' => 'The value and <code>other_field</code> must match.'],
        ];

        yield 'different' => [
            ['different_param' => 'string|different:other_field'],
            [],
            ['description' => 'The value and <code>other_field</code> must be different.'],
        ];

        yield 'after' => [
            ['after_param' => 'after:2020-02-12'],
            [],
            ['description' => 'Must be a date after <code>2020-02-12</code>.'],
        ];

        yield 'before_or_equal' => [
            ['before_or_equal_param' => 'before_or_equal:2020-02-12'],
            [],
            ['description' => 'Must be a date before or equal to <code>2020-02-12</code>.'],
        ];

        yield 'size (number)' => [
            ['size_param' => 'numeric|size:6'],
            [],
            ['description' => 'Must be 6.'],
        ];

        yield 'size (string)' => [
            ['size_param' => 'string|size:6'],
            [],
            ['description' => 'Must be 6 characters.'],
        ];

        yield 'size (file)' => [
            ['size_param' => 'file|size:6'],
            [],
            ['description' => 'Must be a file. Must be 6 kilobytes.'],
        ];

        yield 'max (number)' => [
            ['max_param' => 'numeric|max:6'],
            [],
            ['description' => 'Must not be greater than 6.'],
        ];

        yield 'max (string)' => [
            ['max_param' => 'string|max:6'],
            [],
            ['description' => 'Must not be greater than 6 characters.'],
        ];

        yield 'max (file)' => [
            ['max_param' => 'file|max:6'],
            [],
            ['description' => 'Must be a file. Must not be greater than 6 kilobytes.'],
        ];

        yield 'max (untyped)' => [
            ['max_param' => 'max:6'],
            [],
            ['description' => 'Must not be greater than 6 characters.'],
        ];

        yield 'min (number)' => [
            ['min_param' => 'numeric|min:6'],
            [],
            ['description' => 'Must be at least 6.'],
        ];

        yield 'min (string)' => [
            ['min_param' => 'string|min:6'],
            [],
            ['description' => 'Must be at least 6 characters.'],
        ];

        yield 'min (file)' => [
            ['min_param' => 'file|min:6'],
            [],
            ['description' => 'Must be a file. Must be at least 6 kilobytes.'],
        ];

        yield 'between (number)' => [
            ['between_param' => 'numeric|between:1,2'],
            [],
            ['description' => 'Must be between 1 and 2.'],
        ];

        yield 'between (string)' => [
            ['between_param' => 'string|between:1,2'],
            [],
            ['description' => 'Must be between 1 and 2 characters.'],
        ];

        yield 'between (file)' => [
            ['between_param' => 'file|between:1,2'],
            [],
            ['description' => 'Must be a file. Must be between 1 and 2 kilobytes.'],
        ];

        yield 'regex' => [
            ['regex_param' => 'regex:/\d/'],
            [],
            ['description' => 'Must match the regex /\d/.'],
        ];

        yield 'accepted' => [
            ['accepted_param' => 'accepted'],
            [],
            [
                'type' => 'boolean',
                'description' => 'Must be accepted.',
            ],
        ];

        yield 'exists' => [
            ['exists_param' => 'exists:users,id'],
            [],
            [
                'description' => 'Must match an existing stored value.',
            ],
        ];

        yield 'unsupported' => [
            ['unsupported_param' => [new DummyValidationRule, 'bail']],
            ['unsupported_param' => ['description' => $description]],
            ['description' => "{$description}."],
        ];

        yield 'accepted_if' => [
            ['accepted_if_param' => 'accepted_if:another_field,a_value'],
            [],
            [
                'type' => 'boolean',
                'description' => 'Must be accepted when <code>another_field</code> is <code>a_value</code>.',
            ],
        ];
    }

    public function test_can_parse_rule_objects()
    {
        $results = $this->strategy->parse([
            'in_param' => ['numeric', Rule::in([3, 5, 6])],
        ]);
        $this->assertEquals(
            [3, 5, 6],
            $results['in_param']['enumValues']
        );
    }

    public function test_can_transform_arrays_and_objects()
    {
        $ruleset = [
            'array_param' => 'array|required',
            'array_param.*' => 'string',
        ];
        $results = $this->strategy->parse($ruleset);
        $this->assertCount(1, $results);
        $this->assertEquals('string[]', $results['array_param']['type']);

        $ruleset = [
            'object_param' => 'array|required',
            'object_param.field1.*' => 'string',
            'object_param.field2' => 'integer|required',
        ];
        $results = $this->strategy->parse($ruleset);
        $this->assertCount(3, $results);
        $this->assertEquals('object', $results['object_param']['type']);
        $this->assertEquals('string[]', $results['object_param.field1']['type']);
        $this->assertEquals('integer', $results['object_param.field2']['type']);

        $ruleset = [
            'array_of_objects_with_array.*.another.*.one.field1.*' => 'string|required',
            'array_of_objects_with_array.*.another.*.one.field2' => 'integer',
            'array_of_objects_with_array.*.another.*.two.field2' => 'numeric',
        ];
        $results = $this->strategy->parse($ruleset);
        $this->assertCount(7, $results);
        $this->assertEquals('object[]', $results['array_of_objects_with_array']['type']);
        $this->assertEquals('object[]', $results['array_of_objects_with_array[].another']['type']);
        $this->assertEquals('object', $results['array_of_objects_with_array[].another[].one']['type']);
        $this->assertEquals('object', $results['array_of_objects_with_array[].another[].two']['type']);
        $this->assertEquals('string[]', $results['array_of_objects_with_array[].another[].one.field1']['type']);
        $this->assertEquals('integer', $results['array_of_objects_with_array[].another[].one.field2']['type']);
        $this->assertEquals('number', $results['array_of_objects_with_array[].another[].two.field2']['type']);

        $ruleset = [
            '*.foo' => 'required|array',
            '*.foo.*' => 'required|array',
            '*.foo.*.bar' => 'required',
        ];
        $results = $this->strategy->parse($ruleset);
        $this->assertCount(3, $results);
        $this->assertEquals('object', $results['*']['type']);
        $this->assertEquals('object[]', $results['*.foo']['type']);
        $this->assertEquals('string', $results['*.foo[].bar']['type']);
    }

    public function test_child_does_not_overwrite_parent_status()
    {
        $ruleset = [
            'array_param' => 'array|required',
            'array_param.*' => 'array|required',
            'array_param.*.an_item' => 'string|required',
        ];
        $results = $this->strategy->parse($ruleset);
        $this->assertCount(2, $results);
        $this->assertEquals(true, $results['array_param']['required']);
    }

    public function test_array_status_is_not_taken_from_its_items()
    {
        $results = $this->strategy->parse([
            'ids' => 'required|array',
            'ids.*' => 'integer',
            'tags' => 'array',
            'tags.*' => 'required|string',
            'cars' => 'required|array',
            'cars.*' => 'array',
            'cars.*.year' => 'integer',
            'data' => 'array',
            'data.matrix' => 'required|array',
            'data.matrix.*' => 'array',
            'data.matrix.*.*' => 'integer',
        ]);

        $this->assertEquals('integer[]', $results['ids']['type']);
        $this->assertTrue($results['ids']['required']);
        $this->assertEquals('string[]', $results['tags']['type']);
        $this->assertFalse($results['tags']['required']);
        $this->assertEquals('object[]', $results['cars']['type']);
        $this->assertTrue($results['cars']['required']);
        $this->assertEquals('integer[][]', $results['data.matrix']['type']);
        $this->assertTrue($results['data.matrix']['required']);
    }

    public function test_keeps_array_description_and_example_when_items_have_rules()
    {
        $results = $this->strategy->parse([
            'ids' => 'required|array|max:5',
            'ids.*' => 'integer|min:10',
            'tags' => 'array',
            'tags.*' => 'string',
            'names' => 'array',
            'names.*' => 'string',
        ], [
            'ids' => ['description' => 'The user IDs', 'example' => [11, 12]],
            'tags' => ['example' => 'No-example'],
            'names.*' => ['description' => 'A name', 'example' => 'Ada'],
        ]);

        $this->assertEquals('The user IDs. Must not have more than 5 items. Must be at least 10.', $results['ids']['description']);
        $this->assertEquals([11, 12], $results['ids']['example']);
        $this->assertNull($results['tags']['example']);
        $this->assertEquals('A name.', $results['names']['description']);
        $this->assertEquals(['Ada'], $results['names']['example']);
    }

    public function test_generates_array_example_from_items_when_array_example_cannot_be_used()
    {
        $results = $this->strategy->parse([
            'ids' => 'array',
            'ids.*' => 'integer',
            'photos' => 'array',
            'photos.*' => 'image',
            'users' => 'array',
            'users.*' => 'required|exists:users,id',
            'rows' => 'array',
            'rows.*' => 'array',
            'rows.*.*' => 'integer',
        ], [
            'ids' => ['example' => 5],
            'rows' => ['example' => ['a' => [1, 2]]],
            'photos' => ['example' => ['photo.png']],
        ]);

        $this->assertIsInt($results['ids']['example'][0]);
        $this->assertInstanceOf(UploadedFile::class, $results['photos']['example'][0]);
        $this->assertIsString($results['users']['example'][0]);
        $this->assertIsInt($results['rows']['example'][0][0]);
    }

    public function test_always_generates_example_for_required_array()
    {
        $results = $this->strategy->parse([
            'null' => 'required|array',
            'null.*' => 'integer',
            'no_example' => 'required|array',
            'no_example.*' => 'integer',
            'text' => 'required|array',
            'text.*' => 'integer',
        ], [
            'null' => ['example' => null],
            'no_example' => ['example' => 'No-example'],
            'text' => ['example' => '1,2,3'],
        ]);

        $this->assertIsInt($results['null']['example'][0]);
        $this->assertIsInt($results['no_example']['example'][0]);
        $this->assertIsInt($results['text']['example'][0]);
    }

    public function test_does_not_repeat_description_set_on_both_array_and_items()
    {
        $results = $this->strategy->parse([
            'ids' => 'array|max:5',
            'ids.*' => 'integer|min:10',
            'names.*' => 'string',
        ], [
            'ids' => ['description' => 'The IDs'],
            'ids.*' => ['description' => 'The IDs'],
            'names' => ['description' => 'The names'],
            'names.*' => ['description' => 'The names'],
        ]);

        $this->assertEquals('The IDs. Must not have more than 5 items. Must be at least 10.', $results['ids']['description']);
        $this->assertEquals('The names.', $results['names']['description']);
    }

    public function test_can_parse_custom_closure_rules()
    {
        // Single line DocComment
        $ruleset = [
            'closure' => [
                'bail', 'required',
                /** This is a single line parsed closure rule. */
                function ($attribute, $value, $fail) {
                    $fail('Always fail.');
                },
            ],
        ];

        $results = $this->strategy->parse($ruleset);
        $this->assertEquals(
            'This is a single line parsed closure rule.',
            $results['closure']['description']
        );

        // Block DocComment
        $ruleset = [
            'closure' => [
                'bail', 'required',
                /**
                 * This is a block DocComment
                 * parsed on a closure rule.
                 * Extra info.
                 */
                function ($attribute, $value, $fail) {
                    $fail('Always fail.');
                },
            ],
        ];

        $results = $this->strategy->parse($ruleset);
        $this->assertEquals(
            'This is a block DocComment parsed on a closure rule. Extra info.',
            $results['closure']['description']
        );
    }

    public function test_can_parse_custom_rule_classes()
    {
        $ruleset = [
            'param1' => ['bail', 'required', new DummyWithDocsValidationRule],
        ];

        $ruleset['param2'] = [new DummyInvokableValidationRule];
        global $laravel10Rules;
        if ($laravel10Rules) {
            $ruleset['param3'] = [new DummyL10ValidationRule];
        }

        $results = $this->strategy->parse($ruleset);
        $this->assertEquals(true, $results['param1']['required']);
        $this->assertEquals('This is a dummy test rule.', $results['param1']['description']);
        $this->assertEquals('This rule is invokable.', $results['param2']['description']);
        if (isset($results['param3'])) {
            $this->assertEquals('This is a custom rule.', $results['param3']['description']);
        }
    }

    public function test_can_parse_enum_rules()
    {
        $results = $this->strategy->parse([
            'enum' => [
                'required',
                Rule::enum(Fixtures\TestStringBackedEnum::class),
            ],
        ]);
        $this->assertEquals('string', $results['enum']['type']);
        $this->assertEquals(
            ['red', 'green', 'blue'],
            $results['enum']['enumValues']
        );
        $this->assertTrue(in_array(
            $results['enum']['example'],
            array_map(fn ($case) => $case->value, Fixtures\TestStringBackedEnum::cases())
        ));

        $results = $this->strategy->parse([
            'enum' => [
                'required',
                new Enum(Fixtures\TestIntegerBackedEnum::class),
                // Not supported in Laravel 8
                // Rule::enum(Fixtures\TestIntegerBackedEnum::class)
            ],
        ]);
        $this->assertEquals('integer', $results['enum']['type']);
        $this->assertEquals(
            [1, 2, 3],
            $results['enum']['enumValues']
        );
        $this->assertTrue(in_array(
            $results['enum']['example'],
            array_map(fn ($case) => $case->value, Fixtures\TestIntegerBackedEnum::cases())
        ));

        $results = $this->strategy->parse([
            'enum' => [
                'required',
                new Enum(Fixtures\TestStringBackedEnum::class),
                // Not supported in Laravel 8
                // Rule::enum(Fixtures\TestStringBackedEnum::class),
            ],
        ], [
            'enum' => ['description' => 'A description'],
        ]);
        $this->assertEquals('string', $results['enum']['type']);
        $this->assertEquals(
            'A description.',
            $results['enum']['description']
        );
        $this->assertTrue(in_array(
            $results['enum']['example'],
            array_map(fn ($case) => $case->value, Fixtures\TestStringBackedEnum::cases())
        ));
    }

    public function test_can_translate_validation_rules_with_types_with_translator_without_array_support()
    {
        // Single line DocComment
        $ruleset = [
            'nested' => [
                'string', 'max:20',
            ],
        ];

        $results = $this->strategy->parse($ruleset);

        $this->assertEquals('Must not be greater than 20 characters.', $results['nested']['description']);

        $this->app->extend('translator', function ($command, $app) {
            $loader = $app['translation.loader'];
            $locale = $app['config']['app.locale'];

            return new DummyTranslator($loader, $locale);
        });

        $results = $this->strategy->parse($ruleset);

        $this->assertEquals('successfully translated by concatenated string.', $results['nested']['description']);
    }

    public function test_can_parse_nullable_rules()
    {
        $ruleset = [
            'nullable_param' => 'nullable|string',
        ];

        $results = $this->strategy->parse($ruleset);

        $this->assertTrue($results['nullable_param']['nullable']);

        $ruleset = [
            'nullable_param' => 'string',
        ];

        $results = $this->strategy->parse($ruleset);

        $this->assertFalse($results['nullable_param']['nullable']);

        $ruleset = [
            'required_param' => 'required|nullable|string',
        ];

        $results = $this->strategy->parse($ruleset);

        $this->assertFalse($results['required_param']['nullable']);

        $ruleset = [
            'array_param' => 'array',
            'array_param.*.field' => 'nullable|string',
        ];

        $results = $this->strategy->parse($ruleset);

        $this->assertFalse($results['array_param']['nullable']);
        $this->assertTrue($results['array_param[].field']['nullable']);

        $ruleset = [
            'object' => 'array',
            'object.field1' => 'string',
            'object.field2' => 'nullable|string',
        ];

        $results = $this->strategy->parse($ruleset);

        $this->assertFalse($results['object']['nullable']);
        $this->assertFalse($results['object.field1']['nullable']);
        $this->assertTrue($results['object.field2']['nullable']);
    }

    public function test_can_parse_rules_which_reference_other_fields()
    {
        $ruleset = [
            'to_time' => 'date|max:6',
            'from_time' => [
                'date',
                'before:to_time',
            ],
        ];

        $results = $this->strategy->parse($ruleset);

        $this->assertEquals('Must be a valid date. Must be a date before <code>to_time</code>.', $results['from_time']['description']);
    }

    public function test_sometimes_rule_prevents_required_from_required_rule()
    {
        $ruleset = [
            'optional_field' => 'sometimes|required',
        ];

        $results = $this->strategy->parse($ruleset);

        $this->assertFalse($results['optional_field']['required'], 'Field with "sometimes|required" should not be required');
        $this->assertTrue($results['optional_field']['sometimes'], 'Field should have "sometimes" flag set');
    }

    public function test_sometimes_rule_prevents_required_from_accepted_rule()
    {
        $ruleset = [
            'consent_cgu' => 'sometimes|accepted',
        ];

        $results = $this->strategy->parse($ruleset);

        $this->assertTrue($results['consent_cgu']['sometimes'], 'Field should have "sometimes" flag set');
        $this->assertFalse($results['consent_cgu']['required'], 'Field with "sometimes|accepted" should not be required');
    }

    public function test_required_before_sometimes_remains_required()
    {
        $ruleset = [
            'should_be_required' => 'required|sometimes',
        ];

        $results = $this->strategy->parse($ruleset);

        $this->assertTrue($results['should_be_required']['required'], 'Field with "required|sometimes" should remain required');
        $this->assertTrue($results['should_be_required']['sometimes'], 'Field should have "sometimes" flag set');
    }

    public function test_accepted_before_sometimes_remains_required()
    {
        $ruleset = [
            'should_be_required' => 'accepted|sometimes',
        ];

        $results = $this->strategy->parse($ruleset);

        $this->assertTrue($results['should_be_required']['required'], 'Field with "accepted|sometimes" should remain required');
        $this->assertTrue($results['should_be_required']['sometimes'], 'Field should have "sometimes" flag set');
    }

    public function test_sometimes_with_other_validation_rules()
    {
        $ruleset = [
            'sometimes_email' => 'sometimes|email',
            'sometimes_numeric' => 'sometimes|numeric|min:5',
            'sometimes_array' => 'sometimes|array',
        ];

        $results = $this->strategy->parse($ruleset);

        // All should not be required
        $this->assertFalse($results['sometimes_email']['required']);
        $this->assertFalse($results['sometimes_numeric']['required']);
        $this->assertFalse($results['sometimes_array']['required']);

        // All should have sometimes flag
        $this->assertTrue($results['sometimes_email']['sometimes']);
        $this->assertTrue($results['sometimes_numeric']['sometimes']);
        $this->assertTrue($results['sometimes_array']['sometimes']);

        // Types should be set correctly
        $this->assertEquals('string', $results['sometimes_email']['type']);
        $this->assertEquals('number', $results['sometimes_numeric']['type']);
        $this->assertEquals('object', $results['sometimes_array']['type']);
    }
}

class DummyValidationRule implements \Illuminate\Contracts\Validation\Rule
{
    public function passes($attribute, $value)
    {
        return true;
    }

    public function message()
    {
        return '.';
    }
}

class DummyWithDocsValidationRule implements \Illuminate\Contracts\Validation\Rule
{
    public function passes($attribute, $value)
    {
        return true;
    }

    public function message()
    {
        return '.';
    }

    public static function docs()
    {
        return [
            'description' => 'This is a dummy test rule.',
            'example' => 'Default example, only added if none other give.',
        ];
    }
}

// Laravel 9 introduced InvokableRule
class DummyInvokableValidationRule implements InvokableRule
{
    public function __invoke($attribute, $value, $fail)
    {
        if (mb_strtoupper($value) !== $value) {
            $fail(':attribute must be uppercase.');
        }
    }

    public function docs()
    {
        return [
            'description' => 'This rule is invokable.',
        ];
    }
}

if ($laravel10Rules) {
    // Laravel 10 deprecated the previous Rule and InvokableRule classes for a single interface
    // (https://github.com/laravel/framework/pull/45954)
    class DummyL10ValidationRule implements ValidationRule
    {
        public function validate(string $attribute, mixed $value, \Closure $fail): void
        {
            if (mb_strtoupper($value) !== $value) {
                $fail('The :attribute must be an attribute.');
            }
        }

        public static function docs()
        {
            return [
                'description' => 'This is a custom rule.',
            ];
        }
    }
}

class DummyTranslator extends Translator
{
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        if ($key === 'validation.max.string') {
            return 'successfully translated by concatenated string';
        }

        return $key;
    }
}
