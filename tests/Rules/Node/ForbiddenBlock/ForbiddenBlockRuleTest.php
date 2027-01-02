<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Rules\Node\ForbiddenBlock;

use TwigCsFixer\Rules\Node\ForbiddenBlockRule;
use TwigCsFixer\Test\AbstractRuleTestCase;

final class ForbiddenBlockRuleTest extends AbstractRuleTestCase
{
    public function testConfiguration(): void
    {
        static::assertSame(
            [
                'blocks' => ['foo'],
            ],
            (new ForbiddenBlockRule(['foo']))->getConfiguration()
        );
    }

    public function testRule(): void
    {
        $this->checkRule(new ForbiddenBlockRule(['trans']), [
            'ForbiddenBlock.Error:7' => 'Block "trans" is not allowed.',
        ]);
    }

    public function testRuleInChildTemplate(): void
    {
        $this->checkRule(new ForbiddenBlockRule(['block', 'extends', 'embed']), [
            'ForbiddenBlock.Error:1' => 'Block "extends" is not allowed.',
            'ForbiddenBlock.Error:3' => 'Block "block" is not allowed.',
            'ForbiddenBlock.Error:4' => 'Block "embed" is not allowed.',
            'ForbiddenBlock.Error:5' => 'Block "block" is not allowed.',
        ], __DIR__.'/ForbiddenBlockRuleTest.extends.twig');
    }
}
