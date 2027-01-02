<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Rules\Node\ForbiddenFunction;

use TwigCsFixer\Environment\StubbedEnvironment;
use TwigCsFixer\Rules\Node\ForbiddenFunctionRule;
use TwigCsFixer\Test\AbstractRuleTestCase;

final class ForbiddenFunctionRuleTest extends AbstractRuleTestCase
{
    public function testConfiguration(): void
    {
        static::assertSame(
            [
                'functions' => ['foo'],
            ],
            (new ForbiddenFunctionRule(['foo']))->getConfiguration()
        );
    }

    public function testRule(): void
    {
        $this->checkRule(new ForbiddenFunctionRule(['trans']), [
            'ForbiddenFunction.Error:8' => 'Function "trans" is not allowed.',
        ]);
    }

    public function testRuleWithSpecialFunctions(): void
    {
        $expects = [
            'ForbiddenFunction.Error:4' => 'Function "parent" is not allowed.',
            'ForbiddenFunction.Error:5' => 'Function "block" is not allowed.',
        ];
        if (StubbedEnvironment::satisfiesTwigVersion(3, 27)) {
            $expects['ForbiddenFunction.Error:6'] = 'Function "attribute" is not allowed.';
        }

        $this->checkRule(
            new ForbiddenFunctionRule(['parent', 'block', 'attribute']),
            $expects,
            __DIR__.'/ForbiddenFunctionRuleTest.special.twig',
        );
    }
}
