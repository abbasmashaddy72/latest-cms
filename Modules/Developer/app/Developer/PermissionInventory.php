<?php

declare(strict_types=1);

namespace Modules\Developer\Developer;

use Modules\Base\Contracts\ModulePermissionCatalogue;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

class PermissionInventory
{
    public function scan(string $directory): array
    {
        $permissions = [];
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $finder = new NodeFinder;

        foreach (app(SourceDiscovery::class)->files([$directory]) as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $path = str_replace('\\', '/', $file->getPathname());
            $nodes = $parser->parse(file_get_contents($path)) ?? [];

            foreach ($finder->find($nodes, fn ($node): bool => $node instanceof MethodCall || $node instanceof StaticCall) as $call) {
                if (! $call->name instanceof Identifier || ! in_array($call->name->name, [
                    'can',
                    'cannot',
                    'hasPermission',
                    'hasPermissionTo',
                    'authorize',
                    'allows',
                    'denies',
                ], true)) {
                    continue;
                }
                $value = $call->args[$call->name->name === 'hasPermission' ? 1 : 0]->value ?? null;

                if ($value instanceof String_ && str_contains($value->value, '_')) {
                    $permissions[] = $value->value;
                }
            }

            if (preg_match('#/Filament/(?:Central/|Tenant/)?(Pages|Widgets)/#', $path, $match) && ! str_contains($path, '/Resources/')) {
                $namespace = $finder->findFirstInstanceOf($nodes, Namespace_::class)?->name?->toString();

                foreach ($finder->findInstanceOf($nodes, Class_::class) as $class) {
                    if ($namespace && $class->name && ! $class->isAbstract()) {
                        $permission = app(ModulePermissionCatalogue::class)->surfacePermission($namespace . '\\' . $class->name->name, strtolower($match[1]));

                        if ($permission !== null) {
                            $permissions[] = $permission;
                        }
                    }
                }
            }
        }
        $permissions = array_values(array_unique($permissions));
        sort($permissions);

        return $permissions;
    }
}
