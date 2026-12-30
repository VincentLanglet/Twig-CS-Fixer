<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Component;

use TwigCsFixer\Rules\AbstractFixableRule;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;

/**
 * Ensures that dynamic attributes of Twig components use the `{{ }}` syntax.
 * E.g. `<twig:Button :disabled="isDisabled" />` becomes `<twig:Button disabled="{{ isDisabled }}" />`.
 */
final class ComponentDynamicAttributeRule extends AbstractFixableRule
{
    private const NAME_PATTERN = '[a-zA-Z0-9_:@.-]+';

    private const REGEX_COMPONENT = '/<twig:('.self::NAME_PATTERN.')/';

    /**
     * Matches what can be found inside an opening tag: whitespaces, inline comments, Twig code and attributes.
     */
    private const REGEX_TAG_CONTENT = '/\G(?:\s+|#[^\r\n]*|\0+|(?<name>'.self::NAME_PATTERN.')(?:=(?<quote>["\'])(?<value>.*?)\k<quote>)?)/s';

    private const REGEX_STRING = '/"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'/s';

    protected function process(int $tokenIndex, Tokens $tokens): void
    {
        // An attribute can be split into many tokens, so the whole file is checked at once.
        if (0 !== $tokenIndex) {
            return;
        }

        [$html, $indexes] = $this->extractHtml($tokens);

        $offset = 0;
        while (1 === preg_match(self::REGEX_COMPONENT, $html, $component, \PREG_OFFSET_CAPTURE, $offset)) {
            $offset = $component[0][1] + \strlen($component[0][0]);

            while (1 === preg_match(self::REGEX_TAG_CONTENT, $html, $content, \PREG_OFFSET_CAPTURE, $offset)) {
                $offset += \strlen($content[0][0]);

                // The name of a `<twig:block>` cannot be an expression.
                if (isset($content['name'], $content['value']) && 'block' !== $component[1][0]) {
                    $this->processAttribute($content['name'], $content['value'], $tokens, $indexes);
                }
            }
        }
    }

    /**
     * @param array{string, int} $name
     * @param array{string, int} $value
     * @param array<int, int>    $indexes
     */
    private function processAttribute(array $name, array $value, Tokens $tokens, array $indexes): void
    {
        [$name, $nameOffset] = $name;
        [$value, $valueOffset] = $value;

        // `::foo` is not a dynamic `foo` attribute but an attribute named `:foo`.
        if (!str_starts_with($name, ':') || str_starts_with($name, '::') || !$this->isConvertible($value)) {
            return;
        }

        $fixer = $this->addFixableError(
            \sprintf('Component attribute `%s="..."` must be written `%s="{{ ... }}"`.', $name, substr($name, 1)),
            $tokens->get($indexes[$this->findTokenOffset($nameOffset, $indexes)])
        );
        if (null === $fixer) {
            return;
        }

        // The last change comes first in order to keep the other offsets valid.
        $changes = [
            [$valueOffset + \strlen($value), 0, ctype_space($value[-1]) ? '}}' : ' }}'],
            [$valueOffset, 0, ctype_space($value[0]) ? '{{' : '{{ '],
            [$nameOffset, 1, ''],
        ];

        $newValues = [];
        foreach ($changes as [$offset, $length, $replacement]) {
            $tokenOffset = $this->findTokenOffset($offset, $indexes);
            $index = $indexes[$tokenOffset];
            $newValues[$index] = substr_replace(
                $newValues[$index] ?? $tokens->get($index)->getValue(),
                $replacement,
                $offset - $tokenOffset,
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
     * Returns the code with everything but the HTML replaced by null bytes (one per token), and the token indexes by offset.
     *
     * @return array{string, array<int, int>}
     */
    private function extractHtml(Tokens $tokens): array
    {
        $html = '';
        $indexes = [];
        $isVerbatim = false;

        foreach ($tokens->toArray() as $index => $token) {
            if ($token->isMatching(Token::BLOCK_NAME_TYPE)) {
                $isVerbatim = 'verbatim' === $token->getValue();
            }

            $isHtml = !$isVerbatim && $token->isMatching([
                Token::TEXT_TYPE,
                Token::WHITESPACE_TYPE,
                Token::TAB_TYPE,
                Token::EOL_TYPE,
            ]);

            $indexes[\strlen($html)] = $index;
            $html .= $isHtml ? $token->getValue() : "\0";
        }

        return [$html, $indexes];
    }

    /**
     * @param array<int, int> $indexes
     */
    private function findTokenOffset(int $offset, array $indexes): int
    {
        while (!isset($indexes[$offset])) {
            --$offset;
        }

        return $offset;
    }

    private function isConvertible(string $value): bool
    {
        // Before symfony/ux-twig-component 3.8, the first `}}` always ends the expression, even inside a hash or a string.
        if ('' === $value || str_contains($value, "\0") || str_contains($value, '}}')) {
            return false;
        }

        // An inline comment could hide the end of the expression.
        return !str_contains((string) preg_replace(self::REGEX_STRING, '', $value), '#');
    }
}
