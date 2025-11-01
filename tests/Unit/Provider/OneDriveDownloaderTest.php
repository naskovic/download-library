<?php

declare(strict_types=1);

namespace CodingTask\Download\Tests\Unit\Provider;

use CodingTask\Download\Provider\OneDriveDownloader;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OneDriveDownloaderTest extends TestCase
{
    public function testSupportsVariousOneDriveUrlShapes(): void
    {
        $client = $this->createMock(HttpClientInterface::class);
        $downloader = new OneDriveDownloader($client);

        // short 1drv.ms share
        $this->assertTrue($downloader->supports('https://1drv.ms/u/s!AexampleId')); 
        // onedrive live link
        $this->assertTrue($downloader->supports('https://onedrive.live.com/?cid=12345&id=ABCDEF')); 
        // onedrive direct link
        $this->assertTrue($downloader->supports('https://onedrive.com/download?resid=ABCDEF')); 
        // sharepoint hosted
        $this->assertTrue($downloader->supports('https://contoso.sharepoint.com/:u:/s/SharedDocuments/Example'));
        // not a OneDrive or OneDrive-like link
        $this->assertFalse($downloader->supports('https://example.com/some-file.pdf'));
    }
}

