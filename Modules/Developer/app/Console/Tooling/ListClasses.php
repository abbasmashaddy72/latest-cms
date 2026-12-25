<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;
use Symfony\Component\Finder\Finder;

class ListClasses extends Command
{
    protected $signature = 'list:classes';

    protected $description = 'List all class names in the Laravel project, excluding specific folders';

    /**
     * Execute the command to list and categorize class names.
     */
    public function handle()
    {
        $directories = [
            base_path('app'),
            base_path('Modules'),
        ];
        $excludeDirectories = [
            'vendor',
            'node_modules',
            'resources',
            'storage',
            'bootstrap',
            'public',
            'config',
            'database',
            'tests',
            'routes',
        ];
        $finder = new Finder;
        $finder->files()->in($directories)->exclude($excludeDirectories)->name('*.php');
        $classes = $this->initializeClassCategories();

        foreach ($finder as $file) {
            $this->categorizeClass($file, $classes);
        }
        $this->displayClasses($classes);

        return 0;
    }

    /**
     * Initialize the array structure to categorize classes.
     */
    protected function initializeClassCategories(): array
    {
        return [
            'Commands' => [],
            'Resources' => [],
            'Pages' => [],
            'RelationManagers' => [],
            'Forms' => [],
            'Fields' => [],
            'Schemas' => [],
            'Widgets' => [],
            'Controllers' => [],
            'Middleware' => [],
            'Livewire' => [],
            'Mails' => [],
            'Models' => [],
            'Observers' => [],
            'Policies' => [],
            'Providers' => [],
            'Services' => [],
            'Plugins' => [],
            'Enums' => [],
            'Other' => [],
        ];
    }

    /**
     * Categorize a single class based on namespace and file content.
     */
    protected function categorizeClass($file, array &$classes)
    {
        $content = $file->getContents();

        if (! $this->matchesNamespaceAndClass($content, $namespace, $type, $className)) {
            return;
        }
        $fullClassName = $namespace . '\\' . $className;

        // Determine the category for the class based on its namespace.
        if ($type === 'enum') {
            $classes['Enums'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Console\Commands') !== false) {
            $classes['Commands'][] = $fullClassName;
        } elseif (strpos($fullClassName, '\Resources\\') !== false) {
            $classes['Resources'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Pages') !== false) {
            $classes['Pages'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'RelationManagers') !== false) {
            $classes['RelationManagers'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Forms') !== false) {
            $classes['Forms'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Fields') !== false) {
            $classes['Fields'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Schemas') !== false) {
            $classes['Schemas'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Widgets') !== false) {
            $classes['Widgets'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Http\Controllers') !== false) {
            $classes['Controllers'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Http\Middleware') !== false) {
            $classes['Middleware'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Livewire') !== false) {
            $classes['Livewire'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Mails') !== false) {
            $classes['Mails'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Models') !== false) {
            $classes['Models'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Observers') !== false) {
            $classes['Observers'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Policies') !== false) {
            $classes['Policies'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Providers') !== false) {
            $classes['Providers'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Services') !== false) {
            $classes['Services'][] = $fullClassName;
        } elseif (strpos($fullClassName, 'Plugins') !== false) {
            $classes['Plugins'][] = $fullClassName;
        } else {
            $classes['Other'][] = $fullClassName;
        }
    }

    /**
     * Display the categorized class names.
     */
    protected function displayClasses(array $classes)
    {
        foreach ($classes as $category => $classNames) {
            if (! (bool) ($classNames ?? null)) {
                continue;
            }
            $this->info($category);
            $namespaces = $this->organizeByNamespace($classNames);

            foreach ($namespaces as $namespace => $classList) {
                $this->line("  {$namespace}");
                sort($classList);

                foreach ($classList as $class) {
                    $this->line("    - {$class}");
                }
            }
        }
    }

    /**
     * Organize class names by namespace for clearer display.
     */
    protected function organizeByNamespace(array $classNames): array
    {
        $namespaces = [];

        foreach ($classNames as $className) {
            $parts = explode('\\', $className);
            $class = array_pop($parts);
            $namespace = implode('\\', $parts);

            if (! isset($namespaces[$namespace])) {
                $namespaces[$namespace] = [];
            }
            $namespaces[$namespace][] = $class;
        }

        return $namespaces;
    }

    /**
     * Check if file content matches namespace and class patterns.
     */
    protected function matchesNamespaceAndClass($content, &$namespace, &$type, &$className): bool
    {
        if (preg_match('/namespace\s+(.+?);/i', $content, $namespaceMatch) && preg_match('/(class|enum)\s+(\w+)/i', $content, $classMatch)) {
            $namespace = $namespaceMatch[1];
            $type = $classMatch[1];
            $className = $classMatch[2];

            return true;
        }

        return false;
    }
}
