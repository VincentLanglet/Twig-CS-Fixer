<?php

declare(strict_types=1);

namespace TwigCsFixer\Rules\Node;

use Twig\NodeVisitor\NodeVisitorInterface;
use TwigCsFixer\Report\IgnoredViolations;
use TwigCsFixer\Report\Report;

interface NodeRuleInterface extends NodeVisitorInterface
{
    public function setReport(Report $report, IgnoredViolations $ignoredViolations = new IgnoredViolations()): void;
}
