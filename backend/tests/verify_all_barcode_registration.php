<?php
$registrationDone=false;register_shutdown_function(function()use(&$registrationDone){if(!$registrationDone)exit(1);});
require __DIR__.'/verify_new_barcode_workflow.php';
use Illuminate\Support\Facades\DB;
$registration=new App\Services\Inventory\BarcodeRegistrationService();
checkBarcode($registration->status()['expected']===3843 && !$registration->status()['ready'],'Status includes old masters and colours plus new variant and gender labels');
$stockBefore=DB::table('finished_goods_stock')->sum('quantity');
$articleCount=DB::table('articles')->count();
$registration->register();$registration->register();
checkBarcode($registration->status()['registered']===3843 && $registration->status()['ready'],'All supplied old and new printed values register idempotently');
checkBarcode(DB::table('gender_label_barcodes')->count()===5,'Gender labels stay separate for the same article');
foreach(['AS26L9346'=>['9346','ladies'],'AS26G9346'=>['9346','gents'],'AS26L9347'=>['9347','ladies'],'AS26G9347'=>['9347','gents'],'AS26L1100'=>['1100','ladies']] as $value=>$expected){
    $details=$controller->scan(barcodeRequest(['value'=>$value]))->getData(true);
    checkBarcode($details['article_number']===$expected[0] && $details['audience']===$expected[1] && $details['size']==='' && $details['colour']==='' && !str_contains(json_encode($details),'price'),'ERP scan resolves '.$value.' with correct gender and no prices');
}
checkBarcode((float)DB::table('finished_goods_stock')->sum('quantity')===(float)$stockBefore && DB::table('articles')->count()===$articleCount,'Registration and scan leave inventory and master quantities unchanged');
checkBarcode(barcodeHttp('POST','/register-labels','viewer-token')->getStatusCode()===403,'Viewer cannot install supplied registrations');
$http=barcodeHttp('POST','/register-labels','fixture-token');
if($http->getStatusCode()!==200)echo $http->getContent();
checkBarcode($http->getStatusCode()===200,'Unlocked admin registration route works independently of normal API rate counts');
$genderReceipt=['value'=>'AS26L9347','balance_key'=>'__ARTICLE_TOTAL__','quantity'=>4,'request_id'=>'223e4567-e89b-42d3-a456-426614174193'];
$stock->store(barcodeRequest($genderReceipt));$stock->store(barcodeRequest($genderReceipt));
$articleId=DB::table('articles')->where('code','9347')->value('id');
checkBarcode((float)DB::table('finished_goods_stock')->where('article_id',$articleId)->sum('quantity')===4.0,'Gender barcode can receive a new inventory article without duplicate additions');
$registrationDone=true;
