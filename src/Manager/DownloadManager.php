<?php

declare(strict_types=1);

namespace CodingTask\Download\Manager;

use CodingTask\Download\Contract\DownloaderInterface;
use CodingTask\Download\Exception\ProviderNotSupportedException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class DownloadManager
{
    /** @var DownloaderInterface[] */
    private array $providers;

    /**
     * @param iterable<DownloaderInterface> $providers
     */
    public function __construct(iterable $providers)
    {
        $this->providers = $providers instanceof \Traversable ? iterator_to_array($providers) : (array) $providers;
    }

    public function download(string $url): UploadedFile
    {
        foreach ($this->providers as $provider) {
            if ($provider->supports($url)) {
                return $provider->download($url);
            }
        }

        throw new ProviderNotSupportedException(sprintf('No provider supports URL: %s', $url));
    }
}
