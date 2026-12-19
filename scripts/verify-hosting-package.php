<?php
// Read-only inspection of a generated hosting archive, never of an ERP database.
if (PHP_SAPI !== 'cli') exit(1);
$base = realpath(__DIR__.'/../output/hosting');
$archive = realpath($argv[1] ?? '');
if (!$base || !$archive || dirname($archive) !== $base) throw new RuntimeException('Select an archive in output/hosting.');
$zip = new ZipArchive();
if ($zip->open($archive) !== true) throw new RuntimeException('Cannot open hosting ZIP.');
$manifest = json_decode($zip->getFromName('PACKAGE-MANIFEST.json'), true, 512, JSON_THROW_ON_ERROR);
$listed = [];
foreach ($manifest['files'] as $file) {
    $name = $file['path'];
    if (str_contains($name, '..') || str_starts_with($name, '/') || basename($name) === '.env' || preg_match('/\.(sql|sqlite|log)$/i', $name) ||
        str_starts_with($name, 'aerosoft360/storage/') || str_starts_with($name, 'aerosoft360/bootstrap/cache/')) throw new RuntimeException('Unexpected private/runtime path: '.$name);
    $content = $zip->getFromName($name);
    if ($content === false || strlen($content) !== $file['bytes'] || hash('sha256', $content) !== $file['sha256']) throw new RuntimeException('File integrity check failed: '.$name);
    $listed[$name] = true;
}
if ($zip->numFiles !== count($listed)+1) throw new RuntimeException('Unlisted archive entries detected.');
foreach (['START-HERE.md','erp.supuncompanies.com/index.html','erp.supuncompanies.com/index.php','erp.supuncompanies.com/.htaccess',
    'aerosoft360/vendor/autoload.php','aerosoft360/app/Http/Controllers/Api/BarcodeController.php',
    'aerosoft360/database/migrations/2026_12_03_000001_create_barcode_management.php',
    'aerosoft360/database/migrations/2026_12_03_000002_add_barcode_variant_audience.php',
    'aerosoft360/database/migrations/2026_12_03_000003_add_barcode_optional_prices.php',
    'aerosoft360/database/migrations/2026_12_04_000001_create_permanent_article_barcodes.php',
    'aerosoft360/database/data/article-barcode-register-2026-12-04.json'] as $name) {
    if (!isset($listed[$name])) throw new RuntimeException('Missing required package file: '.$name);
}
$checkedFrontend = false;
foreach (array_keys($listed) as $name) if (preg_match('~^erp\.supuncompanies\.com/assets/SimpleBarcodePage-.*\.js$~', $name)) {
    $content = $zip->getFromName($name);
    foreach (['Price (LKR)', 'Include selling price', 'LKR '] as $text) if (str_contains($content, $text)) throw new RuntimeException('Price display found in barcode frontend.');
    $checkedFrontend = true;
}
if (!$checkedFrontend) throw new RuntimeException('Compiled standalone barcode page missing.');
if (!str_contains($zip->getFromName('erp.supuncompanies.com/.htaccess'), 'RewriteRule ^ index.html')) throw new RuntimeException('Client-route fallback missing.');
if (!str_contains($zip->getFromName('START-HERE.md'), '/home/camymarket')) throw new RuntimeException('Expected hosting instructions missing.');
if (str_contains(basename($archive), 'salesperson-update-')) {
    foreach ([
        'aerosoft360/app/Http/Controllers/Api/SalesPortalController.php',
        'aerosoft360/app/Http/Controllers/Api/CustomerPoReviewController.php',
        'aerosoft360/app/Services/Accounting/CustomerPoReviewService.php',
        'aerosoft360/database/migrations/2026_12_19_000001_restrict_salesperson_access.php',
    ] as $name) if (!isset($listed[$name])) throw new RuntimeException('Missing salesperson update file: '.$name);
    if (!str_contains($zip->getFromName('aerosoft360/routes/api.php'), "'/sales-portal/customer-pos'") ||
        !str_contains($zip->getFromName('aerosoft360/app/Http/Middleware/TokenAuthenticate.php'), "'api/v1/sales-portal/customer-pos'")) {
        throw new RuntimeException('Salesperson routes or API restriction missing.');
    }
    $portalBuilt = false;
    foreach (array_keys($listed) as $name) if (str_ends_with($name, '.js') && str_starts_with($name, 'erp.supuncompanies.com/assets/')) {
        $source = $zip->getFromName($name);
        if (str_contains($source, '/sales-portal/customer-pos') && str_contains($source, 'Create customer PO')) $portalBuilt = true;
    }
    if (!$portalBuilt) throw new RuntimeException('Built salesperson portal missing.');
    if (!str_contains($zip->getFromName('START-HERE.md'), '2026_12_19_000001_restrict_salesperson_access.php --force')) throw new RuntimeException('Targeted salesperson installation instructions missing.');
}
$zip->close();
echo json_encode(['archive'=>basename($archive),'files_verified'=>count($listed),'sha256'=>hash_file('sha256',$archive),
    'includes_credentials_or_business_database'=>false,'barcode_price_display'=>false,'hosting_paths_and_migrations_verified'=>true],JSON_PRETTY_PRINT).PHP_EOL;
