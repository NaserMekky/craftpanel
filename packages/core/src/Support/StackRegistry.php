<?php

namespace CraftPanel\Support;

class StackRegistry
{
    /** @var array<string, Stack> */
    protected array $stacks = [];

    public function register(Stack $stack): void
    {
        $this->stacks[$stack->name()] = $stack;
    }

    public function has(string $name): bool
    {
        return isset($this->stacks[$name]);
    }

    public function get(string $name): Stack
    {
        if (! isset($this->stacks[$name])) {
            throw new \RuntimeException(
                "Stack [{$name}] is not registered. Available stacks: ".implode(', ', array_keys($this->stacks) ?: ['none']).'.',
            );
        }

        return $this->stacks[$name];
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->stacks);
    }
}
