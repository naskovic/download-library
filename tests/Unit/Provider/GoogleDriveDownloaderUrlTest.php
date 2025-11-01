<?php

declare(strict_types=1);

namespace CodingTask\Download\Tests\Unit\Provider;

use CodingTask\Download\Provider\GoogleDriveDownloader;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;
use Symfony\Contracts\HttpClient\ChunkInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

// Lightweight test chunk implementing ChunkInterface
class GDUrlTestChunk implements ChunkInterface
{
    private string $content;
    private bool $isLast;

    public function __construct(string $content, bool $isLast = true)
    {
        $this->content = $content;
        $this->isLast = $isLast;
    }

    public function isTimeout(): bool { return false; }
    public function isFirst(): bool { return false; }
    public function isLast(): bool { return $this->isLast; }
    public function getInformationalStatus(): ?array { return null; }
    public function getContent(bool $throw = true): string { return $this->content; }
    public function getOffset(): int { return 0; }
    public function getError(): ?string { return null; }
}

// Lightweight ResponseStream that yields chunks for a single response
class GDUrlResponseStream implements ResponseStreamInterface
{
    private array $chunks;
    private int $pos = 0;
    private ResponseInterface $resp;

    public function __construct(ResponseInterface $resp, array $chunks)
    {
        $this->resp = $resp;
        $this->chunks = array_values($chunks);
    }

    public function key(): ResponseInterface { return $this->resp; }
    public function current(): ChunkInterface { return $this->chunks[$this->pos]; }
    public function next(): void { $this->pos++; }
    public function rewind(): void { $this->pos = 0; }
    public function valid(): bool { return isset($this->chunks[$this->pos]); }
}

final class GoogleDriveDownloaderUrlTest extends TestCase
{
    public function testBuildsCorrectFinalUrlWithConfirmToken(): void
    {
        $id = '1AbcDefGhIJk12345';
        $inputUrl = sprintf('https://drive.google.com/file/d/%s/view?usp=sharing', $id);
        $initialUrl = sprintf('https://drive.google.com/uc?export=download&id=%s', $id);

        // Initial response (preview page) - contains a confirm token in an href
        $initialResponse = $this->createMock(ResponseInterface::class);
        $initialResponse->method('getHeaders')->with(false)->willReturn([]);

        $previewHtml = '<html><head><title>Google Drive - Virus scan</title></head><body>'
            . sprintf('<a href="/uc?export=download&id=%s&confirm=ABC123">download</a>', $id)
            . '</body></html>';

        $initialChunk = new GDUrlTestChunk($previewHtml, true);
        $initialStream = new GDUrlResponseStream($initialResponse, [$initialChunk]);

        // Prepare a real temp file to be returned by the mocked streamUrlToTempFile
        $tmpPath = tempnam(sys_get_temp_dir(), 'gdtest_');
        file_put_contents($tmpPath, "dummy content");

        // Response that would correspond to final download; provide headers so downloader doesn't re-request
        $finalResponse = $this->createMock(ResponseInterface::class);
        $finalResponse->method('getHeaders')->with(false)->willReturn([
            'content-disposition' => ['attachment; filename="final-file.pdf"'],
            'content-type' => ['application/pdf']
        ]);

        // Final stream (file bytes) for the finalResponse
        $fileChunk = new GDUrlTestChunk("%PDF-1.4 binary content here", true);
        $finalStream = new GDUrlResponseStream($finalResponse, [$fileChunk]);

        // Capture URLs requested by the HttpClient so we can assert the final URL includes the confirm token.
        $calledUrls = [];

        $client = $this->createMock(HttpClientInterface::class);

        $client->method('request')->willReturnCallback(function (string $method, string $url, array $options = []) use ($initialUrl, $initialResponse, $finalResponse, $id, &$calledUrls) {
            // record the call
            $calledUrls[] = $url;

            if ($url === $initialUrl) {
                return $initialResponse;
            }

            if (str_starts_with($url, sprintf('https://drive.google.com/uc?export=download&id=%s', $id)) && str_contains($url, 'confirm=')) {
                return $finalResponse;
            }

            return $initialResponse;
        });

        // client->stream must return corresponding ResponseStreamInterface for the given response
        $client->method('stream')->willReturnCallback(function (ResponseInterface $resp) use ($initialResponse, $initialStream, $finalResponse, $finalStream) {
            if ($resp === $initialResponse) {
                return $initialStream;
            }

            if ($resp === $finalResponse) {
                return $finalStream;
            }

            // default empty stream
            return new GDUrlResponseStream($resp, []);
        });

        $downloader = new GoogleDriveDownloader($client);

        $result = $downloader->download($inputUrl);

        $this->assertInstanceOf(UploadedFile::class, $result);

        $expectedFinalUrl = sprintf('https://drive.google.com/uc?export=download&id=%s&confirm=ABC123', $id);
        $this->assertContains($expectedFinalUrl, $calledUrls, 'Final download URL with confirm token was requested');

        // cleanup
        @unlink($tmpPath);
    }
}
