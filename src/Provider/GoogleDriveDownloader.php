<?php

declare(strict_types=1);

namespace CodingTask\Download\Provider;

use CodingTask\Download\Contract\DownloaderInterface;
use CodingTask\Download\Exception\DownloadException;
use CodingTask\Download\Exception\InvalidUrlException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\HttpClient\HttpClientInterface;


final class GoogleDriveDownloader extends AbstractDownloader implements DownloaderInterface
{
    private const DOWNLOAD_BASE = 'https://drive.google.com/uc?export=download&id=%s';

    public function __construct(HttpClientInterface $client)
    {
        parent::__construct($client);
    }

    public function supports(string $url): bool
    {
        return (bool) $this->extractId($url);
    }

    /**
     * Download a Google Drive public file and return an UploadedFile.
     *
     * @throws InvalidUrlException|DownloadException
     */
    public function download(string $url): UploadedFile
    {
        $id = $this->extractId($url);
        if ($id === null) {
            throw new InvalidUrlException('Provided URL is not a supported Google Drive file URL.');
        }

        $initialUrl = sprintf(self::DOWNLOAD_BASE, $id);

        try {
            $initialResponse = $this->client->request('GET', $initialUrl);

            $headers = $initialResponse->getHeaders(false);
            $filename = $this->extractFilenameFromHeaders($headers);

            // Read a small preview (<= 16KB) to detect HTML confirm page or to parse <title>.
            $preview = $this->readPreviewFromResponse($initialResponse, 16 * 1024);

            // If content-disposition existed we can use filename; otherwise try to parse title
            if ($filename === null) {
                $candidate = $this->extractFilenameFromHtmlTitle($preview);
                if ($candidate !== null) {
                    $filename = $candidate;
                }
            }

            // If preview looks like HTML (confirm page), try to extract confirm token.
            $confirmToken = null;
            if ($this->looksLikeHtml($preview) && $this->containsConfirmHint($preview)) {
                $confirmToken = $this->extractConfirmToken($preview);
            }

            // Build final download URL. If we have a token, append it.
            $downloadUrl = sprintf(self::DOWNLOAD_BASE, $id);
            if ($confirmToken !== null) {
                $downloadUrl .= '&confirm=' . rawurlencode($confirmToken);
            }

            // Perform the request and stream the final download to a temp file using the abstract helper.
            [$tempPath, $finalResponse] = $this->streamUrlToTempFile($downloadUrl);

            // Determine fallback base name and use centralized creator for UploadedFile
            $base = $filename ?? ('google-drive-' . $id);
            return $this->createUploadedFile($tempPath, $finalResponse, $base);
        } catch (\Throwable $e) {
            throw new DownloadException('Google Drive download failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Try to extract Google Drive ID from various known URL shapes.
     *
     * Supported patterns:
     * - https://drive.google.com/file/d/<id>/view
     * - https://drive.google.com/open?id=<id>
     * - https://drive.google.com/uc?id=<id>&export=download
     * - https://docs.google.com/uc?id=<id>&export=download
     *
     * @param string $url
     * @return string|null
     */
    private function extractId(string $url): ?string
    {
        // file/d/<id>
        if (preg_match('#/file/d/([a-zA-Z0-9_-]+)#', $url, $m)) {
            return $m[1];
        }

        // open?id=ID or uc?id=ID
        if (preg_match('#[?&]id=([a-zA-Z0-9_-]+)#', $url, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Extract confirm token from the confirm HTML page.
     *
     * Patterns tried (loose):
     *  - href="/uc?export=download&id=ID&confirm=TOKEN"
     *  - name="confirm" value="TOKEN"
     *  - confirm=TOKEN in an href
     */
    private function extractConfirmToken(string $html): ?string
    {
        // Try input name="confirm" value="TOKEN"
        if (preg_match('/name="confirm"\s*value="([^"]+)"/i', $html, $m)) {
            return $m[1];
        }

        // Try confirm=TOKEN in urls (hrefs)
        if (preg_match('/[?&]confirm=([0-9A-Za-z_\-]+)/i', $html, $m)) {
            return $m[1];
        }

        return null;
    }


    private function looksLikeHtml(string $content): bool
    {
        return stripos($content, '<html') !== false || stripos($content, '<!doctype html') !== false;
    }

    private function containsConfirmHint(string $html): bool
    {
        return stripos($html, 'download_warning') !== false
            || stripos($html, 'confirm') !== false
            || stripos($html, 'Google Drive - Virus scan') !== false;
    }
}
