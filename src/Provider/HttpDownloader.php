<?php

declare(strict_types=1);

namespace CodingTask\Download\Provider;

use CodingTask\Download\Contract\DownloaderInterface;
use CodingTask\Download\Exception\DownloadException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Handles direct HTTP/HTTPS public URLs.
 */
final class HttpDownloader extends AbstractDownloader implements DownloaderInterface
{
    public function supports(string $url): bool
    {
        return str_starts_with($url, 'http://') || str_starts_with($url, 'https://');
    }

    public function download(string $url): UploadedFile
    {
        try {
            // Perform a real HTTP request and stream the response to a temp file
            [$tempPath, $response] = $this->streamUrlToTempFile($url);

            $fallback = basename(parse_url($url, PHP_URL_PATH)) ?: 'download';
            return $this->createUploadedFile($tempPath, $response, $fallback);
        } catch (\Throwable $e) {
            throw new DownloadException('HTTP download failed: ' . $e->getMessage(), 0, $e);
        }
    }
}
