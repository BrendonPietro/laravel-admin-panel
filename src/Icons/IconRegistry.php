<?php

namespace BrendonPietro\AdminPanel\Icons;

/**
 * Resolves icon names to inline SVG markup from registered directories.
 * Later directories take precedence over earlier ones.
 */
class IconRegistry
{
    /** @var array<int, string> */
    protected array $directories = [];

    /** @var array<string, string|null> */
    protected array $cache = [];

    /**
     * @param  array<int, string>  $directories
     */
    public function __construct(array $directories = [])
    {
        foreach ($directories as $directory) {
            $this->addDirectory($directory);
        }
    }

    public function addDirectory(string $directory): static
    {
        array_unshift($this->directories, rtrim($directory, '/\\'));
        $this->cache = [];

        return $this;
    }

    public function has(string $name): bool
    {
        return $this->svg($name) !== null;
    }

    /**
     * The raw SVG markup, or null when no directory has the icon.
     */
    public function svg(string $name): ?string
    {
        if (array_key_exists($name, $this->cache)) {
            return $this->cache[$name];
        }

        // Icon names are file names: never let them walk out of the directory.
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) !== 1) {
            return $this->cache[$name] = null;
        }

        foreach ($this->directories as $directory) {
            $path = $directory.DIRECTORY_SEPARATOR.$name.'.svg';

            if (is_file($path)) {
                return $this->cache[$name] = trim((string) file_get_contents($path));
            }
        }

        return $this->cache[$name] = null;
    }

    /**
     * @return array<int, string>
     */
    public function directories(): array
    {
        return $this->directories;
    }
}
