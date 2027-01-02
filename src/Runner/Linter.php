<?php

declare(strict_types=1);

namespace TwigCsFixer\Runner;

use Symfony\Component\Filesystem\Path;
use Twig\Environment;
use Twig\Error\Error;
use Twig\Node\ModuleNode;
use Twig\NodeTraverser;
use Twig\Source;
use TwigCsFixer\Cache\Manager\CacheManagerInterface;
use TwigCsFixer\Cache\Manager\NullCacheManager;
use TwigCsFixer\Exception\CannotFixFileException;
use TwigCsFixer\Exception\CannotTokenizeException;
use TwigCsFixer\File\FileHelper;
use TwigCsFixer\Report\Report;
use TwigCsFixer\Report\Violation;
use TwigCsFixer\Report\ViolationId;
use TwigCsFixer\Rules\Node\NodeRuleInterface;
use TwigCsFixer\Rules\RuleInterface;
use TwigCsFixer\Ruleset\Ruleset;
use TwigCsFixer\Token\TokenizerInterface;

/**
 * Linter is the main class and will process twig files against a set of rules.
 */
final class Linter
{
    private readonly CacheManagerInterface $cacheManager;

    public function __construct(
        private readonly Environment $env,
        private readonly TokenizerInterface $tokenizer,
        ?CacheManagerInterface $cacheManager = null,
    ) {
        $this->cacheManager = $cacheManager ?? new NullCacheManager();
    }

    /**
     * @param iterable<\SplFileInfo> $files
     */
    public function run(iterable $files, Ruleset $ruleset, ?FixerInterface $fixer = null): Report
    {
        // Avoid processing a file twice when paths overlap, e.g. `templates templates/index.html.twig`.
        // The path is canonicalized rather than resolved, in order to avoid a filesystem call per file.
        $uniqueFiles = [];
        foreach ($files as $file) {
            $uniqueFiles[Path::canonicalize(FileHelper::getAbsolutePath($file->getPathname()))] ??= $file;
        }
        $files = array_values($uniqueFiles);

        $report = new Report($files);

        $rules = array_filter($ruleset->getRules(), static fn ($rule) => $rule instanceof RuleInterface);
        $nodeVisitorRules = array_filter($ruleset->getRules(), static fn ($rule) => $rule instanceof NodeRuleInterface);

        $traverser = new NodeTraverser($this->env, $nodeVisitorRules);

        // Process
        foreach ($files as $file) {
            $filePath = $file->getPathname();

            $content = @file_get_contents($filePath);
            if (false === $content) {
                $violation = new Violation(
                    Violation::LEVEL_FATAL,
                    'Unable to read file.',
                    $filePath
                );

                $report->addViolation($violation);
                continue;
            }

            if (!$this->cacheManager->needFixing($filePath, $content)) {
                continue;
            }

            // A symbolic link is not fixed, in order not to write outside the linted paths.
            if (null !== $fixer && !is_link($filePath)) {
                try {
                    $newContent = $fixer->fixFile($content, $ruleset);
                    // Don't write the file if it is unchanged in order not to invalidate mtime based caches.
                    if ($newContent !== $content) {
                        if (false === @file_put_contents($filePath, $newContent)) {
                            $violation = new Violation(
                                Violation::LEVEL_FATAL,
                                'Unable to write file.',
                                $filePath
                            );

                            // Keep linting the original content, which is still the one on disk.
                            $report->addViolation($violation);
                        } else {
                            $content = $newContent;
                            $report->addFixedFile($filePath);
                        }
                    }
                } catch (CannotTokenizeException $exception) {
                    $violation = new Violation(
                        Violation::LEVEL_FATAL,
                        \sprintf('Unable to tokenize file: %s', $exception->getMessage()),
                        $filePath
                    );

                    $report->addViolation($violation);
                    continue;
                } catch (CannotFixFileException $exception) {
                    $violation = new Violation(
                        Violation::LEVEL_FATAL,
                        \sprintf('Unable to fix file: %s', $exception->getMessage()),
                        $filePath
                    );

                    $report->addViolation($violation);
                }
            }

            // Tokenize file in order to lint.
            $this->setErrorHandler($report, $filePath);
            try {
                $twigSource = new Source($content, $filePath);
                $stream = $this->tokenizer->tokenize($twigSource);
            } catch (CannotTokenizeException $exception) {
                $violation = new Violation(
                    Violation::LEVEL_FATAL,
                    \sprintf('Unable to tokenize file: %s', $exception->getMessage()),
                    $filePath
                );

                $report->addViolation($violation);
                continue;
            } finally {
                restore_error_handler();
            }

            foreach ($rules as $rule) {
                $rule->lintFile($stream, $report);
            }

            if ([] !== $nodeVisitorRules) {
                $node = $this->parseTemplate($content, $filePath, $report);
                if (null === $node) {
                    continue;
                }

                foreach ($nodeVisitorRules as $nodeVisitor) {
                    $nodeVisitor->setReport($report, $stream->getIgnoredViolations());
                }

                $this->traverse($traverser, $node);
            }

            // Only cache the file if there is no error in order to
            // - still see the errors when running again the linter
            // - still having the possibility to fix the file
            if ([] === $report->getFileViolations($filePath)) {
                $this->cacheManager->setFile($filePath, $content);
            }
        }

        return $report;
    }

    /**
     * Embedded templates (`{% embed %}`, components) are stored in an attribute
     * of the module, which the traverser does not visit.
     */
    private function traverse(NodeTraverser $traverser, ModuleNode $node): void
    {
        $traverser->traverse($node);

        /** @var iterable<ModuleNode> $embeddedTemplates */
        $embeddedTemplates = $node->getAttribute('embedded_templates');
        foreach ($embeddedTemplates as $embeddedTemplate) {
            $this->traverse($traverser, $embeddedTemplate);
        }
    }

    private function parseTemplate(string $content, string $filePath, Report $report): ?ModuleNode
    {
        try {
            $twigSource = new Source($content, $filePath);

            $node = $this->env->parse($this->env->tokenize($twigSource));
        } catch (Error $error) {
            $violation = new Violation(
                Violation::LEVEL_FATAL,
                \sprintf('File is invalid: %s', $error->getRawMessage()),
                $filePath,
                null,
                new ViolationId(line: $error->getTemplateLine())
            );

            $report->addViolation($violation);

            return null;
        }

        // BC fix for twig/twig < 3.10.
        $sourceContext = $node->getSourceContext();
        if (null !== $sourceContext) {
            $node->setSourceContext($sourceContext);
        }

        return $node;
    }

    private function setErrorHandler(Report $report, string $file): void
    {
        set_error_handler(static function (int $type, string $message) use ($report, $file): bool {
            $violation = new Violation(
                Violation::LEVEL_NOTICE,
                $message,
                $file
            );

            $report->addViolation($violation);

            return true;
        }, \E_USER_DEPRECATED);
    }
}
