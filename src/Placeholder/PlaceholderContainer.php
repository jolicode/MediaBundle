<?php

namespace JoliCode\MediaBundle\Placeholder;

use Symfony\Component\DependencyInjection\ServiceLocator;

final readonly class PlaceholderContainer
{
    /**
     * @param ServiceLocator<PlaceholderInterface> $placeholders
     */
    public function __construct(
        private ServiceLocator $placeholders,
    ) {
    }

    public function get(string $name): PlaceholderInterface
    {
        if (!$this->placeholders->has($name)) {
            throw new \InvalidArgumentException(\sprintf('The placeholder "%s" does not exist. Available placeholders: %s.', $name, implode(', ', array_keys($this->placeholders->getProvidedServices()))));
        }

        return $this->placeholders->get($name);
    }

    public function has(string $name): bool
    {
        return $this->placeholders->has($name);
    }
}
