<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Node;

use Twig\Environment;
use Twig\Node\BlockNode;
use Twig\Node\BlockReferenceNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use TwigCsFixer\Rules\ConfigurableRuleInterface;

/**
 * Ensures some blocks are not used.
 */
final class ForbiddenBlockRule extends AbstractNodeRule implements ConfigurableRuleInterface
{
    /**
     * @param list<string> $blocks
     */
    public function __construct(
        private readonly array $blocks,
    ) {
    }

    public function getConfiguration(): array
    {
        return [
            'blocks' => $this->blocks,
        ];
    }

    public function enterNode(Node $node, Environment $env): Node
    {
        if ($node instanceof BlockReferenceNode) {
            // A block is reported from its node, since its reference is removed from the body of a child template.
            return $node;
        }

        if ('extends' === $node->getNodeTag()) {
            // An extends is reported from its template, since an embedded template has an implicit one.
            return $node;
        }

        $reportedNode = $node;
        if ($node instanceof BlockNode) {
            $blockName = 'block';
        } elseif ($node instanceof ModuleNode && $node->hasNode('parent') && null === $node->getAttribute('index')) {
            $blockName = 'extends';
            $reportedNode = $node->getNode('parent');
        } else {
            $blockName = $node->getNodeTag();
        }

        if (null === $blockName || !\in_array($blockName, $this->blocks, true)) {
            return $node;
        }

        $this->addError(
            \sprintf('Block "%s" is not allowed.', $blockName),
            $reportedNode,
        );

        return $node;
    }
}
