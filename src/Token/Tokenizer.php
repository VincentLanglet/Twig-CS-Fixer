<?php

declare(strict_types=1);

namespace TwigCsFixer\Token;

use Twig\Environment;
use Twig\ExpressionParser\PrefixExpressionParserInterface;
use Twig\Source;
use TwigCsFixer\Environment\StubbedEnvironment;
use TwigCsFixer\Exception\CannotTokenizeException;
use TwigCsFixer\Report\IgnoredViolationId;
use Webmozart\Assert\Assert;

/**
 * An override of Twig\Lexer to add whitespace and new line detection.
 */
final class Tokenizer implements TokenizerInterface
{
    private const STATE_DATA = 0;
    private const STATE_BLOCK = 1;
    private const STATE_VAR = 2;
    private const STATE_DQ_STRING = 3;
    private const STATE_INTERPOLATION = 4;
    private const STATE_COMMENT = 5;
    private const STATE_INLINE_COMMENT = 6;
    private const STATE_DOC_COMMENT = 7;
    private const STATE_INLINE_DOC_COMMENT = 8;

    public const NAME_PATTERN = '[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*';
    // Same as Twig's Lexer, with underscores, e.g. `1_000`, and an optional exponent sign, e.g. `1e3`
    public const NUMBER_PATTERN = '[0-9]+(?:_[0-9]+)*(?:\.[0-9]+(?:_[0-9]+)*)?(?:[eE][+\-]?[0-9]+(?:_[0-9]+)*)?';
    private const SQ_STRING_PATTERN = '[^\'\\\\]*(?:\\\\.[^\'\\\\]*)*';
    private const DQ_STRING_PATTERN = '[^#"\\\\]*(?:(?:\\\\.|#(?!\{))[^#"\\\\]*)*';

    private const REGEX_EXPRESSION_START = '/({%|{##(?!})|{#|{{)[-~]?/';
    private const REGEX_BLOCK_END = '/[-~]?%}/A';
    private const REGEX_COMMENT_END = '/[-~]?#}/'; // Must not be anchored
    private const REGEX_DOC_COMMENT_END = '/[-~]?##}|[-~]?#}/'; // Must not be anchored
    private const REGEX_VAR_END = '/[-~]?}}/A';
    private const REGEX_VERBATIM_END = '/{%[-~]?\s*endverbatim\s*[-~]?%}/'; // Must not be anchored
    private const REGEX_INTERPOLATION_START = '/#{/A';
    private const REGEX_INTERPOLATION_END = '/}/A';

    private const REGEX_NAME = '/'.self::NAME_PATTERN.'/A';
    private const REGEX_NUMBER = '/'.self::NUMBER_PATTERN.'/A';
    private const REGEX_STRING = '/"('.self::DQ_STRING_PATTERN.')"|\'('.self::SQ_STRING_PATTERN.')\'/As';
    private const REGEX_DQ_STRING_PART = '/'.self::DQ_STRING_PATTERN.'/As';
    private const REGEX_DQ_STRING_DELIM = '/"/A';

    private const PUNCTUATIONS = ['(', ')', '[', ']', '{', '}', ':', ','];

    /**
     * Whitespaces lexed as WHITESPACE_TYPE, since tabs and end of lines have their own token types.
     * It includes `\f` and `\v` which are also whitespaces for Twig.
     */
    private const WHITESPACES = " \f\v";

    /**
     * @var non-empty-string
     */
    private readonly string $operatorRegex;

    /**
     * @var list<string>
     */
    private readonly array $unaryAlphaOperators;

    /**
     * Tests which can be used without parentheses, e.g. `same as` in `{{ foo is same as -1 }}`.
     *
     * @var list<string>
     */
    private readonly array $testsWithOneMandatoryArgument;

    private int $cursor = 0;

    private int $lastEOL = 0;

    private ?int $end = null;

    private int $line = 1;

    private int $currentExpressionStarter = 0;

    private Tokens $tokens;

    private ?Token $lastNonEmptyToken = null;

    /**
     * Whether the next non-empty token is in infix position, i.e. after a value.
     * For instance, `-` is a binary operator in infix position and a unary operator otherwise.
     */
    private bool $isInfixPosition = false;

    /**
     * @var list<array{fullMatch: string, position: int, match: string}>
     */
    private array $expressionStarters = [];

    /**
     * @var array<array{int<0, 8>, array<string, string|null>}>
     */
    private array $state = [];

    /**
     * @var list<Token>
     */
    private array $bracketsAndTernary = [];

    /**
     * The opening tags which are not closed yet, by block name, e.g. `block` for `{% block name %}`.
     *
     * @var array<string, list<Token>>
     */
    private array $openingTags = [];

    private bool $isVerbatim = false;

    private string $code = '';

    private string $filename = '';

    public function __construct(Environment $env)
    {
        [$this->operatorRegex, $this->unaryAlphaOperators] = $this->precomputeOperators($env);
        $this->testsWithOneMandatoryArgument = $this->precomputeTestsWithOneMandatoryArgument($env);
        $this->tokens = new Tokens();
    }

    /**
     * @throws CannotTokenizeException
     */
    public function tokenize(Source $source): Tokens
    {
        $this->resetState($source);
        $this->pushState(self::STATE_DATA);
        $this->preflightSource($this->code);

        $oldCursor = $this->cursor;
        $oldCurrentExpressionStarter = $this->currentExpressionStarter;
        // Only the count is compared, since copying the brackets at each step is quadratic with nesting.
        // Without moving the cursor, the brackets can only be popped.
        $oldBracketAndTernaryCount = \count($this->bracketsAndTernary);

        while ($this->cursor < $this->end) {
            switch ($this->getState()) {
                case self::STATE_DATA:
                    if (
                        !$this->hasExpressionStarter()
                        || $this->cursor < $this->getExpressionStarter()['position']
                    ) {
                        $this->lexData();
                    } elseif ($this->cursor === $this->getExpressionStarter()['position']) {
                        $this->lexStart();
                    } else {
                        $this->moveCurrentExpressionStarter();
                    }
                    break;
                case self::STATE_BLOCK:
                    $this->lexBlock();
                    break;
                case self::STATE_VAR:
                    $this->lexVariable();
                    break;
                case self::STATE_DQ_STRING:
                    $this->lexDqString();
                    break;
                case self::STATE_INTERPOLATION:
                    $this->lexInterpolation();
                    break;
                case self::STATE_COMMENT:
                    $this->lexComment();
                    break;
                case self::STATE_DOC_COMMENT:
                    $this->lexComment(true);
                    break;
                case self::STATE_INLINE_COMMENT:
                case self::STATE_INLINE_DOC_COMMENT:
                    $this->lexInlineComment();
                    break;
            }

            if (
                $oldCursor === $this->cursor
                && $oldCurrentExpressionStarter === $this->currentExpressionStarter
                && $oldBracketAndTernaryCount === \count($this->bracketsAndTernary)
            ) {
                // @codeCoverageIgnoreStart
                throw new \LogicException('Infinite loop');
                // @codeCoverageIgnoreEnd
            }

            $oldCursor = $this->cursor;
            $oldCurrentExpressionStarter = $this->currentExpressionStarter;
            $oldBracketAndTernaryCount = \count($this->bracketsAndTernary);
        }

        if (self::STATE_DATA !== $this->getState()) {
            throw CannotTokenizeException::unknownError();
        }

        $this->pushToken(Token::EOF_TYPE);

        $this->tokens->setReadOnly();

        return $this->tokens;
    }

    private function resetState(Source $source): void
    {
        $this->cursor = 0;
        $this->lastEOL = 0;
        $this->line = 1;
        $this->currentExpressionStarter = 0;
        $this->tokens = new Tokens();
        $this->lastNonEmptyToken = null;
        $this->isInfixPosition = false;
        $this->state = [];
        $this->bracketsAndTernary = [];
        $this->openingTags = [];
        $this->isVerbatim = false;

        $this->code = $source->getCode();
        $this->end = \strlen($this->code);
        $this->filename = $source->getName();
    }

    /**
     * @return Token[]
     */
    private function getBrackets(): array
    {
        return array_filter($this->bracketsAndTernary, static fn (Token $token): bool => '?' !== $token->getValue());
    }

    private function lastBracketMatch(string $value): bool
    {
        $lastBracket = end($this->bracketsAndTernary);

        return false !== $lastBracket && $value === $lastBracket->getValue();
    }

    private function isInArgumentList(): bool
    {
        $lastBracket = end($this->bracketsAndTernary);

        // While the parenthesis is open, its related token is the called function, filter, test or macro
        return false !== $lastBracket
            && '(' === $lastBracket->getValue()
            && null !== $lastBracket->getRelatedToken();
    }

    private function isInTernary(): bool
    {
        return $this->lastBracketMatch('?');
    }

    /**
     * @return int<0, 8>
     */
    private function getState(): int
    {
        Assert::notEmpty($this->state, 'No state was pushed.');

        return $this->state[\count($this->state) - 1][0];
    }

    /**
     * @param int<0, 8> $state
     */
    private function pushState(int $state): void
    {
        $this->state[] = [$state, []];
    }

    private function setStateParam(string $name, ?string $value): void
    {
        Assert::notEmpty($this->state, 'Cannot set state params without a current state.');

        $this->state[\count($this->state) - 1][1][$name] = $value;
    }

    private function getStateParam(string $name): ?string
    {
        Assert::notEmpty($this->state, 'Cannot get state params without a current state.');

        return $this->state[\count($this->state) - 1][1][$name] ?? null;
    }

    private function hasStateParam(string $name): bool
    {
        Assert::notEmpty($this->state, 'Cannot check state params without a current state.');

        return \array_key_exists($name, $this->state[\count($this->state) - 1][1]);
    }

    private function popState(): void
    {
        Assert::notEmpty($this->state, 'Cannot pop state without a current state.');

        array_pop($this->state);
    }

    private function preflightSource(string $code): void
    {
        preg_match_all(self::REGEX_EXPRESSION_START, $code, $match, \PREG_OFFSET_CAPTURE);

        $expressionStartersReworked = [];
        foreach ($match[0] as $index => $tokenFullMatch) {
            $expressionStartersReworked[] = [
                'fullMatch' => $tokenFullMatch[0],
                'position' => $tokenFullMatch[1],
                'match' => $match[1][$index][0],
            ];
        }

        $this->expressionStarters = $expressionStartersReworked;
    }

    private function hasExpressionStarter(): bool
    {
        return isset($this->expressionStarters[$this->currentExpressionStarter]);
    }

    /**
     * @return array{fullMatch: string, position: int, match: string}
     */
    private function getExpressionStarter(): array
    {
        Assert::true($this->hasExpressionStarter(), 'There is no more expression starters');

        return $this->expressionStarters[$this->currentExpressionStarter];
    }

    private function moveCurrentExpressionStarter(): void
    {
        Assert::true($this->hasExpressionStarter(), 'There is no more expression starters');

        ++$this->currentExpressionStarter;
    }

    private function pushToken(string $type, string $value = '', ?Token $relatedToken = null): Token
    {
        $token = new Token(
            $type,
            $this->line,
            $this->cursor + 1 - $this->lastEOL,
            $this->filename,
            $value,
            $relatedToken
        );
        $relatedToken?->setRelatedToken($token);

        if (!\in_array($type, Token::EMPTY_TOKENS, true)) {
            $this->isInfixPosition = $this->isInfixPositionAfter($token);
            $this->lastNonEmptyToken = $token;
        }
        $this->tokens->add($token);

        $this->cursor += \strlen($value);

        $splitByLine = preg_split("/\r\n?|\n/", $value);
        if (false !== $splitByLine) {
            $count = \count($splitByLine);
            $this->line += $count - 1;

            if ($count > 1) {
                $this->lastEOL = $this->cursor - \strlen($splitByLine[$count - 1]);
            }
        }

        return $token;
    }

    /**
     * @throws CannotTokenizeException
     */
    private function lexExpression(): void
    {
        $currentCode = $this->code[$this->cursor];
        $nextToken = $this->code[$this->cursor + 1] ?? '';

        if (1 === preg_match('/\t/', $currentCode)) {
            $this->lexTab();
        } elseif (str_contains(self::WHITESPACES, $currentCode)) {
            $this->lexWhitespace();
        } elseif (1 === preg_match("/^\r\n?|^\n/", $currentCode.$nextToken, $match)) {
            $this->lexEOL($match[0]);
        } elseif (1 === preg_match($this->operatorRegex, $this->code, $match, 0, $this->cursor)) {
            $this->lexOperator($match[0]);
        } elseif (1 === preg_match(self::REGEX_NAME, $this->code, $match, 0, $this->cursor)) {
            $this->lexName($match[0]);
        } elseif (1 === preg_match(self::REGEX_NUMBER, $this->code, $match, 0, $this->cursor)) {
            $this->lexNumber($match[0]);
        } elseif (\in_array($currentCode, self::PUNCTUATIONS, true)) {
            // NEXT_MAJOR: `.` and `|` should be operator instead like in Twig 3.21+
            $this->lexPunctuation();
        } elseif (1 === preg_match(self::REGEX_STRING, $this->code, $match, 0, $this->cursor)) {
            $this->lexString($match[0]);
        } elseif (1 === preg_match(self::REGEX_DQ_STRING_DELIM, $this->code, $match, 0, $this->cursor)) {
            $this->lexStartDqString();
        } elseif ('#' === $currentCode) {
            if ('#' === $nextToken) {
                $this->lexStartInlineDocComment();
            } else {
                $this->lexStartInlineComment();
            }
        } else {
            throw CannotTokenizeException::unexpectedCharacter($currentCode, $this->line);
        }
    }

    /**
     * @throws CannotTokenizeException
     */
    private function lexBlock(): void
    {
        if (
            // Avoid running the regex on every token, since PCRE scans ahead for the `}`.
            str_contains('-~%', $this->code[$this->cursor])
            && 1 === preg_match(self::REGEX_BLOCK_END, $this->code, $match, 0, $this->cursor)
            && [] === $this->getBrackets()
        ) {
            $this->bracketsAndTernary = []; // To reset ternary
            $this->pushToken(Token::BLOCK_END_TYPE, $match[0]);

            // Only `block` and `set` tags can be used without end tag, when they have more than a name,
            // e.g. `{% block name 'value' %}` or `{% set name = 'value' %}` but not `{% block name %}`.
            $blockName = $this->getStateParam('blockName');
            if (\in_array($blockName, ['block', 'set'], true)) {
                $openingTag = end($this->openingTags[$blockName]);
                Assert::notFalse($openingTag, 'A block name which is not an end tag is an opening tag.');

                $name = $this->tokens->findNext(Token::EMPTY_TOKENS, $this->tokens->getIndex($openingTag) + 1, exclude: true);
                Assert::notFalse($name, 'A block name is followed by the block end.');
                $next = $this->tokens->findNext(Token::EMPTY_TOKENS, $name + 1, exclude: true);
                if (false === $next || !$this->tokens->get($next)->isMatching(Token::BLOCK_END_TYPE)) {
                    array_pop($this->openingTags[$blockName]);
                }
            }

            $this->isVerbatim = 'verbatim' === $blockName;
            $this->popState();

            if ($this->isVerbatim) {
                $this->startVerbatim();
            }
        } else {
            $this->lexExpression();
        }
    }

    /**
     * @throws CannotTokenizeException
     */
    private function startVerbatim(): void
    {
        // Like Twig, search the end tag directly since the verbatim content is not lexed.
        if (1 !== preg_match(self::REGEX_VERBATIM_END, $this->code, $match, \PREG_OFFSET_CAPTURE, $this->cursor)) {
            throw CannotTokenizeException::unclosedVerbatim($this->line);
        }
        $endPosition = $match[0][1];

        // Skip the expression starters inside the verbatim content.
        while ($this->hasExpressionStarter() && $this->getExpressionStarter()['position'] < $endPosition) {
            $this->moveCurrentExpressionStarter();
        }

        // The end tag is not an expression starter, yet if one inside the verbatim content overlaps it.
        // e.g., the `{{` in `{{% endverbatim %}`.
        if (!$this->hasExpressionStarter() || $endPosition !== $this->getExpressionStarter()['position']) {
            preg_match(self::REGEX_EXPRESSION_START, $this->code, $match, 0, $endPosition);
            Assert::keyExists($match, 1, 'The end tag is an expression starter.');
            array_splice($this->expressionStarters, $this->currentExpressionStarter, 0, [[
                'fullMatch' => $match[0],
                'position' => $endPosition,
                'match' => $match[1],
            ]]);
        }
    }

    /**
     * @throws CannotTokenizeException
     */
    private function lexVariable(): void
    {
        if (
            // Avoid running the regex on every token, since PCRE scans ahead for the `}`.
            str_contains('-~}', $this->code[$this->cursor])
            && 1 === preg_match(self::REGEX_VAR_END, $this->code, $match, 0, $this->cursor)
            && [] === $this->getBrackets()
        ) {
            $this->bracketsAndTernary = []; // To reset ternary
            $this->pushToken(Token::VAR_END_TYPE, $match[0]);
            $this->popState();
        } else {
            $this->lexExpression();
        }
    }

    /**
     * @throws CannotTokenizeException
     */
    private function lexComment(bool $isDocumentation = false): void
    {
        // Search the end once for the whole comment, rather than for each of its tokens.
        if (!$this->hasStateParam('end')) {
            $regex = $isDocumentation ? self::REGEX_DOC_COMMENT_END : self::REGEX_COMMENT_END;
            preg_match($regex, $this->code, $match, \PREG_OFFSET_CAPTURE, $this->cursor);

            if (!isset($match[0])) {
                throw CannotTokenizeException::unclosedComment($this->line);
            }

            $this->setStateParam('end', $match[0][0]);
            $this->setStateParam('endPosition', (string) $match[0][1]);
        }

        $end = $this->getStateParam('end');
        Assert::notNull($end, 'The comment end is set above.');
        $endPosition = (int) $this->getStateParam('endPosition');

        if ($endPosition === $this->cursor) {
            $endType = $isDocumentation ? Token::DOC_COMMENT_END_TYPE : Token::COMMENT_END_TYPE;

            $this->processIgnoredViolations();
            $this->pushToken($endType, $end);
            $this->popState();
        } else {
            if (!$this->hasStateParam('ignoredViolations')) {
                $comment = substr($this->code, $this->cursor, $endPosition - $this->cursor);
                $this->extractIgnoredViolations($comment);
            }

            // Parse as text until the end position.
            $this->lexData($endPosition);
        }
    }

    private function lexInlineComment(): void
    {
        if (!$this->hasStateParam('ignoredViolations')) {
            preg_match('/(\r\n|\r|\n)/', $this->code, $match, \PREG_OFFSET_CAPTURE, $this->cursor);
            $comment = substr($this->code, $this->cursor, isset($match[0]) ? $match[0][1] - $this->cursor : null);

            $this->extractIgnoredViolations($comment);
            $this->processIgnoredViolations();
        }

        $this->lexData();
    }

    private function lexDqString(): void
    {
        if (1 === preg_match(self::REGEX_INTERPOLATION_START, $this->code, $match, 0, $this->cursor)) {
            $this->lexStartInterpolation();
        } elseif (
            1 === preg_match(self::REGEX_DQ_STRING_PART, $this->code, $match, 0, $this->cursor)
            && '' !== $match[0]
        ) {
            $this->pushToken(Token::STRING_TYPE, $match[0]);
        } elseif (1 === preg_match(self::REGEX_DQ_STRING_DELIM, $this->code, $match, 0, $this->cursor)) {
            $bracket = array_pop($this->bracketsAndTernary);
            $this->popState();
            $this->pushToken(Token::DQ_STRING_END_TYPE, $match[0], $bracket);
        } else {
            // @codeCoverageIgnoreStart
            throw new \LogicException(\sprintf('Unhandled character "%s" in lexDqString.', $this->code[$this->cursor]));
            // @codeCoverageIgnoreEnd
        }
    }

    /**
     * @throws CannotTokenizeException
     */
    private function lexInterpolation(): void
    {
        if (
            $this->lastBracketMatch('#{')
            && 1 === preg_match(self::REGEX_INTERPOLATION_END, $this->code, $match, 0, $this->cursor)
        ) {
            $bracket = array_pop($this->bracketsAndTernary);
            $this->pushToken(Token::INTERPOLATION_END_TYPE, $match[0], $bracket);
            $this->popState();
        } else {
            $this->lexExpression();
        }
    }

    private function lexData(int $limit = 0): void
    {
        if (0 === $limit && $this->hasExpressionStarter()) {
            $limit = $this->getExpressionStarter()['position'];
        }

        $currentCode = $this->code[$this->cursor];
        $nextToken = $this->code[$this->cursor + 1] ?? '';

        if (1 === preg_match('/\t/', $currentCode)) {
            $this->lexTab();
        } elseif (str_contains(self::WHITESPACES, $currentCode)) {
            $this->lexWhitespace();
        } elseif (1 === preg_match("/^\r\n?|^\n/", $currentCode.$nextToken, $match)) {
            $this->lexEOL($match[0]);
        } else {
            $length = strcspn(
                $this->code,
                " \t\r\n\f\v", // Any whitespace
                $this->cursor,
                // Stop if cursor reaches the next expression starter.
                $limit > $this->cursor ? $limit - $this->cursor : null,
            );
            $value = substr($this->code, $this->cursor, $length);

            if (self::STATE_COMMENT === $this->getState()) {
                $this->pushToken(Token::COMMENT_TEXT_TYPE, $value);
            } elseif (self::STATE_INLINE_COMMENT === $this->getState()) {
                $this->pushToken(Token::INLINE_COMMENT_TEXT_TYPE, $value);
            } elseif (self::STATE_DOC_COMMENT === $this->getState()) {
                $this->pushToken(Token::DOC_COMMENT_TEXT_TYPE, $value);
            } elseif (self::STATE_INLINE_DOC_COMMENT === $this->getState()) {
                $this->pushToken(Token::INLINE_DOC_COMMENT_TEXT_TYPE, $value);
            } elseif ($this->isVerbatim) {
                $this->pushToken(Token::VERBATIM_TEXT_TYPE, $value);
            } else {
                $this->pushToken(Token::TEXT_TYPE, $value);
            }
        }
    }

    private function lexStart(): void
    {
        $expressionStarter = $this->getExpressionStarter();
        if ('{##' === $expressionStarter['match']) {
            $state = self::STATE_DOC_COMMENT;
            $tokenType = Token::DOC_COMMENT_START_TYPE;
        } elseif ('{#' === $expressionStarter['match']) {
            $state = self::STATE_COMMENT;
            $tokenType = Token::COMMENT_START_TYPE;
        } elseif ('{%' === $expressionStarter['match']) {
            $state = self::STATE_BLOCK;
            $tokenType = Token::BLOCK_START_TYPE;
        } elseif ('{{' === $expressionStarter['match']) {
            $state = self::STATE_VAR;
            $tokenType = Token::VAR_START_TYPE;
        } else {
            // @codeCoverageIgnoreStart
            throw new \LogicException(\sprintf('Unhandled tag "%s" in lexStart.', $expressionStarter['match']));
            // @codeCoverageIgnoreEnd
        }

        $this->pushToken($tokenType, $expressionStarter['fullMatch']);
        $this->pushState($state);
    }

    private function lexStartInlineComment(): void
    {
        $this->pushToken(Token::INLINE_COMMENT_START_TYPE, '#');
        $this->pushState(self::STATE_INLINE_COMMENT);
    }

    private function lexStartInlineDocComment(): void
    {
        $this->pushToken(Token::INLINE_DOC_COMMENT_START_TYPE, '##');
        $this->pushState(self::STATE_INLINE_DOC_COMMENT);
    }

    private function lexStartDqString(): void
    {
        $token = $this->pushToken(Token::DQ_STRING_START_TYPE, '"');
        $this->pushState(self::STATE_DQ_STRING);
        $this->bracketsAndTernary[] = $token;
    }

    private function lexStartInterpolation(): void
    {
        $token = $this->pushToken(Token::INTERPOLATION_START_TYPE, '#{');
        $this->pushState(self::STATE_INTERPOLATION);
        $this->bracketsAndTernary[] = $token;
    }

    private function lexTab(): void
    {
        $whitespace = '';
        $cursor = $this->cursor;
        while (1 === preg_match('/\t/', $this->code[$cursor] ?? '')) {
            $whitespace .= $this->code[$cursor];
            ++$cursor;
        }

        if (self::STATE_COMMENT === $this->getState()) {
            $this->pushToken(Token::COMMENT_TAB_TYPE, $whitespace);
        } elseif (self::STATE_INLINE_COMMENT === $this->getState()) {
            $this->pushToken(Token::INLINE_COMMENT_TAB_TYPE, $whitespace);
        } elseif (self::STATE_DOC_COMMENT === $this->getState()) {
            $this->pushToken(Token::DOC_COMMENT_TAB_TYPE, $whitespace);
        } elseif (self::STATE_INLINE_DOC_COMMENT === $this->getState()) {
            $this->pushToken(Token::INLINE_DOC_COMMENT_TAB_TYPE, $whitespace);
        } else {
            $this->pushToken(Token::TAB_TYPE, $whitespace);
        }
    }

    private function lexWhitespace(): void
    {
        $whitespace = substr(
            $this->code,
            $this->cursor,
            strspn($this->code, self::WHITESPACES, $this->cursor),
        );

        if (self::STATE_COMMENT === $this->getState()) {
            $this->pushToken(Token::COMMENT_WHITESPACE_TYPE, $whitespace);
        } elseif (self::STATE_INLINE_COMMENT === $this->getState()) {
            $this->pushToken(Token::INLINE_COMMENT_WHITESPACE_TYPE, $whitespace);
        } elseif (self::STATE_DOC_COMMENT === $this->getState()) {
            $this->pushToken(Token::DOC_COMMENT_WHITESPACE_TYPE, $whitespace);
        } elseif (self::STATE_INLINE_DOC_COMMENT === $this->getState()) {
            $this->pushToken(Token::INLINE_DOC_COMMENT_WHITESPACE_TYPE, $whitespace);
        } else {
            $this->pushToken(Token::WHITESPACE_TYPE, $whitespace);
        }
    }

    private function lexEOL(string $eol): void
    {
        if (self::STATE_COMMENT === $this->getState()) {
            $this->pushToken(Token::COMMENT_EOL_TYPE, $eol);
        } elseif (self::STATE_DOC_COMMENT === $this->getState()) {
            $this->pushToken(Token::DOC_COMMENT_EOL_TYPE, $eol);
        } elseif (\in_array($this->getState(), [self::STATE_INLINE_COMMENT, self::STATE_INLINE_DOC_COMMENT], true)) {
            $this->pushToken(Token::EOL_TYPE, $eol);
            $this->popState();
        } else {
            $this->pushToken(Token::EOL_TYPE, $eol);
        }

        $this->lastEOL = $this->cursor;
    }

    private function lexOperator(string $operator): void
    {
        $isAssignedName = 'assignedNames' === $this->getStateParam('blockSection');

        if ('?' === $operator) {
            $this->lexTernary($operator);
        } elseif ('=' === $operator) {
            if (
                self::STATE_BLOCK !== $this->getState()
                || 'macro' !== $this->getStateParam('blockName')
            ) {
                if ($this->isInArgumentList()) {
                    // This is a named argument separator instead
                    $this->pushToken(Token::NAMED_ARGUMENT_SEPARATOR_TYPE, $operator);

                    return;
                }
            }

            $this->pushToken(Token::OPERATOR_TYPE, $operator);
        } elseif ('?:' === $operator) {
            if (
                self::STATE_BLOCK === $this->getState()
                && 'types' === $this->getStateParam('blockName')
            ) {
                // This is an optional variable type declaration instead
                $this->pushToken(Token::PUNCTUATION_TYPE, $operator);

                return;
            }

            $this->pushToken(Token::OPERATOR_TYPE, $operator);
        } else {
            $isUnary = !$this->isInfixPosition;

            // A word-based token that is not a known unary operator is a name used as a variable
            // e.g. `{% for row in matches %}` where `matches` is the iterable, not the operator
            // Any word-based operator is a name when assigned, e.g. `{% set not = 1 %}`
            if (
                $isUnary
                && ctype_alpha($operator[0])
                && (!\in_array($operator, $this->unaryAlphaOperators, true) || $isAssignedName)
            ) {
                $this->lexName($operator);

                return;
            }

            $this->pushToken(
                $isUnary ? Token::UNARY_OPERATOR_TYPE : Token::OPERATOR_TYPE,
                $operator,
            );
        }

        // The assigned names end with the first operator, e.g. `=` in `{% set a = 1 %}` or `in` in `{% for a in b %}`
        if ($isAssignedName) {
            $this->setStateParam('blockSection', null);
        }
    }

    private function isInfixPositionAfter(Token $token): bool
    {
        if ($token->isMatching(Token::NAME_TYPE)) {
            // A name in infix position is a tag keyword, e.g. `with` in `{% include 'a' with vars %}`
            return !$this->isInfixPosition;
        }

        if ($token->isMatching(Token::TEST_NAME_TYPE)) {
            // A test can have an argument without parentheses, e.g. `{{ foo is same as -1 }}`
            $relatedToken = $token->getRelatedToken();
            $testName = null !== $relatedToken ? $relatedToken->getValue().' '.$token->getValue() : $token->getValue();

            return !\in_array($testName, $this->testsWithOneMandatoryArgument, true);
        }

        // Tokens which are followed by a prefix position
        return !$token->isMatching([
            // {{ 1 * -2 }}
            Token::OPERATOR_TYPE,
            // {{ -2 }}
            Token::VAR_START_TYPE,
            // {% if -2 ... %}
            Token::BLOCK_NAME_TYPE,
            // {{ foo ? -1 : -2 }}
            Token::TERNARY_OPERATOR_TYPE,
            // {{ string[:-1] }}
            Token::UNARY_OPERATOR_TYPE,
            // {{ "#{-1}" }}
            Token::INTERPOLATION_START_TYPE,
            // {{ foo(bar: -1) }}
            Token::NAMED_ARGUMENT_SEPARATOR_TYPE,
        ])
        // {{ 1 + (-2) }}
        && !$token->isMatching(Token::PUNCTUATION_TYPE, ['(', '[', '{', ':', ',']);
    }

    private function lexTernary(string $operator): void
    {
        if ('?' === $operator) {
            $token = $this->pushToken(Token::TERNARY_OPERATOR_TYPE, $operator);
            $this->bracketsAndTernary[] = $token;
        } elseif (':' === $operator) {
            $ternary = array_pop($this->bracketsAndTernary);
            $this->pushToken(Token::TERNARY_OPERATOR_TYPE, $operator, $ternary);
        } else {
            // @codeCoverageIgnoreStart
            throw new \LogicException(\sprintf('Unexpected ternary operator "%s".', $operator));
            // @codeCoverageIgnoreEnd
        }
    }

    private function lexName(string $name): void
    {
        if (self::STATE_BLOCK === $this->getState() && !$this->hasStateParam('blockName')) {
            // An end tag is related to its opening tag, e.g. `{% endblock %}` to `{% block name %}`.
            $openingName = substr($name, 3);
            $openingTag = str_starts_with($name, 'end') && [] !== ($this->openingTags[$openingName] ?? [])
                ? array_pop($this->openingTags[$openingName])
                : null;

            $token = $this->pushToken(Token::BLOCK_NAME_TYPE, $name, $openingTag);
            if (null === $openingTag) {
                $this->openingTags[$name][] = $token;
            }

            $this->setStateParam('blockName', $name);
            if (\in_array($name, ['set', 'for'], true)) {
                // The assigned names follow, e.g. `a, b` in `{% set a, b = 1, 2 %}`
                $this->setStateParam('blockSection', 'assignedNames');
            }
        } else {
            $lastNonEmptyToken = $this->lastNonEmptyToken;
            Assert::notNull($lastNonEmptyToken, 'A name cannot be the first non empty token.');

            if ($lastNonEmptyToken->isMatching(Token::BLOCK_NAME_TYPE, 'macro')) {
                $this->pushToken(Token::MACRO_NAME_TYPE, $name);
            } elseif ($lastNonEmptyToken->isMatching(Token::OPERATOR_TYPE, '|')) {
                $this->pushToken(Token::FILTER_NAME_TYPE, $name);
            } elseif ($lastNonEmptyToken->isMatching(Token::OPERATOR_TYPE, ['is', 'is not'])) {
                $this->pushToken(Token::TEST_NAME_TYPE, $name);
            } elseif (
                // Tests can be using 2-words.
                $lastNonEmptyToken->isMatching(Token::TEST_NAME_TYPE)
                && null === $lastNonEmptyToken->getRelatedToken()
            ) {
                $this->pushToken(Token::TEST_NAME_TYPE, $name, $lastNonEmptyToken);
            } elseif (
                self::STATE_BLOCK === $this->getState()
                && 'macro' === $this->getStateParam('blockName')
                // Directly inside the macro parenthesis, not in a default value, e.g. `{% macro foo(a = {b: 1}) %}`
                && 1 === \count($this->bracketsAndTernary)
                && (
                    $lastNonEmptyToken->isMatching(Token::PUNCTUATION_TYPE, ['(', ','])
                    // Variadic argument, e.g. `{% macro foo(...args) %}`
                    || $lastNonEmptyToken->isMatching(Token::UNARY_OPERATOR_TYPE, '...')
                )
            ) {
                $this->pushToken(Token::MACRO_VAR_NAME_TYPE, $name);
            } elseif (
                $this->lastBracketMatch('{')
                && $lastNonEmptyToken->isMatching(Token::PUNCTUATION_TYPE, ['{', ','])
            ) {
                if (
                    self::STATE_BLOCK === $this->getState()
                    && 'types' === $this->getStateParam('blockName')
                ) {
                    // This is a type declaration instead
                    $this->pushToken(Token::TYPE_NAME_TYPE, $name);

                    return;
                }

                $this->pushToken(Token::HASH_KEY_NAME_TYPE, $name);
            } else {
                $this->pushToken(Token::NAME_TYPE, $name);
            }
        }
    }

    private function lexNumber(string $numberAsString): void
    {
        $this->pushToken(Token::NUMBER_TYPE, $numberAsString);
    }

    /**
     * @throws CannotTokenizeException
     */
    private function lexPunctuation(): void
    {
        $currentCode = $this->code[$this->cursor];

        if ($this->isInTernary()) {
            if (':' === $currentCode) {
                // This is a ternary instead
                $this->lexTernary($currentCode);

                return;
            }
            if (\in_array($currentCode, [',', ')', ']', '}'], true)) {
                // Because {{ (foo ? 'yes') }} is the same as {{ (foo ? 'yes' : '') }}
                array_pop($this->bracketsAndTernary);

                // This is maybe the end of the expression so start again.
                return;
            }
        }

        if ('(' === $currentCode) {
            $callee = $this->lastNonEmptyToken;
            // In infix position, a parenthesis is a function call, otherwise a grouping, e.g. `{% include 'a' with (vars) %}`
            if (null !== $callee && Token::NAME_TYPE === $callee->getType() && $this->isInfixPosition) {
                $callee->setType(Token::FUNCTION_NAME_TYPE);
            }

            $token = $this->pushToken(Token::PUNCTUATION_TYPE, $currentCode);
            if (null !== $callee && $callee->isMatching([
                Token::FUNCTION_NAME_TYPE,
                Token::FILTER_NAME_TYPE,
                Token::TEST_NAME_TYPE,
                Token::MACRO_NAME_TYPE,
            ])) {
                // Temporary relation, replaced by the closing parenthesis
                $token->setRelatedToken($callee);
            }
            $this->bracketsAndTernary[] = $token;
        } elseif (\in_array($currentCode, ['[', '{'], true)) {
            $token = $this->pushToken(Token::PUNCTUATION_TYPE, $currentCode);
            $this->bracketsAndTernary[] = $token;
        } elseif (\in_array($currentCode, [')', ']', '}'], true)) {
            if ([] === $this->bracketsAndTernary) {
                throw CannotTokenizeException::unexpectedCharacter($currentCode, $this->line);
            }

            $bracket = array_pop($this->bracketsAndTernary);
            if (strtr($bracket->getValue(), '([{', ')]}') !== $currentCode) {
                throw CannotTokenizeException::unclosedBracket($bracket->getValue(), $bracket->getLine());
            }

            $this->pushToken(Token::PUNCTUATION_TYPE, $currentCode, $bracket);
        } elseif (':' === $currentCode) {
            if ($this->lastBracketMatch('[')) {
                // This is a slice shortcut '[0:1]' instead
                $this->lexOperator($currentCode);

                return;
            }
            if ($this->lastBracketMatch('(')) {
                // This is a named argument separator instead
                $this->pushToken(Token::NAMED_ARGUMENT_SEPARATOR_TYPE, $currentCode);

                return;
            }

            $this->pushToken(Token::PUNCTUATION_TYPE, $currentCode);
        } else {
            $this->pushToken(Token::PUNCTUATION_TYPE, $currentCode);
        }
    }

    private function lexString(string $string): void
    {
        $this->pushToken(Token::STRING_TYPE, $string);
    }

    /**
     * @return array{non-empty-string, list<string>}
     */
    private function precomputeOperators(Environment $env): array
    {
        if (StubbedEnvironment::satisfiesTwigVersion(3, 21)) {
            $expressionParsers = [];
            $unaryAlphaOperators = [];
            // @phpstan-ignore-next-line method.internal
            foreach ($env->getExpressionParsers() as $expressionParser) {
                $isUnary = $expressionParser instanceof PrefixExpressionParserInterface;

                // Same as Twig's Lexer, some parsers like `literal` do not rely on an operator since Twig 3.24
                if (method_exists($expressionParser, 'getOperatorTokens')) {
                    $operatorTokens = $expressionParser->getOperatorTokens();
                } else {
                    // @codeCoverageIgnoreStart
                    $operatorTokens = [$expressionParser->getName(), ...$expressionParser->getAliases()];
                    // @codeCoverageIgnoreEnd
                }

                foreach ($operatorTokens as $name) {
                    // Avoid conflict with PUNCTUATION_TYPE
                    if (\in_array($name, self::PUNCTUATIONS, true)) {
                        continue;
                    }

                    $expressionParsers[] = $name;

                    if ($isUnary && '' !== $name && ctype_alpha($name[0])) {
                        $unaryAlphaOperators[] = $name;
                    }
                }
            }
        } else {
            // @codeCoverageIgnoreStart
            // @phpstan-ignore-next-line method.notFound, argument.type
            $unaryOperators = array_keys($env->getUnaryOperators());
            // @phpstan-ignore-next-line method.notFound, argument.type
            $binaryOperators = array_keys($env->getBinaryOperators());
            $expressionParsers = [...$unaryOperators, ...$binaryOperators];
            $unaryAlphaOperators = array_values(array_filter($unaryOperators, static fn ($op) => \is_string($op) && '' !== $op && ctype_alpha($op[0])));
            // @codeCoverageIgnoreEnd
        }

        /** @var string[] $operators */
        $operators = ['=', '.', '|', '?', '?:', '?.', '=>', '...', ...$expressionParsers];
        $lengthByOperator = [];
        foreach ($operators as $operator) {
            $lengthByOperator[$operator] = \strlen($operator);
        }
        arsort($lengthByOperator);

        $regex = [];
        foreach ($lengthByOperator as $operator => $length) {
            // An operator that ends with a character must be followed by
            // a whitespace, a parenthesis, an opening map [ or sequence {
            $r = preg_quote($operator, '/');
            if (ctype_alpha($operator[-1])) {
                $r .= '(?=[\s()\[{])';
            }

            // An operator that begins with a character must not have a dot or pipe before
            if (ctype_alpha($operator[0])) {
                $r = '(?<![\.\|])'.$r;
            }

            // An operator with a space can be any amount of whitespaces
            $r = preg_replace('/\s+/', '\s+', $r);

            $regex[] = $r;
        }

        return ['/'.implode('|', $regex).'/A', $unaryAlphaOperators];
    }

    /**
     * @return list<string>
     */
    private function precomputeTestsWithOneMandatoryArgument(Environment $env): array
    {
        $tests = [];
        // @phpstan-ignore-next-line method.internal
        foreach ($env->getTests() as $test) {
            if ($test->hasOneMandatoryArgument()) {
                $tests[] = $test->getName();
            }
        }

        return $tests;
    }

    private function extractIgnoredViolations(string $comment): void
    {
        $comment = trim($comment);
        if (1 === preg_match('/^twig-cs-fixer-disable(|-line|-next-line)(?:$|\s+([\s\w,.:]*))/i', $comment, $match)) {
            $this->setStateParam('ignoredViolations', preg_replace('/\s+/', ',', $match[2] ?? '') ?? '');
            $this->setStateParam('ignoredType', trim($match[1], '-'));
        } else {
            $this->setStateParam('ignoredViolations', null);
        }
    }

    private function processIgnoredViolations(): void
    {
        $ignoredViolations = $this->getStateParam('ignoredViolations');
        if (null === $ignoredViolations) {
            return;
        }

        $line = match ($this->getStateParam('ignoredType')) {
            'line' => $this->line,
            'next-line' => $this->line + 1,
            default => null,
        };

        if ('' === $ignoredViolations) {
            $this->tokens->addIgnoredViolation(IgnoredViolationId::fromString($ignoredViolations, $line));

            return;
        }

        $ignoredViolationsExploded = explode(',', $ignoredViolations);
        foreach ($ignoredViolationsExploded as $ignoredViolation) {
            if ('' === $ignoredViolation) {
                continue;
            }
            $this->tokens->addIgnoredViolation(IgnoredViolationId::fromString($ignoredViolation, $line));
        }
    }
}
