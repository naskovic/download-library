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
// Your public OneDrive, Google Drive, or HTTP link
$url = 'https://drive.google.com/file/d/14OYW1wHdcOsDilsEWxiugKECCPicd3Ie/view?usp=drive_link';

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