<?php
// Reuse the complete in-memory sales fixture and its checkout regression checks.
$completed = false;
register_shutdown_function(function () use (&$completed) { if (!$completed) exit(1); });
require __DIR__.'/verify_connected_workflows.php';
use Illuminate\Support\Facades\{DB, Schema};
Schema::create('product_barcodes', function($t) { $t->id(); $t->string('value'); });
Schema::create('article_barcodes', function($t) { $t->id(); $t->string('article_code'); $t->string('value'); $t->string('audience')->nullable(); });
Schema::create('article_colour_barcodes', function($t) { $t->id(); $t->string('article_code'); $t->string('value'); $t->string('colour'); });
Schema::table('article_set_items', function($t) { $t->string('colours')->nullable(); });
DB::table('article_barcodes')->insert(['article_code'=>'SHOE-1','value'=>'A:SHOE-1']);
DB::table('article_colour_barcodes')->insert(['article_code'=>'SHOE-1','value'=>'AC:SHOE-1:BLK','colour'=>'BLACK']);
DB::table('article_set_items')->where('id',1)->update(['colours'=>'BLACK, BROWN']);
DB::table('articles')->where('id',1)->update(['track_serials'=>false]);
DB::table('finished_goods_stock')->where('article_id',1)->delete();
DB::table('finished_goods_stock')->insert([
    ['article_id'=>1,'size_label'=>'__COLOUR__:BLACK','quantity'=>10],
    ['article_id'=>1,'size_label'=>'__COLOUR__:BROWN','quantity'=>15],
]);
$colourScan=$pos->barcode(req(['value'=>'AC:SHOE-1:BLK']))->getData(true);
check(count($pos->barcode(req(['value'=>'SHOE-1']))->getData(true)['items'])===2,'Existing article number accepted by POS lookup');
$notFound=false;
try { $pos->barcode(req(['value'=>'2622'])); } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { $notFound=$e->getStatusCode()===404; }
check($notFound,'Unknown article number rejected without creating stock');
check(count($colourScan['items'])===1 && $colourScan['items'][0]['colour']==='BLACK','Printed colour barcode resolves only its matching POS colour');
check(count($pos->barcode(req(['value'=>'A:SHOE-1']))->getData(true)['items'])===2,'Article-only scan offers catalogue colours for selection');
check((float)DB::table('finished_goods_stock')->where('size_label','__COLOUR__:BLACK')->value('quantity')===10.0,'Scanning does not deduct stock');
$colourSale=$checkout;
$colourSale['checkout_key']='123e4567-e89b-42d3-a456-426614174199';
$colourSale['lines']=[['set_item_id'=>1,'colour'=>'BLACK','quantity'=>3]];
$colourSale['expected_total']=360;
$invoice=$pos->checkout(req($colourSale),$accounting,$salesController,$posting)->getData(true);
check((float)DB::table('finished_goods_stock')->where('size_label','__COLOUR__:BLACK')->value('quantity')===7.0,'Completed POS sale deducts the entered pieces from scanned colour');
check((float)DB::table('finished_goods_stock')->where('size_label','__COLOUR__:BROWN')->value('quantity')===15.0,'Other colour stock remains available');
check(DB::table('sales_invoice_lines')->where('sales_invoice_id',$invoice['invoice_id'])->value('colour')==='BLACK','Scanned colour is retained on invoice');
$pos->checkout(req($colourSale),$accounting,$salesController,$posting);
check((float)DB::table('finished_goods_stock')->where('size_label','__COLOUR__:BLACK')->value('quantity')===7.0,'Retried checkout cannot deduct stock twice');
$invalid=$colourSale; $invalid['checkout_key']='123e4567-e89b-42d3-a456-426614174198';
$invalid['lines'][0]['quantity']=8; $invalid['expected_total']=960;
rejects(fn()=>$pos->checkout(req($invalid),$accounting,$salesController,$posting),'Insufficient stock rejects complete sale');
check((float)DB::table('finished_goods_stock')->where('size_label','__COLOUR__:BLACK')->value('quantity')===7.0,'Rejected checkout leaves stock unchanged');
$invalid['lines'][0]['colour']='RED';
rejects(fn()=>$pos->checkout(req($invalid),$accounting,$salesController,$posting),'Noncatalogue colours rejected');
$inventory = new App\Services\Inventory\FinishedGoodsInventoryService();
DB::transaction(fn() => $inventory->setArticleCount(1, 22, '2026-10-28'));
$articleSale=$colourSale;
$articleSale['checkout_key']='123e4567-e89b-42d3-a456-426614174197';
$articleSale['lines'][0]['quantity']=2; $articleSale['expected_total']=240;
$pos->checkout(req($articleSale),$accounting,$salesController,$posting);
check((float)DB::table('finished_goods_stock')->sum('quantity')===20.0,'POS deducts sold pieces from shared article total after consolidation');
$completed=true;
echo "POS barcode checks complete.\n";
