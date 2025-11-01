# Download Library (Coding Task)

A production-ready PHP library designed to download public files from various cloud providers, including Google Drive, OneDrive, and direct HTTP/HTTPS URLs. The library is built with extensibility and SOLID principles in mind, making it easy to add support for new providers.

It safely streams downloads to temporary files to avoid high memory usage and returns a `Symfony\Component\HttpFoundation\File\UploadedFile` object for seamless integration into modern PHP applications.

Key features

- Extensible architecture: easily add new providers using the Strategy pattern.
- Google Drive support: handles public file links.
- OneDrive support: resolves various share link formats (including `1drv.ms`) to direct download URLs.
- Memory-safe streaming: downloads are streamed in 4 KB chunks so large files don't exhaust memory.
- SOLID and PSR-12 compliant: clean, modern, and maintainable code.

Requirements

- PHP 8.2+
- Composer

Composer installation

Clone the repository:

```bash
git clone https://github.com/naskovic/download-library.git
cd download-library
```

Install and run docker (optional, for running tests):

```bash
docker-compose build
docker-compose up -d
```

Install dependencies:

```bash
composer install
```

Usage

The library's main entry point is the `DownloadManager`, which is initialized with a list of supported providers.

```php
<?php // example.php
require __DIR__ . '/vendor/autoload.php';

use CodingTask\Download\Manager\DownloadManager;
use CodingTask\Download\Provider\GoogleDriveDownloader;
use CodingTask\Download\Provider\OneDriveDownloader;
use CodingTask\Download\Provider\HttpDownloader;
use Symfony\Component\HttpClient\HttpClient;

// 1. Initialize the HTTP client and providers
$client = HttpClient::create();
$providers = [
    new GoogleDriveDownloader($client),
    new OneDriveDownloader($client),
    new HttpDownloader($client), // Fallback for direct links
];

// 2. Create the manager
$manager = new DownloadManager($providers);

// 3. Provide a URL to download
$url = 'https://1drv.ms/b/s!Ag...'; // Your public OneDrive, Google Drive, or HTTP link

try {
    echo "Downloading from: $url\n";

    // 4. Download the file
    $file = $manager->download($url);

    echo "✅ Download successful!\n";
    echo "File saved temporarily to: " . $file->getRealPath() . "\n";

    // 5. Move the file to a permanent location
    $targetPath = __DIR__ . '/downloads/' . $file->getClientOriginalName();
    $file->move(__DIR__ . '/downloads', $file->getClientOriginalName());

    echo "📂 Moved to: $targetPath\n";
} catch (Throwable $e) {
    echo "❌ Download failed: " . $e->getMessage() . "\n";
}
```

How it works

- Streaming: The library streams HTTP responses directly to a local temporary file using 4 KB chunks to avoid buffering large files in memory.
- Temp-file ownership: The downloader writes to a temporary file (created with PHP's `tempnam`) and returns a `UploadedFile` pointing to it — the caller is responsible for moving or deleting the file when no longer needed.
- Centralized finalization: Filename extraction and MIME detection are handled centrally in the abstract downloader (so providers focus only on resolving the correct download URL).

Running the included demo

A runnable `example.php` (example) is included. Set the `$url` variable inside the file and run it from your terminal:

```bash
php example.php
```

Running tests

This project includes a full suite of unit tests. You can run them with Docker or locally.

With Docker (project provides `docker-compose.yml`):

```bash
docker-compose run --rm php vendor/bin/phpunit --colors=always
```

---

## Explanation Document: Download Library

This document provides a detailed overview of the architecture, design patterns, and implementation details for the Download Library project.

### 1. Architecture Overview

> The library's architecture is fundamentally based on the **Adapter Pattern**. This pattern was explicitly chosen to solve the core problem of handling multiple, dissimilar download providers through a single, unified interface.
>
> *   **Target Interface:** The `DownloaderInterface` defines the standardized `supports()` and `download()` methods that the rest of the application will use.
> *   **Adaptee:** Each external service (Google Drive, OneDrive) has its own unique, incompatible "API" for downloading files (different URL structures, confirmation flows, etc.).
> *   **Adapter:** Each provider class (e.g., `GoogleDriveDownloader`) acts as an **Adapter**. It wraps the complexity of a specific service and translates its unique process into the simple methods required by the `DownloaderInterface`.
>
> This approach is often used in conjunction with the **Strategy Pattern**, where the `DownloadManager` acts as the "Context" that selects the appropriate Adapter (Strategy) at runtime. Using this pattern was key to creating a decoupled and extensible system, directly fulfilling the task's primary architectural requirement.
#### Why this structure was chosen?

The project is structured around a core `Manager` that orchestrates a collection of `Provider` classes. This modular structure was chosen for several key reasons:

1.  **Separation of Concerns:** It cleanly separates the generic, high-level task of "downloading a file" from the provider-specific, low-level details of "how to download from Google Drive." The `DownloadManager` knows nothing about Google's API, and the `GoogleDriveDownloader` knows nothing about other providers.
2.  **Testability:** This separation allows for isolated unit testing. Each provider's complex logic can be tested independently, and the manager can be tested using mock providers. This leads to a more reliable and maintainable codebase.
3.  **Clarity and Maintainability:** The folder structure (`/Contract`, `/Manager`, `/Provider`, `/Exception`) directly mirrors the logical components of the application. A new developer can immediately understand the system's layout and where to find relevant code.

#### What design patterns did I use and why?

The core of the library is built upon the **Strategy** design pattern.

*   **Pattern:** Each download source (Google Drive, OneDrive, HTTP) is implemented as a concrete "Strategy."
*   **Interface:** All strategies implement a common `DownloaderInterface`, which defines the contract (`supports()` and `download()`).
*   **Context:** The `DownloadManager` acts as the "Context." It holds a collection of strategies and, at runtime, selects the appropriate one based on the input URL, delegating the actual work to that strategy.

**Why this pattern was chosen:**
This pattern is the ideal solution for this problem. The primary requirement was extensibility—the ability to add new providers without changing existing code. The Strategy pattern directly facilitates this by adhering to the **Open/Closed Principle**. The system is *open* to extension (by adding a new strategy class) but *closed* for modification (the `DownloadManager` never needs to be changed). This pattern is also referred to as the **Adapter Pattern** in the context of this problem, as each provider class *adapts* the unique API of a service to the common `DownloaderInterface`.

#### How this support future extensibility?

Future extensibility is the cornerstone of this design. Adding support for a new provider like **Dropbox** is a simple, predictable, and isolated process that requires no modification to the core system.

The steps are:
1.  **Create a new class:** `src/Provider/DropboxDownloader.php`.
2.  **Implement the interface:** This class will implement `DownloaderInterface`.
3.  **Implement `supports(string $url)`:** Add logic to recognize Dropbox share links (e.g., using a regular expression).
4.  **Implement `download(string $url)`:** Add the specific logic to convert a Dropbox share link to a direct download link (`?dl=1`) and then use the inherited `streamUrlToTempFile()` helper method to perform the download.
5.  **Register the new provider:** Add `new DropboxDownloader($client)` to the array of providers passed to the `DownloadManager`.

No other files need to be touched. This seamless extensibility proves the architecture is sound and ready for future requirements.

### 2. Implementation Details

#### How to handle different URL formats?

URL format handling is delegated to the individual provider that is responsible for it. Each provider's `supports()` method acts as a gatekeeper, using regular expressions or string matching to identify URLs it can handle.

*   **Google Drive:** The `GoogleDriveDownloader` uses regex to extract a unique file ID from multiple common URL patterns (e.g., `/file/d/`, `/open?id=`, `/uc?id=`).
*   **OneDrive:** The `OneDriveDownloader` looks for characteristic hostnames (`1drv.ms`, `onedrive.live.com`, `sharepoint.com`) to identify potential links.
*   **HTTP/HTTPS:** The `HttpDownloader` acts as a fallback, supporting any URL that starts with `http://` or `https://`.

Once a provider claims a URL, its `download()` method contains the specific logic to handle it. For cloud providers, this often involves a multi-step process:
1.  An initial request is made to the share URL.
2.  The response is analyzed. If it's an HTML preview page (as is common with Google Drive and OneDrive), the page content is scanned for the *real*, direct download link.
3.  A second, final request is made to this direct link to download the file content.

#### What's approach to error handling?

The error handling strategy is designed to be robust and provide clear, actionable information to the consumer of the library.

1.  **Custom Exception Hierarchy:** A set of custom, specific exceptions is defined in the `src/Exception` namespace (e.g., `ProviderNotSupportedException`, `InvalidUrlException`, `StreamException`). This allows a consumer to `catch` specific types of failures and handle them differently.
2.  **Graceful Failure:** All network I/O and file system operations are wrapped in `try...catch` blocks. Low-level exceptions (e.g., from the HttpClient or filesystem functions) are caught and re-thrown as one of our custom `DownloadException` types. This prevents implementation details from leaking out and provides a consistent error handling API.
3.  **Clear Error Messages:** Exceptions are thrown with `sprintf()` to include contextual information, such as the URL that failed, making debugging significantly easier. For example: `throw new ProviderNotSupportedException(sprintf('No provider supports URL: %s', $url));`.

 #### File Type and Filename Resolution

 To provide an accurate filename and MIME type for the final `UploadedFile` object, a multi-step, best-effort approach is used, centralized within the `AbstractDownloader`:

 1.  **Headers First:** The `Content-Disposition` header from the final HTTP response is always prioritized, as it is the most authoritative source for the original filename.
 2.  **HTML Metadata:** For cloud providers that show preview pages, the HTML `<title>` tag is used as a fallback to extract a human-readable filename.
 3.  **MIME Type Detection:** As recommended in the task guidelines, the **Symfony Mime** component (`symfony/mime`) is used to accurately guess the file's MIME type by inspecting its contents after it has been streamed to a temporary file. This is more reliable than trusting a `Content-Type` header, which can sometimes be incorrect.
 4.  **Fallback:** If all else fails, a sensible fallback name is generated (e.g., based on the URL or provider name).



### 3. Future Considerations

#### How would you add support for Dropbox?

As outlined in the extensibility section, adding Dropbox support would involve creating a `DropboxDownloader.php` class. The implementation would be straightforward:

1.  **`supports(string $url)`:** Use a regex to match URLs containing `dropbox.com/s/`.
2.  **`download(string $url)`:**
    *   Take the input URL (e.g., `https://www.dropbox.com/s/.../file.pdf?dl=0`).
    *   Transform it into a direct download link by replacing `?dl=0` with `?dl=1`.
    *   Call the inherited helper method: `[$tempPath, $response] = $this->streamUrlToTempFile($directUrl);`.
    *   Call the finalization helper: `return $this->createUploadedFile($tempPath, $response, 'dropbox-file');`.

The process would take very little time and would not introduce any risk to the existing providers.


#### What would you improve given more time?

1.  **Configuration and Dependency Injection:** For integration into a larger framework (like Symfony), I would set up the `DownloadManager` and its providers as services in a Dependency Injection container. This would allow the list of providers to be configured via a config file (`services.yaml`) rather than being hardcoded in PHP, making it even more flexible.
2.  **Retry Logic:** For increased resilience against transient network failures, I would add retry logic to the HTTP client configuration or within the `streamUrlToTempFile` method. This could be implemented with an exponential backoff strategy (e.g., wait 1s, then 2s, then 4s before failing).
3.  **Asynchronous/Parallel Downloads:** The `DownloadManager` could be enhanced with a `downloadMultiple(array $urls)` method that leverages the asynchronous capabilities of the Symfony HttpClient to download several files in parallel, significantly improving performance for bulk operations.

#### How would you handle authentication for private files?

The current architecture is well-suited to handle authentication with minimal changes.

1.  **Provider-Specific Configuration:** The constructor for each provider could be updated to accept authentication credentials (e.g., an API token, OAuth client).
    ```php
    public function __construct(HttpClientInterface $client, #string $apiToken)
    {
        parent::__construct($client);
        $this->apiToken = $apiToken;
    }
    ```
2.  **Injecting Auth Headers:** Inside the provider's `download()` method, before making an HTTP request, it would add the necessary authentication headers. The Symfony HttpClient makes this easy:
    ```php
    $options = [
        'headers' => [
            'Authorization' => 'Bearer ' . $this->apiToken,
        ],
    ];
    $response = $this->client->request('GET', $url, $options);
    ```
3.  **Abstracting Auth Strategies:** For more complex scenarios like OAuth2, I would create separate authentication handler classes. A provider could be configured with an auth handler, which would be responsible for managing token lifecycles (fetching, refreshing) and providing the valid `Authorization` header to the download logic. This keeps the download provider focused on its primary task while delegating authentication concerns.