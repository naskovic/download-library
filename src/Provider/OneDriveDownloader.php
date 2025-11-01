<?php

declare(strict_types=1);

namespace CodingTask\Download\Provider;

use CodingTask\Download\Contract\DownloaderInterface;
use CodingTask\Download\Exception\DownloadException;
use CodingTask\Download\Exception\InvalidUrlException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OneDriveDownloader extends AbstractDownloader implements DownloaderInterface
{
    public function __construct(HttpClientInterface $client)
    {
        parent::__construct($client);
    }

    public function supports(string $url): bool
    {
        $lower = strtolower($url);
        return str_contains($lower, '1drv.ms/')
            || str_contains($lower, 'onedrive.live.com')
            || str_contains($lower, 'onedrive.com')
            || str_contains($lower, 'sharepoint.com');
    }

    /**
     * Download a OneDrive public file and return an UploadedFile.
     * Handles both direct download links and preview pages.
     *
     * @throws InvalidUrlException|DownloadException
     */
    public function download(string $url): UploadedFile
    {
        if (!$this->supports($url)) {
            throw new InvalidUrlException('Provided URL is not a supported OneDrive file URL.');
        }

        try {
            // Initial request to handle redirects and check content type
            $response = $this->client->request('GET', $url);
            $headers = $response->getHeaders(false);
            $filename = $this->extractFilenameFromHeaders($headers);
            $mime = $headers['content-type'][0] ?? null;

            // If we got HTML, it's likely a preview page - extract the real download URL
            if ($mime && str_contains(strtolower($mime), 'text/html')) {
                $content = $this->readPreviewFromResponse($response);
                $downloadUrl = $this->extractDownloadUrlFromPreview($content);

                if ($downloadUrl) {
                    // Use the abstract helper to request & stream the final URL
                    [$tempPath, $response] = $this->streamUrlToTempFile($downloadUrl);
                    $headers = $response->getHeaders(false);
                    // Try to get filename from new headers
                    $newFilename = $this->extractFilenameFromHeaders($headers);
                    if ($newFilename) {
                        $filename = $newFilename;
                    }
                    // We already streamed to $tempPath; skip the later stream call.
                    $skippedStream = true;
                }
            }

            // Stream content to temp file if we haven't already done so above
            if (!isset($skippedStream)) {
                [$tempPath, $response] = $this->streamUrlToTempFile($url);
            }

            // Determine a sensible fallback filename (use URL basename or default)
            $urlPath = parse_url($url, PHP_URL_PATH);
            $fallback = 'onedrive-file';
            if ($urlPath) {
                $urlBasename = basename($urlPath);
                if ($urlBasename && $urlBasename !== '/' && $urlBasename !== '.') {
                    $fallback = $urlBasename;
                }
            }

            // If we extracted a filename earlier from headers or preview, prefer it;
            // otherwise use the URL-derived fallback.
            return $this->createUploadedFile($tempPath, $response, $filename ?? $fallback);
        } catch (\Throwable $e) {
            throw new DownloadException('OneDrive download failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Extract the direct download URL from a OneDrive preview page.
     * Handles different OneDrive page formats.
     */
    private function extractDownloadUrlFromPreview(string $html): ?string
    {
        // Try to find download URL in embedded JSON data
        if (preg_match('/"downloadUrl":\s*"([^"]+)"/', $html, $matches)) {
            return str_replace('\u0026', '&', $matches[1]);
        }

        // Look for "Download" button href
        if (preg_match('/href="([^\"]+download[^\"]+)"/i', $html, $matches)) {
            return html_entity_decode($matches[1]);
        }

        // Try to find any URL parameter containing the file ID
        if (preg_match('/resid=([^&"]+)/', $html, $matches)) {
            $fileId = $matches[1];
            // Construct direct download URL
            return "https://api.onedrive.com/v1.0/drives/personal/items/$fileId/content";
        }

        return null;
    }
}
