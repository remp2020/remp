<?php

namespace Remp\MailerModule\Models\ContentGenerator\Engine;

use Twig\Environment;
use Twig\Extension\ExtensionInterface;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\ArrayLoader;
use Twig\Markup;
use Twig\Sandbox\Sandbox;
use Twig\Sandbox\SecurityPolicy;

class TwigEngine implements IEngine
{
    /** @var ExtensionInterface[] */
    private array $extensions = [];

    /** @var string[] */
    private array $allowedTags = [
        'apply', 'autoescape', 'block', 'do', 'for', 'from', 'if', 'import', 'include', 'macro', 'set', 'types',
        'with',
    ];

    /** @var string[] */
    private array $allowedFilters = [
        'abs', 'batch', 'capitalize', 'convert_encoding', 'date', 'date_modify', 'default', 'e', 'escape', 'filter',
        'find', 'first', 'format', 'join', 'json_encode', 'keys', 'last', 'length', 'lower', 'map', 'merge', 'nl2br',
        'number_format', 'raw', 'reduce', 'replace', 'reverse', 'round', 'slice', 'sort', 'split', 'striptags',
        'title', 'trim', 'upper', 'url_encode',
        // IntlExtension, listed by name because its dynamic `format_*_number` cannot be allowed as a pattern
        'country_name', 'currency_name', 'currency_symbol', 'language_name', 'locale_name', 'timezone_name',
        'format_currency', 'format_number', 'format_datetime', 'format_date', 'format_time', 'format_list',
        'format_decimal_number', 'format_currency_number', 'format_percent_number', 'format_scientific_number',
        'format_spellout_number', 'format_ordinal_number', 'format_duration_number',
    ];

    /** @var string[] */
    private array $allowedFunctions = [
        'cycle', 'date', 'include', 'max', 'min', 'random', 'range',
        'country_timezones', 'language_names', 'script_names', 'country_names', 'locale_names', 'currency_names',
        'timezone_names',
    ];

    /** @var string[] */
    private array $allowedTests = [];

    /** @var array<class-string, string[]> */
    private array $allowedMethods = [
        \DateTimeInterface::class => ['__toString', 'diff', 'format', 'getTimestamp'],
        \DateInterval::class => ['format'],
    ];

    /** @var array<class-string, string[]> */
    private array $allowedProperties = [
        \DateInterval::class => ['y', 'm', 'd', 'h', 'i', 's', 'f', 'invert', 'days'],
    ];

    private Environment $twig;

    /** Reset by addExtension() and the allow*() methods, so that a call made after a render takes effect. */
    private ?Sandbox $sandbox = null;

    /**
     * Limits: tags of the extension and dynamic names (e.g. `price_*`) are not allowed automatically.
     * Allow the tag with allowTags() and the concrete name (e.g. `price_eur`) with allowFilters().
     */
    public function addExtension(ExtensionInterface $extension): void
    {
        $this->extensions[] = $extension;
        $this->sandbox = null;

        foreach ($extension->getFilters() as $filter) {
            $this->allowedFilters[] = $filter->getName();
        }
        foreach ($extension->getFunctions() as $function) {
            $this->allowedFunctions[] = $function->getName();
        }
        foreach ($extension->getTests() as $test) {
            $this->allowedTests[] = $test->getName();
        }
    }

    /**
     * @param string[] $tags
     */
    public function allowTags(array $tags): void
    {
        $this->allowedTags = [...$this->allowedTags, ...$tags];
        $this->sandbox = null;
    }

    /**
     * @param string[] $filters
     */
    public function allowFilters(array $filters): void
    {
        $this->allowedFilters = [...$this->allowedFilters, ...$filters];
        $this->sandbox = null;
    }

    /**
     * @param string[] $functions
     */
    public function allowFunctions(array $functions): void
    {
        $this->allowedFunctions = [...$this->allowedFunctions, ...$functions];
        $this->sandbox = null;
    }

    /**
     * @param string[] $tests
     */
    public function allowTests(array $tests): void
    {
        $this->allowedTests = [...$this->allowedTests, ...$tests];
        $this->sandbox = null;
    }

    /**
     * @param class-string $class Class or interface; the methods are allowed on its subclasses too.
     * @param string[] $methods
     */
    public function allowMethods(string $class, array $methods): void
    {
        $this->allowedMethods[$class] = [...($this->allowedMethods[$class] ?? []), ...$methods];
        $this->sandbox = null;
    }

    /**
     * @param class-string $class Class or interface; the properties are allowed on its subclasses too.
     * @param string[] $properties `*` allows every property and class constant, and a missing attribute renders
     *     empty instead of failing. Methods are not affected. Use it only for plain data objects.
     */
    public function allowProperties(string $class, array $properties): void
    {
        $this->allowedProperties[$class] = [...($this->allowedProperties[$class] ?? []), ...$properties];
        $this->sandbox = null;
    }

    /**
     * Limits: the sandbox does not limit resources (e.g. a snippet that includes itself), the `_context` variable
     * exposes all template parameters, and filters and loops (e.g. `json_encode`, `for`) read the data of an
     * object without the property check.
     */
    public function render(string $content, array $params = []): string
    {
        $templates = $params['snippets'] ?? [];
        $templates['index.html'] = $content;

        if ($this->sandbox === null) {
            $this->twig = new Environment(new ArrayLoader());
            $this->twig->addExtension(new IntlExtension());
            foreach ($this->extensions as $extension) {
                $this->twig->addExtension($extension);
            }
            $this->sandbox = new Sandbox($this->twig, new TwigSecurityPolicy(
                new SecurityPolicy(
                    allowedTags: $this->allowedTags,
                    allowedFilters: $this->allowedFilters,
                    allowedMethods: $this->allowedMethods,
                    allowedProperties: $this->allowedProperties,
                    allowedFunctions: $this->allowedFunctions,
                    allowedTests: $this->allowedTests,
                ),
                classesWithAllProperties: array_keys(array_filter(
                    $this->allowedProperties,
                    static fn (array $properties) => in_array('*', $properties, true),
                )),
            ));
        }
        $this->twig->setLoader(new ArrayLoader($templates));

        return $this->sandbox->render('index.html', $params);
    }

    public function markSafe(string $content): \Stringable|string
    {
        return new Markup($content, 'UTF-8');
    }
}
