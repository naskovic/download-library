<?php

declare(strict_types=1);

namespace CodingTask\Download\Tests\Unit\Provider;

use CodingTask\Download\Provider\AbstractDownloader;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Small test-double exposing protected helpers from AbstractDownloader for unit testing.
 */
class TestableDownloader extends AbstractDownloader
{
    public function __construct(HttpClientInterface $client)
    {
        parent::__construct($client);
    }

    public function extractFilenameFromHeadersPublic(array $headers): ?string
    {
        return $this->extractFilenameFromHeaders($headers);
    }
}

final class AbstractDownloaderFilenameTest extends TestCase
{
    public function testExtractsFilenameFromContentDispositionQuoted(): void
    {
        $client = $this->createMock(HttpClientInterface::class);
        $d = new TestableDownloader($client);

        $headers = ['content-disposition' => ['attachment; filename="example.pdf"']];
        $this->assertSame('example.pdf', $d->extractFilenameFromHeadersPublic($headers));
    }

    public function testExtractsFilenameFromContentDispositionFilenameStarRFC5987(): void
    {
        $client = $this->createMock(HttpClientInterface::class);
        $d = new TestableDownloader($client);

        // RFC 5987 encoded filename: UTF-8''%e2%82%ac%20rates.pdf => € rates.pdf
        $headers = ['content-disposition' => ["attachment; filename*=UTF-8''%e2%82%ac%20rates.pdf"]];

        $result = $d->extractFilenameFromHeadersPublic($headers);

        // rawurldecode yields the percent-decoded string; we expect the decoded filename
        $this->assertSame(rawurldecode('%e2%82%ac%20rates.pdf'), $result);
    }

    public function testReturnsNullWhenNoHeader(): void
    {
        $client = $this->createMock(HttpClientInterface::class);
        $d = new TestableDownloader($client);

        $this->assertNull($d->extractFilenameFromHeadersPublic([]));
    }
}

