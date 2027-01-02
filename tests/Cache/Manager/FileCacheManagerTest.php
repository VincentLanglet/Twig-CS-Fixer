<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Cache\Manager;

use PHPUnit\Framework\TestCase;
use TwigCsFixer\Cache\Cache;
use TwigCsFixer\Cache\FileHandler\CacheFileHandlerInterface;
use TwigCsFixer\Cache\Manager\FileCacheManager;
use TwigCsFixer\Cache\Signature;

final class FileCacheManagerTest extends TestCase
{
    public function testNeedFixing(): void
    {
        $cacheManager = new FileCacheManager(
            static::createStub(CacheFileHandlerInterface::class),
            new Signature('8.0', '1', [])
        );

        $file = 'foo.php';
        $content = 'foo';

        static::assertTrue($cacheManager->needFixing($file, $content));
        $cacheManager->setFile($file, $content);
        static::assertFalse($cacheManager->needFixing($file, $content));
    }

    public function testCacheKeyDoesNotDependOnThePathFormat(): void
    {
        $signature = new Signature('8.0', '1', []);
        $cacheFileHandler = static::createStub(CacheFileHandlerInterface::class);
        $cacheFileHandler->method('read')->willReturn(new Cache($signature));

        $cacheManager = new FileCacheManager($cacheFileHandler, $signature);
        $cacheManager->setFile('foo.php', 'foo');

        static::assertFalse($cacheManager->needFixing('./foo.php', 'foo'));
        static::assertFalse($cacheManager->needFixing('bar/../foo.php', 'foo'));
        static::assertFalse($cacheManager->needFixing(getcwd().'/foo.php', 'foo'));
        static::assertTrue($cacheManager->needFixing('bar/foo.php', 'foo'));
    }

    public function testCacheKeyIsRelativeToTheCacheFile(): void
    {
        $signature = new Signature('8.0', '1', []);
        $cache = new Cache($signature);
        $cacheFileHandler = static::createStub(CacheFileHandlerInterface::class);
        $cacheFileHandler->method('read')->willReturn($cache);
        $cacheFileHandler->method('getFile')->willReturn(getcwd().'/var/cache/.twig-cs-fixer.cache');

        $cacheManager = new FileCacheManager($cacheFileHandler, $signature);
        $cacheManager->setFile('templates/a.twig', 'foo');

        static::assertSame(['../../templates/a.twig'], array_keys($cache->getHashes()));
        static::assertFalse($cacheManager->needFixing(getcwd().'/templates/a.twig', 'foo'));
    }

    public function testNeedFixingWithCache(): void
    {
        $file = 'foo.php';
        $content = 'foo';

        $signature = new Signature('8.0', '1', []);
        $cache = new Cache($signature);
        $cache->set($file, md5($content));

        $cacheFileHandler = static::createStub(CacheFileHandlerInterface::class);
        $cacheFileHandler->method('read')->willReturn($cache);

        $cacheManager = new FileCacheManager($cacheFileHandler, $signature);

        $anotherFile = 'bar.php';
        $newContent = 'bar';

        static::assertFalse($cacheManager->needFixing($file, $content));
        static::assertTrue($cacheManager->needFixing($anotherFile, $content));
        static::assertTrue($cacheManager->needFixing($file, $newContent));
    }

    public function testNeedFixingWithOutdatedCache(): void
    {
        $file = 'foo.php';
        $content = 'foo';

        $cache = new Cache(new Signature('8.0', '1', []));
        $cache->set($file, md5($content));

        $cacheFileHandler = static::createStub(CacheFileHandlerInterface::class);
        $cacheFileHandler->method('read')->willReturn($cache);

        $cacheManager = new FileCacheManager(
            $cacheFileHandler,
            new Signature('8.0', '1.1', [])
        );

        static::assertTrue($cacheManager->needFixing($file, $content));
    }

    public function testDestructWriteCache(): void
    {
        $cacheFileHandler = $this->createMock(CacheFileHandlerInterface::class);
        $cacheFileHandler->expects(static::once())->method('write');

        $cacheManager = new FileCacheManager(
            $cacheFileHandler,
            new Signature('8.0', '1.1', [])
        );
        unset($cacheManager); // Trigger the __destruct method
    }

    public function testCannotSerialize(): void
    {
        $cacheManager = new FileCacheManager(
            static::createStub(CacheFileHandlerInterface::class),
            new Signature('8.0', '1', [])
        );

        $this->expectException(\BadMethodCallException::class);
        serialize($cacheManager);
    }

    public function testCannotUnserialize(): void
    {
        $this->expectException(\BadMethodCallException::class);
        unserialize('O:42:"'.FileCacheManager::class.'":0:{}');
    }
}
