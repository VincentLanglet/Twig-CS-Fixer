<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Literal;

use TwigCsFixer\Rules\AbstractFixableRule;
use TwigCsFixer\Rules\ConfigurableRuleInterface;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;

/**
 * Ensures that strings use single quotes when possible.
 */
final class SingleQuoteRule extends AbstractFixableRule implements ConfigurableRuleInterface
{
    public function __construct(private readonly bool $skipStringContainingSingleQuote = true)
    {
    }

    public function getConfiguration(): array
    {
        return [
            'skipStringContainingSingleQuote' => $this->skipStringContainingSingleQuote,
        ];
    }

    protected function getProcessedTokenTypes(): string
    {
        return Token::STRING_TYPE;
    }

    protected function process(int $tokenIndex, Tokens $tokens): void
    {
        $token = $tokens->get($tokenIndex);
        $content = $token->getValue();
        if (
            !str_starts_with($content, '"')
            || str_contains($content, '\'') && $this->skipStringContainingSingleQuote
        ) {
            return;
        }

        $fixer = $this->addFixableError('String should be declared with single quotes.', $token);
        if (null === $fixer) {
            return;
        }

        // Escape sequences are read as a whole, so the `\'` in `"\\'"` is not mistaken for an escaped quote.
        // Twig unescapes single and double quoted strings the same way, so other sequences are kept as is.
        $content = preg_replace_callback(
            '/#\\\\\{|\\\\.|\'/s',
            static fn (array $match): string => match ($match[0]) {
                '\'' => '\\\'',
                '\\"' => '"',
                '\\#' => '#',
                '#\\{' => '#{',
                default => $match[0],
            },
            substr($content, 1, -1),
        );
        $fixer->replaceToken($tokenIndex, '\''.$content.'\'');
    }
}
