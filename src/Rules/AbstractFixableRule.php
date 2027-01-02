<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules;

use TwigCsFixer\Report\IgnoredViolations;
use TwigCsFixer\Report\Report;
use TwigCsFixer\Runner\FixerInterface;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;

abstract class AbstractFixableRule extends AbstractRule implements FixableRuleInterface
{
    private ?FixerInterface $fixer = null;

    final protected function init(
        ?Report $report,
        IgnoredViolations $ignoredViolations = new IgnoredViolations(),
        ?FixerInterface $fixer = null,
    ): void {
        parent::init($report, $ignoredViolations);
        $this->fixer = $fixer;
    }

    final public function fixFile(Tokens $tokens, FixerInterface $fixer): void
    {
        $this->init(null, $tokens->getIgnoredViolations(), $fixer);

        $types = $this->getProcessedTokenTypes();
        if (null === $types) {
            $count = \count($tokens->toArray());
            for ($index = 0; $index < $count; ++$index) {
                $this->process($index, $tokens);
            }

            return;
        }

        foreach ($tokens->findAll($types) as $index) {
            $this->process($index, $tokens);
        }
    }

    final protected function addFixableWarning(
        string $message,
        Token $token,
        ?string $messageId = null,
    ): ?FixerInterface {
        $added = $this->addWarning($message, $token, $messageId);
        if (!$added) {
            return null;
        }

        return $this->fixer;
    }

    final protected function addFixableError(
        string $message,
        Token $token,
        ?string $messageId = null,
    ): ?FixerInterface {
        $added = $this->addError($message, $token, $messageId);
        if (!$added) {
            return null;
        }

        return $this->fixer;
    }
}
