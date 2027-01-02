<?php

declare(strict_types=1);

namespace TwigCsFixer\Environment;

use Twig\Environment;
use Twig\ExpressionParser\PrefixExpressionParserInterface;

/**
 * What the tokenizer and the rules need to know about the Twig syntax,
 * e.g. the operators and the tests of an environment.
 */
final class Grammar
{
    public const PUNCTUATIONS = ['(', ')', '[', ']', '{', '}', ':', ','];

    /**
     * Names parsed as constants instead of variables.
     */
    private const CONSTANT_NAMES = ['true', 'TRUE', 'false', 'FALSE', 'none', 'NONE', 'null', 'NULL'];

    private static ?self $default = null;

    /**
     * @var non-empty-string
     */
    private readonly string $operatorRegex;

    /**
     * Unary operators which are words, e.g. `not`.
     *
     * @var list<string>
     */
    private readonly array $unaryWordOperators;

    /**
     * Tests which can be used without parentheses, e.g. `same as` in `{{ foo is same as -1 }}`.
     *
     * @var list<string>
     */
    private readonly array $testsWithOneMandatoryArgument;

    public function __construct(Environment $env)
    {
        [$this->operatorRegex, $this->unaryWordOperators] = self::computeOperators($env);
        $this->testsWithOneMandatoryArgument = self::computeTestsWithOneMandatoryArgument($env);
    }

    /**
     * The grammar of Twig without custom extensions, e.g. for tokens created by hand.
     */
    public static function default(): self
    {
        return self::$default ??= new self(new StubbedEnvironment());
    }

    /**
     * @return non-empty-string
     */
    public function getOperatorRegex(): string
    {
        return $this->operatorRegex;
    }

    public function isUnaryWordOperator(string $name): bool
    {
        return \in_array($name, $this->unaryWordOperators, true);
    }

    public function isConstantName(string $name): bool
    {
        return \in_array($name, self::CONSTANT_NAMES, true);
    }

    public function hasOneMandatoryArgument(string $testName): bool
    {
        return \in_array($testName, $this->testsWithOneMandatoryArgument, true);
    }

    /**
     * @return array{non-empty-string, list<string>}
     */
    private static function computeOperators(Environment $env): array
    {
        if (StubbedEnvironment::satisfiesTwigVersion(3, 21)) {
            $expressionParsers = [];
            $unaryWordOperators = [];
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
                        $unaryWordOperators[] = $name;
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
            $unaryWordOperators = array_values(array_filter($unaryOperators, static fn ($op) => \is_string($op) && '' !== $op && ctype_alpha($op[0])));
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

            // An operator that begins with a character must not have a dot or pipe before,
            // even separated by a whitespace, e.g. `not` is a name in `{{ foo. not }}`
            if (ctype_alpha($operator[0])) {
                $r = '(?<![\.\|]\s|.[\.\|])'.$r;
            }

            // An operator with a space can be any amount of whitespaces
            $r = preg_replace('/\s+/', '\s+', $r);

            $regex[] = $r;
        }

        return ['/'.implode('|', $regex).'/A', $unaryWordOperators];
    }

    /**
     * @return list<string>
     */
    private static function computeTestsWithOneMandatoryArgument(Environment $env): array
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
}
