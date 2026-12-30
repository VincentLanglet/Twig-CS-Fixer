<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Component;

use TwigCsFixer\Rules\AbstractFixableRule;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;

/**
 * Ensures that dynamic attributes of Twig components use the `{{ }}` syntax.
 * E.g. `<twig:Button :disabled="isDisabled" />` becomes `<twig:Button disabled="{{ isDisabled }}" />`.
 *
 * A position is the index of a token and an offset in the value of this token.
 *
 * @phpstan-type Position array{int, int}
 */
final class ComponentDynamicAttributeRule extends AbstractFixableRule
{
    private const NAME_PATTERN = '[a-zA-Z0-9_:@.-]+';

    protected function process(int $tokenIndex, Tokens $tokens): void
    {
        $token = $tokens->get($tokenIndex);
        if (
            !$token->isMatching(Token::TEXT_TYPE)
            || !str_contains($token->getValue(), '<twig:')
            || $this->isVerbatim($tokenIndex, $tokens)
        ) {
            return;
        }

        $offset = 0;
        while (1 === preg_match('/<twig:('.self::NAME_PATTERN.')/', $token->getValue(), $component, \PREG_OFFSET_CAPTURE, $offset)) {
            $end = $this->processTag(
                $component[1][0],
                $tokenIndex,
                $component[0][1] + \strlen($component[0][0]),
                $tokens
            );

            // The other components of the token are searched after the end of this tag.
            if (null === $end || $end[0] !== $tokenIndex) {
                return;
            }

            $offset = $end[1];
        }
    }

    private function isVerbatim(int $tokenIndex, Tokens $tokens): bool
    {
        $blockName = $tokens->findPrevious(Token::BLOCK_NAME_TYPE, $tokenIndex);

        return false !== $blockName && 'verbatim' === $tokens->get($blockName)->getValue();
    }

    /**
     * Checks the attributes of the opening tag of a component.
     *
     * @return Position|null The position of the first character after the attributes (e.g. `>` or `/>`),
     *                       or null if the file ends before
     */
    private function processTag(string $component, int $index, int $offset, Tokens $tokens): ?array
    {
        while (true) {
            $token = $tokens->get($index);
            if ($token->isMatching(Token::EOF_TYPE)) {
                return null;
            }

            $text = $token->getValue();

            // Whitespaces and Twig code can be found between attributes.
            if (!$token->isMatching(Token::TEXT_TYPE) || $offset >= \strlen($text)) {
                ++$index;
                $offset = 0;
                continue;
            }

            // An inline comment ends with the line.
            if ('#' === $text[$offset]) {
                $index = $tokens->findNext(Token::EOL_TYPE, $index);
                if (false === $index) {
                    return null;
                }
                $offset = 0;
                continue;
            }

            // Anything else than an attribute ends the tag content.
            if (1 !== preg_match('/\G'.self::NAME_PATTERN.'/', $text, $nameMatch, 0, $offset)) {
                return [$index, $offset];
            }

            $name = $nameMatch[0];
            $nameStart = [$index, $offset];
            $offset += \strlen($name);

            // An attribute without value, like `:disabled`.
            if (1 !== preg_match('/\G=(["\'])/', $text, $quoteMatch, 0, $offset)) {
                continue;
            }

            $valueStart = [$index, $offset + \strlen($quoteMatch[0])];
            $valueEnd = $this->findClosingQuote($quoteMatch[1], $valueStart, $tokens);
            if (null === $valueEnd) {
                return null;
            }

            // The name of a `<twig:block>` cannot be an expression.
            if ('block' !== $component) {
                $this->processAttribute($name, $nameStart, $valueStart, $valueEnd, $tokens);
            }

            [$index, $offset] = $valueEnd;
            ++$offset;
        }
    }

    /**
     * @param Position $start
     *
     * @return Position|null
     */
    private function findClosingQuote(string $quote, array $start, Tokens $tokens): ?array
    {
        [$index, $offset] = $start;
        while (true) {
            $token = $tokens->get($index);
            if ($token->isMatching(Token::EOF_TYPE)) {
                return null;
            }

            // A quote inside Twig code does not close the value.
            if ($token->isMatching(Token::TEXT_TYPE)) {
                $position = strpos($token->getValue(), $quote, $offset);
                if (false !== $position) {
                    return [$index, $position];
                }
            }

            ++$index;
            $offset = 0;
        }
    }

    /**
     * @param Position $nameStart
     * @param Position $valueStart
     * @param Position $valueEnd
     */
    private function processAttribute(
        string $name,
        array $nameStart,
        array $valueStart,
        array $valueEnd,
        Tokens $tokens,
    ): void {
        $value = $this->getHtml($valueStart, $valueEnd, $tokens);

        // `::foo` is not a dynamic `foo` attribute but an attribute named `:foo`.
        if (!str_starts_with($name, ':') || str_starts_with($name, '::') || !$this->isConvertible($value)) {
            return;
        }

        $fixer = $this->addFixableError(
            \sprintf('Component attribute `%s="..."` must be written `%s="{{ ... }}"`.', $name, substr($name, 1)),
            $tokens->get($nameStart[0])
        );
        if (null === $fixer) {
            return;
        }

        // The last change comes first to keep the other offsets valid when they are in the same token.
        $changes = [
            [$valueEnd[0], $valueEnd[1], 0, ctype_space($value[-1]) ? '}}' : ' }}'],
            [$valueStart[0], $valueStart[1], 0, ctype_space($value[0]) ? '{{' : '{{ '],
            [$nameStart[0], $nameStart[1], 1, ''],
        ];

        $newValues = [];
        foreach ($changes as [$index, $offset, $length, $replacement]) {
            $newValues[$index] = substr_replace(
                $newValues[$index] ?? $tokens->get($index)->getValue(),
                $replacement,
                $offset,
                $length
            );
        }

        $fixer->beginChangeSet();
        foreach ($newValues as $index => $newValue) {
            $fixer->replaceToken($index, $newValue);
        }
        $fixer->endChangeSet();
    }

    /**
     * Returns the code between two positions, or null if it contains Twig code.
     *
     * @param Position $start
     * @param Position $end
     */
    private function getHtml(array $start, array $end, Tokens $tokens): ?string
    {
        $html = '';
        for ($index = $start[0]; $index <= $end[0]; ++$index) {
            $token = $tokens->get($index);
            if (!$token->isMatching([
                Token::TEXT_TYPE,
                Token::WHITESPACE_TYPE,
                Token::TAB_TYPE,
                Token::EOL_TYPE,
            ])) {
                return null;
            }

            $from = $index === $start[0] ? $start[1] : 0;
            $to = $index === $end[0] ? $end[1] : \strlen($token->getValue());
            $html .= substr($token->getValue(), $from, $to - $from);
        }

        return $html;
    }

    /**
     * @phpstan-assert-if-true non-empty-string $value
     */
    private function isConvertible(?string $value): bool
    {
        // Before symfony/ux-twig-component 3.8, the first `}}` always ends the expression, even inside a hash or a string.
        if (null === $value || '' === $value || str_contains($value, '}}')) {
            return false;
        }

        // An inline comment could hide the end of the expression.
        $valueWithoutStrings = preg_replace('/"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'/s', '', $value) ?? $value;

        return !str_contains($valueWithoutStrings, '#');
    }
}
