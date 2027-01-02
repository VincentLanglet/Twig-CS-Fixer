<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Environment;

use PHPUnit\Framework\TestCase;
use TwigCsFixer\Environment\Grammar;
use TwigCsFixer\Environment\StubbedEnvironment;
use TwigCsFixer\Tests\Token\Tokenizer\Fixtures\CustomTwigExtension;

final class GrammarTest extends TestCase
{
    public function testDefault(): void
    {
        static::assertSame(Grammar::default(), Grammar::default());
    }

    public function testUnaryWordOperator(): void
    {
        $grammar = new Grammar(new StubbedEnvironment());
        static::assertTrue($grammar->isUnaryWordOperator('not'));
        static::assertFalse($grammar->isUnaryWordOperator('and'));
        static::assertFalse($grammar->isUnaryWordOperator('-'));
        static::assertFalse($grammar->isUnaryWordOperator('n0t'));

        $customGrammar = new Grammar(new StubbedEnvironment([new CustomTwigExtension()]));
        static::assertTrue($customGrammar->isUnaryWordOperator('n0t'));
    }

    public function testConstantName(): void
    {
        $grammar = new Grammar(new StubbedEnvironment());
        static::assertTrue($grammar->isConstantName('true'));
        static::assertTrue($grammar->isConstantName('NULL'));
        static::assertTrue($grammar->isConstantName('none'));
        static::assertFalse($grammar->isConstantName('True'));
        static::assertFalse($grammar->isConstantName('foo'));
    }

    public function testHasOneMandatoryArgument(): void
    {
        $grammar = new Grammar(new StubbedEnvironment());
        static::assertTrue($grammar->hasOneMandatoryArgument('same as'));
        static::assertTrue($grammar->hasOneMandatoryArgument('divisible by'));
        static::assertFalse($grammar->hasOneMandatoryArgument('defined'));
    }
}
