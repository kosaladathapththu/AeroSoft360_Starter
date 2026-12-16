<?php
$masterDone=false;register_shutdown_function(function()use(&$masterDone){if(!$masterDone)exit(1);});
require __DIR__.'/verify_all_barcode_registration.php';
use Illuminate\Support\Facades\DB;
$master=$controller->scan(barcodeRequest(['value'=>'9346']))->getData(true);
checkBarcode($master['article_number']==='9346' && count($master['available_sizes'])===5 && count($master['available_colours'])===7,'Bare master article shows all confirmed sizes and colours');
checkBarcode(count($master['available_variants'])===35 && str_contains($master['stock_note'],'article total'),'Article total is never invented as stock per size/colour');
$piece=DB::table('variant_label_barcodes')->where('article_code','9009')->where('size','40')->where('colour','BLACK')->first();
$details=$controller->scan(barcodeRequest(['value'=>$piece->value]))->getData(true);
checkBarcode($details['size']==='40' && $details['colour']==='BLACK' && $details['stock_balances'][0]['scope']==='article','Piece barcode shows exact identity alongside correctly scoped article stock');
$legacy=$controller->scan(barcodeRequest(['value'=>'9009-40-BLK']))->getData(true);
checkBarcode($legacy['article_number']==='9009' && $legacy['size']==='40','Previously issued piece barcode still resolves');
$oldMaster=DB::table('article_barcodes')->where('article_code','9009')->value('value');
$old=$controller->scan(barcodeRequest(['value'=>$oldMaster]))->getData(true);
checkBarcode($old['article_number']==='9009' && count($old['available_sizes'])>0,'Previous printed master barcode shows catalogue details');
$unreceived=$controller->scan(barcodeRequest(['value'=>'1100']))->getData(true);
checkBarcode($unreceived['article_number']==='1100' && $unreceived['article_status']==='missing' && $unreceived['stock_quantity']==0,'Registered master without inventory record can still be scanned');
$source=(array)DB::table('articles')->where('id',1)->first();unset($source['id']);$source['code']='2306';$source['name']='Shoe';
$articleId=DB::table('articles')->insertGetId($source);
$templateId=DB::table('article_set_templates')->insertGetId(['article_id'=>$articleId,'name'=>'Test','status'=>'active']);
DB::table('article_set_items')->insert([
 ['set_template_id'=>$templateId,'size_label'=>'40','colours'=>'BLACK, BROWN','quantity'=>2,'unit_price'=>1400],
 ['set_template_id'=>$templateId,'size_label'=>'41','colours'=>'BROWN','quantity'=>2,'unit_price'=>1400]
]);
DB::table('finished_goods_stock')->insert([['article_id'=>$articleId,'size_label'=>'40','quantity'=>7],['article_id'=>$articleId,'size_label'=>'41','quantity'=>3]]);
$shoe=$controller->scan(barcodeRequest(['value'=>'2306']))->getData(true);
checkBarcode((float)$shoe['stock_quantity']===10.0 && count($shoe['available_variants'])>=3 && $shoe['stock_balances'][0]['scope']==='size' && (float)$shoe['stock_balances'][0]['quantity']===7.0,'Size stock rows report real counts separately from catalogue pack quantities');
foreach([$master,$details,$legacy,$old,$shoe] as $result)checkBarcode(!str_contains(json_encode($result),'price')&&!str_contains(json_encode($result),'production_cost'),'Scan response contains no prices or costs');
$masterDone=true;
