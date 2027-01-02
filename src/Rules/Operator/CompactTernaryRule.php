<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Operator;

use TwigCsFixer\Rules\AbstractFixableRule;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;
use Webmozart\Assert\Assert;

/**
 * Ensures that ternary operators with an empty string as their else branch omit it.
 * E.g. `{{ result ? 'yes' : '' }}` becomes `{{ result ? 'yes' }}`.
 */
final class CompactTernaryRule extends AbstractFixableRule
{
    protected function getProcessedTokenTypes(): string
    {
        return Token::TERNARY_OPERATOR_TYPE;
    }

    protected function process(int $tokenIndex, Tokens $tokens): void
    {
        $token = $tokens->get($tokenIndex);
        if (!$token->isMatching(Token::TERNARY_OPERATOR_TYPE, ':')) {
            return;
        }

        $stringIndex = $tokens->findNext(Token::EMPTY_TOKENS, $tokenIndex + 1, exclude: true);
        if (false === $stringIndex || !$tokens->get($stringIndex)->isMatching(Token::STRING_TYPE, ["''", '""'])) {
            return;
        }

        // The empty string must be the whole else branch: skip `a ? b : '' ~ c` or `a ? b : ''|upper`.
        // A following `:` is not an end either: in `a ? b ? 'x' : '' : 'z'` it belongs to the outer ternary.
        $nextIndex = $tokens->findNext(Token::EMPTY_TOKENS, $stringIndex + 1, exclude: true);
        Assert::notFalse($nextIndex, 'A string cannot be the last token.');
        $next = $tokens->get($nextIndex);
        if (
            !$next->isMatching([Token::VAR_END_TYPE, Token::BLOCK_END_TYPE])
            && !$next->isMatching(Token::PUNCTUATION_TYPE, [')', ']', '}', ','])
        ) {
            return;
        }

        $fixer = $this->addFixableError('Ternary operator with an empty else branch should be compacted.', $token);
        if (null === $fixer) {
            return;
        }

        // Remove everything from the end of the then branch up to the empty string.
        $thenBranchEndIndex = $tokens->findPrevious(Token::EMPTY_TOKENS, $tokenIndex - 1, exclude: true);
        Assert::notFalse($thenBranchEndIndex, 'A ternary operator cannot be the first token.');

        $fixer->beginChangeSet();
        for ($i = $thenBranchEndIndex + 1; $i <= $stringIndex; ++$i) {
            $fixer->replaceToken($i, '');
        }
        $fixer->endChangeSet();
    }
}
