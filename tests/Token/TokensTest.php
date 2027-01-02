<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Token;

use PHPUnit\Framework\TestCase;
use TwigCsFixer\Environment\Grammar;
use TwigCsFixer\Environment\StubbedEnvironment;
use TwigCsFixer\Report\IgnoredViolationId;
use TwigCsFixer\Report\ViolationId;
use TwigCsFixer\Token\Token;
use TwigCsFixer\Token\Tokens;

final class TokensTest extends TestCase
{
    public function testGrammar(): void
    {
        static::assertSame(Grammar::default(), (new Tokens())->getGrammar());

        $grammar = new Grammar(new StubbedEnvironment());
        static::assertSame($grammar, (new Tokens(grammar: $grammar))->getGrammar());
    }

    public function testTokens(): void
    {
        $token1 = new Token(Token::TEXT_TYPE, 1, 1, 'file.twig');
        $token2 = new Token(Token::TEXT_TYPE, 1, 1, 'file.twig');

        $tokens = new Tokens([$token1, $token2]);
        static::assertTrue($tokens->has(0));
        static::assertTrue($tokens->has(1));
        static::assertFalse($tokens->has(2));
        static::assertSame($token1, $tokens->get(0));
        static::assertSame($token2, $tokens->get(1));
        static::assertSame(0, $tokens->getIndex($token1));
        static::assertSame(1, $tokens->getIndex($token2));

        static::assertFalse($tokens->isReadOnly());
        $tokens->setReadOnly();
        static::assertTrue($tokens->isReadOnly());
    }

    public function testFindAll(): void
    {
        $tokens = new Tokens([
            new Token(Token::TEXT_TYPE, 1, 1, 'file.twig'),
            new Token(Token::EOL_TYPE, 1, 1, 'file.twig'),
            new Token(Token::TEXT_TYPE, 1, 1, 'file.twig'),
            new Token(Token::WHITESPACE_TYPE, 1, 1, 'file.twig'),
            new Token(Token::EOL_TYPE, 1, 1, 'file.twig'),
        ]);

        static::assertSame([0, 2], $tokens->findAll(Token::TEXT_TYPE));
        static::assertSame([], $tokens->findAll(Token::STRING_TYPE));
        static::assertSame([0, 2], $tokens->findAll([Token::TEXT_TYPE, Token::STRING_TYPE]));
        static::assertSame([0, 1, 2, 4], $tokens->findAll([Token::TEXT_TYPE, Token::EOL_TYPE, Token::STRING_TYPE]));
    }

    public function testAddToken(): void
    {
        $tokens = new Tokens();
        $tokens->add(new Token(Token::TEXT_TYPE, 1, 1, 'file.twig'));
        $tokens->setReadOnly();

        $this->expectException(\LogicException::class);

        $tokens->add(new Token(Token::TEXT_TYPE, 1, 1, 'file.twig'));
    }

    public function testAddIgnoredViolation(): void
    {
        $tokens = new Tokens();
        $tokens->addIgnoredViolation(new IgnoredViolationId());
        $tokens->setReadOnly();

        $this->expectException(\LogicException::class);

        $tokens->addIgnoredViolation(new IgnoredViolationId());
    }

    public function testGetIgnoredViolations(): void
    {
        $tokens = new Tokens([
            new Token(Token::TEXT_TYPE, 1, 1, 'file.twig'),
            new Token(Token::EOF_TYPE, 3, 1, 'file.twig'),
        ]);
        static::assertFalse($tokens->getIgnoredViolations()->match(ViolationId::fromString('Rule:2')));

        $tokens->addIgnoredViolation(new IgnoredViolationId(startLine: 2));
        static::assertTrue($tokens->getIgnoredViolations()->match(ViolationId::fromString('Rule:2')));

        $tokens->setReadOnly();
        $ignoredViolations = $tokens->getIgnoredViolations();
        static::assertSame($ignoredViolations, $tokens->getIgnoredViolations());
        static::assertTrue($ignoredViolations->match(ViolationId::fromString('Rule:3')));
        // The last line is used for the ignored violations without an end line.
        static::assertFalse($ignoredViolations->match(ViolationId::fromString('Rule:4')));
    }

    public function testInvalidGet(): void
    {
        $this->expectException(\OutOfRangeException::class);

        (new Tokens())->get(0);
    }

    public function testInvalidGetIndex(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Tokens())->getIndex(new Token(Token::TEXT_TYPE, 1, 1, 'file.twig'));
    }
}
