<?php

namespace BrendonPietro\AdminPanel\Imports;

use InvalidArgumentException;

/**
 * The importers the app registered with AdminPanel::importer().
 */
class ImporterRegistry
{
    /** @var array<string, class-string<Importer>> */
    protected array $importers = [];

    /**
     * @param  class-string<Importer>  $class
     */
    public function register(string $class): static
    {
        if (! is_subclass_of($class, Importer::class)) {
            throw new InvalidArgumentException("[{$class}] must extend ".Importer::class.'.');
        }

        $this->importers[$class::key()] = $class;

        return $this;
    }

    public function has(string $key): bool
    {
        return isset($this->importers[$key]);
    }

    public function make(string $key): Importer
    {
        $class = $this->importers[$key] ?? throw new InvalidArgumentException("No importer registered as [{$key}].");

        return app($class);
    }

    /**
     * @return array<string, class-string<Importer>>
     */
    public function all(): array
    {
        return $this->importers;
    }
}
