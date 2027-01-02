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

    protected function getSpaceBefore(int $tokenIndex, Tokens $tokens): ?int
    {
        $token = $tokens->get($tokenIndex);
        if (!$token->isMatching(self::END_TYPES)) {
            return null;
        }

        $value = $token->getValue();
        if (\array_key_exists($token->getValue(), $this->beforeOverride)) {
            $space = $this->beforeOverride[$value];

            // Removing the spaces would add a whitespace control, e.g. `{# foo- #}` into `{# foo-#}`.
            if (0 === $space) {
                $previous = $tokens->findPrevious(Token::INDENT_TOKENS + Token::EOL_TOKENS, $tokenIndex - 1, exclude: true);
                if (
                    false !== $previous
                    && !$tokens->get($previous)->isMatching(self::START_TYPES)
                    && 1 === preg_match('/[-~]$/', $tokens->get($previous)->getValue())
                ) {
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
                // We cannot fix `{# -#}` since `{#-#}` means `{#- #}`
                && \strlen($tokens->get($previous)->getValue()) === \strlen($token->getValue())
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

            // Removing the spaces would add a whitespace control, e.g. `{{ -foo }}` into `{{-foo }}`.
            if (0 === $space) {
                $next = $tokens->findNext(Token::INDENT_TOKENS + Token::EOL_TOKENS, $tokenIndex + 1, exclude: true);
                if (
                    false !== $next
                    && !$tokens->get($next)->isMatching(self::END_TYPES)
                    && 1 === preg_match('/^[-~]/', $tokens->get($next)->getValue())
                ) {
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
                // We cannot fix `{# -#}` since `{#-#}` means `{#- #}`
                && \strlen($tokens->get($next)->getValue()) === \strlen($token->getValue())
            ) {
                return 0;
            }
        }

        return 1;
    }
}
