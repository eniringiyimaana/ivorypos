<?php
/**
 * IvoryPOS - Offline Converter (legacy helper)
 *
 * NOTE: IvoryPOS no longer loads anything from a CDN - Tailwind CSS,
 * Font Awesome and Chart.js are already bundled in /assets, so this script
 * is normally not needed. Use scripts/system_check.php instead to verify
 * that the installation is fully offline-capable.
 *
 * This script would convert any remaining CDN links to local assets.
 */

// Define the root directory
$rootDir = __DIR__ . '/..';
$assetsPath = '/assets';

// Define the replacement mappings
$replacements = [
    // Tailwind CSS
    [
        'search' => [
            '<?php echo BASE_URL; ?>/assets/css/tailwind.min.css',
            '<?php echo BASE_URL; ?>/assets/css/tailwind.min.css',
            '<?php echo BASE_URL; ?>/assets/css/tailwind.min.css',
        ],
        'replace' => '<?php echo BASE_URL; ?>/assets/css/tailwind.min.css'
    ],
    
    // Font Awesome CSS
    [
        'search' => [
            '<?php echo BASE_URL; ?>/assets/css/all.min.css',
            '<?php echo BASE_URL; ?>/assets/css/all.min.css',
            '<?php echo BASE_URL; ?>/assets/css/all.min.css',
            '<?php echo BASE_URL; ?>/assets/css/all.min.css',
        ],
        'replace' => '<?php echo BASE_URL; ?>/assets/css/all.min.css'
    ],
    
    // Chart.js
    [
        'search' => [
            '<?php echo BASE_URL; ?>/assets/js/chart.min.js',
            '<?php echo BASE_URL; ?>/assets/js/chart.min.js',
            '<?php echo BASE_URL; ?>/assets/js/chart.min.js',
            '<?php echo BASE_URL; ?>/assets/js/chart.min.js@4.4.0/dist/chart.umd.min.js',
        ],
        'replace' => '<?php echo BASE_URL; ?>/assets/js/chart.min.js'
    ],
];

// File extensions to scan
$extensions = ['php', 'html', 'htm'];

// Directories to exclude
$excludeDirs = [
    'vendor',
    'node_modules',
    '.git',
    'storage',
    'cache',
    'logs',
    'tmp',
    'backup',
];

// Function to recursively scan directories
function scanDirectory($dir, $extensions, $excludeDirs) {
    $files = [];
    $items = scandir($dir);
    
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        
        $path = $dir . '/' . $item;
        
        if (is_dir($path)) {
            // Skip excluded directories
            if (in_array($item, $excludeDirs)) continue;
            $files = array_merge($files, scanDirectory($path, $extensions, $excludeDirs));
        } else {
            $ext = pathinfo($item, PATHINFO_EXTENSION);
            if (in_array($ext, $extensions)) {
                $files[] = $path;
            }
        }
    }
    
    return $files;
}

// Function to convert file
function convertFile($filePath, $replacements) {
    $content = file_get_contents($filePath);
    $modified = false;
    $changes = [];
    
    foreach ($replacements as $replacement) {
        foreach ($replacement['search'] as $search) {
            if (strpos($content, $search) !== false) {
                // Escape the search string for regex
                $searchPattern = preg_quote($search, '/');
                $replace = $replacement['replace'];
                
                // Handle different contexts
                // 1. In href="" or src=""
                $content = preg_replace(
                    '/href=["\']' . $searchPattern . '["\']/',
                    'href="' . $replace . '"',
                    $content
                );
                
                // 2. In src=""
                $content = preg_replace(
                    '/src=["\']' . $searchPattern . '["\']/',
                    'src="' . $replace . '"',
                    $content
                );
                
                // 3. In script tags (without quotes)
                $content = preg_replace(
                    '/<script[^>]*src=["\']?' . $searchPattern . '["\']?[^>]*>/',
                    '<script src="' . $replace . '"></script>',
                    $content
                );
                
                // 4. In link tags (without quotes)
                $content = preg_replace(
                    '/<link[^>]*href=["\']?' . $searchPattern . '["\']?[^>]*>/',
                    '<link rel="stylesheet" href="' . $replace . '">',
                    $content
                );
                
                // 5. Direct URLs in PHP
                $content = str_replace($search, $replace, $content);
                
                $modified = true;
                $changes[] = "  - Replaced: $search → $replace";
            }
        }
    }
    
    if ($modified) {
        file_put_contents($filePath, $content);
        return $changes;
    }
    
    return false;
}

// Function to create missing directories
function createAssetDirectories($rootDir) {
    $dirs = [
        $rootDir . '/assets',
        $rootDir . '/assets/css',
        $rootDir . '/assets/js',
        $rootDir . '/assets/webfonts',
    ];
    
    foreach ($dirs as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
            echo "Created directory: $dir\n";
        }
    }
}

// Function to download assets
function downloadAssets($rootDir) {
    $assets = [
        '<?php echo BASE_URL; ?>/assets/css/tailwind.min.css' => 'assets/css/tailwind.min.css',
        '<?php echo BASE_URL; ?>/assets/css/all.min.css' => 'assets/css/all.min.css',
        '<?php echo BASE_URL; ?>/assets/js/chart.min.js@4.4.0/dist/chart.umd.min.js' => 'assets/js/chart.min.js',
    ];
    
    $downloaded = [];
    
    foreach ($assets as $url => $localPath) {
        $fullPath = $rootDir . '/' . $localPath;
        $dir = dirname($fullPath);
        
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        
        echo "Downloading: " . basename($localPath) . " ... ";
        
        // Try multiple methods to download
        $content = null;
        
        // Method 1: file_get_contents
        if (function_exists('file_get_contents')) {
            $content = @file_get_contents($url);
        }
        
        // Method 2: cURL
        if ($content === false && function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            $content = curl_exec($ch);
            curl_close($ch);
        }
        
        if ($content !== false && $content !== null) {
            file_put_contents($fullPath, $content);
            echo "OK\n";
            $downloaded[] = $localPath;
        } else {
            echo "FAILED\n";
            echo "  Please download manually from: $url\n";
            echo "  Save to: $localPath\n";
        }
    }
    
    return $downloaded;
}

// Main execution
echo "========================================\n";
echo "  IvoryPOS - Offline Converter\n";
echo "  Converting CDN links to local assets\n";
echo "========================================\n\n";

// Create asset directories
echo "Creating asset directories...\n";
createAssetDirectories($rootDir);
echo "\n";

// Download assets
echo "Downloading assets...\n";
$downloaded = downloadAssets($rootDir);
echo "\n";

// Scan for files
echo "Scanning files...\n";
$files = scanDirectory($rootDir, $extensions, $excludeDirs);
echo "Found " . count($files) . " files to process.\n\n";

// Convert files
echo "Converting files...\n";
$convertedCount = 0;
$totalChanges = [];

foreach ($files as $file) {
    $changes = convertFile($file, $replacements);
    if ($changes !== false) {
        $convertedCount++;
        $totalChanges[] = [
            'file' => str_replace($rootDir, '', $file),
            'changes' => $changes
        ];
        echo "✓ Converted: " . basename($file) . "\n";
    }
}

echo "\n";
echo "========================================\n";
echo "  CONVERSION COMPLETE\n";
echo "========================================\n";
echo "Total files processed: " . count($files) . "\n";
echo "Files converted: " . $convertedCount . "\n";

if (!empty($totalChanges)) {
    echo "\nChanges made:\n";
    foreach ($totalChanges as $change) {
        echo "\n📄 " . $change['file'] . "\n";
        foreach ($change['changes'] as $c) {
            echo "  $c\n";
        }
    }
}

if (empty($downloaded)) {
    echo "\n⚠️  WARNING: No assets were downloaded!\n";
    echo "Please manually download the following files:\n";
    echo "  - <?php echo BASE_URL; ?>/assets/css/tailwind.min.css\n";
    echo "  - <?php echo BASE_URL; ?>/assets/css/all.min.css\n";
    echo "  - <?php echo BASE_URL; ?>/assets/js/chart.min.js@4.4.0/dist/chart.umd.min.js\n";
    echo "  - Font Awesome webfonts from: https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/webfonts/\n";
}

echo "\n✅ IvoryPOS is now configured for offline use!\n";
echo "Note: If any downloads failed, please download them manually and place them in the assets folder.\n";