<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Operator;

use TwigCsFixer\Rules\AbstractFixableRule;
use TwigCsFixer\Runner\FixerInterface;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;

/**
 * Ensures that ternary operators with an empty string as their else branch use the shorthand syntax.
 * E.g. `{{ result ? 'yes' : '' }}` becomes `{{ result ? 'yes' }}`.
 */
final class ShorthandTernaryOperatorRule extends AbstractFixableRule
{
    protected function process(int $tokenIndex, Tokens $tokens): void
    {
        $token = $tokens->get($tokenIndex);
        if (!$this->isTernaryElseOperator($token)) {
            return;
        }

        $emptyStringIndex = $this->findEmptyStringElseBranch($tokenIndex, $tokens);
        if (null === $emptyStringIndex) {
            return;
        }

        $fixer = $this->addFixableError('Shorthand ternary operator should be used where possible.', $token);
        if (null === $fixer) {
            return;
        }

        $this->removeElseBranch($fixer, $tokenIndex, $emptyStringIndex, $tokens);
    }

    /**
     * Checks if the token is the `:` of a ternary, e.g. in `a ? b : c`.
     */
    private function isTernaryElseOperator(Token $token): bool
    {
        return $token->isMatching(Token::TERNARY_OPERATOR_TYPE, ':');
    }

    /**
     * Retrieves the index of the `''` token if it is the whole else branch, returns null otherwise.
     *
     * @param int $elseIndex index of the else token `:`
     *
     * @return int|null holds either the index of `''` if that's the whole else branch or `null` otherwise
     */
    private function findEmptyStringElseBranch(int $elseIndex, Tokens $tokens): ?int
    {
        $stringIndex = $this->findNextNonEmpty($elseIndex, $tokens);
        if (null === $stringIndex || !$tokens->get($stringIndex)->isMatching(Token::STRING_TYPE, ["''", '""'])) {
            return null;
        }

        // Skip `a ? b : '' ~ c` or `a ? b : ''|upper`, where the empty string is only a part of the branch.
        $nextIndex = $this->findNextNonEmpty($stringIndex, $tokens);
        if (null === $nextIndex || !$this->isEndOfExpression($tokens->get($nextIndex))) {
            return null;
        }

        return $stringIndex;
    }

    /**
     * Checks if the token ends the expression of the else branch, e.g. `}}`, `%}`, `)` or `,`.
     *
     * A following `:` is not an end. In `a ? b ? 'x' : '' : 'z'` it belongs to the outer ternary,
     * and removing `: ''` would make it the else branch of the inner one.
     */
    private function isEndOfExpression(Token $token): bool
    {
        return $token->isMatching([Token::VAR_END_TYPE, Token::BLOCK_END_TYPE])
            || $token->isMatching(Token::PUNCTUATION_TYPE, [')', ']', '}', ',']);
    }

    /**
     * Removes everything between the then branch and the end of the empty string, including whitespace and line breaks.
     */
    private function removeElseBranch(FixerInterface $fixer, int $elseIndex, int $emptyStringIndex, Tokens $tokens): void
    {
        $thenBranchEndIndex = $tokens->findPrevious(Token::EMPTY_TOKENS, $elseIndex - 1, exclude: true);
        \assert(false !== $thenBranchEndIndex);

        $fixer->beginChangeSet();
        for ($i = $thenBranchEndIndex + 1; $i <= $emptyStringIndex; ++$i) {
            $fixer->replaceToken($i, '');
        }
        $fixer->endChangeSet();
    }

    private function findNextNonEmpty(int $index, Tokens $tokens): ?int
    {
        $nextIndex = $tokens->findNext(Token::EMPTY_TOKENS, $index + 1, exclude: true);

        return false === $nextIndex ? null : $nextIndex;
    }
}
