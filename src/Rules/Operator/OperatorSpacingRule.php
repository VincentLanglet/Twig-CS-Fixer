<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Operator;

use TwigCsFixer\Rules\AbstractSpacingRule;
use TwigCsFixer\Rules\ConfigurableRuleInterface;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;

/**
 * Ensures there is no space before and after ':', '..' and '?.', and
 * there is one space before and after other non-unary and non-ternary operators.
 */
final class OperatorSpacingRule extends AbstractSpacingRule implements ConfigurableRuleInterface
{
    /**
     * @param array<string, int|null> $beforeOverride
     * @param array<string, int|null> $afterOverride
     */
    public function __construct(
        private readonly array $beforeOverride = [],
        private readonly array $afterOverride = [],
    ) {
    }

    public function getConfiguration(): array
    {
        return [
            'before' => $this->beforeOverride,
            'after' => $this->afterOverride,
        ];
    }

    protected function getSpaceBefore(int $tokenIndex, Tokens $tokens): ?int
    {
        $token = $tokens->get($tokenIndex);
        if (!$token->isMatching(Token::OPERATOR_TYPE)) {
            return null;
        }

        $value = $token->getValue();
        if (\array_key_exists($value, $this->beforeOverride)) {
            $space = $this->beforeOverride[$value];
        } elseif ($token->isMatching(Token::OPERATOR_TYPE, ['.', '|', ':', '..', '?.'])) {
            $space = 0;
        } else {
            $space = 1;
        }

        // Removing the spaces would merge both numbers into a float, e.g. `{{ foo.1 . 2 }}` into `{{ foo.1.2 }}`.
        if (0 === $space && $this->isDotBetweenNumbers($tokenIndex, $tokens)) {
            return null;
        }

        // Adding a space would turn a variable into a unary operator, e.g. `{{ not-1 }}` into `{{ not - 1 }}`.
        $previous = $tokens->get($tokenIndex - 1);
        if (
            0 !== $space
            && $previous->isMatching(Token::NAME_TYPE)
            && $tokens->getGrammar()->isUnaryWordOperator($previous->getValue())
        ) {
            return null;
        }

        return $space;
    }

    protected function getSpaceAfter(int $tokenIndex, Tokens $tokens): ?int
    {
        $token = $tokens->get($tokenIndex);
        if (!$token->isMatching(Token::OPERATOR_TYPE)) {
            return null;
        }

        $value = $token->getValue();
        if (\array_key_exists($value, $this->afterOverride)) {
            $space = $this->afterOverride[$value];
        } elseif ($token->isMatching(Token::OPERATOR_TYPE, ['.', '|', ':', '..', '?.'])) {
            $space = 0;
        } else {
            $space = 1;
        }

        // Removing the spaces would merge both numbers into a float, e.g. `{{ foo.1 . 2 }}` into `{{ foo.1.2 }}`.
        if (0 === $space && $this->isDotBetweenNumbers($tokenIndex, $tokens)) {
            return null;
        }

        return $space;
    }

    private function isDotBetweenNumbers(int $tokenIndex, Tokens $tokens): bool
    {
        if (!$tokens->get($tokenIndex)->isMatching(Token::OPERATOR_TYPE, '.')) {
            return false;
        }

        $previous = $tokens->findPrevious(Token::EMPTY_TOKENS, $tokenIndex - 1, exclude: true);
        $next = $tokens->findNext(Token::EMPTY_TOKENS, $tokenIndex + 1, exclude: true);

        return false !== $previous && $tokens->get($previous)->isMatching(Token::NUMBER_TYPE)
            && false !== $next && $tokens->get($next)->isMatching(Token::NUMBER_TYPE);
    }
}
