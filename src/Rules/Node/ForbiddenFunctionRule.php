<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Node;

use Twig\Environment;
use Twig\Node\Expression\BlockReferenceExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\ParentExpression;
use Twig\Node\Node;
use TwigCsFixer\Rules\ConfigurableRuleInterface;

/**
 * Ensures some functions are not used.
 */
final class ForbiddenFunctionRule extends AbstractNodeRule implements ConfigurableRuleInterface
{
    /**
     * @param list<string> $functions
     */
    public function __construct(
        private readonly array $functions,
    ) {
    }

    public function getConfiguration(): array
    {
        return [
            'functions' => $this->functions,
        ];
    }

    public function enterNode(Node $node, Environment $env): Node
    {
        $functionName = match (true) {
            $node instanceof FunctionExpression => $node->getAttribute('name'),
            // Some functions are parsed to specific nodes.
            $node instanceof ParentExpression => 'parent',
            $node instanceof BlockReferenceExpression => 'block',
            // The `attribute` function is parsed like the `.` operator, its name is only kept since twig/twig 3.27.
            $node->hasAttribute('sandboxed_function_name') => $node->getAttribute('sandboxed_function_name'),
            default => null,
        };

        if (!\in_array($functionName, $this->functions, true)) {
            return $node;
        }

        $this->addError(
            \sprintf('Function "%s" is not allowed.', $functionName),
            $node,
        );

        return $node;
    }
}
