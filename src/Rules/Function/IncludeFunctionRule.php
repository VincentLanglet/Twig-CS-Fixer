<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Function;

use TwigCsFixer\Rules\AbstractFixableRule;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;
use Webmozart\Assert\Assert;

/**
 * Ensures that the include function is used instead of include tag.
 */
final class IncludeFunctionRule extends AbstractFixableRule
{
    protected function getProcessedTokenTypes(): string
    {
        return Token::BLOCK_NAME_TYPE;
    }

    protected function process(int $tokenIndex, Tokens $tokens): void
    {
        $token = $tokens->get($tokenIndex);
        if (!$token->isMatching(Token::BLOCK_NAME_TYPE, 'include')) {
            return;
        }

        $fixer = $this->addFixableError(
            'Include function must be used instead of include tag.',
            $token
        );
        if (null === $fixer) {
            return;
        }

        $openingTag = $tokens->findPrevious(Token::BLOCK_START_TYPE, $tokenIndex);
        Assert::notFalse($openingTag, 'Opening tag cannot be null.');

        $closingTag = $tokens->findNext(Token::BLOCK_END_TYPE, $tokenIndex);
        Assert::notFalse($closingTag, 'Closing tag cannot be null.');

        $fixer->beginChangeSet();

        // Replace opening tag (and keep eventual whitespace modifiers)
        $fixer->replaceToken($openingTag, str_replace('{%', '{{', $tokens->get($openingTag)->getValue()));
        $fixer->replaceToken($tokenIndex, 'include(');

        $ignoreMissing = false;
        $withoutContext = false;
        $withVariable = false;

        // The tag follows the grammar `include EXPR [ignore missing] [with EXPR] [only]`.
        // A name is a keyword only outside of brackets, in this order, and where no operand is expected.
        $lastKeyword = null;
        $expectOperand = true;
        for ($index = $tokenIndex + 1; $index < $closingTag; ++$index) {
            $token = $tokens->get($index);
            if ($token->isMatching(Token::EMPTY_TOKENS)) {
                continue;
            }

            if (
                $token->isMatching(Token::PUNCTUATION_TYPE, ['(', '[', '{'])
                || $token->isMatching(Token::DQ_STRING_START_TYPE)
            ) {
                $closer = $token->getRelatedToken();
                Assert::notNull($closer, 'An opener is always related to a closer.');
                $index = $tokens->getIndex($closer);
                $expectOperand = false;
                continue;
            }

            if (!$expectOperand && $token->isMatching(Token::NAME_TYPE)) {
                switch ([$token->getValue(), $lastKeyword]) {
                    case ['ignore', null]:
                        $lastKeyword = 'ignore';
                        $ignoreMissing = true;
                        $fixer->replaceToken($index, '');
                        continue 2;
                    case ['missing', 'ignore']:
                        $lastKeyword = 'missing';
                        $fixer->replaceToken($index, '');
                        continue 2;
                    case ['with', null]:
                    case ['with', 'missing']:
                        $lastKeyword = 'with';
                        $withVariable = true;
                        $expectOperand = true;
                        $fixer->replaceToken($index, ',');
                        continue 2;
                    case ['only', null]:
                    case ['only', 'missing']:
                    case ['only', 'with']:
                        $lastKeyword = 'only';
                        $withoutContext = true;
                        $fixer->replaceToken($index, '');
                        continue 2;
                }
            }

            $expectOperand = $token->isMatching([
                Token::OPERATOR_TYPE,
                Token::UNARY_OPERATOR_TYPE,
                Token::TERNARY_OPERATOR_TYPE,
            ]);
        }

        $endInclude = ') '.str_replace('%}', '}}', $tokens->get($closingTag)->getValue());
        if ($ignoreMissing) {
            $endInclude = ', true'.$endInclude;
        }
        if ($ignoreMissing || $withoutContext) {
            $endInclude = \sprintf(', %s', $withoutContext ? 'false' : 'true').$endInclude;

            if (!$withVariable) {
                $endInclude = ', []'.$endInclude;
            }
        }

        $fixer->replaceToken($closingTag, $endInclude);
        $fixer->endChangeSet();
    }
}
