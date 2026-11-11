<?php

namespace CraftPanel\Blueprint;

final class ValidationError
{
    public function __construct(
        public readonly string $file,
        public readonly ?int $line,
        public readonly string $message,
    ) {}

    public function __toString(): string
    {
        $location = $this->file;

        if ($this->line !== null) {
            $location .= ':'.$this->line;
        }

        return "  ✗ {$location} — {$this->message}";
    }
}
