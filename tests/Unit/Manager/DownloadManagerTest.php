<?php

declare(strict_types=1);

namespace CodingTask\Download\Tests\Unit\Manager;

use CodingTask\Download\Contract\DownloaderInterface;
use CodingTask\Download\Exception\ProviderNotSupportedException;
use CodingTask\Download\Manager\DownloadManager;
use PHPUnit\Framework\TestCase;

final class DownloadManagerTest extends TestCase
{
    public function testDelegatesToCorrectProvider(): void
    {
        $mock = $this->createMock(DownloaderInterface::class);
        $mock->expects($this->once())->method('supports')->willReturn(true);
        $mock->expects($this->once())->method('download')->with('http://example.com');

        $manager = new DownloadManager([$mock]);
        $manager->download('http://example.com');
    }

    public function testThrowsExceptionWhenNoProviderSupportsUrl(): void
    {
        $this->expectException(ProviderNotSupportedException::class);

        $manager = new DownloadManager([]);
        $manager->download('https://unsupported-provider.com');
    }
}
