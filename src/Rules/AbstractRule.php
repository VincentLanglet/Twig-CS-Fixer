<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules;

use TwigCsFixer\Report\IgnoredViolations;
use TwigCsFixer\Report\Report;
use TwigCsFixer\Report\Violation;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;

abstract class AbstractRule implements RuleInterface
{
    use RuleTrait;

    final public function lintFile(Tokens $tokens, Report $report): void
    {
        $this->init($report, $tokens->getIgnoredViolations());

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

    protected function init(?Report $report, IgnoredViolations $ignoredViolations = new IgnoredViolations()): void
    {
        $this->report = $report;
        $this->ignoredViolations = $ignoredViolations;
    }

    /**
     * The types of the tokens to process, to avoid calling process() for every token.
     *
     * @return string|string[]|null null to process every token
     */
    protected function getProcessedTokenTypes(): string|array|null
    {
        return null;
    }

    abstract protected function process(int $tokenIndex, Tokens $tokens): void;

    final protected function addWarning(string $message, Token $token, ?string $messageId = null): bool
    {
        return $this->addMessage(
            Violation::LEVEL_WARNING,
            $message,
            $token->getFilename(),
            $token->getLine(),
            $token->getLinePosition(),
            $messageId,
        );
    }

    final protected function addFileWarning(string $message, Token $token, ?string $messageId = null): bool
    {
        return $this->addMessage(
            Violation::LEVEL_WARNING,
            $message,
            $token->getFilename(),
            null,
            null,
            $messageId,
        );
    }

    final protected function addError(string $message, Token $token, ?string $messageId = null): bool
    {
        return $this->addMessage(
            Violation::LEVEL_ERROR,
            $message,
            $token->getFilename(),
            $token->getLine(),
            $token->getLinePosition(),
            $messageId,
        );
    }

    final protected function addFileError(string $message, Token $token, ?string $messageId = null): bool
    {
        return $this->addMessage(
            Violation::LEVEL_ERROR,
            $message,
            $token->getFilename(),
            null,
            null,
            $messageId,
        );
    }
}
