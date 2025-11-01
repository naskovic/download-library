<?php

declare(strict_types=1);

namespace CodingTask\Download\Tests\Unit\Provider;

use CodingTask\Download\Provider\HttpDownloader;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;
use Symfony\Contracts\HttpClient\ChunkInterface;

// Minimal test chunk implementing ChunkInterface
class TestChunk implements ChunkInterface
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
    // Accept optional throw flag; real implementations accept an optional param
    public function getContent(bool $throw = true): string { return $this->content; }
    public function getOffset(): int { return 0; }
    public function getError(): ?string { return null; }
}

// Minimal ResponseStream implementation wrapping an array of chunks
class TestResponseStream implements ResponseStreamInterface
{
    /** @var ChunkInterface[] */
    private array $chunks;
    private int $pos = 0;
    private ResponseInterface $response;

    public function __construct(ResponseInterface $response, array $chunks)
    {
        $this->response = $response;
        $this->chunks = array_values($chunks);
    }

    public function key(): ResponseInterface
    {
        return $this->response;
    }

    public function current(): ChunkInterface
    {
        return $this->chunks[$this->pos];
    }

    public function next(): void
    {
        $this->pos++;
    }

    public function rewind(): void
    {
        $this->pos = 0;
    }

    public function valid(): bool
    {
        return isset($this->chunks[$this->pos]);
    }
}

final class HttpDownloaderTest extends TestCase
{
    public function testSupportsHttpAndHttps(): void
    {
        $client = $this->createMock(HttpClientInterface::class);
        $d = new HttpDownloader($client);

        $this->assertTrue($d->supports('http://example.com/file.txt'));
        $this->assertTrue($d->supports('https://example.com/file.txt'));
        $this->assertFalse($d->supports('ftp://example.com/file.txt'));
    }

    public function testDownloadUsesHeaderFilenameWhenPresent(): void
    {
        $url = 'https://example.com/download';

        $response = $this->createMock(ResponseInterface::class);
        $response->method('getHeaders')->with(false)->willReturn([
            'content-disposition' => ['attachment; filename="from-header.txt"']
        ]);

        $client = $this->createMock(HttpClientInterface::class);
        $client->method('request')->with('GET', $url)->willReturn($response);

        $chunk = new TestChunk("hello world", true);
        $stream = new TestResponseStream($response, [$chunk]);

        $client->method('stream')->with($response)->willReturn($stream);

        $downloader = new HttpDownloader($client);
        $file = $downloader->download($url);

        $this->assertSame('from-header.txt', $file->getClientOriginalName());
        $this->assertFileExists($file->getRealPath());

        // cleanup
        @unlink($file->getRealPath());
    }

    public function testDownloadFallsBackToUrlBasenameWhenNoHeader(): void
    {
        $url = 'https://example.com/path/to/example-file.txt';

        $response = $this->createMock(ResponseInterface::class);
        $response->method('getHeaders')->with(false)->willReturn([]);

        $client = $this->createMock(HttpClientInterface::class);
        $client->method('request')->with('GET', $url)->willReturn($response);

        $chunk = new TestChunk("file contents", true);
        $stream = new TestResponseStream($response, [$chunk]);
        $client->method('stream')->with($response)->willReturn($stream);

        $downloader = new HttpDownloader($client);
        $file = $downloader->download($url);

        $this->assertSame('example-file.txt', $file->getClientOriginalName());
        $this->assertFileExists($file->getRealPath());

        // cleanup
        @unlink($file->getRealPath());
    }
}
