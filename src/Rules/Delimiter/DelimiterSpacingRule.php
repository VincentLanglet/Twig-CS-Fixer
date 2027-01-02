<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Delimiter;

use TwigCsFixer\Rules\AbstractSpacingRule;
use TwigCsFixer\Rules\ConfigurableRuleInterface;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;

/**
 * Ensures there is one space before `}}`, `%}`, `#}` and `##}`, and after `{{`, `{%`, `{#` and `{##`.
 * Ensures there is no space inside the empty comment `{##}` or `{#--#}`.
 */
final class DelimiterSpacingRule extends AbstractSpacingRule implements ConfigurableRuleInterface
{
    private const START_TYPES = [
        Token::BLOCK_START_TYPE,
        Token::VAR_START_TYPE,
        Token::COMMENT_START_TYPE,
        Token::DOC_COMMENT_START_TYPE,
    ];
    private const END_TYPES = [
        Token::BLOCK_END_TYPE,
        Token::VAR_END_TYPE,
        Token::COMMENT_END_TYPE,
        Token::DOC_COMMENT_END_TYPE,
    ];

    /**
     * @param array<string, int|null> $beforeOverride
     * @param array<string, int|null> $afterOverride
     */
    public function __construct(
        private readonly array $beforeOverride = [],
        private readonly array $afterOverride = [],
        bool $skipIfNewLine = true,
    ) {
        $this->skipIfNewLine = $skipIfNewLine;
    }

    public function getConfiguration(): array
    {
        return [
            'before' => $this->beforeOverride,
            'after' => $this->afterOverride,
            'skipIfNewLine' => $this->skipIfNewLine,
        ];
    }

    protected function getProcessedTokenTypes(): array
    {
        return [...self::START_TYPES, ...self::END_TYPES];
    }

    protected function getSpaceBefore(int $tokenIndex, Tokens $tokens): ?int
    {
        $token = $tokens->get($tokenIndex);
        if (!$token->isMatching(self::END_TYPES)) {
            return null;
        }

        $value = $token->getValue();
        if (\array_key_exists($token->getValue(), $this->beforeOverride)) {
            $space = $this->beforeOverride[$value];

            if (0 === $space) {
                $previous = $tokens->findPrevious(Token::INDENT_TOKENS + Token::EOL_TOKENS, $tokenIndex - 1, exclude: true);
                if (false !== $previous && !$this->canRemoveSpaces($tokens->get($previous), $token)) {
                    return null;
                }
            }

            return $space;
        }

        if ($token->isMatching(Token::COMMENT_END_TYPE)) {
            $previous = $tokens->findPrevious(Token::INDENT_TOKENS + Token::EOL_TOKENS, $tokenIndex - 1, exclude: true);
            if (
                false !== $previous
                && $tokens->get($previous)->isMatching(Token::COMMENT_START_TYPE)
                && $this->canRemoveSpaces($tokens->get($previous), $token)
            ) {
                return 0;
            }
        }

        return 1;
    }

    protected function getSpaceAfter(int $tokenIndex, Tokens $tokens): ?int
    {
        $token = $tokens->get($tokenIndex);
        if (!$token->isMatching(self::START_TYPES)) {
            return null;
        }

        $value = $token->getValue();
        if (\array_key_exists($token->getValue(), $this->afterOverride)) {
            $space = $this->afterOverride[$value];

            if (0 === $space) {
                $next = $tokens->findNext(Token::INDENT_TOKENS + Token::EOL_TOKENS, $tokenIndex + 1, exclude: true);
                if (false !== $next && !$this->canRemoveSpaces($token, $tokens->get($next))) {
                    return null;
                }
            }

            return $space;
        }

        if ($token->isMatching(Token::COMMENT_START_TYPE)) {
            $next = $tokens->findNext(Token::INDENT_TOKENS + Token::EOL_TOKENS, $tokenIndex + 1, exclude: true);
            if (
                false !== $next
                && $tokens->get($next)->isMatching(Token::COMMENT_END_TYPE)
                && $this->canRemoveSpaces($token, $tokens->get($next))
            ) {
                return 0;
            }
        }

        return 1;
    }

    /**
     * Removing the spaces must not move a whitespace control character from a token to a delimiter,
     * e.g. `{{ -foo }}` into `{{-foo }}`, `{# foo- #}` into `{# foo-#}` or `{# -#}` into `{#-#}`.
     */
    private function canRemoveSpaces(Token $left, Token $right): bool
    {
        if ($left->isMatching(self::START_TYPES) && $right->isMatching(self::END_TYPES)) {
            // We cannot fix `{# -#}` since `{#-#}` means `{#- #}`
            return \strlen($left->getValue()) === \strlen($right->getValue());
        }

        if ($left->isMatching(self::START_TYPES)) {
            // The start delimiter would take the whitespace control of the right token, unless it has one.
            return 1 === preg_match('/[-~]$/', $left->getValue()) || 1 !== preg_match('/^[-~]/', $right->getValue());
        }

        // The end delimiter would take the whitespace control of the left token, unless it has one.
        return 1 === preg_match('/^[-~]/', $right->getValue()) || 1 !== preg_match('/[-~]$/', $left->getValue());
    }
}
