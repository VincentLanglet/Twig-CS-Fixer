<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Whitespace;

use TwigCsFixer\Rules\AbstractFixableRule;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;

/**
 * Ensures that files have no trailing spaces.
 */
final class TrailingSpaceRule extends AbstractFixableRule
{
    protected function getProcessedTokenTypes(): array
    {
        return Token::EOL_TOKENS;
    }

    protected function process(int $tokenIndex, Tokens $tokens): void
    {
        $token = $tokens->get($tokenIndex);
        if (
            !$tokens->has($tokenIndex - 1)
            || !$tokens->get($tokenIndex - 1)->isMatching(Token::INDENT_TOKENS)
        ) {
            return;
        }

        $fixer = $this->addFixableError(
            'A line should not end with blank space(s).',
            $token
        );

        if (null === $fixer) {
            return;
        }

        $fixer->replaceToken($tokenIndex - 1, '');
    }
}
