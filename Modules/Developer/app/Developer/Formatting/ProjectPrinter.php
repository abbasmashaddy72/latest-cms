<?php

declare(strict_types=1);

namespace Modules\Developer\Developer\Formatting;

use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\Node\Stmt\Nop;
use PhpParser\Node\Stmt\Use_;
use PhpParser\PrettyPrinter\Standard;

class ProjectPrinter extends Standard
{
    private bool $parameter = false;

    protected function pParam(Param $node): string
    {
        $this->parameter = true;

        try {
            return parent::pParam($node);
        } finally {
            $this->parameter = false;
        }
    }

    // phpcs:disable PSR1.Methods.CamelCapsMethodName -- php-parser requires these override names.
    protected function pStmt_Declare(Declare_ $node): string
    {
        return str_replace('declare (', 'declare(', parent::pStmt_Declare($node));
    }

    // phpcs:enable PSR1.Methods.CamelCapsMethodName
    protected function pStmts(array $nodes, bool $indent = true): string
    {
        if ($indent) {
            $this->indent();
        }
        $result = '';
        $previous = null;

        foreach ($nodes as $node) {
            $separate = $previous && ($node instanceof ClassMethod || $previous instanceof ClassMethod || $previous instanceof Use_ && ! $node instanceof Use_ || $previous instanceof Declare_);

            if ($separate) {
                $result .= $this->newline;
            }

            $comments = $node->getComments();

            if ($comments) {
                $result .= $this->nl . $this->pComments($comments);

                if ($node instanceof Nop) {
                    $previous = $node;

                    continue;
                }
            }
            $result .= $this->nl . $this->p($node);
            $previous = $node;
        }

        if ($indent) {
            $this->outdent();
        }

        return $result;
    }

    // phpcs:disable PSR1.Methods.CamelCapsMethodName -- php-parser requires these override names.
    protected function pExpr_Array(Array_ $node): string
    {
        if (! $node->items) {
            return '[]';
        }

        if ($this->parameter) {
            return '[' . $this->pCommaSeparated($node->items) . ']';
        }

        return '[' . $this->pCommaSeparatedMultiline($node->items, true) . $this->nl . ']';
    }

    protected function pExpr_MethodCall(MethodCall $node): string
    {
        return $this->methodCall($node, '->');
    }

    protected function pExpr_NullsafeMethodCall(NullsafeMethodCall $node): string
    {
        return $this->methodCall($node, '?->');
    }

    // phpcs:enable PSR1.Methods.CamelCapsMethodName
    private function methodCall(MethodCall|NullsafeMethodCall $node, string $operator): string
    {
        $left = $this->pDereferenceLhs($node->var);
        $chain = $node->var instanceof MethodCall || $node->var instanceof NullsafeMethodCall || $node->var instanceof StaticCall || $node->var instanceof New_;

        if (! $chain) {
            return $left . $operator . $this->pObjectProperty($node->name) . '(' . $this->pMaybeMultiline($node->args) . ')';
        }
        $this->indent();
        $result = $left . $this->nl . $operator . $this->pObjectProperty($node->name) . '(' . $this->pMaybeMultiline($node->args) . ')';
        $this->outdent();

        return $result;
    }
}
