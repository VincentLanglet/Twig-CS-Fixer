<?php

declare(strict_types=1);

namespace TwigCsFixer\Token;

/**
 * Override of Twig's Token to add new constants.
 */
final class Token
{
    // From Twig\Token
    public const EOF_TYPE = 'EOF_TYPE';
    public const TEXT_TYPE = 'TEXT_TYPE';
    public const BLOCK_START_TYPE = 'BLOCK_START_TYPE';
    public const VAR_START_TYPE = 'VAR_START_TYPE';
    public const BLOCK_END_TYPE = 'BLOCK_END_TYPE';
    public const VAR_END_TYPE = 'VAR_END_TYPE';
    public const NAME_TYPE = 'NAME_TYPE';
    public const NUMBER_TYPE = 'NUMBER_TYPE';
    public const STRING_TYPE = 'STRING_TYPE';
    public const OPERATOR_TYPE = 'OPERATOR_TYPE';
    public const PUNCTUATION_TYPE = 'PUNCTUATION_TYPE';
    public const INTERPOLATION_START_TYPE = 'INTERPOLATION_START_TYPE';
    public const INTERPOLATION_END_TYPE = 'INTERPOLATION_END_TYPE';
    // New constants
    public const DQ_STRING_START_TYPE = 'DQ_STRING_START_TYPE';
    public const DQ_STRING_END_TYPE = 'DQ_STRING_END_TYPE';
    public const BLOCK_NAME_TYPE = 'BLOCK_NAME_TYPE';
    public const FUNCTION_NAME_TYPE = 'FUNCTION_NAME_TYPE';
    public const FILTER_NAME_TYPE = 'FILTER_NAME_TYPE';
    public const MACRO_NAME_TYPE = 'MACRO_NAME_TYPE';
    public const MACRO_VAR_NAME_TYPE = 'MACRO_VAR_NAME_TYPE';
    public const TEST_NAME_TYPE = 'TEST_NAME_TYPE';
    public const HASH_KEY_NAME_TYPE = 'HASH_KEY_NAME_TYPE';
    public const TYPE_NAME_TYPE = 'TYPE_NAME_TYPE';
    public const WHITESPACE_TYPE = 'WHITESPACE_TYPE';
    public const TAB_TYPE = 'TAB_TYPE';
    public const EOL_TYPE = 'EOL_TYPE';
    public const VERBATIM_TEXT_TYPE = 'VERBATIM_TEXT_TYPE';
    public const COMMENT_START_TYPE = 'COMMENT_START_TYPE';
    public const COMMENT_TEXT_TYPE = 'COMMENT_TEXT_TYPE';
    public const COMMENT_WHITESPACE_TYPE = 'COMMENT_WHITESPACE_TYPE';
    public const COMMENT_TAB_TYPE = 'COMMENT_TAB_TYPE';
    public const COMMENT_EOL_TYPE = 'COMMENT_EOL_TYPE';
    public const COMMENT_END_TYPE = 'COMMENT_END_TYPE';
    public const INLINE_COMMENT_START_TYPE = 'INLINE_COMMENT_START_TYPE';
    public const INLINE_COMMENT_TEXT_TYPE = 'INLINE_COMMENT_TEXT_TYPE';
    public const INLINE_COMMENT_WHITESPACE_TYPE = 'INLINE_COMMENT_WHITESPACE_TYPE';
    public const INLINE_COMMENT_TAB_TYPE = 'INLINE_COMMENT_TAB_TYPE';
    public const DOC_COMMENT_START_TYPE = 'DOC_COMMENT_START_TYPE';
    public const DOC_COMMENT_TEXT_TYPE = 'DOC_COMMENT_TEXT_TYPE';
    public const DOC_COMMENT_WHITESPACE_TYPE = 'DOC_COMMENT_WHITESPACE_TYPE';
    public const DOC_COMMENT_TAB_TYPE = 'DOC_COMMENT_TAB_TYPE';
    public const DOC_COMMENT_EOL_TYPE = 'DOC_COMMENT_EOL_TYPE';
    public const DOC_COMMENT_END_TYPE = 'DOC_COMMENT_END_TYPE';
    public const INLINE_DOC_COMMENT_START_TYPE = 'INLINE_DOC_COMMENT_START_TYPE';
    public const INLINE_DOC_COMMENT_TEXT_TYPE = 'INLINE_DOC_COMMENT_TEXT_TYPE';
    public const INLINE_DOC_COMMENT_WHITESPACE_TYPE = 'INLINE_DOC_COMMENT_WHITESPACE_TYPE';
    public const INLINE_DOC_COMMENT_TAB_TYPE = 'INLINE_DOC_COMMENT_TAB_TYPE';
    public const NAMED_ARGUMENT_SEPARATOR_TYPE = 'NAMED_ARGUMENT_SEPARATOR_TYPE';
    public const UNARY_OPERATOR_TYPE = 'UNARY_OPERATOR_TYPE';
    public const TERNARY_OPERATOR_TYPE = 'TERNARY_OPERATOR_TYPE';

    public const WHITESPACE_TOKENS = [
        self::WHITESPACE_TYPE => self::WHITESPACE_TYPE,
        self::COMMENT_WHITESPACE_TYPE => self::COMMENT_WHITESPACE_TYPE,
        self::INLINE_COMMENT_WHITESPACE_TYPE => self::INLINE_COMMENT_WHITESPACE_TYPE,
        self::DOC_COMMENT_WHITESPACE_TYPE => self::DOC_COMMENT_WHITESPACE_TYPE,
        self::INLINE_DOC_COMMENT_WHITESPACE_TYPE => self::INLINE_DOC_COMMENT_WHITESPACE_TYPE,
    ];

    public const TAB_TOKENS = [
        self::TAB_TYPE => self::TAB_TYPE,
        self::COMMENT_TAB_TYPE => self::COMMENT_TAB_TYPE,
        self::INLINE_COMMENT_TAB_TYPE => self::INLINE_COMMENT_TAB_TYPE,
        self::DOC_COMMENT_TAB_TYPE => self::DOC_COMMENT_TAB_TYPE,
        self::INLINE_DOC_COMMENT_TAB_TYPE => self::INLINE_DOC_COMMENT_TAB_TYPE,
    ];

    public const INDENT_TOKENS = self::WHITESPACE_TOKENS + self::TAB_TOKENS;

    public const EOL_TOKENS = [
        self::EOL_TYPE => self::EOL_TYPE,
        self::COMMENT_EOL_TYPE => self::COMMENT_EOL_TYPE,
        self::DOC_COMMENT_EOL_TYPE => self::DOC_COMMENT_EOL_TYPE,
    ];

    public const COMMENT_TOKENS = [
        self::COMMENT_START_TYPE => self::COMMENT_START_TYPE,
        self::COMMENT_TEXT_TYPE => self::COMMENT_TEXT_TYPE,
        self::COMMENT_WHITESPACE_TYPE => self::COMMENT_WHITESPACE_TYPE,
        self::COMMENT_TAB_TYPE => self::COMMENT_TAB_TYPE,
        self::COMMENT_EOL_TYPE => self::COMMENT_EOL_TYPE,
        self::COMMENT_END_TYPE => self::COMMENT_END_TYPE,
        self::INLINE_COMMENT_START_TYPE => self::INLINE_COMMENT_START_TYPE,
        self::INLINE_COMMENT_TEXT_TYPE => self::INLINE_COMMENT_TEXT_TYPE,
        self::INLINE_COMMENT_WHITESPACE_TYPE => self::INLINE_COMMENT_WHITESPACE_TYPE,
        self::INLINE_COMMENT_TAB_TYPE => self::INLINE_COMMENT_TAB_TYPE,
        self::DOC_COMMENT_START_TYPE => self::DOC_COMMENT_START_TYPE,
        self::DOC_COMMENT_TEXT_TYPE => self::DOC_COMMENT_TEXT_TYPE,
        self::DOC_COMMENT_WHITESPACE_TYPE => self::DOC_COMMENT_WHITESPACE_TYPE,
        self::DOC_COMMENT_TAB_TYPE => self::DOC_COMMENT_TAB_TYPE,
        self::DOC_COMMENT_EOL_TYPE => self::DOC_COMMENT_EOL_TYPE,
        self::DOC_COMMENT_END_TYPE => self::DOC_COMMENT_END_TYPE,
        self::INLINE_DOC_COMMENT_START_TYPE => self::INLINE_DOC_COMMENT_START_TYPE,
        self::INLINE_DOC_COMMENT_TEXT_TYPE => self::INLINE_DOC_COMMENT_TEXT_TYPE,
        self::INLINE_DOC_COMMENT_WHITESPACE_TYPE => self::INLINE_DOC_COMMENT_WHITESPACE_TYPE,
        self::INLINE_DOC_COMMENT_TAB_TYPE => self::INLINE_DOC_COMMENT_TAB_TYPE,
    ];

    public const EMPTY_TOKENS = self::INDENT_TOKENS + self::EOL_TOKENS + self::COMMENT_TOKENS;

    public const BLOCK_TOKENS = [
        self::BLOCK_START_TYPE => self::BLOCK_START_TYPE,
        self::BLOCK_NAME_TYPE => self::BLOCK_NAME_TYPE,
        self::BLOCK_END_TYPE => self::BLOCK_END_TYPE,
    ];

    public function __construct(
        private string $type,
        private readonly int $line,
        private readonly int $linePosition,
        private readonly string $filename,
        private readonly string $value = '',
        private ?self $relatedToken = null,
    ) {
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function getLine(): int
    {
        return $this->line;
    }

    public function getLinePosition(): int
    {
        return $this->linePosition;
    }

    public function getFilename(): string
    {
        return $this->filename;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function getRelatedToken(): ?self
    {
        return $this->relatedToken;
    }

    public function setRelatedToken(self $token): void
    {
        $this->relatedToken = $token;
    }

    /**
     * @param string|string[] $type
     * @param string|string[] $value
     */
    public function isMatching(string|array $type, string|array $value = []): bool
    {
        // Every rule calls this method for every token, so avoid wrapping strings in arrays.
        $isMatchingType = \is_string($type)
            ? $this->type === $type
            : \in_array($this->type, $type, true);
        if (!$isMatchingType) {
            return false;
        }

        if (\is_string($value)) {
            return $this->value === $value;
        }

        return [] === $value || \in_array($this->value, $value, true);
    }
}
