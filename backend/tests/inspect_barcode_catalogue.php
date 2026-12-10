<?php
// Read-only local catalogue audit. Refuses non-local environments and hosts.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
if (config('app.env') !== 'local' || config('database.default') !== 'mysql' ||
    !in_array(config('database.connections.mysql.host'), ['localhost', '127.0.0.1', '::1'], true) ||
    config('database.connections.mysql.database') !== 'aerosoft360_rebuild') {
    throw new RuntimeException('Refusing to inspect anything except the configured local ERP database.');
}
$report = ['tables' => [], 'barcode_columns' => []];
foreach (DB::select('SHOW TABLES') as $row) {
    $table = array_values((array)$row)[0];
    foreach (Schema::getColumnListing($table) as $column) if (stripos($column, 'barcode') !== false) $report['barcode_columns'][] = "$table.$column";
}
foreach (['articles', 'article_sizes', 'article_set_templates', 'article_set_items', 'catalog_terms', 'product_barcodes'] as $table) {
    if (Schema::hasTable($table)) $report['tables'][$table] = ['count' => DB::table($table)->count(), 'columns' => Schema::getColumnListing($table)];
}
$report['colour_values'] = DB::table('article_set_items')->distinct()->pluck('colours')->all();
$report['missing_colours'] = DB::table('article_set_items')->where(fn($q) => $q->whereNull('colours')->orWhereRaw("TRIM(colours) = ''"))->count();
$report['missing_costs'] = DB::table('article_set_items')->whereNull('production_cost')->count();
$report['articles_without_size_rows'] = DB::table('articles as a')->whereNotExists(function ($q) {
    $q->select(DB::raw(1))->from('article_set_templates as t')->join('article_set_items as i', 'i.set_template_id', '=', 't.id')->whereColumn('t.article_id', 'a.id');
})->pluck('code')->all();
$report['overlapping_size_rows'] = DB::table('article_set_items as i')->join('article_set_templates as t', 't.id', '=', 'i.set_template_id')
    ->where('t.status', 'active')->groupBy('t.article_id', 'i.size_label')->havingRaw('COUNT(*) > 1')
    ->select('t.article_id', 'i.size_label', DB::raw('COUNT(*) as source_rows'))->get()->all();
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
