<?php

declare(strict_types=1);

namespace CodingTask\Download\Contract;

use Symfony\Component\HttpFoundation\File\UploadedFile;

interface DownloaderInterface
{
    /**
     * Determines if this provider supports a given URL.
     */
    public function supports(string $url): bool;

    /**
     * Downloads a public file and returns it as an UploadedFile.
     *
     * @throws \CodingTask\Download\Exception\DownloadException
     */
    public function download(string $url): UploadedFile;
}
