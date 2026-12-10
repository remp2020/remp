<?php
declare(strict_types=1);

namespace Remp\MailerModule\Models\ContentGenerator\Engine;

use Twig\Sandbox\SecurityPolicy;
use Twig\Sandbox\SecurityPolicyInterface;

/**
 * Twig's SecurityPolicy lists the allowed properties of each class by name. Decoded JSON (stdClass) has no fixed
 * property list and no methods, so its properties are always readable, the same as array items.
 */
final class TwigSecurityPolicy implements SecurityPolicyInterface
{
    /**
     * @param class-string[] $classesWithAllProperties
     */
    public function __construct(
        private readonly SecurityPolicy $policy,
        private readonly array $classesWithAllProperties,
    ) {
        // Twig\Sandbox\Sandbox refuses only a non-strict SecurityPolicy, not this wrapper. Without strict mode the
        // `extends` and `use` tags, the `parent`, `block` and `attribute` functions and every test stay allowed.
        $this->policy->setStrict(true);
    }

    /**
     * Twig passes the used tests only to a policy that declares the fourth parameter.
     */
    public function checkSecurity($tags, $filters, $functions, array $tests = []): void
    {
        $this->policy->checkSecurity($tags, $filters, $functions, $tests);
    }

    public function checkMethodAllowed($obj, $method): void
    {
        $this->policy->checkMethodAllowed($obj, $method);
    }

    public function checkPropertyAllowed($obj, $property): void
    {
        // Nette\Utils\ArrayHash extends stdClass and is not a plain data bag, so the class must match exactly.
        if ($obj::class === \stdClass::class) {
            return;
        }

        // Twig checks the property before it knows whether the object has it. Without this rule a template that
        // reads a missing attribute (e.g. `item.url ?: url` on Meta) fails instead of getting an empty value.
        foreach ($this->classesWithAllProperties as $class) {
            if ($obj instanceof $class) {
                return;
            }
        }

        $this->policy->checkPropertyAllowed($obj, $property);
    }
}
