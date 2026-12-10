<?php
require __DIR__.'/verify_article_barcodes.php';$barcodeTestsComplete=false;
$before=Illuminate\Support\Facades\DB::table('article_barcodes')->orderBy('id')->get()->toJson();
$migration=require __DIR__.'/../database/migrations/2026_12_04_000002_create_permanent_article_colour_barcodes.php';$migration->up();$migration->up();
checkBarcode(Illuminate\Support\Facades\DB::table('article_colour_barcodes')->count()===6,'Six supplied 9346 colours have distinct permanent barcode entries');
$service=new App\Services\Inventory\ArticleColourBarcodeService();$register=json_decode(file_get_contents(__DIR__.'/../database/data/article-colour-barcode-register-9346.json'),true,512,JSON_THROW_ON_ERROR);
foreach($register['records'] as $row){
    $product=$controller->saveGenerate(barcodeRequest(['article_code'=>'9346','colour'=>$row['colour']]))->getData(true);
    $again=$controller->saveGenerate(barcodeRequest(['article_code'=>'9346','colour'=>$row['colour_key'],'size'=>'different']))->getData(true);
    if($product['value']!==$row['value']||$again['value']!==$row['value'])throw new RuntimeException('Permanent colour code changed.');
    $scanned=$controller->scan(barcodeRequest(['value'=>$product['value']],false))->getData(true);
    if($scanned['article_number']!=='9346'||$scanned['colour']!==$row['colour']||array_key_exists('selling_price',$scanned))throw new RuntimeException('Incorrect colour scan details.');
}
checkBarcode(true,'All six printed colour barcodes regenerate identically and scan to the exact colour');
rejectsBarcode(fn()=>$controller->saveGenerate(barcodeRequest(['article_code'=>'9346'])), 'Colour selection is required for colour-specific registered articles');
rejectsBarcode(fn()=>$controller->saveGenerate(barcodeRequest(['article_code'=>'9346','colour'=>'RED'])), 'Unregistered colour cannot reuse another colour barcode');
checkBarcode($service->find('9346','black / tan')->value==='AC:9346:BLK-TAN','Combined-colour spacing and case resolve to the same fixed identity');
$details=$service->scan('AC:9346:BRN');
$print=['request_key'=>'94c0378a-25a1-48b8-a394-c7cf44b53fd1','article_colour_barcode_id'=>$details['article_colour_barcode_id'],'quantity'=>2,'output'=>'pdf','width'=>64,'height'=>36];
$job=$controller->articlePrintJob(barcodeRequest($print))->getData(true);$controller->articlePrintJob(barcodeRequest($print));
checkBarcode(Illuminate\Support\Facades\DB::table('article_colour_barcode_print_jobs')->count()===1&&$job['items'][0]['snapshot']['colour']==='Brown','Colour reprint is idempotent and retains exact colour snapshot');
checkBarcode(Illuminate\Support\Facades\DB::table('article_barcodes')->orderBy('id')->get()->toJson()===$before,'Previously printed article-only barcode values remain unchanged');
$six=Illuminate\Support\Facades\DB::table('article_colour_barcodes')->orderBy('id')->get();
$beigeBlack=require __DIR__.'/../database/migrations/2026_12_04_000003_add_9346_beige_black_barcode.php';$beigeBlack->up();$beigeBlack->up();
$added=$controller->saveGenerate(barcodeRequest(['article_code'=>'9346','colour'=>'Beige / Black']))->getData(true);
checkBarcode($added['value']==='AC:9346:BGE-BLK'&&Illuminate\Support\Facades\DB::table('article_colour_barcodes')->count()===7,'Additional Beige / Black identity imports once and regenerates identically');
checkBarcode(Illuminate\Support\Facades\DB::table('article_colour_barcodes')->whereIn('id',$six->pluck('id'))->orderBy('id')->get()->toJson()===$six->toJson(),'Adding Beige / Black preserves all six earlier colour identities');
$barcodeTestsComplete=true;echo "Article-colour barcode checks complete.\n";
