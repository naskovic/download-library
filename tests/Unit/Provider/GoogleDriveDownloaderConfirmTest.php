<?php

declare(strict_types=1);

namespace CodingTask\Download\Tests\Unit\Provider;

use CodingTask\Download\Provider\GoogleDriveDownloader;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;
use Symfony\Contracts\HttpClient\ChunkInterface;

// Lightweight test chunk implementing ChunkInterface
class GDTestChunk implements ChunkInterface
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
class GDResponseStream implements ResponseStreamInterface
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

final class GoogleDriveDownloaderConfirmTest extends TestCase
{
    public function testConfirmTokenFlowDownloadsFinalFile(): void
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

        $initialChunk = new GDTestChunk($previewHtml, true);
        $initialStream = new GDResponseStream($initialResponse, [$initialChunk]);

        // Final response (actual file) - has Content-Disposition header and file bytes
        $finalResponse = $this->createMock(ResponseInterface::class);
        $finalResponse->method('getHeaders')->with(false)->willReturn([
            'content-disposition' => ['attachment; filename="final-file.pdf"'],
            'content-type' => ['application/pdf']
        ]);

        $fileChunk = new GDTestChunk("%PDF-1.4 binary content here", true);
        $finalStream = new GDResponseStream($finalResponse, [$fileChunk]);

        // HttpClient mock should return initialResponse for initialUrl and finalResponse for the downloadUrl (with confirm param)
        $client = $this->createMock(HttpClientInterface::class);

        $client->method('request')->willReturnCallback(function (string $method, string $url, array $options = []) use ($initialUrl, $initialResponse, $finalResponse, $id) {
            if ($url === $initialUrl) {
                return $initialResponse;
            }

            // final download URL will contain confirm=ABC123
            if (str_starts_with($url, sprintf('https://drive.google.com/uc?export=download&id=%s', $id)) && str_contains($url, 'confirm=')) {
                return $finalResponse;
            }

            // Fallback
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
            return new GDResponseStream($resp, []);
        });

        $downloader = new GoogleDriveDownloader($client);

        $file = $downloader->download($inputUrl);

        $this->assertSame('final-file.pdf', $file->getClientOriginalName());
        $this->assertFileExists($file->getRealPath());

        // cleanup
        @unlink($file->getRealPath());
    }
}
