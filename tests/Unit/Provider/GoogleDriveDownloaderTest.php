<?php

declare(strict_types=1);

namespace CodingTask\Download\Tests\Unit\Provider;

use CodingTask\Download\Provider\GoogleDriveDownloader;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class GoogleDriveDownloaderTest extends TestCase
{
    public function testSupportsVariousGoogleDriveUrlShapes(): void
    {
        $client = $this->createMock(HttpClientInterface::class);
        $downloader = new GoogleDriveDownloader($client);

        $this->assertTrue($downloader->supports('https://drive.google.com/file/d/1AbcDefGhIJk12345/view?usp=sharing'));
        $this->assertTrue($downloader->supports('https://drive.google.com/open?id=1AbcDefGhIJk12345'));
        $this->assertTrue($downloader->supports('https://drive.google.com/uc?id=1AbcDefGhIJk12345&export=download'));
        $this->assertFalse($downloader->supports('https://drive.google.com/drive/folders/1FolderIdNotFile'));
        $this->assertFalse($downloader->supports('https://example.com/some-file.pdf'));
    }
}
