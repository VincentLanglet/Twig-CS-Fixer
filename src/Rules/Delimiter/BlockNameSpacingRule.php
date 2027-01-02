<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Delimiter;

use TwigCsFixer\Rules\AbstractSpacingRule;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;

/**
 * Ensures there is one space before and after block names.
 */
final class BlockNameSpacingRule extends AbstractSpacingRule
{
    protected function getProcessedTokenTypes(): string
    {
        return Token::BLOCK_NAME_TYPE;
    }

    protected function getSpaceBefore(int $tokenIndex, Tokens $tokens): int
    {
        return 1;
    }

    protected function getSpaceAfter(int $tokenIndex, Tokens $tokens): int
    {
        return 1;
    }
}
