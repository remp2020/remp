<?php
declare(strict_types=1);

namespace Tests\Unit\ContentGenerator\Engine;

use Nette\Utils\ArrayHash;
use Nette\Utils\DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Remp\MailerModule\Models\ContentGenerator\Engine\EngineFactory;
use Remp\MailerModule\Models\ContentGenerator\Engine\TwigEngine;
use Remp\MailerModule\Models\PageMeta\Audio;
use Remp\MailerModule\Models\PageMeta\AudioOriginEnum;
use Remp\MailerModule\Models\PageMeta\Meta;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\Sandbox\SecurityNotAllowedFilterError;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\Sandbox\SecurityNotAllowedMethodError;
use Twig\Sandbox\SecurityNotAllowedPropertyError;
use Twig\Sandbox\SecurityNotAllowedTagError;
use Twig\Sandbox\SecurityNotAllowedTestError;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

class TwigEngineTest extends TestCase
{
    public function testAddedExtensionIsAvailableInTemplates(): void
    {
        $twigEngine = new TwigEngine();
        $twigEngine->addExtension(new class extends AbstractExtension {
            public function getFilters(): array
            {
                return [new TwigFilter('shout', fn (string $value) => strtoupper($value) . '!')];
            }

            public function getFunctions(): array
            {
                return [new TwigFunction('greeting', fn () => 'hello')];
            }

            public function getTests(): array
            {
                return [new TwigTest('loud', fn (string $value) => str_ends_with($value, '!'))];
            }
        });

        $this->assertSame('HELLO!', $twigEngine->render('{{ greeting|shout }}', ['greeting' => 'hello']));
        // extensions apply to every render, not only the first one
        $this->assertSame('BYE!', $twigEngine->render('{{ "bye"|shout }}'));
        $this->assertSame('hello', $twigEngine->render('{{ greeting() }}'));
        $this->assertSame('yes', $twigEngine->render('{{ "bye!" is loud ? "yes" : "no" }}'));
    }

    public static function allowedTemplateDataProvider(): array
    {
        return [
            'DefaultTagsFiltersAndFunctions_ShouldRender' => [
                'template' => '{% for item in items %}{{ item }}{% endfor %}{{ include("footer") }}',
                'params' => ['items' => ['<b>'], 'snippets' => ['footer' => '<i>Footer</i>']],
                'expectedOutput' => '&lt;b&gt;<i>Footer</i>',
            ],
            'AutoescapeTag_ShouldRender' => [
                'template' => '{% autoescape false %}{{ html }}{% endautoescape %}',
                'params' => ['html' => '<b>'],
                'expectedOutput' => '<b>',
            ],
            'MacroImportedFromSnippet_ShouldRender' => [
                'template' => '{% import "macros" as macros %}{% from "macros" import greet %}'
                    . '{{ macros.greet("Jane") }}, {{ greet("John") }}',
                'params' => ['snippets' => ['macros' => '{% macro greet(name) %}Hello {{ name }}{% endmacro %}']],
                'expectedOutput' => 'Hello Jane, Hello John',
            ],
            'ArrowFunctionFilters_ShouldRender' => [
                'template' => '{{ [1, 3, 2]|sort((a, b) => b <=> a)|join(",") }}|'
                    . '{{ [1, 2, 3]|reduce((sum, value) => sum + value) }}|{{ [1, 2, 3]|find(value => value > 1) }}',
                'params' => [],
                'expectedOutput' => '3,2,1|6|2',
            ],
            'DateModifyFilter_ShouldRender' => [
                'template' => '{{ day|date_modify("+1 day")|date("Y-m-d") }}',
                'params' => ['day' => '2026-05-06'],
                'expectedOutput' => '2026-05-07',
            ],
            'RandomFunction_ShouldRender' => [
                'template' => '{{ random([7]) }}',
                'params' => [],
                'expectedOutput' => '7',
            ],
            'IntlNumberStyleFilter_ShouldRender' => [
                'template' => '{{ 5|format_spellout_number(locale="en") }}',
                'params' => [],
                'expectedOutput' => 'five',
            ],
            'NetteDateTime_ShouldBeFormatted' => [
                'template' => '{{ time|date("Y-m-d") }}',
                'params' => ['time' => new DateTime('2026-05-06 10:00:00')],
                'expectedOutput' => '2026-05-06',
            ],
            'DateDifference_ShouldRender' => [
                'template' => '{{ date(from).diff(date(to)).days }}',
                'params' => ['from' => '2026-05-01', 'to' => '2026-05-06'],
                'expectedOutput' => '5',
            ],
            'DateDifferenceFormat_ShouldRender' => [
                'template' => '{{ date(from).diff(date(to)).format("%a days") }}',
                'params' => ['from' => '2026-05-01', 'to' => '2026-05-06'],
                'expectedOutput' => '5 days',
            ],
            'DecodedJsonObject_ShouldBeReadable' => [
                'template' => '{{ post.author.name }}',
                'params' => ['post' => json_decode('{"author": {"name": "Jane Doe"}}')],
                'expectedOutput' => 'Jane Doe',
            ],
        ];
    }

    #[DataProvider('allowedTemplateDataProvider')]
    public function testRenderOfAllowedTemplate(string $template, array $params, string $expectedOutput): void
    {
        $this->assertSame($expectedOutput, (new TwigEngine())->render($template, $params));
    }

    public static function notAllowedTemplateDataProvider(): array
    {
        return [
            'NotAllowedFilter_ShouldThrow' => [
                'template' => '{{ [7]|shuffle|join }}',
                'params' => [],
                'expectedException' => SecurityNotAllowedFilterError::class,
            ],
            'NotAllowedFunction_ShouldThrow' => [
                'template' => '{{ constant("E_ERROR") }}',
                'params' => [],
                'expectedException' => SecurityNotAllowedFunctionError::class,
            ],
            'NotAllowedTag_ShouldThrow' => [
                'template' => '{% extends "layout" %}',
                'params' => [],
                'expectedException' => SecurityNotAllowedTagError::class,
            ],
            'NotAllowedTest_ShouldThrow' => [
                'template' => '{{ 1 is constant("E_ERROR") ? "yes" : "no" }}',
                'params' => [],
                'expectedException' => SecurityNotAllowedTestError::class,
            ],
            'NotAllowedMethod_ShouldThrow' => [
                'template' => '{{ item.getTitle() }}',
                'params' => ['item' => new Meta(title: 'Example title')],
                'expectedException' => SecurityNotAllowedMethodError::class,
            ],
            'NotAllowedProperty_ShouldThrow' => [
                'template' => '{{ period.start|date("Y-m-d") }}',
                'params' => ['period' => new \DatePeriod(new \DateTime('2026-05-06'), new \DateInterval('P1D'), 2)],
                'expectedException' => SecurityNotAllowedPropertyError::class,
            ],
            'MissingProperty_ShouldThrow' => [
                'template' => '{{ item.url }}',
                'params' => ['item' => new Meta(title: 'Example title')],
                'expectedException' => SecurityNotAllowedPropertyError::class,
            ],
            'StdClassSubclassProperty_ShouldThrow' => [
                'template' => '{{ user.name }}',
                'params' => ['user' => ArrayHash::from(['name' => 'Jane Doe'])],
                'expectedException' => SecurityNotAllowedPropertyError::class,
            ],
        ];
    }

    /**
     * @param class-string<\Throwable> $expectedException
     */
    #[DataProvider('notAllowedTemplateDataProvider')]
    public function testRenderOfNotAllowedTemplate(string $template, array $params, string $expectedException): void
    {
        $this->expectException($expectedException);
        (new TwigEngine())->render($template, $params);
    }

    public static function functionNameAsCallbackDataProvider(): array
    {
        return [
            'FilterFilter_ShouldThrow' => ['template' => '{{ ["a"]|filter("ctype_alpha")|join }}'],
            'FindFilter_ShouldThrow' => ['template' => '{{ ["a"]|find("ctype_alpha") }}'],
            'MapFilter_ShouldThrow' => ['template' => '{{ ["a"]|map("strtoupper")|join }}'],
            'ReduceFilter_ShouldThrow' => ['template' => '{{ [1, 2]|reduce("max") }}'],
            'SortFilter_ShouldThrow' => ['template' => '{{ ["b", "a"]|sort("strcmp")|join }}'],
        ];
    }

    #[DataProvider('functionNameAsCallbackDataProvider')]
    public function testFunctionNameAsFilterCallbackIsRejected(string $template): void
    {
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('must be a Closure in sandbox mode');
        (new TwigEngine())->render($template);
    }

    public function testConfiguredEngineAllowsPageMetaGetters(): void
    {
        $twigEngine = $GLOBALS['container']->getByType(EngineFactory::class)->engine();
        $item = new Meta(
            title: 'Example title',
            description: 'Example description',
            image: 'https://example.com/image.jpg',
            authors: ['Jane Doe', 'John Doe'],
            audio: new Audio(
                url: 'https://example.com/audio.mp3',
                size: 1024,
                durationInSeconds: 90,
                thumbnailUrl: 'https://example.com/thumbnail.jpg',
                origin: AudioOriginEnum::Native,
            ),
        );

        $output = $twigEngine->render(
            '{{ item.title }}|{{ item.description }}|{{ item.image }}|{{ item.authors|join(", ") }}|'
            . '{{ item.audio.url }}|{{ item.audio.size }}|{{ item.audio.durationInSeconds }}|'
            . '{{ item.audio.thumbnailUrl }}|{{ item.audio.origin }}',
            ['item' => $item],
        );

        $this->assertSame(
            'Example title|Example description|https://example.com/image.jpg|Jane Doe, John Doe|'
            . 'https://example.com/audio.mp3|1024|90|https://example.com/thumbnail.jpg|native',
            $output,
        );
    }

    public function testConfiguredEngineRendersMissingPageMetaAttributeEmpty(): void
    {
        $twigEngine = $GLOBALS['container']->getByType(EngineFactory::class)->engine();
        $item = new Meta(title: 'Example title', audio: new Audio(url: 'https://example.com/audio.mp3'));

        $output = $twigEngine->render(
            '{{ item.url ?: "no url" }}|{{ item.audio.duration ?: "no duration" }}',
            ['item' => $item],
        );

        $this->assertSame('no url|no duration', $output);
    }

    public function testAllowTags(): void
    {
        $twigEngine = new TwigEngine();
        $twigEngine->allowTags(['extends']);

        $output = $twigEngine->render('{% extends "layout" %}', ['snippets' => ['layout' => 'Layout']]);

        $this->assertSame('Layout', $output);
    }

    public function testAllowFilters(): void
    {
        $twigEngine = new TwigEngine();
        $twigEngine->allowFilters(['shuffle']);

        $this->assertSame('7', $twigEngine->render('{{ [7]|shuffle|join }}'));
    }

    public function testAllowFunctions(): void
    {
        $twigEngine = new TwigEngine();
        $twigEngine->allowFunctions(['constant']);

        $this->assertSame('1', $twigEngine->render('{{ constant("E_ERROR") }}'));
    }

    public function testAllowTests(): void
    {
        $twigEngine = new TwigEngine();
        $twigEngine->allowTests(['constant']);

        $this->assertSame('yes', $twigEngine->render('{{ 1 is constant("E_ERROR") ? "yes" : "no" }}'));
    }

    public function testAllowMethods(): void
    {
        $twigEngine = new TwigEngine();
        $twigEngine->allowMethods(Meta::class, ['getTitle']);

        $output = $twigEngine->render('{{ item.title }}', ['item' => new Meta(title: 'Example title')]);

        $this->assertSame('Example title', $output);
    }

    public function testAllowProperties(): void
    {
        $twigEngine = new TwigEngine();
        $twigEngine->allowProperties(\DatePeriod::class, ['start']);

        $output = $twigEngine->render(
            '{{ period.start|date("Y-m-d") }}',
            ['period' => new \DatePeriod(new \DateTime('2026-05-06'), new \DateInterval('P1D'), 2)],
        );

        $this->assertSame('2026-05-06', $output);
    }

    public function testAllowPropertiesWildcardRendersMissingAttributeEmpty(): void
    {
        $twigEngine = new TwigEngine();
        $twigEngine->allowProperties(Meta::class, ['*']);

        $output = $twigEngine->render('{{ item.url ?: "no url" }}', ['item' => new Meta(title: 'Example title')]);

        $this->assertSame('no url', $output);
    }

    public function testAllowPropertiesWildcardDoesNotAllowMethods(): void
    {
        $twigEngine = new TwigEngine();
        $twigEngine->allowProperties(Meta::class, ['*']);

        $this->expectException(SecurityNotAllowedMethodError::class);
        $twigEngine->render('{{ item.title }}', ['item' => new Meta(title: 'Example title')]);
    }

    public function testChangesMadeAfterRenderApplyToNextRender(): void
    {
        $twigEngine = new TwigEngine();
        $twigEngine->render('rendered before the changes');

        $twigEngine->allowTags(['extends']);
        $twigEngine->allowFilters(['shuffle']);
        $twigEngine->allowFunctions(['constant']);
        $twigEngine->allowTests(['constant']);
        $twigEngine->allowMethods(Meta::class, ['getTitle']);
        $twigEngine->allowProperties(\DatePeriod::class, ['start']);
        $twigEngine->addExtension(new class extends AbstractExtension {
            public function getFilters(): array
            {
                return [new TwigFilter('shout', fn (string $value) => strtoupper($value) . '!')];
            }
        });

        $output = $twigEngine->render(
            '{% extends "layout" %}{% block content %}'
            . '{{ item.title }}|{{ period.start|date("Y-m-d") }}|{{ constant("E_ERROR") }}|{{ "hi"|shout }}|'
            . '{{ [7]|shuffle|join }}|{{ 1 is constant("E_ERROR") ? "yes" : "no" }}'
            . '{% endblock %}',
            [
                'item' => new Meta(title: 'Example title'),
                'period' => new \DatePeriod(new \DateTime('2026-05-06'), new \DateInterval('P1D'), 2),
                'snippets' => ['layout' => '{% block content %}{% endblock %}'],
            ],
        );

        $this->assertSame('Example title|2026-05-06|1|HI!|7|yes', $output);
    }

    public function testSnippetOfPreviousRenderIsNotAvailable(): void
    {
        $twigEngine = new TwigEngine();
        $twigEngine->render('{{ include("footer") }}', ['snippets' => ['footer' => 'Footer']]);

        $this->expectException(LoaderError::class);
        $twigEngine->render('{{ include("footer") }}');
    }
}
