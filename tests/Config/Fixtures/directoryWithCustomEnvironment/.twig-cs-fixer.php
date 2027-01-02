<?php

declare(strict_types=1);

use TwigCsFixer\Config\Config;
use TwigCsFixer\Rules\Node\ValidConstantFunctionRule;
use TwigCsFixer\Test\TestHelper;
use TwigCsFixer\Tests\Environment\Fixtures\CustomTokenParser;
use TwigCsFixer\Tests\Environment\Fixtures\CustomTwigExtension;

$config = new Config('Custom');
$config->setCacheFile(TestHelper::getOsPath(__DIR__.'/.twig-cs-fixer.cache'));
$config->addTwigExtension(new CustomTwigExtension());
$config->addTokenParser(new CustomTokenParser());
$config->addNodeVisitor(new ValidConstantFunctionRule());
$config->allowNonFixableRules();

return $config;
