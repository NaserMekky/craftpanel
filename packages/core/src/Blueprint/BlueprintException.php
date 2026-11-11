<?php

namespace CraftPanel\Blueprint;

final class BlueprintException extends \RuntimeException
{
    /** @param list<ValidationError> $errors */
    public static array $lastErrors = [];

    /** @param list<ValidationError> $errors */
    public static function validation(array $errors): self
    {
        self::$lastErrors = $errors;

        $lines = array_map(static fn (ValidationError $error): string => (string) $error, $errors);

        return new self('The blueprints are invalid:'."\n".implode("\n", $lines));
    }

    public static function missingFile(string $path): self
    {
        return new self("Blueprint file [{$path}] does not exist. Run `php artisan craft:install` to create one.");
    }

    public static function missingDirectory(string $path): self
    {
        return new self("Modules directory [{$path}] does not exist. Run `php artisan craft:install` first.");
    }

    public static function invalidYaml(string $file, string $reason): self
    {
        return new self("Invalid blueprint [{$file}]: {$reason}");
    }
}
