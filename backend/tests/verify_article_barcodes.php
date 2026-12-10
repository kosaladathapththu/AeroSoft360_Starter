<?php
// Reuse the isolated SQLite fixtures; no business database is accessed.
require __DIR__.'/verify_barcodes.php';
$barcodeTestsComplete=false;
$permanentMigration=require __DIR__.'/../database/migrations/2026_12_04_000001_create_permanent_article_barcodes.php';
$variantBefore=Illuminate\Support\Facades\DB::table('product_barcodes')->orderBy('id')->get()->toJson();
$permanentMigration->up();$permanentMigration->up();
$source=json_decode(file_get_contents(__DIR__.'/../database/data/article-barcode-register-2026-12-04.json'),true,512,JSON_THROW_ON_ERROR);
checkBarcode(Illuminate\Support\Facades\DB::table('article_barcodes')->count()===count($source['records']),'Permanent register imports every PDF article exactly once and resumes safely');
$controller->unlock(barcodeRequest(['password'=>'FixtureOnly123']));
foreach($source['records'] as $row){
    $first=$controller->saveGenerate(barcodeRequest(['article_code'=>$row['article_code']]))->getData(true);
    $again=$controller->saveGenerate(barcodeRequest(['article_code'=>$row['article_code'],'colour'=>'DIFFERENT','size'=>'99','audience'=>'changed']))->getData(true);
    if($first['value']!==$row['value']||$again['value']!==$row['value']||$again['audience']!==$row['audience'])throw new RuntimeException('Printed barcode identity changed: '.$row['article_code']);
}
checkBarcode(true,'All 218 printed article barcodes regenerate unchanged, independent of size, colour or group inputs');
checkBarcode(Illuminate\Support\Facades\DB::table('product_barcodes')->orderBy('id')->get()->toJson()===$variantBefore,'Previously issued variant barcodes remain unchanged');
$articleDetails=$controller->scan(barcodeRequest(['value'=>'A:9009','include_price'=>1],false))->getData(true);
checkBarcode($articleDetails['article_number']==='9009' && $articleDetails['label_kind']==='article' && !array_key_exists('selling_price',$articleDetails),'Article PDF barcode scans to correct details without prices');
$body=['request_key'=>'c339945b-3ca6-4ead-a6fc-20b454fd2a85','article_barcode_id'=>$articleDetails['article_barcode_id'],'quantity'=>2,'output'=>'pdf','width'=>64,'height'=>30];
$job=$controller->articlePrintJob(barcodeRequest($body))->getData(true);$controller->articlePrintJob(barcodeRequest($body));
checkBarcode(Illuminate\Support\Facades\DB::table('article_barcode_print_jobs')->count()===1 && $job['items'][0]['snapshot']['value']==='A:9009','Article reprints use permanent identity and retain idempotent print history');
rejectsBarcode(fn()=>$controller->articlePrintJob(barcodeRequest($body,false)),'Article printing remains restricted to confirmed administrators');
$barcodeTestsComplete=true;
echo "Permanent article barcode checks complete.\n";
