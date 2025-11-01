<?php

declare(strict_types=1);

namespace CodingTask\Download\Provider;

use CodingTask\Download\Exception\StreamException;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\MimeTypes;


abstract class AbstractDownloader
{
    protected HttpClientInterface $client;

    public function __construct(HttpClientInterface $client)
    {
        $this->client = $client;
    }

    /**
     * Stream response content into a local temp file.
     *
     * @return string Path to the saved temp file.
     * @throws StreamException
     */
    protected function streamToTempFile(ResponseInterface $response): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'dl_');
        if ($tempPath === false) {
            throw new StreamException('Unable to create temporary file.');
        }

        // Ensure file is readable/writable by owner only where possible
        @chmod($tempPath, 0600);

        $handle = fopen($tempPath, 'w+b');
        if ($handle === false) {
            throw new StreamException('Unable to open temp file for writing.');
        }

        try {
            foreach ($this->client->stream($response) as $chunk) {
                // Skip pure timeouts
                if ($chunk->isTimeout()) {
                    continue;
                }

                // Use non-throwing getContent(false) so we don't raise when chunk has no body yet.
                // Do NOT skip isFirst(); the first chunk can contain body bytes and skipping it
                // may drop the initial bytes of the streamed file which corrupts downloads.
                try {
                    $data = $chunk->getContent(false);
                } catch (\Throwable $e) {
                    // If there's no content and it's not the last chunk, skip this iteration.
                    if (!$chunk->isLast()) {
                        continue;
                    }
                    // Last chunk with no content -> treat as empty and break below if needed
                    $data = '';
                }

                // If no data available for this chunk, skip unless it's the last chunk
                // (the last chunk may legitimately contain no data as well).
                if ($data === '') {
                    if ($chunk->isLast()) {
                        break;
                    }
                    continue;
                }

                $length = strlen($data);

                // Write data in 4 KB chunks to maintain predictable memory usage and
                // fine-grained control over I/O buffering — crucial for streaming scenarios.
                for ($offset = 0; $offset < $length; $offset += 4096) {
                    $piece = substr($data, $offset, 4096);
                    $bytesWritten = fwrite($handle, $piece);

                    if ($bytesWritten === false) {
                        throw new StreamException('Failed to write data to temp file.');
                    }
                }

                // If this chunk is the last one, we've already written its data — stop.
                if ($chunk->isLast()) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            fclose($handle);
            throw new StreamException('Error during streaming: ' . $e->getMessage(), 0, $e);
        }

        fclose($handle);

        // We return the path and the caller takes ownership of cleanup (move/delete as desired).
        return $tempPath;
    }

    /**
     * Requests a URL and streams its content into a local temp file.
     * This is the primary helper for all provider implementations.
     *
     * @return array{0: string, 1: ResponseInterface} A tuple containing the temp file path and the final response object.
     * @throws StreamException
     */
    protected function streamUrlToTempFile(string $url): array
    {
        $response = $this->client->request('GET', $url);

        $tempPath = $this->streamToTempFile($response);

        return [$tempPath, $response];
    }

    /**
     * Try to extract filename from Content-Disposition header.
     *
     * @param array<string, string[]> $headers
     */
    protected function extractFilenameFromHeaders(array $headers): ?string
    {
        if (isset($headers['content-disposition'][0])) {
            $cd = $headers['content-disposition'][0];

            // RFC 5987: filename*=charset'lang'%encoded-filename
            if (preg_match("/filename\*=(?:([^']*)'[^']*')?([^;\n]+)/i", $cd, $m)) {
                $charset = isset($m[1]) ? trim($m[1]) : '';
                $raw = trim($m[2], "' \t\"\n");
                $decoded = rawurldecode($raw);
                if ($charset && strcasecmp($charset, 'utf-8') !== 0 && function_exists('mb_convert_encoding')) {
                    $converted = @mb_convert_encoding($decoded, 'UTF-8', $charset);
                    if ($converted !== false) {
                        $decoded = $converted;
                    }
                }
                return $decoded;
            }

            // fallback: filename="..." or filename=...
            if (preg_match('/filename\s*=\s*"?([^";]+)"?/i', $cd, $m2)) {
                return trim($m2[1], "\"'");
            }
        }
        return null;
    }


    /**
     * Read a small preview from a response stream (up to $maxBytes).
     * This DOES NOT buffer the full response — we read only small chunks.
     *
     * Providers can use this to inspect the start of the response (HTML previews, titles, etc.).
     */
    protected function readPreviewFromResponse(ResponseInterface $response, int $maxBytes = 16384): string
    {
        $preview = '';
        foreach ($this->client->stream($response) as $chunk) {
            if ($chunk->isTimeout() || $chunk->isFirst()) {
                continue;
            }

            $data = $chunk->getContent(false);
            if ($data === '') {
                if ($chunk->isLast()) {
                    break;
                }
                continue;
            }

            $preview .= $data;
            if (strlen($preview) >= $maxBytes) {
                $preview = substr($preview, 0, $maxBytes);
                break;
            }

            if ($chunk->isLast()) {
                break;
            }
        }

        return $preview;
    }

    /**
     * Parse <title>...</title> and heuristically strip common suffixes (e.g. " - OneDrive Preview").
     */
    protected function extractFilenameFromHtmlTitle(string $html): ?string
    {
        if (preg_match('#<title>(.*?)</title>#is', $html, $m)) {
            $title = trim(html_entity_decode(strip_tags($m[1])));
            // Strip a few common suffixes seen in cloud previews
            $title = preg_replace('/\s+-\s+(Google Drive|OneDrive|Microsoft OneDrive|OneDrive - |OneDrive for Business)$/i', '', $title);
            return $title ?: null;
        }

        return null;
    }


    /**
     * Create an UploadedFile from a downloaded temp path and a response.
     * Centralizes filename extraction and MIME/extension detection.
     *
     * @param string $tempPath absolute path to temp file
     * @param ResponseInterface $response the final HTTP response
     * @param string|null $fallbackFilename a fallback base filename (without extension) used when headers provide none
     */
    protected function createUploadedFile(string $tempPath, ResponseInterface $response, ?string $fallbackFilename = 'download'): UploadedFile
    {
        $filename = $fallbackFilename ?? 'download';

        try {
            $headers = $response->getHeaders(false);
            $hdrFilename = $this->extractFilenameFromHeaders($headers);
            if ($hdrFilename !== null) {
                $filename = $hdrFilename;
            }
        } catch (\Throwable $e) {
            // ignore header parsing failures and keep fallback
        }

        $mime = null;
        $extension = null;

        // Try symfony/mime first
        try {
            $mimeTypes = MimeTypes::getDefault();
            $guessed = $mimeTypes->guessMimeType($tempPath);
            if ($guessed !== null) {
                $mime = $guessed;
                $exts = $mimeTypes->getExtensions($guessed);
                if (!empty($exts) && !str_contains($filename, '.')) {
                    $filename .= '.' . $exts[0];
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        // If still no mime, fallback to finfo
        if ($mime === null && function_exists('finfo')) {
            try {
                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $detected = $finfo->file($tempPath);
                if ($detected !== false) {
                    $mime = $detected;
                    $map = [
                        'application/pdf' => 'pdf',
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/gif' => 'gif',
                        'video/mp4' => 'mp4',
                        'text/plain' => 'txt',
                        'application/zip' => 'zip',
                    ];
                    if (!str_contains($filename, '.') && isset($map[$mime])) {
                        $filename .= '.' . $map[$mime];
                    }
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        return new UploadedFile($tempPath, $filename, $mime, null, true);
    }
}
