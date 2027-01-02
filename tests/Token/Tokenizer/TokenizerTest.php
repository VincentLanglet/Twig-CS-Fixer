<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Token\Tokenizer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Source;
use TwigCsFixer\Environment\StubbedEnvironment;
use TwigCsFixer\Exception\CannotTokenizeException;
use TwigCsFixer\Report\IgnoredViolationId;
use TwigCsFixer\Report\IgnoredViolations;
use TwigCsFixer\Test\TestHelper;
use TwigCsFixer\Tests\Token\Tokenizer\Fixtures\CustomTwigExtension;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokenizer;

final class TokenizerTest extends TestCase
{
    public function testTokenize(): void
    {
        $filePath = __DIR__.'/Fixtures/test1.twig';
        $content = file_get_contents($filePath);
        static::assertNotFalse($content);

        $env = new StubbedEnvironment();
        $tokenizer = new Tokenizer($env);
        $source = new Source($content, $filePath);

        $result = $tokenizer->tokenize($source);
        static::assertEquals(
            [
                new Token(Token::TEXT_TYPE, 1, 1, $filePath, '<div>test</div>'),
                new Token(Token::EOL_TYPE, 1, 16, $filePath, \PHP_EOL),
                new Token(Token::EOF_TYPE, 2, 1, $filePath),
            ],
            $result->toArray()
        );
        static::assertEquals(new IgnoredViolations(), $result->getIgnoredViolations());
        static::assertTrue($result->isReadOnly());
    }

    public function testTokenizeMixedEOL(): void
    {
        $env = new StubbedEnvironment();
        $tokenizer = new Tokenizer($env);
        $source = new Source("{#\r\n\n#}\r\n\n{{\r\n\r}}", 'path');

        $result = $tokenizer->tokenize($source);
        static::assertEquals(
            [
                new Token(Token::COMMENT_START_TYPE, 1, 1, 'path', '{#'),
                new Token(Token::COMMENT_EOL_TYPE, 1, 3, 'path', "\r\n"),
                new Token(Token::COMMENT_EOL_TYPE, 2, 1, 'path', "\n"),
                new Token(Token::COMMENT_END_TYPE, 3, 1, 'path', '#}'),
                new Token(Token::EOL_TYPE, 3, 3, 'path', "\r\n"),
                new Token(Token::EOL_TYPE, 4, 1, 'path', "\n"),
                new Token(Token::VAR_START_TYPE, 5, 1, 'path', '{{'),
                new Token(Token::EOL_TYPE, 5, 3, 'path', "\r\n"),
                new Token(Token::EOL_TYPE, 6, 1, 'path', "\r"),
                new Token(Token::VAR_END_TYPE, 7, 1, 'path', '}}'),
                new Token(Token::EOF_TYPE, 7, 3, 'path'),
            ],
            $result->toArray()
        );
        static::assertEquals(new IgnoredViolations(), $result->getIgnoredViolations());
        static::assertTrue($result->isReadOnly());
    }

    public function testTokenizeFormFeedAndVerticalTab(): void
    {
        $env = new StubbedEnvironment();
        $tokenizer = new Tokenizer($env);
        $source = new Source("a\fb{{ x\v}}\n{#\va#}", 'path');

        $result = $tokenizer->tokenize($source);
        static::assertEquals(
            [
                new Token(Token::TEXT_TYPE, 1, 1, 'path', 'a'),
                new Token(Token::WHITESPACE_TYPE, 1, 2, 'path', "\f"),
                new Token(Token::TEXT_TYPE, 1, 3, 'path', 'b'),
                new Token(Token::VAR_START_TYPE, 1, 4, 'path', '{{'),
                new Token(Token::WHITESPACE_TYPE, 1, 6, 'path', ' '),
                new Token(Token::NAME_TYPE, 1, 7, 'path', 'x'),
                new Token(Token::WHITESPACE_TYPE, 1, 8, 'path', "\v"),
                new Token(Token::VAR_END_TYPE, 1, 9, 'path', '}}'),
                new Token(Token::EOL_TYPE, 1, 11, 'path', "\n"),
                new Token(Token::COMMENT_START_TYPE, 2, 1, 'path', '{#'),
                new Token(Token::COMMENT_WHITESPACE_TYPE, 2, 3, 'path', "\v"),
                new Token(Token::COMMENT_TEXT_TYPE, 2, 4, 'path', 'a'),
                new Token(Token::COMMENT_END_TYPE, 2, 5, 'path', '#}'),
                new Token(Token::EOF_TYPE, 2, 7, 'path'),
            ],
            $result->toArray()
        );
    }

    /**
     * @dataProvider tokenizeTrailingIndentationDataProvider
     */
    #[DataProvider('tokenizeTrailingIndentationDataProvider')]
    public function testTokenizeTrailingIndentation(string $code, string $expectedType): void
    {
        $tokenizer = new Tokenizer(new StubbedEnvironment());

        $errors = [];
        set_error_handler(static function (int $type, string $message) use (&$errors): bool {
            $errors[] = $message;

            return true;
        });

        try {
            $result = $tokenizer->tokenize(new Source($code, 'path'));
        } finally {
            restore_error_handler();
        }

        static::assertSame([], $errors);
        static::assertSame($expectedType, $result->get(1)->getType());
        static::assertSame(substr($code, 1), $result->get(1)->getValue());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function tokenizeTrailingIndentationDataProvider(): iterable
    {
        yield 'spaces at the end of the file' => ['a  ', Token::WHITESPACE_TYPE];
        yield 'tabs at the end of the file' => ["a\t\t", Token::TAB_TYPE];
        yield 'form feed and vertical tab at the end of the file' => ["a\f\v", Token::WHITESPACE_TYPE];
    }

    public function testTokenizeWithCustomOperators(): void
    {
        $filePath = __DIR__.'/Fixtures/custom_operators.twig';
        $content = file_get_contents($filePath);
        static::assertNotFalse($content);

        $env = new StubbedEnvironment([new CustomTwigExtension()]);
        $tokenizer = new Tokenizer($env);
        $source = new Source($content, $filePath);

        $result = $tokenizer->tokenize($source);
        static::assertTrue($result->getGrammar()->isUnaryWordOperator('n0t'));
        static::assertEquals(
            [
                new Token(Token::VAR_START_TYPE, 1, 1, $filePath, '{{'),
                new Token(Token::WHITESPACE_TYPE, 1, 3, $filePath, ' '),
                new Token(Token::UNARY_OPERATOR_TYPE, 1, 4, $filePath, 'n0t'),
                new Token(Token::WHITESPACE_TYPE, 1, 7, $filePath, ' '),
                new Token(Token::NAME_TYPE, 1, 8, $filePath, 'foo'),
                new Token(Token::OPERATOR_TYPE, 1, 11, $filePath, '.'),
                new Token(Token::NAME_TYPE, 1, 12, $filePath, 'n0t'),
                new Token(Token::WHITESPACE_TYPE, 1, 15, $filePath, ' '),
                new Token(Token::OPERATOR_TYPE, 1, 16, $filePath, '+sum'),
                new Token(Token::WHITESPACE_TYPE, 1, 20, $filePath, ' '),
                new Token(Token::UNARY_OPERATOR_TYPE, 1, 21, $filePath, '+'),
                new Token(Token::NAME_TYPE, 1, 22, $filePath, 'sumVariable'),
                new Token(Token::WHITESPACE_TYPE, 1, 33, $filePath, ' '),
                new Token(Token::VAR_END_TYPE, 1, 34, $filePath, '}}'),
                new Token(Token::EOL_TYPE, 1, 36, $filePath, \PHP_EOL),
                new Token(Token::EOF_TYPE, 2, 1, $filePath),
            ],
            $result->toArray()
        );
        static::assertTrue($result->isReadOnly());
    }

    public function testTokenizeIgnoredViolations(): void
    {
        $filePath = __DIR__.'/Fixtures/ignored_violations.twig';
        $content = file_get_contents($filePath);
        static::assertNotFalse($content);

        $env = new StubbedEnvironment([new CustomTwigExtension()]);
        $tokenizer = new Tokenizer($env);
        $source = new Source($content, $filePath);

        $result = $tokenizer->tokenize($source);

        static::assertEquals(
            new IgnoredViolations([
                new IgnoredViolationId('Foo', 'Bar'),
                new IgnoredViolationId('Foo', 'BarInsensitive'),
                new IgnoredViolationId('Foo', 'Bar', 3, endLine: 3),
                new IgnoredViolationId('Foo', 'Bar', 5, endLine: 5),
                new IgnoredViolationId('Bar', 'Foo', 5, endLine: 5),
                new IgnoredViolationId(startLine: 6, endLine: 6),
                new IgnoredViolationId(startLine: 9, endLine: 9),
            ]),
            $result->getIgnoredViolations(),
        );
        static::assertTrue($result->isReadOnly());
    }

    /**
     * @param array<int, string> $expectedTokenTypes
     *
     * @dataProvider tokenizeDataProvider
     */
    #[DataProvider('tokenizeDataProvider')]
    public function testTokenizeTypes(string $filePath, array $expectedTokenTypes): void
    {
        $content = file_get_contents($filePath);
        static::assertNotFalse($content);

        $env = new StubbedEnvironment();
        $tokenizer = new Tokenizer($env);
        $source = new Source($content, $filePath);

        $tokens = $tokenizer->tokenize($source);

        $tokenValues = \array_map(static fn (Token $token): string => $token->getValue(), $tokens->toArray());

        $diff = TestHelper::generateDiff(implode('', $tokenValues), $filePath);
        if ('' !== $diff) {
            static::fail($diff);
        }

        $tokenTypes = \array_map(static fn (Token $token): string => $token->getType(), $tokens->toArray());
        static::assertSame($expectedTokenTypes, $tokenTypes);
        static::assertTrue($tokens->isReadOnly());
    }

    /**
     * @return iterable<array-key, array{string, array<int, string>}>
     */
    public static function tokenizeDataProvider(): iterable
    {
        yield [
            __DIR__.'/Fixtures/test1.twig',
            [
                0 => Token::TEXT_TYPE,
                1 => Token::EOL_TYPE,
                2 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test2.twig',
            [
                0 => Token::VAR_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::VAR_END_TYPE,
                5 => Token::EOL_TYPE,
                6 => Token::COMMENT_START_TYPE,
                7 => Token::COMMENT_WHITESPACE_TYPE,
                8 => Token::COMMENT_TEXT_TYPE,
                9 => Token::COMMENT_WHITESPACE_TYPE,
                10 => Token::COMMENT_END_TYPE,
                11 => Token::EOL_TYPE,
                12 => Token::BLOCK_START_TYPE,
                13 => Token::WHITESPACE_TYPE,
                14 => Token::BLOCK_NAME_TYPE,
                15 => Token::WHITESPACE_TYPE,
                16 => Token::NAME_TYPE,
                17 => Token::WHITESPACE_TYPE,
                18 => Token::BLOCK_END_TYPE,
                19 => Token::BLOCK_START_TYPE,
                20 => Token::WHITESPACE_TYPE,
                21 => Token::BLOCK_NAME_TYPE,
                22 => Token::WHITESPACE_TYPE,
                23 => Token::BLOCK_END_TYPE,
                24 => Token::EOL_TYPE,
                25 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test3.twig',
            [
                0 => Token::VAR_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::NUMBER_TYPE,
                3 => Token::OPERATOR_TYPE,
                4 => Token::NUMBER_TYPE,
                5 => Token::OPERATOR_TYPE,
                6 => Token::NUMBER_TYPE,
                7 => Token::OPERATOR_TYPE,
                8 => Token::NUMBER_TYPE,
                9 => Token::OPERATOR_TYPE,
                10 => Token::NUMBER_TYPE,
                11 => Token::WHITESPACE_TYPE,
                12 => Token::VAR_END_TYPE,
                13 => Token::EOL_TYPE,
                14 => Token::VAR_START_TYPE,
                15 => Token::WHITESPACE_TYPE,
                16 => Token::PUNCTUATION_TYPE,
                17 => Token::NAME_TYPE,
                18 => Token::WHITESPACE_TYPE,
                19 => Token::TERNARY_OPERATOR_TYPE,
                20 => Token::WHITESPACE_TYPE,
                21 => Token::STRING_TYPE,
                22 => Token::WHITESPACE_TYPE,
                23 => Token::TERNARY_OPERATOR_TYPE,
                24 => Token::WHITESPACE_TYPE,
                25 => Token::STRING_TYPE,
                26 => Token::PUNCTUATION_TYPE,
                27 => Token::WHITESPACE_TYPE,
                28 => Token::VAR_END_TYPE,
                29 => Token::EOL_TYPE,
                30 => Token::VAR_START_TYPE,
                31 => Token::WHITESPACE_TYPE,
                32 => Token::PUNCTUATION_TYPE,
                33 => Token::NAME_TYPE,
                34 => Token::WHITESPACE_TYPE,
                35 => Token::OPERATOR_TYPE,
                36 => Token::WHITESPACE_TYPE,
                37 => Token::PUNCTUATION_TYPE,
                38 => Token::WHITESPACE_TYPE,
                39 => Token::HASH_KEY_NAME_TYPE,
                40 => Token::PUNCTUATION_TYPE,
                41 => Token::PUNCTUATION_TYPE,
                42 => Token::NUMBER_TYPE,
                43 => Token::PUNCTUATION_TYPE,
                44 => Token::WHITESPACE_TYPE,
                45 => Token::NUMBER_TYPE,
                46 => Token::PUNCTUATION_TYPE,
                47 => Token::WHITESPACE_TYPE,
                48 => Token::PUNCTUATION_TYPE,
                49 => Token::PUNCTUATION_TYPE,
                50 => Token::WHITESPACE_TYPE,
                51 => Token::VAR_END_TYPE,
                52 => Token::EOL_TYPE,
                53 => Token::BLOCK_START_TYPE,
                54 => Token::WHITESPACE_TYPE,
                55 => Token::BLOCK_NAME_TYPE,
                56 => Token::WHITESPACE_TYPE,
                57 => Token::NAME_TYPE,
                58 => Token::OPERATOR_TYPE,
                59 => Token::PUNCTUATION_TYPE,
                60 => Token::HASH_KEY_NAME_TYPE,
                61 => Token::PUNCTUATION_TYPE,
                62 => Token::WHITESPACE_TYPE,
                63 => Token::NAME_TYPE,
                64 => Token::WHITESPACE_TYPE,
                65 => Token::TERNARY_OPERATOR_TYPE,
                66 => Token::WHITESPACE_TYPE,
                67 => Token::NAME_TYPE,
                68 => Token::WHITESPACE_TYPE,
                69 => Token::TERNARY_OPERATOR_TYPE,
                70 => Token::WHITESPACE_TYPE,
                71 => Token::NUMBER_TYPE,
                72 => Token::PUNCTUATION_TYPE,
                73 => Token::WHITESPACE_TYPE,
                74 => Token::HASH_KEY_NAME_TYPE,
                75 => Token::PUNCTUATION_TYPE,
                76 => Token::WHITESPACE_TYPE,
                77 => Token::UNARY_OPERATOR_TYPE,
                78 => Token::NUMBER_TYPE,
                79 => Token::PUNCTUATION_TYPE,
                80 => Token::WHITESPACE_TYPE,
                81 => Token::HASH_KEY_NAME_TYPE,
                82 => Token::PUNCTUATION_TYPE,
                83 => Token::WHITESPACE_TYPE,
                84 => Token::BLOCK_END_TYPE,
                85 => Token::EOL_TYPE,
                86 => Token::VAR_START_TYPE,
                87 => Token::WHITESPACE_TYPE,
                88 => Token::NAME_TYPE,
                89 => Token::WHITESPACE_TYPE,
                90 => Token::TERNARY_OPERATOR_TYPE,
                91 => Token::WHITESPACE_TYPE,
                92 => Token::STRING_TYPE,
                93 => Token::WHITESPACE_TYPE,
                94 => Token::VAR_END_TYPE,
                95 => Token::EOL_TYPE,
                96 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test4.twig',
            [
                0 => Token::VAR_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::NAME_TYPE,
                3 => Token::OPERATOR_TYPE,
                4 => Token::FILTER_NAME_TYPE,
                5 => Token::PUNCTUATION_TYPE,
                6 => Token::NAME_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::OPERATOR_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::DQ_STRING_START_TYPE,
                11 => Token::INTERPOLATION_START_TYPE,
                12 => Token::NAME_TYPE,
                13 => Token::OPERATOR_TYPE,
                14 => Token::NAME_TYPE,
                15 => Token::INTERPOLATION_END_TYPE,
                16 => Token::STRING_TYPE,
                17 => Token::INTERPOLATION_START_TYPE,
                18 => Token::NAME_TYPE,
                19 => Token::OPERATOR_TYPE,
                20 => Token::NAME_TYPE,
                21 => Token::INTERPOLATION_END_TYPE,
                22 => Token::DQ_STRING_END_TYPE,
                23 => Token::PUNCTUATION_TYPE,
                24 => Token::OPERATOR_TYPE,
                25 => Token::FILTER_NAME_TYPE,
                26 => Token::PUNCTUATION_TYPE,
                27 => Token::STRING_TYPE,
                28 => Token::PUNCTUATION_TYPE,
                29 => Token::WHITESPACE_TYPE,
                30 => Token::VAR_END_TYPE,
                31 => Token::EOL_TYPE,
                32 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test5.twig',
            [
                0 => Token::BLOCK_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::BLOCK_NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::NAME_TYPE,
                5 => Token::WHITESPACE_TYPE,
                6 => Token::OPERATOR_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::TEST_NAME_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::TEST_NAME_TYPE,
                11 => Token::PUNCTUATION_TYPE,
                12 => Token::NAME_TYPE,
                13 => Token::PUNCTUATION_TYPE,
                14 => Token::WHITESPACE_TYPE,
                15 => Token::BLOCK_END_TYPE,
                16 => Token::BLOCK_START_TYPE,
                17 => Token::WHITESPACE_TYPE,
                18 => Token::BLOCK_NAME_TYPE,
                19 => Token::WHITESPACE_TYPE,
                20 => Token::BLOCK_END_TYPE,
                21 => Token::EOL_TYPE,
                22 => Token::BLOCK_START_TYPE,
                23 => Token::WHITESPACE_TYPE,
                24 => Token::BLOCK_NAME_TYPE,
                25 => Token::WHITESPACE_TYPE,
                26 => Token::NAME_TYPE,
                27 => Token::WHITESPACE_TYPE,
                28 => Token::OPERATOR_TYPE,
                29 => Token::WHITESPACE_TYPE,
                30 => Token::TEST_NAME_TYPE,
                31 => Token::WHITESPACE_TYPE,
                32 => Token::TEST_NAME_TYPE,
                33 => Token::PUNCTUATION_TYPE,
                34 => Token::NAME_TYPE,
                35 => Token::PUNCTUATION_TYPE,
                36 => Token::WHITESPACE_TYPE,
                37 => Token::BLOCK_END_TYPE,
                38 => Token::BLOCK_START_TYPE,
                39 => Token::WHITESPACE_TYPE,
                40 => Token::BLOCK_NAME_TYPE,
                41 => Token::WHITESPACE_TYPE,
                42 => Token::BLOCK_END_TYPE,
                43 => Token::EOL_TYPE,
                44 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test6.twig',
            [
                0 => Token::BLOCK_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::BLOCK_NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::NAME_TYPE,
                5 => Token::WHITESPACE_TYPE,
                6 => Token::BLOCK_END_TYPE,
                7 => Token::TEXT_TYPE,
                8 => Token::BLOCK_START_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::BLOCK_NAME_TYPE,
                11 => Token::WHITESPACE_TYPE,
                12 => Token::BLOCK_END_TYPE,
                13 => Token::EOL_TYPE,
                14 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test7.twig',
            [
                0 => Token::COMMENT_START_TYPE,
                1 => Token::COMMENT_EOL_TYPE,
                2 => Token::COMMENT_WHITESPACE_TYPE,
                3 => Token::COMMENT_TEXT_TYPE,
                4 => Token::COMMENT_WHITESPACE_TYPE,
                5 => Token::COMMENT_TEXT_TYPE,
                6 => Token::COMMENT_WHITESPACE_TYPE,
                7 => Token::COMMENT_TEXT_TYPE,
                8 => Token::COMMENT_WHITESPACE_TYPE,
                9 => Token::COMMENT_TEXT_TYPE,
                10 => Token::COMMENT_WHITESPACE_TYPE,
                11 => Token::COMMENT_TEXT_TYPE,
                12 => Token::COMMENT_WHITESPACE_TYPE,
                13 => Token::COMMENT_EOL_TYPE,
                14 => Token::COMMENT_END_TYPE,
                15 => Token::EOL_TYPE,
                16 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test8.twig',
            [
                0 => Token::TAB_TYPE,
                1 => Token::COMMENT_START_TYPE,
                2 => Token::COMMENT_TAB_TYPE,
                3 => Token::COMMENT_TEXT_TYPE,
                4 => Token::COMMENT_EOL_TYPE,
                5 => Token::COMMENT_TAB_TYPE,
                6 => Token::COMMENT_END_TYPE,
                7 => Token::EOL_TYPE,
                8 => Token::EOL_TYPE,
                9 => Token::VAR_START_TYPE,
                10 => Token::WHITESPACE_TYPE,
                11 => Token::NUMBER_TYPE,
                12 => Token::TAB_TYPE,
                13 => Token::OPERATOR_TYPE,
                14 => Token::TAB_TYPE,
                15 => Token::NUMBER_TYPE,
                16 => Token::WHITESPACE_TYPE,
                17 => Token::VAR_END_TYPE,
                18 => Token::EOL_TYPE,
                19 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test9.twig',
            [
                0 => Token::COMMENT_START_TYPE,
                1 => Token::COMMENT_WHITESPACE_TYPE,
                2 => Token::COMMENT_END_TYPE,
                3 => Token::EOL_TYPE,
                4 => Token::COMMENT_START_TYPE,
                5 => Token::COMMENT_WHITESPACE_TYPE,
                6 => Token::COMMENT_TEXT_TYPE,
                7 => Token::COMMENT_WHITESPACE_TYPE,
                8 => Token::COMMENT_TEXT_TYPE,
                9 => Token::COMMENT_WHITESPACE_TYPE,
                10 => Token::COMMENT_TEXT_TYPE,
                11 => Token::COMMENT_WHITESPACE_TYPE,
                12 => Token::COMMENT_END_TYPE,
                13 => Token::EOL_TYPE,
                14 => Token::COMMENT_START_TYPE,
                15 => Token::COMMENT_WHITESPACE_TYPE,
                16 => Token::COMMENT_END_TYPE,
                17 => Token::EOL_TYPE,
                18 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test10.twig',
            [
                0 => Token::VAR_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::OPERATOR_TYPE,
                5 => Token::WHITESPACE_TYPE,
                6 => Token::TEST_NAME_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::TERNARY_OPERATOR_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::NAME_TYPE,
                11 => Token::OPERATOR_TYPE,
                12 => Token::FILTER_NAME_TYPE,
                13 => Token::WHITESPACE_TYPE,
                14 => Token::VAR_END_TYPE,
                15 => Token::EOL_TYPE,
                16 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test11.twig',
            [
                0 => Token::VAR_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::NAME_TYPE,
                5 => Token::WHITESPACE_TYPE,
                6 => Token::VAR_END_TYPE,
                7 => Token::EOL_TYPE,
                8 => Token::VAR_START_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::NAME_TYPE,
                11 => Token::OPERATOR_TYPE,
                12 => Token::FILTER_NAME_TYPE,
                13 => Token::WHITESPACE_TYPE,
                14 => Token::VAR_END_TYPE,
                15 => Token::EOL_TYPE,
                16 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test12.twig',
            [
                0 => Token::BLOCK_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::BLOCK_NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::BLOCK_END_TYPE,
                5 => Token::EOL_TYPE,
                6 => Token::WHITESPACE_TYPE,
                7 => Token::VERBATIM_TEXT_TYPE,
                8 => Token::EOL_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::VERBATIM_TEXT_TYPE,
                11 => Token::WHITESPACE_TYPE,
                12 => Token::VERBATIM_TEXT_TYPE,
                13 => Token::WHITESPACE_TYPE,
                14 => Token::VERBATIM_TEXT_TYPE,
                15 => Token::WHITESPACE_TYPE,
                16 => Token::VERBATIM_TEXT_TYPE,
                17 => Token::WHITESPACE_TYPE,
                18 => Token::VERBATIM_TEXT_TYPE,
                19 => Token::WHITESPACE_TYPE,
                20 => Token::VERBATIM_TEXT_TYPE,
                21 => Token::EOL_TYPE,
                22 => Token::WHITESPACE_TYPE,
                23 => Token::VERBATIM_TEXT_TYPE,
                24 => Token::WHITESPACE_TYPE,
                25 => Token::VERBATIM_TEXT_TYPE,
                26 => Token::WHITESPACE_TYPE,
                27 => Token::VERBATIM_TEXT_TYPE,
                28 => Token::EOL_TYPE,
                29 => Token::WHITESPACE_TYPE,
                30 => Token::VERBATIM_TEXT_TYPE,
                31 => Token::WHITESPACE_TYPE,
                32 => Token::VERBATIM_TEXT_TYPE,
                33 => Token::WHITESPACE_TYPE,
                34 => Token::VERBATIM_TEXT_TYPE,
                35 => Token::EOL_TYPE,
                36 => Token::WHITESPACE_TYPE,
                37 => Token::VERBATIM_TEXT_TYPE,
                38 => Token::EOL_TYPE,
                39 => Token::BLOCK_START_TYPE,
                40 => Token::WHITESPACE_TYPE,
                41 => Token::BLOCK_NAME_TYPE,
                42 => Token::WHITESPACE_TYPE,
                43 => Token::BLOCK_END_TYPE,
                44 => Token::EOL_TYPE,
                45 => Token::BLOCK_START_TYPE,
                46 => Token::WHITESPACE_TYPE,
                47 => Token::BLOCK_NAME_TYPE,
                48 => Token::WHITESPACE_TYPE,
                49 => Token::NAME_TYPE,
                50 => Token::WHITESPACE_TYPE,
                51 => Token::OPERATOR_TYPE,
                52 => Token::WHITESPACE_TYPE,
                53 => Token::NAME_TYPE,
                54 => Token::WHITESPACE_TYPE,
                55 => Token::BLOCK_END_TYPE,
                56 => Token::EOL_TYPE,
                57 => Token::TEXT_TYPE,
                58 => Token::EOL_TYPE,
                59 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test13.twig',
            [
                0 => Token::VAR_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::PUNCTUATION_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::HASH_KEY_NAME_TYPE,
                5 => Token::PUNCTUATION_TYPE,
                6 => Token::WHITESPACE_TYPE,
                7 => Token::STRING_TYPE,
                8 => Token::PUNCTUATION_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::UNARY_OPERATOR_TYPE,
                11 => Token::PUNCTUATION_TYPE,
                12 => Token::WHITESPACE_TYPE,
                13 => Token::HASH_KEY_NAME_TYPE,
                14 => Token::PUNCTUATION_TYPE,
                15 => Token::WHITESPACE_TYPE,
                16 => Token::STRING_TYPE,
                17 => Token::WHITESPACE_TYPE,
                18 => Token::PUNCTUATION_TYPE,
                19 => Token::WHITESPACE_TYPE,
                20 => Token::PUNCTUATION_TYPE,
                21 => Token::WHITESPACE_TYPE,
                22 => Token::VAR_END_TYPE,
                23 => Token::EOL_TYPE,
                24 => Token::VAR_START_TYPE,
                25 => Token::WHITESPACE_TYPE,
                26 => Token::PUNCTUATION_TYPE,
                27 => Token::NUMBER_TYPE,
                28 => Token::PUNCTUATION_TYPE,
                29 => Token::WHITESPACE_TYPE,
                30 => Token::NUMBER_TYPE,
                31 => Token::PUNCTUATION_TYPE,
                32 => Token::WHITESPACE_TYPE,
                33 => Token::UNARY_OPERATOR_TYPE,
                34 => Token::PUNCTUATION_TYPE,
                35 => Token::NUMBER_TYPE,
                36 => Token::PUNCTUATION_TYPE,
                37 => Token::WHITESPACE_TYPE,
                38 => Token::NUMBER_TYPE,
                39 => Token::PUNCTUATION_TYPE,
                40 => Token::PUNCTUATION_TYPE,
                41 => Token::WHITESPACE_TYPE,
                42 => Token::VAR_END_TYPE,
                43 => Token::EOL_TYPE,
                44 => Token::VAR_START_TYPE,
                45 => Token::WHITESPACE_TYPE,
                46 => Token::PUNCTUATION_TYPE,
                47 => Token::UNARY_OPERATOR_TYPE,
                48 => Token::NAME_TYPE,
                49 => Token::PUNCTUATION_TYPE,
                50 => Token::WHITESPACE_TYPE,
                51 => Token::VAR_END_TYPE,
                52 => Token::EOL_TYPE,
                53 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test14.twig',
            [
                0 => Token::VAR_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::OPERATOR_TYPE,
                5 => Token::WHITESPACE_TYPE,
                6 => Token::TEST_NAME_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::TEST_NAME_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::NAME_TYPE,
                11 => Token::WHITESPACE_TYPE,
                12 => Token::VAR_END_TYPE,
                13 => Token::EOL_TYPE,
                14 => Token::VAR_START_TYPE,
                15 => Token::WHITESPACE_TYPE,
                16 => Token::NAME_TYPE,
                17 => Token::WHITESPACE_TYPE,
                18 => Token::OPERATOR_TYPE,
                19 => Token::WHITESPACE_TYPE,
                20 => Token::TEST_NAME_TYPE,
                21 => Token::WHITESPACE_TYPE,
                22 => Token::TEST_NAME_TYPE,
                23 => Token::WHITESPACE_TYPE,
                24 => Token::NAME_TYPE,
                25 => Token::WHITESPACE_TYPE,
                26 => Token::VAR_END_TYPE,
                27 => Token::EOL_TYPE,
                28 => Token::VAR_START_TYPE,
                29 => Token::WHITESPACE_TYPE,
                30 => Token::FUNCTION_NAME_TYPE,
                31 => Token::PUNCTUATION_TYPE,
                32 => Token::PUNCTUATION_TYPE,
                33 => Token::WHITESPACE_TYPE,
                34 => Token::VAR_END_TYPE,
                35 => Token::EOL_TYPE,
                36 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test15.twig',
            [
                0 => Token::BLOCK_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::BLOCK_NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::NAME_TYPE,
                5 => Token::OPERATOR_TYPE,
                6 => Token::NUMBER_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::BLOCK_END_TYPE,
                9 => Token::EOL_TYPE,
                10 => Token::VAR_START_TYPE,
                11 => Token::WHITESPACE_TYPE,
                12 => Token::FUNCTION_NAME_TYPE,
                13 => Token::PUNCTUATION_TYPE,
                14 => Token::NAME_TYPE,
                15 => Token::NAMED_ARGUMENT_SEPARATOR_TYPE,
                16 => Token::NUMBER_TYPE,
                17 => Token::PUNCTUATION_TYPE,
                18 => Token::WHITESPACE_TYPE,
                19 => Token::VAR_END_TYPE,
                20 => Token::EOL_TYPE,
                21 => Token::VAR_START_TYPE,
                22 => Token::WHITESPACE_TYPE,
                23 => Token::FUNCTION_NAME_TYPE,
                24 => Token::PUNCTUATION_TYPE,
                25 => Token::NAME_TYPE,
                26 => Token::NAMED_ARGUMENT_SEPARATOR_TYPE,
                27 => Token::NUMBER_TYPE,
                28 => Token::PUNCTUATION_TYPE,
                29 => Token::WHITESPACE_TYPE,
                30 => Token::VAR_END_TYPE,
                31 => Token::EOL_TYPE,
                32 => Token::VAR_START_TYPE,
                33 => Token::WHITESPACE_TYPE,
                34 => Token::FUNCTION_NAME_TYPE,
                35 => Token::PUNCTUATION_TYPE,
                36 => Token::PUNCTUATION_TYPE,
                37 => Token::HASH_KEY_NAME_TYPE,
                38 => Token::PUNCTUATION_TYPE,
                39 => Token::NUMBER_TYPE,
                40 => Token::PUNCTUATION_TYPE,
                41 => Token::PUNCTUATION_TYPE,
                42 => Token::WHITESPACE_TYPE,
                43 => Token::VAR_END_TYPE,
                44 => Token::EOL_TYPE,
                45 => Token::VAR_START_TYPE,
                46 => Token::WHITESPACE_TYPE,
                47 => Token::PUNCTUATION_TYPE,
                48 => Token::NAME_TYPE,
                49 => Token::OPERATOR_TYPE,
                50 => Token::NUMBER_TYPE,
                51 => Token::PUNCTUATION_TYPE,
                52 => Token::WHITESPACE_TYPE,
                53 => Token::VAR_END_TYPE,
                54 => Token::EOL_TYPE,
                55 => Token::BLOCK_START_TYPE,
                56 => Token::WHITESPACE_TYPE,
                57 => Token::BLOCK_NAME_TYPE,
                58 => Token::WHITESPACE_TYPE,
                59 => Token::MACRO_NAME_TYPE,
                60 => Token::PUNCTUATION_TYPE,
                61 => Token::MACRO_VAR_NAME_TYPE,
                62 => Token::OPERATOR_TYPE,
                63 => Token::STRING_TYPE,
                64 => Token::PUNCTUATION_TYPE,
                65 => Token::WHITESPACE_TYPE,
                66 => Token::MACRO_VAR_NAME_TYPE,
                67 => Token::OPERATOR_TYPE,
                68 => Token::PUNCTUATION_TYPE,
                69 => Token::HASH_KEY_NAME_TYPE,
                70 => Token::PUNCTUATION_TYPE,
                71 => Token::WHITESPACE_TYPE,
                72 => Token::NUMBER_TYPE,
                73 => Token::PUNCTUATION_TYPE,
                74 => Token::PUNCTUATION_TYPE,
                75 => Token::WHITESPACE_TYPE,
                76 => Token::MACRO_VAR_NAME_TYPE,
                77 => Token::OPERATOR_TYPE,
                78 => Token::NAME_TYPE,
                79 => Token::PUNCTUATION_TYPE,
                80 => Token::WHITESPACE_TYPE,
                81 => Token::BLOCK_END_TYPE,
                82 => Token::VAR_START_TYPE,
                83 => Token::WHITESPACE_TYPE,
                84 => Token::NAME_TYPE,
                85 => Token::WHITESPACE_TYPE,
                86 => Token::VAR_END_TYPE,
                87 => Token::BLOCK_START_TYPE,
                88 => Token::WHITESPACE_TYPE,
                89 => Token::BLOCK_NAME_TYPE,
                90 => Token::WHITESPACE_TYPE,
                91 => Token::NAME_TYPE,
                92 => Token::WHITESPACE_TYPE,
                93 => Token::BLOCK_END_TYPE,
                94 => Token::EOL_TYPE,
                95 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test16.twig',
            [
                0 => Token::BLOCK_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::BLOCK_NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::PUNCTUATION_TYPE,
                5 => Token::TYPE_NAME_TYPE,
                6 => Token::PUNCTUATION_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::STRING_TYPE,
                9 => Token::PUNCTUATION_TYPE,
                10 => Token::WHITESPACE_TYPE,
                11 => Token::TYPE_NAME_TYPE,
                12 => Token::PUNCTUATION_TYPE,
                13 => Token::WHITESPACE_TYPE,
                14 => Token::STRING_TYPE,
                15 => Token::PUNCTUATION_TYPE,
                16 => Token::WHITESPACE_TYPE,
                17 => Token::BLOCK_END_TYPE,
                18 => Token::EOL_TYPE,
                19 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test17.twig',
            [
                0 => Token::VAR_START_TYPE,
                1 => Token::EOL_TYPE,
                2 => Token::WHITESPACE_TYPE,
                3 => Token::INLINE_COMMENT_START_TYPE,
                4 => Token::INLINE_COMMENT_WHITESPACE_TYPE,
                5 => Token::INLINE_COMMENT_TEXT_TYPE,
                6 => Token::INLINE_COMMENT_TAB_TYPE,
                7 => Token::INLINE_COMMENT_TEXT_TYPE,
                8 => Token::EOL_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::NAME_TYPE,
                11 => Token::WHITESPACE_TYPE,
                12 => Token::OPERATOR_TYPE,
                13 => Token::EOL_TYPE,
                14 => Token::WHITESPACE_TYPE,
                15 => Token::INLINE_COMMENT_START_TYPE,
                16 => Token::INLINE_COMMENT_WHITESPACE_TYPE,
                17 => Token::INLINE_COMMENT_TEXT_TYPE,
                18 => Token::INLINE_COMMENT_WHITESPACE_TYPE,
                19 => Token::INLINE_COMMENT_TEXT_TYPE,
                20 => Token::EOL_TYPE,
                21 => Token::WHITESPACE_TYPE,
                22 => Token::FILTER_NAME_TYPE,
                23 => Token::EOL_TYPE,
                24 => Token::VAR_END_TYPE,
                25 => Token::EOL_TYPE,
                26 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test18.twig',
            [
                0 => Token::COMMENT_START_TYPE,
                1 => Token::COMMENT_TEXT_TYPE,
                2 => Token::COMMENT_WHITESPACE_TYPE,
                3 => Token::COMMENT_TEXT_TYPE,
                4 => Token::COMMENT_WHITESPACE_TYPE,
                5 => Token::COMMENT_TEXT_TYPE,
                6 => Token::COMMENT_END_TYPE,
                7 => Token::EOL_TYPE,
                8 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test19.twig',
            [
                0 => Token::VAR_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::NAME_TYPE,
                3 => Token::OPERATOR_TYPE,
                4 => Token::NAME_TYPE,
                5 => Token::OPERATOR_TYPE,
                6 => Token::NAME_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::VAR_END_TYPE,
                9 => Token::EOL_TYPE,
                10 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test20.twig',
            [
                0 => Token::VAR_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::NAME_TYPE,
                3 => Token::PUNCTUATION_TYPE,
                4 => Token::UNARY_OPERATOR_TYPE,
                5 => Token::UNARY_OPERATOR_TYPE,
                6 => Token::NUMBER_TYPE,
                7 => Token::PUNCTUATION_TYPE,
                8 => Token::WHITESPACE_TYPE,
                9 => Token::VAR_END_TYPE,
                10 => Token::EOL_TYPE,
                11 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test21.twig',
            [
                0 => Token::BLOCK_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::BLOCK_NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::NAME_TYPE,
                5 => Token::WHITESPACE_TYPE,
                6 => Token::OPERATOR_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::NAME_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::BLOCK_END_TYPE,
                11 => Token::BLOCK_START_TYPE,
                12 => Token::WHITESPACE_TYPE,
                13 => Token::BLOCK_NAME_TYPE,
                14 => Token::WHITESPACE_TYPE,
                15 => Token::BLOCK_END_TYPE,
                16 => Token::EOL_TYPE,
                17 => Token::BLOCK_START_TYPE,
                18 => Token::WHITESPACE_TYPE,
                19 => Token::BLOCK_NAME_TYPE,
                20 => Token::WHITESPACE_TYPE,
                21 => Token::NAME_TYPE,
                22 => Token::WHITESPACE_TYPE,
                23 => Token::OPERATOR_TYPE,
                24 => Token::WHITESPACE_TYPE,
                25 => Token::STRING_TYPE,
                26 => Token::WHITESPACE_TYPE,
                27 => Token::BLOCK_END_TYPE,
                28 => Token::BLOCK_START_TYPE,
                29 => Token::WHITESPACE_TYPE,
                30 => Token::BLOCK_NAME_TYPE,
                31 => Token::WHITESPACE_TYPE,
                32 => Token::BLOCK_END_TYPE,
                33 => Token::EOL_TYPE,
                34 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test22.twig',
            [
                0 => Token::DOC_COMMENT_START_TYPE,
                1 => Token::DOC_COMMENT_WHITESPACE_TYPE,
                2 => Token::DOC_COMMENT_TEXT_TYPE,
                3 => Token::DOC_COMMENT_WHITESPACE_TYPE,
                4 => Token::DOC_COMMENT_END_TYPE,
                5 => Token::EOL_TYPE,
                6 => Token::DOC_COMMENT_START_TYPE,
                7 => Token::DOC_COMMENT_WHITESPACE_TYPE,
                8 => Token::DOC_COMMENT_TEXT_TYPE,
                9 => Token::DOC_COMMENT_WHITESPACE_TYPE,
                10 => Token::DOC_COMMENT_END_TYPE,
                11 => Token::EOL_TYPE,
                12 => Token::DOC_COMMENT_START_TYPE,
                13 => Token::DOC_COMMENT_WHITESPACE_TYPE,
                14 => Token::DOC_COMMENT_TEXT_TYPE,
                15 => Token::DOC_COMMENT_WHITESPACE_TYPE,
                16 => Token::DOC_COMMENT_END_TYPE,
                17 => Token::EOL_TYPE,
                18 => Token::EOL_TYPE,
                19 => Token::BLOCK_START_TYPE,
                20 => Token::WHITESPACE_TYPE,
                21 => Token::BLOCK_NAME_TYPE,
                22 => Token::WHITESPACE_TYPE,
                23 => Token::PUNCTUATION_TYPE,
                24 => Token::EOL_TYPE,
                25 => Token::WHITESPACE_TYPE,
                26 => Token::INLINE_DOC_COMMENT_START_TYPE,
                27 => Token::INLINE_DOC_COMMENT_WHITESPACE_TYPE,
                28 => Token::INLINE_DOC_COMMENT_TEXT_TYPE,
                29 => Token::EOL_TYPE,
                30 => Token::WHITESPACE_TYPE,
                31 => Token::TYPE_NAME_TYPE,
                32 => Token::PUNCTUATION_TYPE,
                33 => Token::WHITESPACE_TYPE,
                34 => Token::STRING_TYPE,
                35 => Token::PUNCTUATION_TYPE,
                36 => Token::EOL_TYPE,
                37 => Token::PUNCTUATION_TYPE,
                38 => Token::WHITESPACE_TYPE,
                39 => Token::BLOCK_END_TYPE,
                40 => Token::EOL_TYPE,
                41 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test23.twig',
            [
                0 => Token::DOC_COMMENT_START_TYPE,
                1 => Token::DOC_COMMENT_TAB_TYPE,
                2 => Token::DOC_COMMENT_TEXT_TYPE,
                3 => Token::DOC_COMMENT_EOL_TYPE,
                4 => Token::DOC_COMMENT_END_TYPE,
                5 => Token::EOL_TYPE,
                6 => Token::EOL_TYPE,
                7 => Token::BLOCK_START_TYPE,
                8 => Token::WHITESPACE_TYPE,
                9 => Token::BLOCK_NAME_TYPE,
                10 => Token::WHITESPACE_TYPE,
                11 => Token::PUNCTUATION_TYPE,
                12 => Token::EOL_TYPE,
                13 => Token::TAB_TYPE,
                14 => Token::INLINE_DOC_COMMENT_START_TYPE,
                15 => Token::INLINE_DOC_COMMENT_TAB_TYPE,
                16 => Token::INLINE_DOC_COMMENT_TEXT_TYPE,
                17 => Token::EOL_TYPE,
                18 => Token::TAB_TYPE,
                19 => Token::TYPE_NAME_TYPE,
                20 => Token::PUNCTUATION_TYPE,
                21 => Token::WHITESPACE_TYPE,
                22 => Token::STRING_TYPE,
                23 => Token::PUNCTUATION_TYPE,
                24 => Token::EOL_TYPE,
                25 => Token::PUNCTUATION_TYPE,
                26 => Token::WHITESPACE_TYPE,
                27 => Token::BLOCK_END_TYPE,
                28 => Token::EOL_TYPE,
                29 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test24.twig',
            [
                0 => Token::BLOCK_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::BLOCK_NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::STRING_TYPE,
                5 => Token::WHITESPACE_TYPE,
                6 => Token::NAME_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::PUNCTUATION_TYPE,
                9 => Token::NAME_TYPE,
                10 => Token::PUNCTUATION_TYPE,
                11 => Token::WHITESPACE_TYPE,
                12 => Token::BLOCK_END_TYPE,
                13 => Token::EOL_TYPE,
                14 => Token::VAR_START_TYPE,
                15 => Token::WHITESPACE_TYPE,
                16 => Token::DQ_STRING_START_TYPE,
                17 => Token::INTERPOLATION_START_TYPE,
                18 => Token::UNARY_OPERATOR_TYPE,
                19 => Token::NUMBER_TYPE,
                20 => Token::INTERPOLATION_END_TYPE,
                21 => Token::INTERPOLATION_START_TYPE,
                22 => Token::FUNCTION_NAME_TYPE,
                23 => Token::PUNCTUATION_TYPE,
                24 => Token::NUMBER_TYPE,
                25 => Token::PUNCTUATION_TYPE,
                26 => Token::INTERPOLATION_END_TYPE,
                27 => Token::DQ_STRING_END_TYPE,
                28 => Token::WHITESPACE_TYPE,
                29 => Token::VAR_END_TYPE,
                30 => Token::EOL_TYPE,
                31 => Token::VAR_START_TYPE,
                32 => Token::WHITESPACE_TYPE,
                33 => Token::FUNCTION_NAME_TYPE,
                34 => Token::PUNCTUATION_TYPE,
                35 => Token::NAME_TYPE,
                36 => Token::NAMED_ARGUMENT_SEPARATOR_TYPE,
                37 => Token::WHITESPACE_TYPE,
                38 => Token::UNARY_OPERATOR_TYPE,
                39 => Token::NUMBER_TYPE,
                40 => Token::PUNCTUATION_TYPE,
                41 => Token::WHITESPACE_TYPE,
                42 => Token::NAME_TYPE,
                43 => Token::NAMED_ARGUMENT_SEPARATOR_TYPE,
                44 => Token::WHITESPACE_TYPE,
                45 => Token::FUNCTION_NAME_TYPE,
                46 => Token::PUNCTUATION_TYPE,
                47 => Token::NUMBER_TYPE,
                48 => Token::PUNCTUATION_TYPE,
                49 => Token::PUNCTUATION_TYPE,
                50 => Token::WHITESPACE_TYPE,
                51 => Token::VAR_END_TYPE,
                52 => Token::EOL_TYPE,
                53 => Token::BLOCK_START_TYPE,
                54 => Token::WHITESPACE_TYPE,
                55 => Token::BLOCK_NAME_TYPE,
                56 => Token::WHITESPACE_TYPE,
                57 => Token::STRING_TYPE,
                58 => Token::WHITESPACE_TYPE,
                59 => Token::NAME_TYPE,
                60 => Token::WHITESPACE_TYPE,
                61 => Token::NAME_TYPE,
                62 => Token::WHITESPACE_TYPE,
                63 => Token::NAME_TYPE,
                64 => Token::WHITESPACE_TYPE,
                65 => Token::FUNCTION_NAME_TYPE,
                66 => Token::PUNCTUATION_TYPE,
                67 => Token::UNARY_OPERATOR_TYPE,
                68 => Token::NUMBER_TYPE,
                69 => Token::PUNCTUATION_TYPE,
                70 => Token::WHITESPACE_TYPE,
                71 => Token::BLOCK_END_TYPE,
                72 => Token::EOL_TYPE,
                73 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test25.twig',
            [
                0 => Token::BLOCK_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::BLOCK_NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::NAME_TYPE,
                5 => Token::WHITESPACE_TYPE,
                6 => Token::OPERATOR_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::NUMBER_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::BLOCK_END_TYPE,
                11 => Token::EOL_TYPE,
                12 => Token::VAR_START_TYPE,
                13 => Token::WHITESPACE_TYPE,
                14 => Token::NAME_TYPE,
                15 => Token::WHITESPACE_TYPE,
                16 => Token::OPERATOR_TYPE,
                17 => Token::WHITESPACE_TYPE,
                18 => Token::NAME_TYPE,
                19 => Token::WHITESPACE_TYPE,
                20 => Token::VAR_END_TYPE,
                21 => Token::EOL_TYPE,
                22 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test26.twig',
            [
                0 => Token::BLOCK_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::BLOCK_NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::BLOCK_END_TYPE,
                5 => Token::VERBATIM_TEXT_TYPE,
                6 => Token::BLOCK_START_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::BLOCK_NAME_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::BLOCK_END_TYPE,
                11 => Token::VAR_START_TYPE,
                12 => Token::WHITESPACE_TYPE,
                13 => Token::NAME_TYPE,
                14 => Token::WHITESPACE_TYPE,
                15 => Token::VAR_END_TYPE,
                16 => Token::EOL_TYPE,
                17 => Token::BLOCK_START_TYPE,
                18 => Token::WHITESPACE_TYPE,
                19 => Token::BLOCK_NAME_TYPE,
                20 => Token::WHITESPACE_TYPE,
                21 => Token::BLOCK_END_TYPE,
                22 => Token::VERBATIM_TEXT_TYPE,
                23 => Token::BLOCK_START_TYPE,
                24 => Token::WHITESPACE_TYPE,
                25 => Token::BLOCK_NAME_TYPE,
                26 => Token::WHITESPACE_TYPE,
                27 => Token::BLOCK_END_TYPE,
                28 => Token::EOL_TYPE,
                29 => Token::VAR_START_TYPE,
                30 => Token::WHITESPACE_TYPE,
                31 => Token::NAME_TYPE,
                32 => Token::WHITESPACE_TYPE,
                33 => Token::VAR_END_TYPE,
                34 => Token::EOL_TYPE,
                35 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test27.twig',
            [
                0 => Token::BLOCK_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::BLOCK_NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::NAME_TYPE,
                5 => Token::WHITESPACE_TYPE,
                6 => Token::OPERATOR_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::NUMBER_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::BLOCK_END_TYPE,
                11 => Token::BLOCK_START_TYPE,
                12 => Token::WHITESPACE_TYPE,
                13 => Token::BLOCK_NAME_TYPE,
                14 => Token::WHITESPACE_TYPE,
                15 => Token::NAME_TYPE,
                16 => Token::PUNCTUATION_TYPE,
                17 => Token::WHITESPACE_TYPE,
                18 => Token::NAME_TYPE,
                19 => Token::WHITESPACE_TYPE,
                20 => Token::OPERATOR_TYPE,
                21 => Token::WHITESPACE_TYPE,
                22 => Token::NUMBER_TYPE,
                23 => Token::PUNCTUATION_TYPE,
                24 => Token::WHITESPACE_TYPE,
                25 => Token::NUMBER_TYPE,
                26 => Token::WHITESPACE_TYPE,
                27 => Token::BLOCK_END_TYPE,
                28 => Token::BLOCK_START_TYPE,
                29 => Token::WHITESPACE_TYPE,
                30 => Token::BLOCK_NAME_TYPE,
                31 => Token::WHITESPACE_TYPE,
                32 => Token::NAME_TYPE,
                33 => Token::PUNCTUATION_TYPE,
                34 => Token::WHITESPACE_TYPE,
                35 => Token::NAME_TYPE,
                36 => Token::WHITESPACE_TYPE,
                37 => Token::OPERATOR_TYPE,
                38 => Token::WHITESPACE_TYPE,
                39 => Token::UNARY_OPERATOR_TYPE,
                40 => Token::WHITESPACE_TYPE,
                41 => Token::NAME_TYPE,
                42 => Token::PUNCTUATION_TYPE,
                43 => Token::WHITESPACE_TYPE,
                44 => Token::UNARY_OPERATOR_TYPE,
                45 => Token::WHITESPACE_TYPE,
                46 => Token::NAME_TYPE,
                47 => Token::WHITESPACE_TYPE,
                48 => Token::BLOCK_END_TYPE,
                49 => Token::EOL_TYPE,
                50 => Token::VAR_START_TYPE,
                51 => Token::WHITESPACE_TYPE,
                52 => Token::NAME_TYPE,
                53 => Token::WHITESPACE_TYPE,
                54 => Token::OPERATOR_TYPE,
                55 => Token::WHITESPACE_TYPE,
                56 => Token::TEST_NAME_TYPE,
                57 => Token::WHITESPACE_TYPE,
                58 => Token::TEST_NAME_TYPE,
                59 => Token::WHITESPACE_TYPE,
                60 => Token::UNARY_OPERATOR_TYPE,
                61 => Token::NUMBER_TYPE,
                62 => Token::WHITESPACE_TYPE,
                63 => Token::VAR_END_TYPE,
                64 => Token::VAR_START_TYPE,
                65 => Token::WHITESPACE_TYPE,
                66 => Token::NAME_TYPE,
                67 => Token::WHITESPACE_TYPE,
                68 => Token::OPERATOR_TYPE,
                69 => Token::WHITESPACE_TYPE,
                70 => Token::TEST_NAME_TYPE,
                71 => Token::WHITESPACE_TYPE,
                72 => Token::OPERATOR_TYPE,
                73 => Token::WHITESPACE_TYPE,
                74 => Token::NUMBER_TYPE,
                75 => Token::WHITESPACE_TYPE,
                76 => Token::VAR_END_TYPE,
                77 => Token::EOL_TYPE,
                78 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test28.twig',
            [
                0 => Token::VAR_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::NUMBER_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::OPERATOR_TYPE,
                5 => Token::WHITESPACE_TYPE,
                6 => Token::NUMBER_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::OPERATOR_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::NUMBER_TYPE,
                11 => Token::WHITESPACE_TYPE,
                12 => Token::OPERATOR_TYPE,
                13 => Token::WHITESPACE_TYPE,
                14 => Token::NUMBER_TYPE,
                15 => Token::WHITESPACE_TYPE,
                16 => Token::VAR_END_TYPE,
                17 => Token::EOL_TYPE,
                18 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test29.twig',
            [
                0 => Token::BLOCK_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::BLOCK_NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::MACRO_NAME_TYPE,
                5 => Token::PUNCTUATION_TYPE,
                6 => Token::MACRO_VAR_NAME_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::OPERATOR_TYPE,
                9 => Token::WHITESPACE_TYPE,
                10 => Token::PUNCTUATION_TYPE,
                11 => Token::HASH_KEY_NAME_TYPE,
                12 => Token::PUNCTUATION_TYPE,
                13 => Token::WHITESPACE_TYPE,
                14 => Token::NUMBER_TYPE,
                15 => Token::PUNCTUATION_TYPE,
                16 => Token::WHITESPACE_TYPE,
                17 => Token::HASH_KEY_NAME_TYPE,
                18 => Token::PUNCTUATION_TYPE,
                19 => Token::WHITESPACE_TYPE,
                20 => Token::NUMBER_TYPE,
                21 => Token::PUNCTUATION_TYPE,
                22 => Token::PUNCTUATION_TYPE,
                23 => Token::WHITESPACE_TYPE,
                24 => Token::MACRO_VAR_NAME_TYPE,
                25 => Token::WHITESPACE_TYPE,
                26 => Token::OPERATOR_TYPE,
                27 => Token::WHITESPACE_TYPE,
                28 => Token::PUNCTUATION_TYPE,
                29 => Token::STRING_TYPE,
                30 => Token::PUNCTUATION_TYPE,
                31 => Token::WHITESPACE_TYPE,
                32 => Token::NAME_TYPE,
                33 => Token::PUNCTUATION_TYPE,
                34 => Token::PUNCTUATION_TYPE,
                35 => Token::WHITESPACE_TYPE,
                36 => Token::UNARY_OPERATOR_TYPE,
                37 => Token::MACRO_VAR_NAME_TYPE,
                38 => Token::PUNCTUATION_TYPE,
                39 => Token::WHITESPACE_TYPE,
                40 => Token::BLOCK_END_TYPE,
                41 => Token::BLOCK_START_TYPE,
                42 => Token::WHITESPACE_TYPE,
                43 => Token::BLOCK_NAME_TYPE,
                44 => Token::WHITESPACE_TYPE,
                45 => Token::BLOCK_END_TYPE,
                46 => Token::EOL_TYPE,
                47 => Token::EOF_TYPE,
            ],
        ];

        yield [
            __DIR__.'/Fixtures/test30.twig',
            [
                0 => Token::BLOCK_START_TYPE,
                1 => Token::WHITESPACE_TYPE,
                2 => Token::BLOCK_NAME_TYPE,
                3 => Token::WHITESPACE_TYPE,
                4 => Token::FILTER_NAME_TYPE,
                5 => Token::OPERATOR_TYPE,
                6 => Token::FILTER_NAME_TYPE,
                7 => Token::WHITESPACE_TYPE,
                8 => Token::BLOCK_END_TYPE,
                9 => Token::BLOCK_START_TYPE,
                10 => Token::WHITESPACE_TYPE,
                11 => Token::BLOCK_NAME_TYPE,
                12 => Token::WHITESPACE_TYPE,
                13 => Token::BLOCK_END_TYPE,
                14 => Token::EOL_TYPE,
                15 => Token::BLOCK_START_TYPE,
                16 => Token::WHITESPACE_TYPE,
                17 => Token::BLOCK_NAME_TYPE,
                18 => Token::WHITESPACE_TYPE,
                19 => Token::NAME_TYPE,
                20 => Token::WHITESPACE_TYPE,
                21 => Token::FUNCTION_NAME_TYPE,
                22 => Token::WHITESPACE_TYPE,
                23 => Token::BLOCK_END_TYPE,
                24 => Token::BLOCK_START_TYPE,
                25 => Token::WHITESPACE_TYPE,
                26 => Token::BLOCK_NAME_TYPE,
                27 => Token::WHITESPACE_TYPE,
                28 => Token::NAME_TYPE,
                29 => Token::WHITESPACE_TYPE,
                30 => Token::FILTER_NAME_TYPE,
                31 => Token::WHITESPACE_TYPE,
                32 => Token::BLOCK_END_TYPE,
                33 => Token::BLOCK_START_TYPE,
                34 => Token::WHITESPACE_TYPE,
                35 => Token::BLOCK_NAME_TYPE,
                36 => Token::WHITESPACE_TYPE,
                37 => Token::NAME_TYPE,
                38 => Token::WHITESPACE_TYPE,
                39 => Token::TEST_NAME_TYPE,
                40 => Token::WHITESPACE_TYPE,
                41 => Token::TEST_NAME_TYPE,
                42 => Token::WHITESPACE_TYPE,
                43 => Token::BLOCK_END_TYPE,
                44 => Token::BLOCK_START_TYPE,
                45 => Token::WHITESPACE_TYPE,
                46 => Token::BLOCK_NAME_TYPE,
                47 => Token::WHITESPACE_TYPE,
                48 => Token::BLOCK_END_TYPE,
                49 => Token::BLOCK_START_TYPE,
                50 => Token::WHITESPACE_TYPE,
                51 => Token::BLOCK_NAME_TYPE,
                52 => Token::WHITESPACE_TYPE,
                53 => Token::BLOCK_END_TYPE,
                54 => Token::BLOCK_START_TYPE,
                55 => Token::WHITESPACE_TYPE,
                56 => Token::BLOCK_NAME_TYPE,
                57 => Token::WHITESPACE_TYPE,
                58 => Token::BLOCK_END_TYPE,
                59 => Token::EOL_TYPE,
                60 => Token::BLOCK_START_TYPE,
                61 => Token::WHITESPACE_TYPE,
                62 => Token::BLOCK_NAME_TYPE,
                63 => Token::WHITESPACE_TYPE,
                64 => Token::TYPE_NAME_TYPE,
                65 => Token::PUNCTUATION_TYPE,
                66 => Token::WHITESPACE_TYPE,
                67 => Token::STRING_TYPE,
                68 => Token::PUNCTUATION_TYPE,
                69 => Token::WHITESPACE_TYPE,
                70 => Token::TYPE_NAME_TYPE,
                71 => Token::PUNCTUATION_TYPE,
                72 => Token::WHITESPACE_TYPE,
                73 => Token::STRING_TYPE,
                74 => Token::WHITESPACE_TYPE,
                75 => Token::BLOCK_END_TYPE,
                76 => Token::EOL_TYPE,
                77 => Token::VAR_START_TYPE,
                78 => Token::WHITESPACE_TYPE,
                79 => Token::NAME_TYPE,
                80 => Token::OPERATOR_TYPE,
                81 => Token::WHITESPACE_TYPE,
                82 => Token::NAME_TYPE,
                83 => Token::WHITESPACE_TYPE,
                84 => Token::VAR_END_TYPE,
                85 => Token::EOL_TYPE,
                86 => Token::EOF_TYPE,
            ],
        ];
    }

    public function testTokenizeEndTags(): void
    {
        $tokenizer = new Tokenizer(new StubbedEnvironment());
        $tokens = $tokenizer->tokenize(new Source(
            '{% block a %}{% block b \'b\' %}{% set c = 1 %}{% set d %}{% endset %}{% block e %}{% endblock %}{% endblock %}{% endmacro %}{% block %}',
            'path',
        ));

        $relatedTokens = [];
        foreach ($tokens->toArray() as $index => $token) {
            if ($token->isMatching(Token::BLOCK_NAME_TYPE)) {
                $relatedToken = $token->getRelatedToken();
                $relatedTokens[$index] = null !== $relatedToken ? $tokens->getIndex($relatedToken) : null;
            }
        }

        static::assertSame(
            [
                2 => 53, // block a
                9 => null, // block b 'b'
                18 => null, // set c = 1
                29 => 36, // set d
                36 => 29, // endset
                41 => 48, // block e
                48 => 41, // endblock
                53 => 2, // endblock
                58 => null, // endmacro
                63 => null, // block without name
            ],
            $relatedTokens,
        );
    }

    public function testTokenizeAfterUnclosedVerbatim(): void
    {
        $tokenizer = new Tokenizer(new StubbedEnvironment());

        try {
            $tokenizer->tokenize(new Source('{% verbatim %}', 'path'));
            static::fail('An unclosed verbatim should not be tokenized.');
        } catch (CannotTokenizeException) {
        }

        $result = $tokenizer->tokenize(new Source('{{ a }}', 'path'));
        static::assertSame(Token::VAR_START_TYPE, $result->get(0)->getType());
    }

    /**
     * @dataProvider tokenizeInvalidDataProvider
     */
    #[DataProvider('tokenizeInvalidDataProvider')]
    public function testTokenizeInvalid(string $filePath, string $expectedMessage): void
    {
        $content = file_get_contents($filePath);
        static::assertNotFalse($content);

        $env = new StubbedEnvironment();
        $tokenizer = new Tokenizer($env);
        $source = new Source($content, $filePath);

        $this->expectException(CannotTokenizeException::class);
        $this->expectExceptionMessage($expectedMessage);
        $tokenizer->tokenize($source);
    }

    /**
     * @return iterable<array-key, array{string, string}>
     */
    public static function tokenizeInvalidDataProvider(): iterable
    {
        yield [__DIR__.'/Fixtures/invalid1.twig', 'The template is invalid.'];
        yield [__DIR__.'/Fixtures/invalid2.twig', 'Unexpected character "&" at line 4.'];
        yield [__DIR__.'/Fixtures/invalid3.twig', 'Unclosed "(" at line 1.'];
        yield [__DIR__.'/Fixtures/invalid4.twig', 'Unexpected character ")" at line 1.'];
        yield [__DIR__.'/Fixtures/invalid5.twig', 'Unclosed comment at line 1.'];
        yield [__DIR__.'/Fixtures/invalid6.twig', 'Unclosed verbatim at line 1.'];
    }
}
