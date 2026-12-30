<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Rules\Component\ComponentDynamicAttribute;

use Composer\InstalledVersions;
use Composer\Semver\VersionParser;
use PHPUnit\Framework\Attributes\DataProvider;
use TwigCsFixer\Rules\Component\ComponentDynamicAttributeRule;
use TwigCsFixer\Test\AbstractRuleTestCase;

final class ComponentDynamicAttributeRuleTest extends AbstractRuleTestCase
{
    public function testRule(): void
    {
        $this->checkRule(new ComponentDynamicAttributeRule(), [
            'ComponentDynamicAttribute.Error:1:14' => 'Component attribute `:disabled="..."` must be written `disabled="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:2:12' => 'Component attribute `:foldable="..."` must be written `foldable="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:3:12' => 'Component attribute `:form="..."` must be written `form="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:4:34' => 'Component attribute `:data-id="..."` must be written `data-id="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:5:14' => 'Component attribute `:options="..."` must be written `options="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:6:14' => 'Component attribute `:label="..."` must be written `label="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:6:34' => 'Component attribute `:color="..."` must be written `color="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:10:5' => 'Component attribute `:items="..."` must be written `items="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:14:5' => 'Component attribute `:padded="..."` must be written `padded="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:18:5' => 'Component attribute `:visible="..."` must be written `visible="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:20:16' => 'Component attribute `:title="..."` must be written `title="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:23:51' => 'Component attribute `:b="..."` must be written `b="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:24:17' => 'Component attribute `:is="..."` must be written `is="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:25:19' => 'Component attribute `:a="..."` must be written `a="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:25:34' => 'Component attribute `:b="..."` must be written `b="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:26:9' => 'Component attribute `:a="..."` must be written `a="{{ ... }}"`.',
            'ComponentDynamicAttribute.Error:26:25' => 'Component attribute `:b="..."` must be written `b="{{ ... }}"`.',
        ]);
    }

    public function testIgnoredAttributes(): void
    {
        $this->checkRule(
            new ComponentDynamicAttributeRule(),
            [],
            __DIR__.'/ComponentDynamicAttributeRuleTest.ignored.twig',
            __DIR__.'/ComponentDynamicAttributeRuleTest.ignored.twig',
        );
    }

    /**
     * @dataProvider unclosedDataProvider
     */
    #[DataProvider('unclosedDataProvider')]
    public function testUnclosed(string $file): void
    {
        $this->checkRule(
            new ComponentDynamicAttributeRule(),
            [],
            __DIR__.'/ComponentDynamicAttributeRuleTest.'.$file.'.twig',
            __DIR__.'/ComponentDynamicAttributeRuleTest.'.$file.'.twig',
        );
    }

    /**
     * @return iterable<array-key, array{string}>
     */
    public static function unclosedDataProvider(): iterable
    {
        yield ['unclosedTag'];
        yield ['unclosedValue'];
        yield ['unclosedComment'];
    }

    public function testIgnoredShorthandAttributes(): void
    {
        if (!InstalledVersions::satisfies(new VersionParser(), 'symfony/ux-twig-component', '>=3.7.0')) {
            static::markTestSkipped('symfony/ux-twig-component >=3.7.0 is required.');
        }

        $this->checkRule(
            new ComponentDynamicAttributeRule(),
            [],
            __DIR__.'/ComponentDynamicAttributeRuleTest.shorthand.twig',
            __DIR__.'/ComponentDynamicAttributeRuleTest.shorthand.twig',
        );
    }
}
