<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Delimiter;

use TwigCsFixer\Rules\AbstractFixableRule;
use TwigCsFixer\Rules\ConfigurableRuleInterface;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;
use Webmozart\Assert\Assert;

/**
 * Ensures that end block or end macro has a name.
 */
class EndBlockNameRule extends AbstractFixableRule implements ConfigurableRuleInterface
{
    /**
     * @param list<string> $blocks
     */
    public function __construct(private readonly array $blocks = ['block', 'macro'])
    {
    }

    protected function process(int $tokenIndex, Tokens $tokens): void
    {
        foreach ($this->blocks as $block) {
            $this->processBlock($tokenIndex, $tokens, $block);
        }
    }

    public function getConfiguration(): array
    {
        return [
            'blocks' => $this->blocks,
        ];
    }

    private function processBlock(int $tokenIndex, Tokens $tokens, string $block): void
    {
        $endName = 'end'.$block;
        $token = $tokens->get($tokenIndex);
        if (!$token->isMatching(Token::BLOCK_NAME_TYPE, $endName)) {
            return;
        }

        $nameToken = $this->findNameToken($tokenIndex + 1, $tokens);
        if ($nameToken instanceof Token) {
            return;
        }

        $indent = 1;
        $index = $tokenIndex;
        while ($indent > 0) {
            $index = $tokens->findPrevious(Token::BLOCK_NAME_TYPE, $index - 1);
            if (false === $index) {
                // The end tag has no opening tag.
                return;
            }

            $value = $tokens->get($index)->getValue();
            if ($value === $endName) {
                ++$indent;
            } elseif ($value === $block && !$this->isShortBlock($index, $tokens)) {
                --$indent;
            }
        }

        $nameToken = $this->findNameToken($index + 1, $tokens);
        if (!$nameToken instanceof Token) {
            return;
        }

        $value = $nameToken->getValue();
        $fixer = $this->addFixableError(
            'The '.$endName.' must have the "'.$value.'" name.',
            $token
        );
        if (null === $fixer) {
            return;
        }
        $fixer->addContent($tokenIndex, ' '.$value);
    }

    /**
     * A short block, e.g. `{% block title 'Title' %}`, has no end tag.
     */
    private function isShortBlock(int $index, Tokens $tokens): bool
    {
        if ('block' !== $tokens->get($index)->getValue()) {
            return false;
        }

        $name = $tokens->findNext(Token::EMPTY_TOKENS, $index + 1, exclude: true);
        Assert::notFalse($name, 'A block name cannot be the last token.');
        $next = $tokens->findNext(Token::EMPTY_TOKENS, $name + 1, exclude: true);
        Assert::notFalse($next, 'A block name cannot be the last token.');

        return !$tokens->get($next)->isMatching(Token::BLOCK_END_TYPE);
    }

    private function findNameToken(int $index, Tokens $tokens): ?Token
    {
        $next = $tokens->findNext(Token::EMPTY_TOKENS, $index, exclude: true);
        Assert::notFalse($next, 'A block name cannot be the last token.');
        $token = $tokens->get($next);

        return $token->isMatching(Token::BLOCK_END_TYPE) ? null : $token;
    }
}
