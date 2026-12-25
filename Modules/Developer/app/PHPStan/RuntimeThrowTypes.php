<?php

declare(strict_types=1);

namespace Modules\Developer\PHPStan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Console\Kernel;
use LogicException;
use Modules\Acct\Models\SubscriptionPayment;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodThrowTypeExtension;
use PHPStan\Type\DynamicStaticMethodThrowTypeExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use Stancl\Tenancy\Exceptions\TenantDatabaseDoesNotExistException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Describes exceptions dispatched indirectly through Eloquent events and Artisan commands. */
class RuntimeThrowTypes implements DynamicMethodThrowTypeExtension, DynamicStaticMethodThrowTypeExtension
{
    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === 'delete' && $methodReflection->getDeclaringClass()->is(Model::class);
    }

    public function getThrowTypeFromMethodCall(MethodReflection $methodReflection, MethodCall $methodCall, Scope $scope): ?Type
    {
        $declared = $methodReflection->getThrowType();

        if ((new ObjectType(SubscriptionPayment::class))->isSuperTypeOf($scope->getType($methodCall->var))->yes()) {
            $observer = new ObjectType(HttpException::class);

            return $declared === null ? $observer : TypeCombinator::union($declared, $observer);
        }

        return $declared;
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === 'call' && $methodReflection->getDeclaringClass()->is(Kernel::class);
    }

    public function getThrowTypeFromStaticMethodCall(MethodReflection $methodReflection, StaticCall $methodCall, Scope $scope): ?Type
    {
        $declared = $methodReflection->getThrowType();
        $commands = isset($methodCall->getArgs()[0]) ? $scope->getType($methodCall->getArgs()[0]->value)->getConstantStrings() : [];

        foreach ($commands as $command) {
            if (str_starts_with($command->getValue(), 'tenants:')) {
                $dispatched = TypeCombinator::union(new ObjectType(LogicException::class), new ObjectType(QueryException::class), new ObjectType(TenantDatabaseDoesNotExistException::class));

                return $declared === null ? $dispatched : TypeCombinator::union($declared, $dispatched);
            }
        }

        return $declared;
    }
}
