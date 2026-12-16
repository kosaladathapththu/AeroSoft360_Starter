<?php
$newPosDone=false;register_shutdown_function(function()use(&$newPosDone){if(!$newPosDone)exit(1);});
require __DIR__.'/verify_pos_barcode.php';
use Illuminate\Support\Facades\DB;
$migration=require __DIR__.'/../database/migrations/2026_12_15_000001_create_variant_label_barcodes.php';$migration->up();
DB::table('variant_label_barcodes')->insert(['value'=>'AS26V9999999','identity'=>'["SHOE-1","40","BLACK"]','article_code'=>'SHOE-1','size'=>'40','colour'=>'BLACK','created_at'=>now()]);
$scan=$pos->barcode(req(['value'=>'AS26V9999999']))->getData(true);
check(count($scan['items'])===1 && $scan['items'][0]['colour']==='BLACK' && $scan['items'][0]['size_label']==='40','New-format scanned label resolves exact POS size and colour');
$sale=$checkout;$sale['checkout_key']='123e4567-e89b-42d3-a456-426614174196';
$sale['lines']=[['set_item_id'=>$scan['items'][0]['id'],'colour'=>$scan['items'][0]['colour'],'quantity'=>2]];$sale['expected_total']=240;
$before=(float)DB::table('finished_goods_stock')->sum('quantity');
$pos->checkout(req($sale),$accounting,$salesController,$posting);
check((float)DB::table('finished_goods_stock')->sum('quantity')===$before-2,'Completing sale from new barcode reduces article inventory');
$newPosDone=true;
