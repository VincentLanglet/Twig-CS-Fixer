<?php

declare(strict_types=1);

namespace TwigCsFixer\Cache\Manager;

use Symfony\Component\Filesystem\Exception\InvalidArgumentException;
use Symfony\Component\Filesystem\Path;
use TwigCsFixer\Cache\Cache;
use TwigCsFixer\Cache\FileHandler\CacheFileHandlerInterface;
use TwigCsFixer\Cache\Signature;
use TwigCsFixer\Exception\CannotWriteCacheException;
use TwigCsFixer\File\FileHelper;

/**
 * This file was copied (and slightly modified) from PHP CS Fixer:
 * - https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/blob/v3.13.0/src/Cache/FileCacheManager.php
 * - (c) Fabien Potencier <fabien@symfony.com>, Dariusz Rumiński <dariusz.ruminski@gmail.com>
 * - For the full copyright and license information, please see https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/blob/v3.13.0/LICENSE
 */
final class FileCacheManager implements CacheManagerInterface
{
    private Cache $cache;

    private readonly string $cacheDirectory;

    public function __construct(
        private readonly CacheFileHandlerInterface $handler,
        private readonly Signature $signature,
    ) {
        $this->cacheDirectory = Path::canonicalize(FileHelper::getAbsolutePath(\dirname($handler->getFile())));

        $this->readCache();
    }

    /**
     * @throws CannotWriteCacheException
     */
    public function __destruct()
    {
        $this->writeCache();
    }

    /**
     * This class is not intended to be serialized, and cannot be deserialized.
     */
    public function __serialize(): array
    {
        throw new \BadMethodCallException(\sprintf('Cannot serialize %s.', self::class));
    }

    /**
     * Prevent attacker executing code by leveraging the __destruct method.
     *
     * @see https://owasp.org/www-community/vulnerabilities/PHP_Object_Injection
     *
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \BadMethodCallException(\sprintf('Cannot unserialize %s.', self::class));
    }

    public function needFixing(string $file, string $fileContent): bool
    {
        $file = $this->getCacheKey($file);

        return !$this->cache->has($file) || $this->cache->get($file) !== $this->calcHash($fileContent);
    }

    public function setFile(string $file, string $fileContent): void
    {
        $file = $this->getCacheKey($file);

        $hash = $this->calcHash($fileContent);

        $this->cache->set($file, $hash);
    }

    private function readCache(): void
    {
        $cache = $this->handler->read();

        if (null === $cache || !$this->signature->equals($cache->getSignature())) {
            $cache = new Cache($this->signature);
        }

        $this->cache = $cache;
    }

    /**
     * @throws CannotWriteCacheException
     */
    private function writeCache(): void
    {
        $this->handler->write($this->cache);
    }

    /**
     * The same file must have the same key, however, its path is written, e.g. `./templates/a.twig`.
     * The key is relative to the cache file, with `/` separators, so the cache can be shared between computers.
     */
    private function getCacheKey(string $file): string
    {
        $path = Path::canonicalize(FileHelper::getAbsolutePath($file));

        try {
            return Path::makeRelative($path, $this->cacheDirectory);
            // @codeCoverageIgnoreStart
        } catch (InvalidArgumentException) {
            // The file and the cache file are on different drives on Windows.
            return $path;
        }
        // @codeCoverageIgnoreEnd
    }

    /**
     * The content is hashed rather than relying on the modification time and the size of the file.
     * They would avoid reading the file, but can miss a change (e.g. with tools preserving the modification time)
     * and hide errors: correctness is preferred over performance.
     */
    private function calcHash(string $content): string
    {
        return md5($content);
    }
}
